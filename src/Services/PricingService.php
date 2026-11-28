<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\AccessDeniedException;
use App\Core\Database;
use App\Core\RBAC;
use App\Core\Validator;
use RuntimeException;

class PricingService
{
    public static function createCategory(array $actor, array $data): int
    {
        if (!in_array($actor['role_name'], ['head_of_operations', 'admin'], true)) {
            throw new AccessDeniedException('Only Head of Operations or Admin can manage plastic categories.');
        }

        $v = new Validator();
        $v->required('category_code', $data['category_code'] ?? '', 'Category code')
          ->required('category_name', $data['category_name'] ?? '', 'Category name')
          ->required('unit_of_measurement', $data['unit_of_measurement'] ?? 'kg', 'Unit of measurement');
        if ($v->fails()) {
            throw new RuntimeException($v->firstError());
        }

        $code = strtoupper(trim((string) $data['category_code']));
        $name = trim((string) $data['category_name']);
        $dup = Database::fetch('SELECT category_id FROM plastic_categories WHERE category_code = ? OR category_name = ?', [$code, $name]);
        if ($dup) {
            throw new RuntimeException('A plastic category with that code or name already exists.');
        }

        Database::execute(
            'INSERT INTO plastic_categories (category_code, category_name, description, unit_of_measurement, status)
             VALUES (?, ?, ?, ?, "active")',
            [$code, $name, trim((string) ($data['description'] ?? '')), trim((string) ($data['unit_of_measurement'] ?? 'kg'))]
        );
        $catId = Database::lastInsertId();

        AuditService::log((int) $actor['user_id'], 'plastic_category_created', 'plastic_category', $catId, null, [
            'category_code' => $code,
            'category_name' => $name,
        ]);

        return $catId;
    }

    public static function toggleCategoryStatus(array $actor, int $categoryId, string $status): void
    {
        if (!in_array($actor['role_name'], ['head_of_operations', 'admin'], true)) {
            throw new AccessDeniedException('Only Head of Operations or Admin can modify plastic categories.');
        }
        if (!in_array($status, ['active', 'inactive'], true)) {
            throw new RuntimeException('Invalid category status.');
        }
        $old = Database::fetch('SELECT status, category_name FROM plastic_categories WHERE category_id = ?', [$categoryId]);
        if (!$old) {
            throw new RuntimeException('Plastic category not found.');
        }
        Database::execute('UPDATE plastic_categories SET status = ? WHERE category_id = ?', [$status, $categoryId]);
        AuditService::log((int) $actor['user_id'], 'plastic_category_status_changed', 'plastic_category', $categoryId, $old, ['status' => $status]);
    }

    /**
     * Creates a new plastic purchase rate while preserving ALL historical rates.
     * Enforces backend permission `rates.manage` (finance/aggregators/collectors/households denied by default).
     */
    public static function createRate(array $actor, array $data): array
    {
        if (!RBAC::hasPermission('rates.manage', $actor)) {
            throw new AccessDeniedException('You do not have permission to create or modify official plastic purchase rates.');
        }

        $v = new Validator();
        $v->positiveNumber('category_id', $data['category_id'] ?? 0, 'Plastic category')
          ->positiveNumber('rate_per_unit', $data['rate_per_unit'] ?? 0, 'Rate per unit')
          ->required('effective_from', $data['effective_from'] ?? '', 'Effective start date')
          ->date('effective_from', $data['effective_from'] ?? '', 'Effective start date');

        if (!empty($data['effective_to'])) {
            $v->date('effective_to', $data['effective_to'], 'Effective end date');
        }
        if ($v->fails()) {
            throw new RuntimeException($v->firstError());
        }

        $categoryId = (int) $data['category_id'];
        $rawType = (string) ($data['rate_type'] ?? 'collector_purchase');
        $rateType = in_array($rawType, ['collector_purchase', 'plant_sale'], true) ? $rawType : 'collector_purchase';

        $cat = Database::fetch('SELECT * FROM plastic_categories WHERE category_id = ?', [$categoryId]);
        if (!$cat) {
            throw new RuntimeException('Selected plastic category does not exist.');
        }

        $effectiveFrom = date('Y-m-d H:i:s', strtotime((string) $data['effective_from']));
        $effectiveTo = !empty($data['effective_to']) ? date('Y-m-d H:i:s', strtotime((string) $data['effective_to'])) : null;
        if ($effectiveTo !== null && $effectiveTo <= $effectiveFrom) {
            throw new RuntimeException('Effective end date must be later than effective start date.');
        }

        $currency = strtoupper(trim((string) ($data['currency'] ?? Database::getSetting('default_currency', 'GHS'))));
        $approvalMode = (string) Database::getSetting('rate_approval_mode', 'single_step_ops');
        $autoApprove = ($approvalMode === 'single_step_ops');

        return Database::transaction(function () use ($actor, $categoryId, $rateType, $cat, $data, $effectiveFrom, $effectiveTo, $currency, $autoApprove) {
            if ($autoApprove) {
                // Close any currently active open-ended rate for this category & rate_type WITHOUT deleting historical records!
                $closeAt = date('Y-m-d H:i:s', strtotime($effectiveFrom . ' -1 second'));
                Database::execute(
                    'UPDATE plastic_rates
                     SET effective_to = CASE WHEN effective_to IS NULL OR effective_to > ? THEN ? ELSE effective_to END,
                         status = "superseded"
                     WHERE category_id = ? AND rate_type = ? AND status = "active" AND effective_from < ?',
                    [$closeAt, $closeAt, $categoryId, $rateType, $effectiveFrom]
                );
            }

            $status = $autoApprove ? 'active' : 'pending_approval';
            $approvedBy = $autoApprove ? (int) $actor['user_id'] : null;
            $approvedAt = $autoApprove ? date('Y-m-d H:i:s') : null;

            Database::execute(
                'INSERT INTO plastic_rates (category_id, rate_type, rate_per_unit, currency, effective_from, effective_to, status, created_by, approved_by, approved_at, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $categoryId,
                    $rateType,
                    round((float) $data['rate_per_unit'], 4),
                    $currency,
                    $effectiveFrom,
                    $effectiveTo,
                    $status,
                    (int) $actor['user_id'],
                    $approvedBy,
                    $approvedAt,
                    trim((string) ($data['notes'] ?? '')),
                ]
            );
            $rateId = Database::lastInsertId();

            AuditService::log((int) $actor['user_id'], 'plastic_rate_created', 'plastic_rate', $rateId, null, [
                'category'       => $cat['category_name'],
                'rate_type'      => $rateType,
                'rate_per_unit'  => (float) $data['rate_per_unit'],
                'currency'       => $currency,
                'effective_from' => $effectiveFrom,
                'status'         => $status,
            ]);

            if ($autoApprove) {
                $typeLabel = $rateType === 'plant_sale' ? 'Recycling Plant Sale Rate' : 'Collector Purchase Rate';
                NotificationService::notifyRole(
                    'finance',
                    $typeLabel . ' Updated',
                    sprintf('Approved %s for %s set to %s %.2f/%s effective %s.', strtolower($typeLabel), $cat['category_name'], $currency, (float) $data['rate_per_unit'], $cat['unit_of_measurement'], date('d M Y', strtotime($effectiveFrom))),
                    'info',
                    'plastic_rate',
                    $rateId
                );
            }

            return ['rate_id' => $rateId, 'status' => $status, 'rate_type' => $rateType];
        });
    }

    public static function approveRate(array $actor, int $rateId): void
    {
        if (!RBAC::hasPermission('rates.manage', $actor)) {
            throw new AccessDeniedException('You do not have permission to approve plastic purchase rates.');
        }

        $rate = Database::fetch('SELECT * FROM plastic_rates WHERE rate_id = ?', [$rateId]);
        if (!$rate) {
            throw new RuntimeException('Rate record not found.');
        }
        if ($rate['status'] !== 'pending_approval') {
            throw new RuntimeException('Only rates pending approval can be approved.');
        }
        $approvalMode = (string) Database::getSetting('rate_approval_mode', 'single_step_ops');
        if ($approvalMode === 'two_step_approval' && (int) $rate['created_by'] === (int) $actor['user_id']) {
            throw new AccessDeniedException('Under two-step approval policy, you cannot approve a rate you created.');
        }

        Database::transaction(function () use ($actor, $rate) {
            $closeAt = date('Y-m-d H:i:s', strtotime($rate['effective_from'] . ' -1 second'));
            Database::execute(
                'UPDATE plastic_rates
                 SET effective_to = CASE WHEN effective_to IS NULL OR effective_to > ? THEN ? ELSE effective_to END,
                     status = "superseded"
                 WHERE category_id = ? AND rate_type = ? AND status = "active" AND rate_id <> ? AND effective_from < ?',
                [$closeAt, $closeAt, $rate['category_id'], $rate['rate_type'], $rate['rate_id'], $rate['effective_from']]
            );
            Database::execute(
                'UPDATE plastic_rates SET status = "active", approved_by = ?, approved_at = NOW() WHERE rate_id = ?',
                [(int) $actor['user_id'], $rate['rate_id']]
            );

            AuditService::log((int) $actor['user_id'], 'plastic_rate_approved', 'plastic_rate', (int) $rate['rate_id'], [
                'status' => $rate['status'],
            ], [
                'status'      => 'active',
                'approved_by' => (int) $actor['user_id'],
            ]);
        });
    }

    /**
     * Resolves the applicable approved rate for a plastic category on a given transaction date.
     * Supports both `collector_purchase` (Bolaman -> Collector) and `plant_sale` (Recycling Plant -> Bolaman).
     */
    public static function getApplicableRate(int $categoryId, string $asOfDate, string $rateType = 'collector_purchase'): ?array
    {
        $ts = date('Y-m-d H:i:s', strtotime($asOfDate));
        return Database::fetch(
            'SELECT pr.*, pc.category_name, pc.unit_of_measurement
             FROM plastic_rates pr
             INNER JOIN plastic_categories pc ON pc.category_id = pr.category_id
             WHERE pr.category_id = ?
               AND pr.rate_type = ?
               AND pr.status IN ("active", "superseded", "expired")
               AND pr.approved_by IS NOT NULL
               AND pr.effective_from <= ?
               AND (pr.effective_to IS NULL OR pr.effective_to >= ?)
             ORDER BY pr.effective_from DESC, pr.rate_id DESC
             LIMIT 1',
            [$categoryId, $rateType, $ts, $ts]
        );
    }

    public static function getCurrentActiveRates(string $rateType = 'collector_purchase'): array
    {
        return Database::fetchAll(
            'SELECT pr.*, pc.category_code, pc.category_name, pc.unit_of_measurement,
                    u1.full_name AS created_by_name, u2.full_name AS approved_by_name
             FROM plastic_rates pr
             INNER JOIN plastic_categories pc ON pc.category_id = pr.category_id
             LEFT JOIN users u1 ON u1.user_id = pr.created_by
             LEFT JOIN users u2 ON u2.user_id = pr.approved_by
             WHERE pr.status = "active" AND pr.rate_type = ?
             ORDER BY pc.category_name ASC',
            [$rateType]
        );
    }
}
