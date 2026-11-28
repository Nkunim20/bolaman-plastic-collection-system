<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\AccessDeniedException;
use App\Core\Database;
use App\Core\RBAC;
use App\Core\Validator;
use RuntimeException;

class IncentiveService
{
    public static function getActiveProgramme(): ?array
    {
        return Database::fetch(
            'SELECT * FROM incentive_programmes
             WHERE programme_status = "active"
               AND (start_date IS NULL OR start_date <= CURDATE())
               AND (end_date IS NULL OR end_date >= CURDATE())
             ORDER BY programme_id DESC
             LIMIT 1'
        );
    }

    public static function createProgramme(array $actor, array $data): int
    {
        if (!RBAC::hasPermission('incentives.manage', $actor)) {
            throw new AccessDeniedException('You are not authorized to configure incentive programmes.');
        }

        $v = new Validator();
        $v->required('programme_name', $data['programme_name'] ?? '', 'Programme name')
          ->required('description', $data['description'] ?? '', 'Programme description')
          ->required('reward_type_label', $data['reward_type_label'] ?? '', 'Reward type / unit label');
        if ($v->fails()) {
            throw new RuntimeException($v->firstError());
        }

        $status = in_array($data['programme_status'] ?? 'draft', ['inactive', 'draft', 'active', 'paused', 'ended'], true)
            ? (string) $data['programme_status'] : 'draft';

        $ruleMode = in_array($data['calculation_mode'] ?? 'manual', ['manual', 'per_verified_kg', 'fixed_per_collection'], true)
            ? (string) $data['calculation_mode'] : 'manual';
        $rewardRate = isset($data['reward_rate']) && is_numeric($data['reward_rate']) ? (float) $data['reward_rate'] : 0.0;
        $minKg = isset($data['min_verified_kg']) && is_numeric($data['min_verified_kg']) ? (float) $data['min_verified_kg'] : 0.0;

        $eligibility = json_encode([
            'min_verified_kg' => $minKg,
            'notes'           => trim((string) ($data['eligibility_notes'] ?? 'Verified recyclable plastic collection only.')),
        ], JSON_UNESCAPED_UNICODE);

        $rewardConfig = json_encode([
            'calculation_mode' => $ruleMode,
            'reward_rate'      => $rewardRate,
            'notes'            => trim((string) ($data['reward_notes'] ?? '')),
        ], JSON_UNESCAPED_UNICODE);

        Database::execute(
            'INSERT INTO incentive_programmes
             (programme_name, description, programme_status, reward_type_label, eligibility_rules, reward_configuration, start_date, end_date, created_by, approved_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                trim((string) $data['programme_name']),
                trim((string) $data['description']),
                $status,
                trim((string) $data['reward_type_label']),
                $eligibility,
                $rewardConfig,
                !empty($data['start_date']) ? $data['start_date'] : null,
                !empty($data['end_date']) ? $data['end_date'] : null,
                (int) $actor['user_id'],
                $status === 'active' ? (int) $actor['user_id'] : null,
            ]
        );
        $id = Database::lastInsertId();

        AuditService::log((int) $actor['user_id'], 'incentive_programme_created', 'incentive_programme', $id, null, [
            'programme_name'    => trim((string) $data['programme_name']),
            'programme_status'  => $status,
            'reward_type_label' => trim((string) $data['reward_type_label']),
        ]);

        return $id;
    }

    public static function updateProgrammeStatus(array $actor, int $programmeId, string $status): void
    {
        if (!RBAC::hasPermission('incentives.manage', $actor)) {
            throw new AccessDeniedException('Not authorized to update incentive programme status.');
        }
        if (!in_array($status, ['inactive', 'draft', 'active', 'paused', 'ended'], true)) {
            throw new RuntimeException('Invalid programme status.');
        }
        $old = Database::fetch('SELECT programme_status, programme_name FROM incentive_programmes WHERE programme_id = ?', [$programmeId]);
        if (!$old) {
            throw new RuntimeException('Incentive programme not found.');
        }
        Database::execute(
            'UPDATE incentive_programmes SET programme_status = ?, approved_by = CASE WHEN ? = "active" THEN ? ELSE approved_by END WHERE programme_id = ?',
            [$status, $status, (int) $actor['user_id'], $programmeId]
        );
        AuditService::log((int) $actor['user_id'], 'incentive_programme_status_changed', 'incentive_programme', $programmeId, $old, ['programme_status' => $status]);
    }

    /**
     * Evaluates an active incentive programme ONLY after verified delivery weighing (never on registration/request).
     * Creates a `pending_review` household incentive record for authorized staff approval.
     */
    public static function evaluateForVerifiedDelivery(int $deliveryId, int $householdId, ?int $collectionId, float $verifiedTotalKg): void
    {
        $prog = self::getActiveProgramme();
        if (!$prog) {
            return; // No active scheme configured — do not generate imaginary rewards!
        }

        $elig = json_decode((string) $prog['eligibility_rules'], true) ?: [];
        $cfg = json_decode((string) $prog['reward_configuration'], true) ?: [];

        $minKg = (float) ($elig['min_verified_kg'] ?? 0);
        if ($verifiedTotalKg < $minKg) {
            return;
        }

        $mode = (string) ($cfg['calculation_mode'] ?? 'manual');
        $rate = (float) ($cfg['reward_rate'] ?? 0);
        if ($mode === 'manual' || $rate <= 0) {
            return;
        }

        $earned = $mode === 'per_verified_kg' ? round($verifiedTotalKg * $rate, 2) : round($rate, 2);
        if ($earned <= 0) {
            return;
        }

        Database::execute(
            'INSERT INTO household_incentives (household_id, programme_id, related_collection_id, related_delivery_id, amount_or_points, reward_type, incentive_status, notes)
             VALUES (?, ?, ?, ?, ?, ?, "pending_review", ?)',
            [
                $householdId,
                (int) $prog['programme_id'],
                $collectionId,
                $deliveryId,
                $earned,
                (string) $prog['reward_type_label'],
                sprintf('Auto-calculated from %.2f kg verified delivery #%d under %s.', $verifiedTotalKg, $deliveryId, $prog['programme_name']),
            ]
        );
    }

    public static function getTransactions(?array $statuses = null, int $limit = 60): array
    {
        $where = '';
        $params = [];
        if (!empty($statuses)) {
            $ph = implode(',', array_fill(0, count($statuses), '?'));
            $where = "WHERE hi.incentive_status IN ({$ph})";
            $params = $statuses;
        }

        return Database::fetchAll(
            "SELECT hi.*, hu.full_name AS household_name, hu.phone AS household_phone,
                    ip.programme_name, col.collection_reference, d.delivery_reference,
                    app.full_name AS approved_by_name, iss.full_name AS issued_by_name
             FROM household_incentives hi
             INNER JOIN households h ON h.household_id = hi.household_id
             INNER JOIN users hu ON hu.user_id = h.user_id
             INNER JOIN incentive_programmes ip ON ip.programme_id = hi.programme_id
             LEFT JOIN collections col ON col.collection_id = hi.related_collection_id
             LEFT JOIN deliveries d ON d.delivery_id = hi.related_delivery_id
             LEFT JOIN users app ON app.user_id = hi.approved_by
             LEFT JOIN users iss ON iss.user_id = hi.issued_by
             {$where}
             ORDER BY FIELD(hi.incentive_status, 'pending_review', 'approved', 'issued', 'rejected', 'cancelled'), hi.created_at DESC
             LIMIT " . (int) $limit,
            $params
        );
    }

    /**
     * Stage 1 (Operations / Admin): Approve or Reject a pending household incentive.
     * Approved incentives are forwarded to Finance Staff for issuance.
     */
    public static function reviewHouseholdIncentive(array $actor, int $incentiveId, string $decision): void
    {
        if (!RBAC::hasPermission('incentives.manage', $actor)) {
            throw new AccessDeniedException('Not authorized to approve or reject household incentives.');
        }
        if (!in_array($decision, ['approved', 'rejected'], true)) {
            throw new RuntimeException('Operations review only permits approving or rejecting pending incentives. Finance Staff issue approved rewards.');
        }

        $row = Database::fetch(
            'SELECT hi.*, hu.full_name AS household_name, hu.user_id AS household_user_id, ip.programme_name
             FROM household_incentives hi
             INNER JOIN households h ON h.household_id = hi.household_id
             INNER JOIN users hu ON hu.user_id = h.user_id
             INNER JOIN incentive_programmes ip ON ip.programme_id = hi.programme_id
             WHERE hi.incentive_id = ?',
            [$incentiveId]
        );
        if (!$row) {
            throw new RuntimeException('Household incentive record not found.');
        }
        if ($row['incentive_status'] !== 'pending_review') {
            throw new RuntimeException('Only incentives in Pending Review status can be approved or rejected.');
        }

        Database::execute(
            'UPDATE household_incentives SET incentive_status = ?, approved_by = ? WHERE incentive_id = ?',
            [$decision, (int) $actor['user_id'], $incentiveId]
        );

        AuditService::log((int) $actor['user_id'], 'household_incentive_' . $decision, 'household_incentive', $incentiveId, [
            'incentive_status' => $row['incentive_status'],
        ], [
            'incentive_status' => $decision,
            'approved_by'      => (int) $actor['user_id'],
        ]);

        $hhUserId = (int) $row['household_user_id'];
        if ($hhUserId) {
            $msg = $decision === 'approved'
                ? sprintf('Your incentive reward of %.2f %s (%s) has been approved by Operations and forwarded to Finance for issuance.', (float) $row['amount_or_points'], $row['reward_type'], $row['programme_name'])
                : sprintf('Your pending incentive reward of %.2f %s (%s) was rejected during Operations review.', (float) $row['amount_or_points'], $row['reward_type'], $row['programme_name']);

            NotificationService::notify(
                $hhUserId,
                'Incentive Reward ' . ucfirst($decision),
                $msg,
                $decision === 'approved' ? 'success' : 'warning',
                'household_incentive',
                $incentiveId
            );
        }

        if ($decision === 'approved') {
            NotificationService::notifyRole(
                'finance',
                'Household Incentive Approved for Issuance',
                sprintf(
                    'Operations approved %.2f %s for %s (%s). Please issue this reward under Finance Payments.',
                    (float) $row['amount_or_points'],
                    $row['reward_type'],
                    $row['household_name'],
                    $row['programme_name']
                ),
                'info',
                'household_incentive',
                $incentiveId
            );
        }
    }

    /**
     * Stage 2 (Finance Staff): Issue an Operations-approved household incentive.
     */
    public static function issueHouseholdIncentive(array $actor, int $incentiveId, string $issuanceReference = '', string $issuanceNotes = ''): void
    {
        if (($actor['role_name'] ?? '') !== 'finance') {
            throw new AccessDeniedException('Only authorized Finance Staff can issue approved household incentives.');
        }

        $row = Database::fetch(
            'SELECT hi.*, hu.full_name AS household_name, hu.user_id AS household_user_id, ip.programme_name
             FROM household_incentives hi
             INNER JOIN households h ON h.household_id = hi.household_id
             INNER JOIN users hu ON hu.user_id = h.user_id
             INNER JOIN incentive_programmes ip ON ip.programme_id = hi.programme_id
             WHERE hi.incentive_id = ?',
            [$incentiveId]
        );
        if (!$row) {
            throw new RuntimeException('Household incentive record not found.');
        }
        if ($row['incentive_status'] !== 'approved') {
            throw new RuntimeException('Only Operations-approved incentives can be issued by Finance (current status: ' . str_replace('_', ' ', $row['incentive_status']) . ').');
        }

        $ref = trim($issuanceReference);
        if ($ref === '') {
            $ref = 'INC-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
        }
        $extraNote = trim($issuanceNotes);
        $combinedNotes = trim((string) ($row['notes'] ?? ''));
        if ($extraNote !== '') {
            $combinedNotes = $combinedNotes !== '' ? $combinedNotes . ' | Finance: ' . $extraNote : 'Finance: ' . $extraNote;
        }
        $combinedNotes = mb_substr($combinedNotes, 0, 255);

        Database::execute(
            'UPDATE household_incentives
             SET incentive_status = "issued",
                 issued_by = ?,
                 issued_at = NOW(),
                 issuance_reference = ?,
                 notes = ?
             WHERE incentive_id = ?',
            [(int) $actor['user_id'], $ref, $combinedNotes ?: null, $incentiveId]
        );

        AuditService::log((int) $actor['user_id'], 'household_incentive_issued', 'household_incentive', $incentiveId, [
            'incentive_status' => 'approved',
        ], [
            'incentive_status'   => 'issued',
            'issued_by'          => (int) $actor['user_id'],
            'issuance_reference' => $ref,
        ]);

        $hhUserId = (int) $row['household_user_id'];
        if ($hhUserId) {
            NotificationService::notify(
                $hhUserId,
                'Incentive Reward Issued',
                sprintf(
                    'Finance has issued your reward of %.2f %s (%s). Reference: %s.',
                    (float) $row['amount_or_points'],
                    $row['reward_type'],
                    $row['programme_name'],
                    $ref
                ),
                'success',
                'household_incentive',
                $incentiveId
            );
        }
    }
}
