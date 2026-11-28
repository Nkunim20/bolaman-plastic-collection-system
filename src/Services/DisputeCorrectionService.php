<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\AccessDeniedException;
use App\Core\Database;
use App\Core\RBAC;
use App\Core\Validator;
use RuntimeException;

class DisputeCorrectionService
{
    public static function raisePaymentDispute(array $actor, array $data): array
    {
        if (!in_array($actor['role_name'], ['collector', 'aggregator', 'finance', 'head_of_operations', 'admin'], true)) {
            throw new AccessDeniedException('Not authorized to raise a pricing, weight, or payment dispute.');
        }

        $v = new Validator();
        $v->required('dispute_type', $data['dispute_type'] ?? '', 'Dispute type')
          ->inList('dispute_type', $data['dispute_type'] ?? '', ['pricing', 'weight', 'payment', 'rejected_plastic', 'other'], 'Dispute type')
          ->required('description', $data['description'] ?? '', 'Dispute description');
        if ($v->fails()) {
            throw new RuntimeException($v->firstError());
        }

        $paymentId = !empty($data['payment_id']) ? (int) $data['payment_id'] : null;
        $deliveryId = !empty($data['delivery_id']) ? (int) $data['delivery_id'] : null;
        if ($paymentId === null && $deliveryId === null) {
            throw new RuntimeException('Reference either a delivery or a payment when raising a dispute.');
        }

        // Collectors can only dispute their own deliveries/payments
        if ($actor['role_name'] === 'collector') {
            if ($paymentId) {
                $owner = (int) Database::fetchColumn('SELECT collector_id FROM payments WHERE payment_id = ?', [$paymentId]);
                if ($owner !== (int) $actor['collector_id']) {
                    throw new AccessDeniedException('You can only raise disputes on your own payments.');
                }
            }
            if ($deliveryId) {
                $owner = (int) Database::fetchColumn('SELECT collector_id FROM deliveries WHERE delivery_id = ?', [$deliveryId]);
                if ($owner !== (int) $actor['collector_id']) {
                    throw new AccessDeniedException('You can only raise disputes on your own deliveries.');
                }
            }
        }

        return Database::transaction(function () use ($actor, $data, $paymentId, $deliveryId) {
            $ref = Database::generateReference('DSP');
            Database::execute(
                'INSERT INTO payment_disputes (dispute_reference, payment_id, delivery_id, raised_by, dispute_type, description, dispute_status)
                 VALUES (?, ?, ?, ?, ?, ?, "open")',
                [$ref, $paymentId, $deliveryId, (int) $actor['user_id'], $data['dispute_type'], trim((string) $data['description'])]
            );
            $disputeId = Database::lastInsertId();

            if ($paymentId) {
                Database::execute('UPDATE payments SET payment_status = "disputed" WHERE payment_id = ? AND payment_status NOT IN ("cancelled")', [$paymentId]);
            }

            AuditService::log((int) $actor['user_id'], 'payment_dispute_raised', 'payment_dispute', $disputeId, null, [
                'dispute_reference' => $ref,
                'dispute_type'      => $data['dispute_type'],
                'payment_id'        => $paymentId,
                'delivery_id'       => $deliveryId,
            ]);

            NotificationService::notifyRole('finance', 'Dispute Raised (' . $ref . ')', sprintf('%s raised a %s dispute.', $actor['full_name'], $data['dispute_type']), 'warning', 'payment_dispute', $disputeId);
            NotificationService::notifyRole('head_of_operations', 'Dispute Raised (' . $ref . ')', sprintf('%s raised a %s dispute.', $actor['full_name'], $data['dispute_type']), 'warning', 'payment_dispute', $disputeId);

            return ['dispute_id' => $disputeId, 'dispute_reference' => $ref];
        });
    }

    public static function resolvePaymentDispute(array $actor, int $disputeId, string $status, string $resolutionNotes): void
    {
        if (!in_array($actor['role_name'], ['finance', 'head_of_operations', 'admin'], true)) {
            throw new AccessDeniedException('Only Finance, Head of Operations, or Admin can resolve disputes.');
        }
        if (!in_array($status, ['under_review', 'resolved', 'rejected'], true)) {
            throw new RuntimeException('Invalid dispute status.');
        }
        if (trim($resolutionNotes) === '') {
            throw new RuntimeException('Resolution notes are required.');
        }

        $disp = Database::fetch('SELECT * FROM payment_disputes WHERE dispute_id = ?', [$disputeId]);
        if (!$disp) {
            throw new RuntimeException('Dispute not found.');
        }

        Database::transaction(function () use ($actor, $disp, $status, $resolutionNotes) {
            Database::execute(
                'UPDATE payment_disputes SET dispute_status = ?, resolution_notes = ?, resolved_by = ?, resolved_at = CASE WHEN ? IN ("resolved","rejected") THEN NOW() ELSE resolved_at END WHERE dispute_id = ?',
                [$status, trim($resolutionNotes), (int) $actor['user_id'], $status, $disp['dispute_id']]
            );

            AuditService::log((int) $actor['user_id'], 'payment_dispute_' . $status, 'payment_dispute', (int) $disp['dispute_id'], [
                'dispute_status' => $disp['dispute_status'],
            ], [
                'dispute_status'   => $status,
                'resolution_notes' => trim($resolutionNotes),
            ]);

            NotificationService::notify(
                (int) $disp['raised_by'],
                'Dispute ' . ucwords(str_replace('_', ' ', $status)),
                sprintf('Dispute %s has been marked "%s". Notes: %s', $disp['dispute_reference'], str_replace('_', ' ', $status), trim($resolutionNotes)),
                $status === 'resolved' ? 'success' : 'info',
                'payment_dispute',
                (int) $disp['dispute_id']
            );
        });
    }

    public static function submitHouseholdComplaint(array $actor, array $data): array
    {
        if ($actor['role_name'] !== 'household' || empty($actor['household_id'])) {
            throw new AccessDeniedException('Only registered households can submit household complaints.');
        }
        if (!(bool) Database::getSetting('household_complaints_enabled', true)) {
            throw new RuntimeException('Household complaint submissions are currently disabled by Bolaman.');
        }

        $v = new Validator();
        $v->required('complaint_type', $data['complaint_type'] ?? '', 'Complaint type')
          ->inList('complaint_type', $data['complaint_type'] ?? '', ['collection_delay', 'weighing_discrepancy', 'collector_conduct', 'schedule_change', 'other'], 'Complaint type')
          ->required('description', $data['description'] ?? '', 'Complaint description');
        if ($v->fails()) {
            throw new RuntimeException($v->firstError());
        }

        $ref = Database::generateReference('CMP');
        $reqId = !empty($data['request_id']) ? (int) $data['request_id'] : null;
        if ($reqId) {
            $owner = (int) Database::fetchColumn('SELECT household_id FROM collection_requests WHERE request_id = ?', [$reqId]);
            if ($owner !== (int) $actor['household_id']) {
                throw new AccessDeniedException('You can only reference your own collection requests.');
            }
        }

        Database::execute(
            'INSERT INTO operational_complaints (complaint_reference, submitted_by, household_id, request_id, complaint_type, description, complaint_status)
             VALUES (?, ?, ?, ?, ?, ?, "open")',
            [$ref, (int) $actor['user_id'], (int) $actor['household_id'], $reqId, $data['complaint_type'], trim((string) $data['description'])]
        );
        $compId = Database::lastInsertId();

        AuditService::log((int) $actor['user_id'], 'operational_complaint_submitted', 'operational_complaint', $compId, null, [
            'complaint_reference' => $ref,
            'complaint_type'      => $data['complaint_type'],
        ]);
        NotificationService::notifyRole('head_of_operations', 'New Household Complaint (' . $ref . ')', sprintf('Household %s reported %s.', $actor['full_name'], str_replace('_', ' ', $data['complaint_type'])), 'warning', 'operational_complaint', $compId);

        return ['complaint_id' => $compId, 'complaint_reference' => $ref];
    }

    public static function resolveComplaint(array $actor, int $complaintId, string $status, string $notes): void
    {
        if (!RBAC::hasPermission('disputes.resolve', $actor)) {
            throw new AccessDeniedException('Only Head of Operations or Admin can resolve operational complaints.');
        }
        if (!in_array($status, ['under_review', 'resolved', 'dismissed'], true)) {
            throw new RuntimeException('Invalid complaint status.');
        }

        $comp = Database::fetch('SELECT * FROM operational_complaints WHERE complaint_id = ?', [$complaintId]);
        if (!$comp) {
            throw new RuntimeException('Complaint not found.');
        }

        Database::execute(
            'UPDATE operational_complaints SET complaint_status = ?, resolution_notes = ?, resolved_by = ?, resolved_at = CASE WHEN ? IN ("resolved","dismissed") THEN NOW() ELSE resolved_at END WHERE complaint_id = ?',
            [$status, trim($notes), (int) $actor['user_id'], $status, $complaintId]
        );

        AuditService::log((int) $actor['user_id'], 'operational_complaint_' . $status, 'operational_complaint', $complaintId, [
            'complaint_status' => $comp['complaint_status'],
        ], [
            'complaint_status' => $status,
            'resolution_notes' => trim($notes),
        ]);

        NotificationService::notify(
            (int) $comp['submitted_by'],
            'Complaint Update (' . $comp['complaint_reference'] . ')',
            sprintf('Your complaint is now "%s". Response: %s', str_replace('_', ' ', $status), trim($notes)),
            'info',
            'operational_complaint',
            $complaintId
        );
    }

    /**
     * Formal, audited correction process for finalized records (Rule 9 & Admin audit rule).
     */
    public static function requestCorrection(array $actor, string $entityType, int $entityId, string $reason, array $proposedChanges): array
    {
        if (!in_array($actor['role_name'], ['aggregator', 'finance', 'head_of_operations', 'admin'], true)) {
            throw new AccessDeniedException('You are not authorized to submit a formal correction request.');
        }
        if (!in_array($entityType, ['delivery', 'delivery_item', 'payment', 'transfer_receipt'], true)) {
            throw new RuntimeException('Unsupported entity type for correction.');
        }
        if (trim($reason) === '') {
            throw new RuntimeException('A detailed reason is required for any finalized-record correction.');
        }

        $ref = Database::generateReference('COR');
        Database::execute(
            'INSERT INTO correction_requests (correction_reference, entity_type, entity_id, requested_by, reason, proposed_changes, status)
             VALUES (?, ?, ?, ?, ?, ?, "pending")',
            [$ref, $entityType, $entityId, (int) $actor['user_id'], trim($reason), json_encode($proposedChanges, JSON_UNESCAPED_UNICODE)]
        );
        $id = Database::lastInsertId();

        AuditService::log((int) $actor['user_id'], 'correction_requested', 'correction_request', $id, null, [
            'correction_reference' => $ref,
            'entity_type'          => $entityType,
            'entity_id'            => $entityId,
            'reason'               => trim($reason),
            'proposed_changes'     => $proposedChanges,
        ]);

        NotificationService::notifyRole('head_of_operations', 'Correction Request Pending (' . $ref . ')', sprintf('%s requested a correction on %s #%d.', $actor['full_name'], $entityType, $entityId), 'warning', 'correction_request', $id);
        NotificationService::notifyRole('admin', 'Correction Request Pending (' . $ref . ')', sprintf('%s requested a correction on %s #%d.', $actor['full_name'], $entityType, $entityId), 'warning', 'correction_request', $id);

        return ['correction_id' => $id, 'correction_reference' => $ref];
    }

    public static function reviewCorrection(array $actor, int $correctionId, string $decision, string $reviewNotes): void
    {
        if (!in_array($actor['role_name'], ['head_of_operations', 'admin'], true)) {
            throw new AccessDeniedException('Only Head of Operations or Admin can approve or reject correction requests.');
        }
        if (!in_array($decision, ['approved', 'rejected'], true)) {
            throw new RuntimeException('Invalid review decision.');
        }

        $req = Database::fetch('SELECT * FROM correction_requests WHERE correction_id = ?', [$correctionId]);
        if (!$req || $req['status'] !== 'pending') {
            throw new RuntimeException('Pending correction request not found.');
        }

        Database::transaction(function () use ($actor, $req, $decision, $reviewNotes) {
            Database::execute(
                'UPDATE correction_requests SET status = ?, reviewed_by = ?, review_notes = ?, reviewed_at = NOW() WHERE correction_id = ?',
                [$decision, (int) $actor['user_id'], trim($reviewNotes), $req['correction_id']]
            );

            if ($decision === 'approved') {
                $changes = json_decode((string) $req['proposed_changes'], true) ?: [];
                if ($req['entity_type'] === 'delivery_item' && isset($changes['verified_weight']) && (float) $changes['verified_weight'] > 0) {
                    $old = Database::fetch('SELECT * FROM delivery_items WHERE delivery_item_id = ?', [$req['entity_id']]);
                    if ($old) {
                        $newW = round((float) $changes['verified_weight'], 3);
                        $newVal = round($newW * (float) $old['applied_rate_per_unit'], 2);
                        Database::execute(
                            'UPDATE delivery_items SET verified_weight = ?, calculated_value = ? WHERE delivery_item_id = ?',
                            [$newW, $newVal, $req['entity_id']]
                        );
                        AuditService::log((int) $actor['user_id'], 'authorized_correction_applied', 'delivery_item', (int) $req['entity_id'], [
                            'verified_weight'  => $old['verified_weight'],
                            'calculated_value' => $old['calculated_value'],
                        ], [
                            'verified_weight'      => $newW,
                            'calculated_value'     => $newVal,
                            'correction_reference' => $req['correction_reference'],
                        ]);
                    }
                }
            }

            AuditService::log((int) $actor['user_id'], 'correction_' . $decision, 'correction_request', (int) $req['correction_id'], [
                'status' => 'pending',
            ], [
                'status'       => $decision,
                'review_notes' => trim($reviewNotes),
            ]);
        });
    }
}
