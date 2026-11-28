<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\AccessDeniedException;
use App\Core\Database;
use App\Core\Idempotency;
use App\Core\RBAC;
use RuntimeException;

class InventoryTransferService
{
    /**
     * Lists verified delivery items at an aggregation point that still have unbatched weight.
     */
    public static function getUnbatchedDeliveryItems(array $pointIds): array
    {
        if (empty($pointIds)) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($pointIds), '?'));
        return Database::fetchAll(
            "SELECT di.*, d.delivery_reference, d.delivery_date, d.aggregation_point_id,
                    ap.name AS aggregation_point_name, pc.category_code, pc.category_name,
                    COALESCE(alloc.allocated_qty, 0) AS already_batched,
                    ROUND(di.verified_weight - COALESCE(alloc.allocated_qty, 0), 3) AS unbatched_weight
             FROM delivery_items di
             INNER JOIN deliveries d ON d.delivery_id = di.delivery_id
             INNER JOIN aggregation_points ap ON ap.aggregation_point_id = d.aggregation_point_id
             INNER JOIN plastic_categories pc ON pc.category_id = di.category_id
             LEFT JOIN (
                 SELECT delivery_item_id, SUM(quantity_allocated) AS allocated_qty
                 FROM batch_delivery_items
                 GROUP BY delivery_item_id
             ) alloc ON alloc.delivery_item_id = di.delivery_item_id
             WHERE d.delivery_status = 'finalized'
               AND d.aggregation_point_id IN ({$placeholders})
             HAVING unbatched_weight > 0.0009
             ORDER BY d.delivery_date DESC",
            $pointIds
        );
    }

    /**
     * Creates a single-category inventory batch from one or more unbatched finalized delivery items.
     */
    public static function createBatch(array $actor, array $data): array
    {
        if ($actor['role_name'] !== 'aggregator' || empty($actor['aggregator_id'])) {
            throw new AccessDeniedException('Only assigned aggregators can create inventory batches.');
        }

        $pointId = (int) ($data['aggregation_point_id'] ?? 0);
        $categoryId = (int) ($data['category_id'] ?? 0);
        $itemIds = array_values(array_unique(array_filter(array_map('intval', (array) ($data['delivery_item_ids'] ?? [])))));

        RBAC::assertAggregatorPointAccess($actor, $pointId);
        if ($categoryId <= 0 || empty($itemIds)) {
            throw new RuntimeException('Select an aggregation point, plastic category, and at least one verified delivery item.');
        }

        return Database::transaction(function () use ($actor, $data, $pointId, $categoryId, $itemIds) {
            Idempotency::claim((int) $actor['user_id'], 'create_batch', $data['_idempotency_token'] ?? null);

            $placeholders = implode(',', array_fill(0, count($itemIds), '?'));
            $items = Database::fetchAll(
                "SELECT di.*, d.aggregation_point_id, d.delivery_status, d.delivery_reference
                 FROM delivery_items di
                 INNER JOIN deliveries d ON d.delivery_id = di.delivery_id
                 WHERE di.delivery_item_id IN ({$placeholders})
                 FOR UPDATE",
                $itemIds
            );

            if (count($items) !== count($itemIds)) {
                throw new RuntimeException('One or more selected delivery items could not be found.');
            }

            $totalAllocated = 0.0;
            $unit = 'kg';
            $allocs = [];

            foreach ($items as $item) {
                if ((int) $item['aggregation_point_id'] !== $pointId) {
                    throw new RuntimeException('All delivery items in a batch must belong to the selected aggregation point.');
                }
                if ((int) $item['category_id'] !== $categoryId) {
                    throw new RuntimeException('All delivery items in a batch must match the selected plastic category.');
                }
                if ($item['delivery_status'] !== 'finalized') {
                    throw new RuntimeException('Only finalized deliveries can be batched into inventory.');
                }

                $alreadyBatched = (float) Database::fetchColumn(
                    'SELECT COALESCE(SUM(quantity_allocated), 0) FROM batch_delivery_items WHERE delivery_item_id = ?',
                    [$item['delivery_item_id']]
                );
                $remaining = round((float) $item['verified_weight'] - $alreadyBatched, 3);
                if ($remaining <= 0.0009) {
                    throw new RuntimeException("Delivery item #{$item['delivery_item_id']} ({$item['delivery_reference']}) has already been fully allocated to a batch.");
                }

                $allocs[] = ['delivery_item_id' => (int) $item['delivery_item_id'], 'qty' => $remaining];
                $totalAllocated += $remaining;
                $unit = (string) $item['unit_of_measurement'];
            }

            $ref = Database::generateReference('BAT');
            $status = ($data['batch_status'] ?? 'ready_for_transfer') === 'open' ? 'open' : 'ready_for_transfer';

            Database::execute(
                'INSERT INTO inventory_batches (batch_reference, aggregation_point_id, category_id, total_weight, available_weight, unit_of_measurement, batch_status, created_by, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$ref, $pointId, $categoryId, round($totalAllocated, 3), round($totalAllocated, 3), $unit, $status, (int) $actor['user_id'], trim((string) ($data['notes'] ?? ''))]
            );
            $batchId = Database::lastInsertId();

            foreach ($allocs as $a) {
                Database::execute(
                    'INSERT INTO batch_delivery_items (batch_id, delivery_item_id, quantity_allocated) VALUES (?, ?, ?)',
                    [$batchId, $a['delivery_item_id'], $a['qty']]
                );
            }

            AuditService::log((int) $actor['user_id'], 'inventory_batch_created', 'inventory_batch', $batchId, null, [
                'batch_reference'      => $ref,
                'aggregation_point_id' => $pointId,
                'category_id'          => $categoryId,
                'total_weight'         => round($totalAllocated, 3),
                'source_items'         => $itemIds,
            ]);

            return [
                'batch_id'         => $batchId,
                'batch_reference'  => $ref,
                'available_weight' => round($totalAllocated, 3),
            ];
        });
    }

    /**
     * Dispatches part or all of an inventory batch to a recycling plant.
     * Row-locks `inventory_batches` (`FOR UPDATE`) so the same stock can NEVER be dispatched twice
     * or exceed available inventory (Rule 15 & Test 22).
     */
    public static function dispatchTransfer(array $actor, array $data): array
    {
        if (!in_array($actor['role_name'], ['aggregator', 'head_of_operations', 'admin'], true)) {
            throw new AccessDeniedException('Only authorized aggregation staff or management can dispatch transfers.');
        }

        $batchId = (int) ($data['batch_id'] ?? 0);
        $plantId = (int) ($data['recycling_plant_id'] ?? 0);
        $dispatchWeight = round((float) ($data['dispatched_weight'] ?? 0), 3);

        if ($batchId <= 0 || $plantId <= 0 || $dispatchWeight <= 0) {
            throw new RuntimeException('Batch, destination recycling plant, and positive dispatch weight are required.');
        }

        return Database::transaction(function () use ($actor, $data, $batchId, $plantId, $dispatchWeight) {
            Idempotency::claim((int) $actor['user_id'], 'dispatch_transfer', $data['_idempotency_token'] ?? null);

            $batch = Database::fetch('SELECT * FROM inventory_batches WHERE batch_id = ? FOR UPDATE', [$batchId]);
            if (!$batch) {
                throw new RuntimeException('Inventory batch not found.');
            }
            RBAC::assertAggregatorPointAccess($actor, (int) $batch['aggregation_point_id']);

            if (in_array($batch['batch_status'], ['depleted', 'closed'], true)) {
                throw new RuntimeException('This inventory batch is depleted or closed.');
            }

            $available = round((float) $batch['available_weight'], 3);
            if ($dispatchWeight > $available + 0.0001) {
                throw new RuntimeException(
                    sprintf('Over-dispatch prevented: requested %.2f kg exceeds available batch stock (%.2f kg).', $dispatchWeight, $available)
                );
            }

            $plant = Database::fetch(
                'SELECT rp.*, u.user_id FROM recycling_plants rp INNER JOIN users u ON u.user_id = rp.user_id WHERE rp.recycling_plant_id = ? AND rp.status = "active"',
                [$plantId]
            );
            if (!$plant) {
                throw new RuntimeException('Selected recycling plant is not active.');
            }

            $newAvailable = max(0.0, round($available - $dispatchWeight, 3));
            $newBatchStatus = $newAvailable <= 0.0009 ? 'depleted' : 'partially_dispatched';

            Database::execute(
                'UPDATE inventory_batches SET available_weight = ?, batch_status = ? WHERE batch_id = ?',
                [$newAvailable, $newBatchStatus, $batchId]
            );

            $ref = Database::generateReference('TRF');
            $dispatchDate = !empty($data['dispatch_date'])
                ? date('Y-m-d H:i:s', strtotime((string) $data['dispatch_date']))
                : date('Y-m-d H:i:s');

            Database::execute(
                'INSERT INTO transfers
                 (transfer_reference, batch_id, aggregation_point_id, recycling_plant_id, dispatched_by, dispatched_weight, dispatch_date, transport_details, transfer_status, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, "dispatched", ?)',
                [
                    $ref,
                    $batchId,
                    (int) $batch['aggregation_point_id'],
                    $plantId,
                    (int) $actor['user_id'],
                    $dispatchWeight,
                    $dispatchDate,
                    trim((string) ($data['transport_details'] ?? '')),
                    trim((string) ($data['notes'] ?? '')),
                ]
            );
            $transferId = Database::lastInsertId();

            AuditService::log((int) $actor['user_id'], 'transfer_dispatched', 'transfer', $transferId, [
                'batch_available_before' => $available,
            ], [
                'transfer_reference'    => $ref,
                'batch_id'              => $batchId,
                'recycling_plant_id'    => $plantId,
                'dispatched_weight'     => $dispatchWeight,
                'batch_available_after' => $newAvailable,
            ]);

            NotificationService::notify(
                (int) $plant['user_id'],
                'Incoming Plastic Batch Dispatched',
                sprintf('Transfer %s (%.2f kg from batch %s) has been dispatched to %s.', $ref, $dispatchWeight, $batch['batch_reference'], $plant['plant_name']),
                'info',
                'transfer',
                $transferId
            );

            return [
                'transfer_id'        => $transferId,
                'transfer_reference' => $ref,
                'dispatched_weight'  => $dispatchWeight,
                'remaining_stock'    => $newAvailable,
            ];
        });
    }

    /**
     * Recycling plant confirms receipt of a dispatched transfer.
     * NEVER modifies `transfers.dispatched_weight`; records received, rejected, damaged, and discrepancy weights.
     */
    public static function confirmReceipt(array $actor, int $transferId, array $data): array
    {
        if ($actor['role_name'] !== 'recycling_plant' || empty($actor['recycling_plant_id'])) {
            throw new AccessDeniedException('Only the destination recycling plant can confirm transfer receipt.');
        }

        $receivedWeight = round((float) ($data['received_weight'] ?? -1), 3);
        $rejectedWeight = round(max(0.0, (float) ($data['rejected_weight'] ?? 0)), 3);
        $damagedWeight  = round(max(0.0, (float) ($data['damaged_weight'] ?? 0)), 3);
        if ($receivedWeight < 0) {
            throw new RuntimeException('Actual received weight must be zero or greater.');
        }

        return Database::transaction(function () use ($actor, $transferId, $data, $receivedWeight, $rejectedWeight, $damagedWeight) {
            Idempotency::claim((int) $actor['user_id'], 'confirm_receipt_' . $transferId, $data['_idempotency_token'] ?? null);

            $transfer = Database::fetch('SELECT * FROM transfers WHERE transfer_id = ? FOR UPDATE', [$transferId]);
            if (!$transfer) {
                throw new RuntimeException('Transfer record not found.');
            }
            RBAC::assertPlantOwnership($actor, (int) $transfer['recycling_plant_id']);

            if ($transfer['transfer_status'] !== 'dispatched') {
                throw new RuntimeException('Only transfers in "dispatched" status can be confirmed.');
            }

            $existingReceipt = Database::fetch('SELECT receipt_id FROM transfer_receipts WHERE transfer_id = ?', [$transferId]);
            if ($existingReceipt) {
                throw new RuntimeException('Receipt has already been confirmed for this transfer.');
            }

            $dispatched = round((float) $transfer['dispatched_weight'], 3);
            $discrepancy = round($receivedWeight - $dispatched, 3);
            $hasDiscrepancy = (abs($discrepancy) > 0.009) || $rejectedWeight > 0 || $damagedWeight > 0;
            $discrepancyNotes = trim((string) ($data['discrepancy_notes'] ?? ''));

            if ($hasDiscrepancy && $discrepancyNotes === '') {
                throw new RuntimeException('Discrepancy notes are required when received weight differs from dispatched weight or damaged/rejected plastics are recorded.');
            }

            $receiptStatus = 'received';
            if ($hasDiscrepancy) {
                $receiptStatus = (!empty($data['flag_disputed']) || $rejectedWeight > 0) ? 'disputed' : 'partially_received';
            }

            $ref = Database::generateReference('RCP');
            $receivedDate = !empty($data['received_date'])
                ? date('Y-m-d H:i:s', strtotime((string) $data['received_date']))
                : date('Y-m-d H:i:s');

            Database::execute(
                'INSERT INTO transfer_receipts
                 (receipt_reference, transfer_id, received_by, received_weight, rejected_weight, damaged_weight, received_date, discrepancy_weight, discrepancy_notes, receipt_status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $ref,
                    $transferId,
                    (int) $actor['user_id'],
                    $receivedWeight,
                    $rejectedWeight,
                    $damagedWeight,
                    $receivedDate,
                    $discrepancy,
                    $discrepancyNotes !== '' ? $discrepancyNotes : null,
                    $receiptStatus,
                ]
            );
            $receiptId = Database::lastInsertId();

            // Update transfer status ONLY — NEVER alter dispatched_weight!
            Database::execute('UPDATE transfers SET transfer_status = ? WHERE transfer_id = ?', [$receiptStatus, $transferId]);

            // Auto-generate Recycling Plant Invoice (amount Recycling Plant owes Bolaman) using approved plant_sale rate
            $invoiceId = null;
            $invoiceRef = null;
            $amountDue = 0.0;
            if ($receivedWeight > 0) {
                $batchRow = Database::fetch('SELECT category_id, unit_of_measurement FROM inventory_batches WHERE batch_id = ?', [$transfer['batch_id']]);
                if ($batchRow) {
                    $saleRate = PricingService::getApplicableRate((int) $batchRow['category_id'], $receivedDate, 'plant_sale');
                    if ($saleRate) {
                        $invoiceRef = Database::generateReference('INV');
                        $unitSaleRate = (float) $saleRate['rate_per_unit'];
                        $amountDue = round($receivedWeight * $unitSaleRate, 2);
                        Database::execute(
                            'INSERT INTO plant_invoices
                             (invoice_reference, transfer_id, receipt_id, recycling_plant_id, category_id, billed_weight, unit_of_measurement, rate_id, applied_sale_rate, currency, amount_due, amount_paid, invoice_status, notes)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0.00, "unpaid", ?)',
                            [
                                $invoiceRef,
                                $transferId,
                                $receiptId,
                                (int) $transfer['recycling_plant_id'],
                                (int) $batchRow['category_id'],
                                $receivedWeight,
                                (string) $batchRow['unit_of_measurement'],
                                (int) $saleRate['rate_id'],
                                $unitSaleRate,
                                (string) $saleRate['currency'],
                                $amountDue,
                                'Auto-generated upon receipt confirmation ' . $ref,
                            ]
                        );
                        $invoiceId = Database::lastInsertId();

                        NotificationService::notifyRole(
                            'finance',
                            'New Recycling Plant Receivable (' . $invoiceRef . ')',
                            sprintf('Confirmed transfer %s billed %s %.2f (%.2f kg × %s %.2f) receivable from recycling plant.', $transfer['transfer_reference'], $saleRate['currency'], $amountDue, $receivedWeight, $saleRate['currency'], $unitSaleRate),
                            'success',
                            'plant_invoice',
                            $invoiceId
                        );
                    }
                }
            }

            AuditService::log((int) $actor['user_id'], 'transfer_receipt_confirmed', 'transfer_receipt', $receiptId, [
                'dispatched_weight' => $dispatched,
            ], [
                'receipt_reference'  => $ref,
                'transfer_id'        => $transferId,
                'received_weight'    => $receivedWeight,
                'discrepancy_weight' => $discrepancy,
                'rejected_weight'    => $rejectedWeight,
                'damaged_weight'     => $damagedWeight,
                'receipt_status'     => $receiptStatus,
                'invoice_reference'  => $invoiceRef,
                'amount_due'         => $amountDue,
            ]);

            NotificationService::notify(
                (int) $transfer['dispatched_by'],
                $hasDiscrepancy ? 'Transfer Received with Discrepancy' : 'Transfer Confirmed by Recycling Plant',
                sprintf('Transfer %s: Dispatched %.2f kg, Received %.2f kg (Discrepancy: %+.2f kg).', $transfer['transfer_reference'], $dispatched, $receivedWeight, $discrepancy),
                $hasDiscrepancy ? 'warning' : 'success',
                'transfer',
                $transferId
            );

            if ($hasDiscrepancy) {
                NotificationService::notifyRole(
                    'head_of_operations',
                    'Transfer Discrepancy Flagged for Review',
                    sprintf('Transfer %s flagged (%s): Dispatched %.2f kg vs Received %.2f kg.', $transfer['transfer_reference'], $receiptStatus, $dispatched, $receivedWeight),
                    'warning',
                    'transfer',
                    $transferId
                );
            }

            return [
                'receipt_id'         => $receiptId,
                'receipt_reference'  => $ref,
                'dispatched_weight'  => $dispatched,
                'received_weight'    => $receivedWeight,
                'discrepancy_weight' => $discrepancy,
                'receipt_status'     => $receiptStatus,
                'invoice_id'         => $invoiceId,
                'invoice_reference'  => $invoiceRef,
                'amount_due'         => $amountDue,
            ];
        });
    }
}
