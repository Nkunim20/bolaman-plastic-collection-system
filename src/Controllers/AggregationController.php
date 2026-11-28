<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\RBAC;
use App\Core\Request;
use App\Core\Response;
use App\Services\DeliveryWeighingService;
use App\Services\DisputeCorrectionService;
use App\Services\PricingService;
use Throwable;

class AggregationController
{
    public function deliveries(Request $request): void
    {
        $user = RBAC::requireRole(['aggregator', 'head_of_operations', 'admin']);
        $isAgg = $user['role_name'] === 'aggregator';

        $pointIds = $isAgg
            ? RBAC::assignedAggregationPointIds((int) $user['aggregator_id'])
            : array_map('intval', array_column(Database::fetchAll('SELECT aggregation_point_id FROM aggregation_points'), 'aggregation_point_id'));

        $assignedPoints = empty($pointIds) ? [] : Database::fetchAll(
            'SELECT * FROM aggregation_points WHERE aggregation_point_id IN (' . implode(',', array_fill(0, count($pointIds), '?')) . ') AND status = "active" ORDER BY name ASC',
            $pointIds
        );

        $deliveries = empty($pointIds) ? [] : Database::fetchAll(
            'SELECT d.*, ap.name AS point_name, cu.full_name AS collector_name, au.full_name AS aggregator_name,
                    hu.full_name AS household_name, col.collection_reference,
                    COALESCE((SELECT SUM(di.verified_weight) FROM delivery_items di WHERE di.delivery_id = d.delivery_id), 0) AS total_weight,
                    COALESCE((SELECT SUM(di.calculated_value) FROM delivery_items di WHERE di.delivery_id = d.delivery_id), 0) AS total_value
             FROM deliveries d
             INNER JOIN aggregation_points ap ON ap.aggregation_point_id = d.aggregation_point_id
             INNER JOIN collectors c ON c.collector_id = d.collector_id
             INNER JOIN users cu ON cu.user_id = c.user_id
             INNER JOIN aggregators a ON a.aggregator_id = d.receiving_aggregator_id
             INNER JOIN users au ON au.user_id = a.user_id
             LEFT JOIN collections col ON col.collection_id = d.collection_id
             LEFT JOIN households h ON h.household_id = d.household_id
             LEFT JOIN users hu ON hu.user_id = h.user_id
             WHERE d.aggregation_point_id IN (' . implode(',', array_fill(0, count($pointIds), '?')) . ')
             ORDER BY d.delivery_date DESC LIMIT 50',
            $pointIds
        );

        $collectors = Database::fetchAll(
            'SELECT c.collector_id, u.full_name, c.default_aggregation_point_id, ap.name AS default_point_name
             FROM collectors c
             INNER JOIN users u ON u.user_id = c.user_id
             LEFT JOIN aggregation_points ap ON ap.aggregation_point_id = c.default_aggregation_point_id
             WHERE u.account_status = "active"
             ORDER BY u.full_name ASC'
        );

        $pendingCollections = Database::fetchAll(
            'SELECT col.collection_id, col.collection_reference, col.collector_id, col.household_id,
                    cu.full_name AS collector_name, hu.full_name AS household_name, col.collection_date
             FROM collections col
             INNER JOIN collectors c ON c.collector_id = col.collector_id
             INNER JOIN users cu ON cu.user_id = c.user_id
             INNER JOIN households h ON h.household_id = col.household_id
             INNER JOIN users hu ON hu.user_id = h.user_id
             WHERE col.collection_status = "collected"
             ORDER BY col.collection_date DESC'
        );

        $categories = Database::fetchAll('SELECT * FROM plastic_categories WHERE status = "active" ORDER BY category_name ASC');
        $activeRates = PricingService::getCurrentActiveRates();
        $weighingSop = (string) Database::getSetting('weighing_procedure_notes', '');

        Response::render('modules/aggregation_deliveries', [
            'pageTitle'          => 'Plastic Deliveries & Weighing',
            'assignedPoints'     => $assignedPoints,
            'deliveries'         => $deliveries,
            'collectors'         => $collectors,
            'pendingCollections' => $pendingCollections,
            'categories'         => $categories,
            'activeRates'        => $activeRates,
            'weighingSop'        => $weighingSop,
            'canRecord'          => $isAgg,
        ]);
    }

    public function recordDelivery(Request $request): void
    {
        $user = RBAC::requireRole('aggregator');
        try {
            $catIds = (array) ($request->post['item_category_id'] ?? []);
            $weights = (array) ($request->post['item_verified_weight'] ?? []);
            $rejected = (array) ($request->post['item_rejected_weight'] ?? []);
            $itemNotes = (array) ($request->post['item_notes'] ?? []);

            $items = [];
            foreach ($catIds as $idx => $catId) {
                $w = isset($weights[$idx]) ? (float) $weights[$idx] : 0.0;
                if ((int) $catId > 0 && $w > 0) {
                    $items[] = [
                        'category_id'     => (int) $catId,
                        'verified_weight' => $w,
                        'rejected_weight' => isset($rejected[$idx]) ? (float) $rejected[$idx] : 0.0,
                        'weighing_notes'  => (string) ($itemNotes[$idx] ?? ''),
                    ];
                }
            }

            $payload = $request->post;
            $payload['items'] = $items;
            $payload['finalize'] = ($request->post('action_mode', 'finalize') === 'finalize');

            $res = DeliveryWeighingService::recordAndWeighDelivery($user, $payload);
            Auth::flash('success', sprintf(
                'Delivery %s recorded (%s): %.2f kg verified, total value %s %.2f.',
                $res['delivery_reference'],
                $res['delivery_status'],
                $res['total_weight'],
                Database::getSetting('default_currency', 'GHS'),
                $res['total_value']
            ));
        } catch (Throwable $e) {
            Auth::flash('danger', $e->getMessage());
        }
        Response::redirect('/aggregation/deliveries');
    }

    public function finalizeDelivery(Request $request, array $params): void
    {
        $user = RBAC::requireRole('aggregator');
        try {
            DeliveryWeighingService::finalizeDelivery($user, (int) $params['id']);
            Auth::flash('success', 'Delivery verified weights finalized and forwarded to Finance.');
        } catch (Throwable $e) {
            Auth::flash('danger', $e->getMessage());
        }
        Response::redirect('/aggregation/deliveries');
    }

    public function viewDelivery(Request $request, array $params): void
    {
        $user = RBAC::requireRole(['aggregator', 'collector', 'finance', 'head_of_operations', 'admin']);
        $deliveryId = (int) $params['id'];

        $delivery = Database::fetch(
            'SELECT d.*, ap.name AS point_name, ap.address AS point_address,
                    cu.full_name AS collector_name, au.full_name AS aggregator_name,
                    hu.full_name AS household_name, col.collection_reference
             FROM deliveries d
             INNER JOIN aggregation_points ap ON ap.aggregation_point_id = d.aggregation_point_id
             INNER JOIN collectors c ON c.collector_id = d.collector_id
             INNER JOIN users cu ON cu.user_id = c.user_id
             INNER JOIN aggregators a ON a.aggregator_id = d.receiving_aggregator_id
             INNER JOIN users au ON au.user_id = a.user_id
             LEFT JOIN collections col ON col.collection_id = d.collection_id
             LEFT JOIN households h ON h.household_id = d.household_id
             LEFT JOIN users hu ON hu.user_id = h.user_id
             WHERE d.delivery_id = ?',
            [$deliveryId]
        );
        if (!$delivery) {
            Response::notFound('Delivery record not found.');
            return;
        }

        if ($user['role_name'] === 'collector' && (int) $delivery['collector_id'] !== (int) $user['collector_id']) {
            Response::forbidden('You can only view your own delivery records.');
            return;
        }
        if ($user['role_name'] === 'aggregator') {
            RBAC::assertAggregatorPointAccess($user, (int) $delivery['aggregation_point_id']);
        }

        $items = Database::fetchAll(
            'SELECT di.*, pc.category_code, pc.category_name, pr.effective_from AS rate_effective_from
             FROM delivery_items di
             INNER JOIN plastic_categories pc ON pc.category_id = di.category_id
             INNER JOIN plastic_rates pr ON pr.rate_id = di.rate_id
             WHERE di.delivery_id = ?',
            [$deliveryId]
        );

        Response::render('modules/delivery_detail', [
            'pageTitle' => 'Delivery ' . $delivery['delivery_reference'],
            'delivery'  => $delivery,
            'items'     => $items,
        ]);
    }

    public function requestWeightCorrection(Request $request, array $params): void
    {
        $user = RBAC::requireRole(['aggregator', 'finance', 'head_of_operations', 'admin']);
        try {
            $itemId = (int) $params['id'];
            $newWeight = (float) $request->post('proposed_weight', 0);
            $reason = (string) $request->post('reason', '');
            if ($newWeight <= 0) {
                throw new \RuntimeException('Proposed verified weight must be positive.');
            }
            $res = DisputeCorrectionService::requestCorrection($user, 'delivery_item', $itemId, $reason, [
                'verified_weight' => round($newWeight, 3),
            ]);
            Auth::flash('success', 'Correction request submitted (' . $res['correction_reference'] . ') for audited review.');
        } catch (Throwable $e) {
            Auth::flash('danger', $e->getMessage());
        }
        Response::redirect($request->post('return_to', '/aggregation/deliveries'));
    }
}
