<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\AccessDeniedException;
use App\Core\Database;
use App\Core\Idempotency;
use App\Core\RBAC;
use App\Core\Validator;
use RuntimeException;

class PaymentService
{
    /**
     * Returns verified delivery items that still have an unpaid balance > 0.
     */
    public static function getUnpaidDeliveryItems(?int $collectorId = null): array
    {
        $where = ['d.delivery_status = "finalized"'];
        $params = [];
        if ($collectorId !== null) {
            $where[] = 'd.collector_id = ?';
            $params[] = $collectorId;
        }

        return Database::fetchAll(
            'SELECT di.*, d.delivery_reference, d.delivery_date, d.collector_id,
                    pc.category_code, pc.category_name, ap.name AS aggregation_point_name,
                    u.full_name AS collector_name,
                    COALESCE(paid.allocated, 0) AS already_allocated,
                    ROUND(di.calculated_value - COALESCE(paid.allocated, 0), 2) AS remaining_payable
             FROM delivery_items di
             INNER JOIN deliveries d ON d.delivery_id = di.delivery_id
             INNER JOIN plastic_categories pc ON pc.category_id = di.category_id
             INNER JOIN aggregation_points ap ON ap.aggregation_point_id = d.aggregation_point_id
             INNER JOIN collectors c ON c.collector_id = d.collector_id
             INNER JOIN users u ON u.user_id = c.user_id
             LEFT JOIN (
                 SELECT pdi.delivery_item_id, SUM(pdi.amount_allocated) AS allocated
                 FROM payment_delivery_items pdi
                 INNER JOIN payments p ON p.payment_id = pdi.payment_id
                 WHERE p.payment_status NOT IN ("cancelled", "failed")
                 GROUP BY pdi.delivery_item_id
             ) paid ON paid.delivery_item_id = di.delivery_item_id
             WHERE ' . implode(' AND ', $where) . '
             HAVING remaining_payable > 0.009
             ORDER BY d.delivery_date DESC, di.delivery_item_id ASC',
            $params
        );
    }

    /**
     * Records a payment to a collector for one or more unpaid verified delivery items.
     * Uses row-level locks (`FOR UPDATE`) to guarantee the same payable amount is NEVER paid twice.
     */
    public static function recordPayment(array $actor, array $data): array
    {
        if (!RBAC::hasPermission('payments.manage', $actor) || $actor['role_name'] !== 'finance') {
            throw new AccessDeniedException('Only authorized Finance staff can record collector payments.');
        }

        $v = new Validator();
        $v->positiveNumber('collector_id', $data['collector_id'] ?? 0, 'Collector')
          ->required('payment_method', $data['payment_method'] ?? '', 'Payment method');
        if ($v->fails()) {
            throw new RuntimeException($v->firstError());
        }

        $collectorId = (int) $data['collector_id'];
        $itemIds = array_values(array_unique(array_filter(array_map('intval', (array) ($data['delivery_item_ids'] ?? [])))));
        if (empty($itemIds)) {
            throw new RuntimeException('Select at least one verified unpaid delivery item to pay.');
        }

        $allowConsolidated = (bool) Database::getSetting('allow_consolidated_payments', true);
        if (!$allowConsolidated && count($itemIds) > 1) {
            // Check if items span multiple deliveries
            $placeholders = implode(',', array_fill(0, count($itemIds), '?'));
            $delCount = (int) Database::fetchColumn(
                "SELECT COUNT(DISTINCT delivery_id) FROM delivery_items WHERE delivery_item_id IN ({$placeholders})",
                $itemIds
            );
            if ($delCount > 1) {
                throw new RuntimeException('Consolidated multi-delivery payments are currently disabled in system settings.');
            }
        }

        $status = (string) ($data['payment_status'] ?? 'paid');
        $allowedStatuses = ['pending_review', 'approved', 'processing', 'paid'];
        if (!in_array($status, $allowedStatuses, true)) {
            throw new RuntimeException('Invalid initial payment status.');
        }

        $adjustment = isset($data['adjustment_amount']) && $data['adjustment_amount'] !== '' ? round((float) $data['adjustment_amount'], 2) : 0.0;
        $adjustmentReason = trim((string) ($data['adjustment_reason'] ?? ''));
        if ($adjustment != 0.0 && $adjustmentReason === '') {
            throw new RuntimeException('A reason is required when recording a payment adjustment.');
        }

        $requireSecondApprover = (bool) Database::getSetting('require_adjustment_second_approver', true);
        if ($adjustment != 0.0 && $requireSecondApprover && in_array($status, ['approved', 'processing', 'paid'], true)) {
            // Maker-checker rule (Section 3E): Finance staff cannot self-approve their own adjustment!
            $status = 'pending_review';
        }

        return Database::transaction(function () use ($actor, $data, $collectorId, $itemIds, $status, $adjustment, $adjustmentReason) {
            Idempotency::claim((int) $actor['user_id'], 'record_payment', $data['_idempotency_token'] ?? null);

            $collector = Database::fetch(
                'SELECT c.*, u.user_id, u.full_name FROM collectors c INNER JOIN users u ON u.user_id = c.user_id WHERE c.collector_id = ?',
                [$collectorId]
            );
            if (!$collector) {
                throw new RuntimeException('Collector not found.');
            }

            $placeholders = implode(',', array_fill(0, count($itemIds), '?'));
            $lockedItems = Database::fetchAll(
                "SELECT di.*, d.collector_id, d.delivery_status, d.delivery_reference
                 FROM delivery_items di
                 INNER JOIN deliveries d ON d.delivery_id = di.delivery_id
                 WHERE di.delivery_item_id IN ({$placeholders})
                 FOR UPDATE",
                $itemIds
            );

            if (count($lockedItems) !== count($itemIds)) {
                throw new RuntimeException('One or more selected delivery items do not exist.');
            }

            $allocations = [];
            $subtotal = 0.0;
            $currency = (string) Database::getSetting('default_currency', 'GHS');

            foreach ($lockedItems as $item) {
                if ((int) $item['collector_id'] !== $collectorId) {
                    throw new RuntimeException('All selected delivery items must belong to the same collector.');
                }
                if ($item['delivery_status'] !== 'finalized') {
                    throw new RuntimeException('Payments can only be recorded for finalized deliveries.');
                }

                $alreadyPaid = (float) Database::fetchColumn(
                    'SELECT COALESCE(SUM(pdi.amount_allocated), 0)
                     FROM payment_delivery_items pdi
                     INNER JOIN payments p ON p.payment_id = pdi.payment_id
                     WHERE pdi.delivery_item_id = ? AND p.payment_status NOT IN ("cancelled", "failed")',
                    [$item['delivery_item_id']]
                );
                $remaining = round((float) $item['calculated_value'] - $alreadyPaid, 2);
                if ($remaining <= 0.009) {
                    throw new RuntimeException(
                        sprintf('Duplicate payment prevented: delivery item #%d (%s) has already been fully paid or allocated.', $item['delivery_item_id'], $item['delivery_reference'])
                    );
                }

                $allocations[] = [
                    'delivery_item_id' => (int) $item['delivery_item_id'],
                    'amount'           => $remaining,
                ];
                $subtotal += $remaining;
                $currency = (string) $item['currency'];
            }

            $finalAmount = round($subtotal + $adjustment, 2);
            if ($finalAmount <= 0) {
                throw new RuntimeException('Total payable amount after adjustment must be greater than zero.');
            }

            $ref = Database::generateReference('PAY');
            $payerEntity = (string) Database::getSetting('collector_payer_entity', 'bolaman_finance');
            $paymentDate = $status === 'paid'
                ? (!empty($data['payment_date']) ? date('Y-m-d H:i:s', strtotime((string) $data['payment_date'])) : date('Y-m-d H:i:s'))
                : null;

            Database::execute(
                'INSERT INTO payments
                 (payment_reference, collector_id, payer_responsibility, amount, adjustment_amount, adjustment_reason,
                  currency, payment_method, transaction_reference, payment_status, payment_date, recorded_by, approved_by, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $ref,
                    $collectorId,
                    $payerEntity,
                    $finalAmount,
                    $adjustment,
                    $adjustmentReason !== '' ? $adjustmentReason : null,
                    $currency,
                    trim((string) $data['payment_method']),
                    trim((string) ($data['transaction_reference'] ?? '')),
                    $status,
                    $paymentDate,
                    (int) $actor['user_id'],
                    ($adjustment == 0.0 && in_array($status, ['approved', 'processing', 'paid'], true)) ? (int) $actor['user_id'] : null,
                    trim((string) ($data['notes'] ?? '')),
                ]
            );
            $paymentId = Database::lastInsertId();

            foreach ($allocations as $alloc) {
                Database::execute(
                    'INSERT INTO payment_delivery_items (payment_id, delivery_item_id, amount_allocated) VALUES (?, ?, ?)',
                    [$paymentId, $alloc['delivery_item_id'], $alloc['amount']]
                );
            }

            AuditService::log((int) $actor['user_id'], 'payment_recorded', 'payment', $paymentId, null, [
                'payment_reference' => $ref,
                'collector_id'      => $collectorId,
                'amount'            => $finalAmount,
                'adjustment_amount' => $adjustment,
                'payment_status'    => $status,
                'delivery_items'    => $itemIds,
            ]);

            NotificationService::notify(
                (int) $collector['user_id'],
                'Payment ' . ucwords(str_replace('_', ' ', $status)),
                sprintf('Payment %s for %s %.2f (%s) is now %s.', $ref, $currency, $finalAmount, trim((string) $data['payment_method']), str_replace('_', ' ', $status)),
                $status === 'paid' ? 'success' : 'info',
                'payment',
                $paymentId
            );

            return [
                'payment_id'        => $paymentId,
                'payment_reference' => $ref,
                'amount'            => $finalAmount,
                'payment_status'    => $status,
            ];
        });
    }

    public static function updatePaymentStatus(array $actor, int $paymentId, string $newStatus, ?string $txRef = null, ?string $notes = null): void
    {
        $payment = Database::fetch('SELECT * FROM payments WHERE payment_id = ?', [$paymentId]);
        if (!$payment) {
            throw new RuntimeException('Payment record not found.');
        }

        $allowedStatuses = ['pending_review', 'approved', 'processing', 'paid', 'failed', 'disputed', 'cancelled'];
        if (!in_array($newStatus, $allowedStatuses, true)) {
            throw new RuntimeException('Invalid payment status.');
        }

        // Approving a payment with an adjustment requires maker-checker (cannot self-approve!)
        $hasAdjustment = ((float) $payment['adjustment_amount']) != 0.0;
        $requireSecond = (bool) Database::getSetting('require_adjustment_second_approver', true);

        if ($newStatus === 'approved' && $hasAdjustment && $requireSecond) {
            if (!RBAC::hasPermission('payments.approve_adj', $actor)) {
                throw new AccessDeniedException('You are not authorized to approve payment adjustments.');
            }
            if ((int) $payment['recorded_by'] === (int) $actor['user_id']) {
                throw new AccessDeniedException('Maker-checker policy prevents you from approving your own payment adjustment.');
            }
        } elseif (!RBAC::hasPermission('payments.manage', $actor)) {
            throw new AccessDeniedException('Only authorized Finance staff can update payment statuses.');
        }

        if ($payment['payment_status'] === 'paid' && in_array($newStatus, ['cancelled', 'pending_review'], true)) {
            throw new RuntimeException('Finalized paid records cannot be cancelled directly. Raise a dispute or correction request.');
        }

        Database::transaction(function () use ($actor, $payment, $newStatus, $txRef, $notes) {
            $paymentDate = $newStatus === 'paid' ? ($payment['payment_date'] ?: date('Y-m-d H:i:s')) : $payment['payment_date'];
            $approvedBy = $newStatus === 'approved' ? (int) $actor['user_id'] : $payment['approved_by'];

            Database::execute(
                'UPDATE payments
                 SET payment_status = ?, transaction_reference = COALESCE(NULLIF(?, ""), transaction_reference),
                     payment_date = ?, approved_by = ?, notes = COALESCE(NULLIF(?, ""), notes)
                 WHERE payment_id = ?',
                [$newStatus, $txRef ?? '', $paymentDate, $approvedBy, $notes ?? '', $payment['payment_id']]
            );

            AuditService::log((int) $actor['user_id'], 'payment_status_updated', 'payment', (int) $payment['payment_id'], [
                'payment_status' => $payment['payment_status'],
            ], [
                'payment_status'        => $newStatus,
                'transaction_reference' => $txRef,
            ]);

            $collectorUserId = (int) Database::fetchColumn('SELECT user_id FROM collectors WHERE collector_id = ?', [$payment['collector_id']]);
            if ($collectorUserId) {
                NotificationService::notify(
                    $collectorUserId,
                    'Payment Status Updated',
                    sprintf('Your payment %s (%s %.2f) status changed to %s.', $payment['payment_reference'], $payment['currency'], (float) $payment['amount'], ucwords(str_replace('_', ' ', $newStatus))),
                    $newStatus === 'paid' ? 'success' : 'info',
                    'payment',
                    (int) $payment['payment_id']
                );
            }
        });
    }

    /**
     * Records an incoming payment received BY Bolaman FROM a Recycling Plant against a plant invoice.
     * Enforces Finance-only RBAC and row-level locking to prevent duplicate/over-recording.
     */
    public static function recordPlantPayment(array $actor, int $invoiceId, array $data): array
    {
        if (!RBAC::hasPermission('payments.manage', $actor) || $actor['role_name'] !== 'finance') {
            throw new AccessDeniedException('Only authorized Finance staff can record incoming payments from recycling plants.');
        }

        $payAmount = round((float) ($data['amount_received'] ?? 0), 2);
        $method = trim((string) ($data['payment_method'] ?? ''));
        $txRef = trim((string) ($data['transaction_reference'] ?? ''));
        if ($payAmount <= 0 || $method === '') {
            throw new RuntimeException('Positive payment amount and payment method are required.');
        }

        return Database::transaction(function () use ($actor, $invoiceId, $data, $payAmount, $method, $txRef) {
            Idempotency::claim((int) $actor['user_id'], 'plant_pay_' . $invoiceId, $data['_idempotency_token'] ?? null);

            $inv = Database::fetch('SELECT * FROM plant_invoices WHERE invoice_id = ? FOR UPDATE', [$invoiceId]);
            if (!$inv) {
                throw new RuntimeException('Recycling plant invoice not found.');
            }
            if (in_array($inv['invoice_status'], ['paid', 'cancelled'], true)) {
                throw new RuntimeException('This recycling plant invoice is already paid or cancelled.');
            }

            $remaining = round((float) $inv['amount_due'] - (float) $inv['amount_paid'], 2);
            if ($payAmount > $remaining + 0.01) {
                throw new RuntimeException(sprintf('Amount entered (%.2f) exceeds remaining receivable balance (%.2f).', $payAmount, $remaining));
            }

            $newPaid = round((float) $inv['amount_paid'] + $payAmount, 2);
            $newStatus = ($newPaid >= (float) $inv['amount_due'] - 0.01) ? 'paid' : 'partially_paid';

            Database::execute(
                'UPDATE plant_invoices
                 SET amount_paid = ?, payment_method = ?, transaction_reference = ?, invoice_status = ?,
                     paid_at = NOW(), recorded_by = ?, notes = COALESCE(NULLIF(?, ""), notes)
                 WHERE invoice_id = ?',
                [$newPaid, $method, $txRef !== '' ? $txRef : $inv['transaction_reference'], $newStatus, (int) $actor['user_id'], trim((string) ($data['notes'] ?? '')), $invoiceId]
            );

            AuditService::log((int) $actor['user_id'], 'plant_payment_received', 'plant_invoice', $invoiceId, [
                'amount_paid'    => (float) $inv['amount_paid'],
                'invoice_status' => $inv['invoice_status'],
            ], [
                'invoice_reference'     => $inv['invoice_reference'],
                'amount_received_now'   => $payAmount,
                'total_amount_paid'     => $newPaid,
                'payment_method'        => $method,
                'transaction_reference' => $txRef,
                'invoice_status'        => $newStatus,
            ]);

            $plantUserId = (int) Database::fetchColumn('SELECT user_id FROM recycling_plants WHERE recycling_plant_id = ?', [$inv['recycling_plant_id']]);
            if ($plantUserId) {
                NotificationService::notify(
                    $plantUserId,
                    'Payment Received by Bolaman (' . $inv['invoice_reference'] . ')',
                    sprintf('Bolaman Finance recorded your payment of %s %.2f via %s. Invoice status: %s.', $inv['currency'], $payAmount, $method, str_replace('_', ' ', $newStatus)),
                    'success',
                    'plant_invoice',
                    $invoiceId
                );
            }
            NotificationService::notifyRole(
                'head_of_operations',
                'Recycling Plant Payment Received (' . $inv['invoice_reference'] . ')',
                sprintf('Received %s %.2f from recycling plant (Status: %s).', $inv['currency'], $payAmount, str_replace('_', ' ', $newStatus)),
                'success',
                'plant_invoice',
                $invoiceId
            );

            return [
                'invoice_id'        => $invoiceId,
                'invoice_reference' => $inv['invoice_reference'],
                'amount_paid'       => $newPaid,
                'invoice_status'    => $newStatus,
            ];
        });
    }
}
