<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\AccessDeniedException;
use App\Core\Database;
use App\Core\Idempotency;
use App\Core\RBAC;
use App\Core\Validator;
use RuntimeException;

class DeliveryWeighingService
{
    /**
     * Records a plastic delivery with multi-category verified weights at an aggregation point
     * and optionally finalizes it immediately inside one ACID transaction.
     */
    public static function recordAndWeighDelivery(array $actor, array $data): array
    {
        if ($actor['role_name'] !== 'aggregator' || empty($actor['aggregator_id'])) {
            throw new AccessDeniedException('Only authorized aggregation staff can record and verify plastic deliveries.');
        }

        $pointId = (int) ($data['aggregation_point_id'] ?? 0);
        RBAC::assertAggregatorPointAccess($actor, $pointId);

        $v = new Validator();
        $v->positiveNumber('collector_id', $data['collector_id'] ?? 0, 'Collector')
          ->positiveNumber('aggregation_point_id', $pointId, 'Aggregation point');
        if ($v->fails()) {
            throw new RuntimeException($v->firstError());
        }

        $collectorId = (int) $data['collector_id'];
        $collector = Database::fetch(
            'SELECT c.*, u.user_id, u.full_name FROM collectors c INNER JOIN users u ON u.user_id = c.user_id WHERE c.collector_id = ?',
            [$collectorId]
        );
        if (!$collector) {
            throw new RuntimeException('Selected collector does not exist.');
        }

        // Check alternative aggregation point policy
        $isAlternative = !empty($collector['default_aggregation_point_id'])
            && (int) $collector['default_aggregation_point_id'] !== $pointId;
        if ($isAlternative && !(bool) Database::getSetting('allow_alternative_aggregation_point', true)) {
            throw new RuntimeException('Policy currently restricts collectors to their designated default aggregation point.');
        }

        // Validate optional linked collection/household
        $collectionId = !empty($data['collection_id']) ? (int) $data['collection_id'] : null;
        $householdId = !empty($data['household_id']) ? (int) $data['household_id'] : null;
        $collectionRow = null;
        if ($collectionId !== null) {
            $collectionRow = Database::fetch('SELECT * FROM collections WHERE collection_id = ?', [$collectionId]);
            if (!$collectionRow) {
                throw new RuntimeException('Linked collection record was not found.');
            }
            if ((int) $collectionRow['collector_id'] !== $collectorId) {
                throw new RuntimeException('Linked collection belongs to a different collector.');
            }
            $householdId = (int) $collectionRow['household_id'];
        }

        // Parse multi-category items
        $items = $data['items'] ?? [];
        if (!is_array($items) || count($items) === 0) {
            throw new RuntimeException('At least one plastic category and verified weight is required.');
        }

        $finalizeNow = !isset($data['finalize']) || (bool) $data['finalize'];
        $deliveryDate = !empty($data['delivery_date'])
            ? date('Y-m-d H:i:s', strtotime((string) $data['delivery_date']))
            : date('Y-m-d H:i:s');

        $rateBasis = (string) Database::getSetting('rate_effective_date_basis', 'delivery_date');
        $rateLookupDate = ($rateBasis === 'collection_date' && $collectionRow)
            ? (string) $collectionRow['collection_date']
            : $deliveryDate;

        return Database::transaction(function () use (
            $actor, $data, $pointId, $collector, $collectorId, $isAlternative,
            $collectionId, $householdId, $collectionRow, $items, $finalizeNow, $deliveryDate, $rateLookupDate
        ) {
            Idempotency::claim((int) $actor['user_id'], 'record_delivery', $data['_idempotency_token'] ?? null);

            $ref = Database::generateReference('DEL');
            $expectedWeight = isset($data['expected_weight']) && $data['expected_weight'] !== '' ? (float) $data['expected_weight'] : null;
            $rejectedTotal = isset($data['rejected_weight']) && $data['rejected_weight'] !== '' ? max(0.0, (float) $data['rejected_weight']) : 0.0;

            Database::execute(
                'INSERT INTO deliveries
                 (delivery_reference, collection_id, household_id, collector_id, aggregation_point_id, receiving_aggregator_id,
                  is_alternative_point, alternative_authorized_by, delivery_date, expected_weight, scale_reference,
                  discrepancy_notes, rejected_weight, rejection_reason, delivery_status, finalized_at, finalized_by, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $ref,
                    $collectionId,
                    $householdId,
                    $collectorId,
                    $pointId,
                    (int) $actor['aggregator_id'],
                    $isAlternative ? 1 : 0,
                    $isAlternative ? (int) $actor['user_id'] : null,
                    $deliveryDate,
                    $expectedWeight,
                    trim((string) ($data['scale_reference'] ?? '')),
                    trim((string) ($data['discrepancy_notes'] ?? '')),
                    $rejectedTotal,
                    trim((string) ($data['rejection_reason'] ?? '')),
                    $finalizeNow ? 'finalized' : 'weighing',
                    $finalizeNow ? date('Y-m-d H:i:s') : null,
                    $finalizeNow ? (int) $actor['user_id'] : null,
                    trim((string) ($data['notes'] ?? '')),
                ]
            );
            $deliveryId = Database::lastInsertId();

            if ($collectionId !== null) {
                Database::execute(
                    'INSERT IGNORE INTO delivery_collections (delivery_id, collection_id) VALUES (?, ?)',
                    [$deliveryId, $collectionId]
                );
            }

            $totalWeight = 0.0;
            $totalValue = 0.0;
            $insertedItems = [];

            foreach ($items as $idx => $item) {
                $catId = (int) ($item['category_id'] ?? 0);
                $weight = (float) ($item['verified_weight'] ?? 0);
                $itemRejected = max(0.0, (float) ($item['rejected_weight'] ?? 0));
                if ($catId <= 0 || $weight <= 0) {
                    throw new RuntimeException('Every delivery item must have a valid plastic category and verified weight greater than zero.');
                }

                $rate = PricingService::getApplicableRate($catId, $rateLookupDate);
                if (!$rate) {
                    $catName = (string) (Database::fetchColumn('SELECT category_name FROM plastic_categories WHERE category_id = ?', [$catId]) ?: "Category #{$catId}");
                    throw new RuntimeException("No approved plastic purchase rate is active for {$catName} on {$rateLookupDate}.");
                }

                $unitRate = (float) $rate['rate_per_unit'];
                $calcValue = round($weight * $unitRate, 2);

                Database::execute(
                    'INSERT INTO delivery_items
                     (delivery_id, category_id, verified_weight, rejected_weight, unit_of_measurement, rate_id, applied_rate_per_unit, currency, calculated_value, weighing_notes)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [
                        $deliveryId,
                        $catId,
                        round($weight, 3),
                        round($itemRejected, 3),
                        (string) $rate['unit_of_measurement'],
                        (int) $rate['rate_id'],
                        $unitRate,
                        (string) $rate['currency'],
                        $calcValue,
                        trim((string) ($item['weighing_notes'] ?? '')),
                    ]
                );
                $itemId = Database::lastInsertId();
                $totalWeight += $weight;
                $totalValue += $calcValue;
                $insertedItems[] = [
                    'delivery_item_id' => $itemId,
                    'category_id'      => $catId,
                    'verified_weight'  => round($weight, 3),
                    'rate_id'          => (int) $rate['rate_id'],
                    'applied_rate'     => $unitRate,
                    'calculated_value' => $calcValue,
                ];
            }

            // Transition linked collection and collection request to "delivered" ONLY on finalization
            if ($finalizeNow && $collectionRow) {
                Database::execute('UPDATE collections SET collection_status = "delivered" WHERE collection_id = ?', [$collectionId]);
                Database::execute('UPDATE collection_requests SET request_status = "delivered" WHERE request_id = ?', [$collectionRow['request_id']]);
            }

            AuditService::log((int) $actor['user_id'], $finalizeNow ? 'delivery_finalized' : 'delivery_recorded', 'delivery', $deliveryId, null, [
                'delivery_reference'   => $ref,
                'collector_id'         => $collectorId,
                'aggregation_point_id' => $pointId,
                'total_weight'         => round($totalWeight, 3),
                'total_value'          => round($totalValue, 2),
                'items_count'          => count($insertedItems),
            ]);

            $currency = (string) Database::getSetting('default_currency', 'GHS');
            NotificationService::notify(
                (int) $collector['user_id'],
                $finalizeNow ? 'Delivery Verified & Finalized' : 'Delivery Recorded (Weighing)',
                sprintf('Delivery %s: %.2f kg verified, calculated value %s %.2f.', $ref, $totalWeight, $currency, $totalValue),
                'success',
                'delivery',
                $deliveryId
            );

            if ($finalizeNow) {
                NotificationService::notifyRole(
                    'finance',
                    'New Verified Delivery Ready for Payment Review',
                    sprintf('Delivery %s from %s finalized for %s %.2f.', $ref, $collector['full_name'], $currency, $totalValue),
                    'info',
                    'delivery',
                    $deliveryId
                );

                if ($householdId) {
                    $hhUserId = (int) Database::fetchColumn('SELECT user_id FROM households WHERE household_id = ?', [$householdId]);
                    if ($hhUserId) {
                        NotificationService::notify(
                            $hhUserId,
                            'Verified Plastic Quantities Recorded',
                            sprintf('Your collected plastics were weighed at our aggregation hub: %.2f kg verified (Ref: %s).', $totalWeight, $ref),
                            'success',
                            'delivery',
                            $deliveryId
                        );
                    }
                    // Evaluate active incentive programme if one has been explicitly configured
                    IncentiveService::evaluateForVerifiedDelivery($deliveryId, $householdId, $collectionId, $totalWeight);
                }
            }

            return [
                'delivery_id'        => $deliveryId,
                'delivery_reference' => $ref,
                'delivery_status'    => $finalizeNow ? 'finalized' : 'weighing',
                'total_weight'       => round($totalWeight, 3),
                'total_value'        => round($totalValue, 2),
                'items'              => $insertedItems,
            ];
        });
    }

    /**
     * Finalizes a delivery that was saved in "weighing" status.
     */
    public static function finalizeDelivery(array $actor, int $deliveryId): void
    {
        if ($actor['role_name'] !== 'aggregator' || empty($actor['aggregator_id'])) {
            throw new AccessDeniedException('Only authorized aggregation staff can finalize deliveries.');
        }

        $delivery = Database::fetch('SELECT * FROM deliveries WHERE delivery_id = ?', [$deliveryId]);
        if (!$delivery) {
            throw new RuntimeException('Delivery record not found.');
        }
        RBAC::assertAggregatorPointAccess($actor, (int) $delivery['aggregation_point_id']);

        if ($delivery['delivery_status'] === 'finalized') {
            throw new RuntimeException('This delivery is already finalized.');
        }

        $items = Database::fetchAll('SELECT * FROM delivery_items WHERE delivery_id = ?', [$deliveryId]);
        if (empty($items)) {
            throw new RuntimeException('Cannot finalize a delivery without verified plastic category items.');
        }

        Database::transaction(function () use ($actor, $delivery, $items) {
            Database::execute(
                'UPDATE deliveries SET delivery_status = "finalized", finalized_at = NOW(), finalized_by = ? WHERE delivery_id = ?',
                [(int) $actor['user_id'], $delivery['delivery_id']]
            );
            if (!empty($delivery['collection_id'])) {
                $col = Database::fetch('SELECT * FROM collections WHERE collection_id = ?', [$delivery['collection_id']]);
                if ($col) {
                    Database::execute('UPDATE collections SET collection_status = "delivered" WHERE collection_id = ?', [$col['collection_id']]);
                    Database::execute('UPDATE collection_requests SET request_status = "delivered" WHERE request_id = ?', [$col['request_id']]);
                }
            }

            $totalWeight = array_sum(array_map(static fn($i) => (float) $i['verified_weight'], $items));
            $totalValue = array_sum(array_map(static fn($i) => (float) $i['calculated_value'], $items));

            AuditService::log((int) $actor['user_id'], 'delivery_finalized', 'delivery', (int) $delivery['delivery_id'], [
                'delivery_status' => $delivery['delivery_status'],
            ], [
                'delivery_status' => 'finalized',
                'total_weight'    => round($totalWeight, 3),
                'total_value'     => round($totalValue, 2),
            ]);

            if (!empty($delivery['household_id'])) {
                IncentiveService::evaluateForVerifiedDelivery(
                    (int) $delivery['delivery_id'],
                    (int) $delivery['household_id'],
                    $delivery['collection_id'] ? (int) $delivery['collection_id'] : null,
                    $totalWeight
                );
            }
        });
    }

    /**
     * Explicit guard enforcing Rule 9 & Test 17:
     * Collectors, Finance, Households, Recycling Plants, and even Aggregators/Admins
     * CANNOT directly edit verified weights on finalized deliveries.
     */
    public static function updateDeliveryItemWeight(array $actor, int $deliveryItemId, float $newWeight): void
    {
        if ($actor['role_name'] !== 'aggregator') {
            throw new AccessDeniedException('Only authorized aggregation staff may edit unfinalized weights; finalized records require an authorized correction request.');
        }

        $row = Database::fetch(
            'SELECT di.*, d.delivery_status, d.aggregation_point_id
             FROM delivery_items di
             INNER JOIN deliveries d ON d.delivery_id = di.delivery_id
             WHERE di.delivery_item_id = ?',
            [$deliveryItemId]
        );
        if (!$row) {
            throw new RuntimeException('Delivery item not found.');
        }

        RBAC::assertAggregatorPointAccess($actor, (int) $row['aggregation_point_id']);

        if ($row['delivery_status'] === 'finalized') {
            throw new AccessDeniedException('Finalized verified weights cannot be edited directly. Submit a formal Correction Request for audited review.');
        }
        if ($newWeight <= 0) {
            throw new RuntimeException('Verified weight must be greater than zero.');
        }

        $newValue = round($newWeight * (float) $row['applied_rate_per_unit'], 2);
        Database::execute(
            'UPDATE delivery_items SET verified_weight = ?, calculated_value = ? WHERE delivery_item_id = ?',
            [round($newWeight, 3), $newValue, $deliveryItemId]
        );
        AuditService::log((int) $actor['user_id'], 'delivery_item_weight_edited_pre_finalization', 'delivery_item', $deliveryItemId, [
            'verified_weight' => $row['verified_weight'],
        ], [
            'verified_weight'  => round($newWeight, 3),
            'calculated_value' => $newValue,
        ]);
    }
}
