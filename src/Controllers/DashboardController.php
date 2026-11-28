<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\RBAC;
use App\Core\Request;
use App\Core\Response;
use App\Services\AuditService;
use App\Services\IncentiveService;
use App\Services\NotificationService;
use App\Services\PaymentService;
use App\Services\PricingService;
use App\Services\ReportService;

class DashboardController
{
    public function index(Request $request): void
    {
        $user = RBAC::requireAuth();
        $notifications = NotificationService::forUser((int) $user['user_id'], 8);

        match ($user['role_name']) {
            'household'          => $this->householdDashboard($user, $notifications),
            'collector'          => $this->collectorDashboard($user, $notifications),
            'aggregator'         => $this->aggregatorDashboard($user, $notifications),
            'recycling_plant'    => $this->plantDashboard($user, $notifications),
            'finance'            => $this->financeDashboard($user, $notifications),
            'head_of_operations' => $this->opsDashboard($user, $notifications),
            'admin'              => $this->adminDashboard($user, $notifications),
            default              => Response::forbidden(),
        };
    }

    private function householdDashboard(array $user, array $notifications): void
    {
        $hhId = (int) $user['household_id'];
        $household = Database::fetch('SELECT * FROM households WHERE household_id = ?', [$hhId]);

        $activeRequests = Database::fetchAll(
            'SELECT cr.*, u.full_name AS collector_name, u.phone AS collector_phone, c.assigned_area AS collector_area
             FROM collection_requests cr
             LEFT JOIN collectors c ON c.collector_id = cr.assigned_collector_id
             LEFT JOIN users u ON u.user_id = c.user_id
             WHERE cr.household_id = ? AND cr.request_status NOT IN ("delivered","cancelled")
             ORDER BY cr.created_at DESC',
            [$hhId]
        );

        $history = Database::fetchAll(
            'SELECT cr.*, col.collection_reference, col.collection_date,
                    d.delivery_reference, d.delivery_status,
                    COALESCE((SELECT SUM(di.verified_weight) FROM delivery_items di WHERE di.delivery_id = d.delivery_id), 0) AS verified_kg
             FROM collection_requests cr
             LEFT JOIN collections col ON col.request_id = cr.request_id
             LEFT JOIN deliveries d ON d.collection_id = col.collection_id
             WHERE cr.household_id = ?
             ORDER BY cr.created_at DESC LIMIT 10',
            [$hhId]
        );

        $verifiedTotalKg = (float) Database::fetchColumn(
            'SELECT COALESCE(SUM(di.verified_weight), 0)
             FROM delivery_items di
             INNER JOIN deliveries d ON d.delivery_id = di.delivery_id
             WHERE d.household_id = ? AND d.delivery_status = "finalized"',
            [$hhId]
        );

        $availableCollectors = Database::fetchAll(
            'SELECT u.full_name, c.assigned_area, c.availability_status, c.availability_notes
             FROM collectors c INNER JOIN users u ON u.user_id = c.user_id
             WHERE u.account_status = "active" AND c.availability_status = "available"
             ORDER BY c.assigned_area ASC'
        );

        $guidelines = Database::fetchAll('SELECT * FROM separation_guidelines WHERE is_active = 1 ORDER BY display_order ASC LIMIT 4');
        $activeProgramme = IncentiveService::getActiveProgramme();
        $incentiveBalance = 0.0;
        $incentiveHistory = [];
        if ($activeProgramme) {
            $incentiveBalance = (float) Database::fetchColumn(
                'SELECT COALESCE(SUM(amount_or_points), 0) FROM household_incentives WHERE household_id = ? AND incentive_status IN ("approved","issued")',
                [$hhId]
            );
            $incentiveHistory = Database::fetchAll(
                'SELECT hi.*, ip.programme_name FROM household_incentives hi
                 INNER JOIN incentive_programmes ip ON ip.programme_id = hi.programme_id
                 WHERE hi.household_id = ? ORDER BY hi.created_at DESC LIMIT 5',
                [$hhId]
            );
        }

        $showRates = (bool) Database::getSetting('show_rates_to_households', false);
        $rates = $showRates ? PricingService::getCurrentActiveRates() : [];

        Response::render('dashboards/household', [
            'pageTitle'           => 'Household Dashboard',
            'household'           => $household,
            'activeRequests'      => $activeRequests,
            'history'             => $history,
            'verifiedTotalKg'     => $verifiedTotalKg,
            'availableCollectors' => $availableCollectors,
            'guidelines'          => $guidelines,
            'activeProgramme'     => $activeProgramme,
            'incentiveBalance'    => $incentiveBalance,
            'incentiveHistory'    => $incentiveHistory,
            'showRates'           => $showRates,
            'rates'               => $rates,
            'notifications'       => $notifications,
        ]);
    }

    private function collectorDashboard(array $user, array $notifications): void
    {
        $colId = (int) $user['collector_id'];
        $collector = Database::fetch(
            'SELECT c.*, ap.name AS default_point_name, ap.address AS default_point_address
             FROM collectors c LEFT JOIN aggregation_points ap ON ap.aggregation_point_id = c.default_aggregation_point_id
             WHERE c.collector_id = ?',
            [$colId]
        );

        $assignedRequests = Database::fetchAll(
            'SELECT cr.*, u.full_name AS household_name, h.area, h.additional_location_details
             FROM collection_requests cr
             INNER JOIN households h ON h.household_id = cr.household_id
             INNER JOIN users u ON u.user_id = h.user_id
             WHERE cr.assigned_collector_id = ? AND cr.request_status NOT IN ("delivered","cancelled")
             ORDER BY COALESCE(cr.scheduled_date, cr.preferred_date) ASC',
            [$colId]
        );

        $recentDeliveries = Database::fetchAll(
            'SELECT d.*, ap.name AS point_name,
                    COALESCE((SELECT SUM(di.verified_weight) FROM delivery_items di WHERE di.delivery_id = d.delivery_id), 0) AS total_weight,
                    COALESCE((SELECT SUM(di.calculated_value) FROM delivery_items di WHERE di.delivery_id = d.delivery_id), 0) AS total_value
             FROM deliveries d
             INNER JOIN aggregation_points ap ON ap.aggregation_point_id = d.aggregation_point_id
             WHERE d.collector_id = ?
             ORDER BY d.delivery_date DESC LIMIT 8',
            [$colId]
        );

        $unpaidItems = PaymentService::getUnpaidDeliveryItems($colId);
        $outstandingAmount = array_sum(array_map(static fn($i) => (float) $i['remaining_payable'], $unpaidItems));

        $paidTotal = (float) Database::fetchColumn(
            'SELECT COALESCE(SUM(amount), 0) FROM payments WHERE collector_id = ? AND payment_status = "paid"',
            [$colId]
        );
        $disputedCount = (int) Database::fetchColumn(
            'SELECT COUNT(*) FROM payment_disputes WHERE raised_by = ? AND dispute_status IN ("open","under_review")',
            [$user['user_id']]
        );
        $verifiedTotalKg = (float) Database::fetchColumn(
            'SELECT COALESCE(SUM(di.verified_weight), 0) FROM delivery_items di INNER JOIN deliveries d ON d.delivery_id = di.delivery_id WHERE d.collector_id = ? AND d.delivery_status = "finalized"',
            [$colId]
        );

        Response::render('dashboards/collector', [
            'pageTitle'         => 'Collector Dashboard',
            'collector'         => $collector,
            'assignedRequests'  => $assignedRequests,
            'recentDeliveries'  => $recentDeliveries,
            'outstandingAmount' => $outstandingAmount,
            'paidTotal'         => $paidTotal,
            'disputedCount'     => $disputedCount,
            'verifiedTotalKg'   => $verifiedTotalKg,
            'rates'             => PricingService::getCurrentActiveRates(),
            'notifications'     => $notifications,
        ]);
    }

    private function aggregatorDashboard(array $user, array $notifications): void
    {
        $aggId = (int) $user['aggregator_id'];
        $pointIds = RBAC::assignedAggregationPointIds($aggId);

        $assignedPoints = empty($pointIds) ? [] : Database::fetchAll(
            'SELECT * FROM aggregation_points WHERE aggregation_point_id IN (' . implode(',', array_fill(0, count($pointIds), '?')) . ')',
            $pointIds
        );

        $expectedCollections = Database::fetchAll(
            'SELECT col.*, cr.request_reference, cu.full_name AS collector_name, hu.full_name AS household_name,
                    c.default_aggregation_point_id, ap.name AS default_point_name
             FROM collections col
             INNER JOIN collection_requests cr ON cr.request_id = col.request_id
             INNER JOIN collectors c ON c.collector_id = col.collector_id
             INNER JOIN users cu ON cu.user_id = c.user_id
             INNER JOIN households h ON h.household_id = col.household_id
             INNER JOIN users hu ON hu.user_id = h.user_id
             LEFT JOIN aggregation_points ap ON ap.aggregation_point_id = c.default_aggregation_point_id
             WHERE col.collection_status = "collected"
             ORDER BY col.collection_date DESC LIMIT 12'
        );

        $recentDeliveries = empty($pointIds) ? [] : Database::fetchAll(
            'SELECT d.*, ap.name AS point_name, cu.full_name AS collector_name,
                    COALESCE((SELECT SUM(di.verified_weight) FROM delivery_items di WHERE di.delivery_id = d.delivery_id), 0) AS total_weight,
                    COALESCE((SELECT SUM(di.calculated_value) FROM delivery_items di WHERE di.delivery_id = d.delivery_id), 0) AS total_value
             FROM deliveries d
             INNER JOIN aggregation_points ap ON ap.aggregation_point_id = d.aggregation_point_id
             INNER JOIN collectors c ON c.collector_id = d.collector_id
             INNER JOIN users cu ON cu.user_id = c.user_id
             WHERE d.aggregation_point_id IN (' . implode(',', array_fill(0, count($pointIds), '?')) . ')
             ORDER BY d.delivery_date DESC LIMIT 10',
            $pointIds
        );

        $inventoryByCat = empty($pointIds) ? [] : Database::fetchAll(
            'SELECT pc.category_code, pc.category_name, SUM(ib.available_weight) AS available_kg, COUNT(*) AS batch_count
             FROM inventory_batches ib
             INNER JOIN plastic_categories pc ON pc.category_id = ib.category_id
             WHERE ib.aggregation_point_id IN (' . implode(',', array_fill(0, count($pointIds), '?')) . ')
               AND ib.available_weight > 0
             GROUP BY pc.category_id, pc.category_code, pc.category_name',
            $pointIds
        );

        $readyBatches = empty($pointIds) ? [] : Database::fetchAll(
            'SELECT ib.*, ap.name AS point_name, pc.category_name
             FROM inventory_batches ib
             INNER JOIN aggregation_points ap ON ap.aggregation_point_id = ib.aggregation_point_id
             INNER JOIN plastic_categories pc ON pc.category_id = ib.category_id
             WHERE ib.aggregation_point_id IN (' . implode(',', array_fill(0, count($pointIds), '?')) . ')
               AND ib.available_weight > 0
             ORDER BY ib.created_at DESC LIMIT 8',
            $pointIds
        );

        $pendingTransfers = empty($pointIds) ? [] : Database::fetchAll(
            'SELECT t.*, rp.plant_name, ib.batch_reference, tr.discrepancy_weight, tr.receipt_status
             FROM transfers t
             INNER JOIN recycling_plants rp ON rp.recycling_plant_id = t.recycling_plant_id
             INNER JOIN inventory_batches ib ON ib.batch_id = t.batch_id
             LEFT JOIN transfer_receipts tr ON tr.transfer_id = t.transfer_id
             WHERE t.aggregation_point_id IN (' . implode(',', array_fill(0, count($pointIds), '?')) . ')
             ORDER BY t.dispatch_date DESC LIMIT 8',
            $pointIds
        );

        Response::render('dashboards/aggregator', [
            'pageTitle'           => 'Aggregator Dashboard',
            'assignedPoints'      => $assignedPoints,
            'expectedCollections' => $expectedCollections,
            'recentDeliveries'    => $recentDeliveries,
            'inventoryByCat'      => $inventoryByCat,
            'readyBatches'        => $readyBatches,
            'pendingTransfers'    => $pendingTransfers,
            'notifications'       => $notifications,
        ]);
    }

    private function plantDashboard(array $user, array $notifications): void
    {
        $plantId = (int) $user['recycling_plant_id'];
        $plant = Database::fetch('SELECT * FROM recycling_plants WHERE recycling_plant_id = ?', [$plantId]);

        $transfers = Database::fetchAll(
            'SELECT t.*, ib.batch_reference, pc.category_name, ap.name AS point_name,
                    tr.receipt_reference, tr.received_weight, tr.rejected_weight, tr.damaged_weight,
                    tr.discrepancy_weight, tr.receipt_status, tr.received_date
             FROM transfers t
             INNER JOIN inventory_batches ib ON ib.batch_id = t.batch_id
             INNER JOIN plastic_categories pc ON pc.category_id = ib.category_id
             INNER JOIN aggregation_points ap ON ap.aggregation_point_id = t.aggregation_point_id
             LEFT JOIN transfer_receipts tr ON tr.transfer_id = t.transfer_id
             WHERE t.recycling_plant_id = ?
             ORDER BY t.dispatch_date DESC',
            [$plantId]
        );

        $pendingConfirm = array_values(array_filter($transfers, static fn($t) => $t['transfer_status'] === 'dispatched'));
        $discrepancies = array_values(array_filter($transfers, static fn($t) => $t['receipt_reference'] !== null && (abs((float) $t['discrepancy_weight']) > 0.009 || (float) $t['rejected_weight'] > 0)));
        $totalReceivedKg = array_sum(array_map(static fn($t) => (float) ($t['received_weight'] ?? 0), $transfers));

        Response::render('dashboards/plant', [
            'pageTitle'       => 'Recycling Plant Dashboard',
            'plant'           => $plant,
            'transfers'       => $transfers,
            'pendingConfirm'  => $pendingConfirm,
            'discrepancies'   => $discrepancies,
            'totalReceivedKg' => $totalReceivedKg,
            'notifications'   => $notifications,
        ]);
    }

    private function financeDashboard(array $user, array $notifications): void
    {
        $summary = ReportService::getFinancialSummary();
        $approvedIncentives = \App\Services\IncentiveService::getTransactions(['approved'], 15);
        $openDisputes = Database::fetchAll(
            'SELECT pd.*, u.full_name AS raised_by_name, p.payment_reference, d.delivery_reference
             FROM payment_disputes pd
             INNER JOIN users u ON u.user_id = pd.raised_by
             LEFT JOIN payments p ON p.payment_id = pd.payment_id
             LEFT JOIN deliveries d ON d.delivery_id = pd.delivery_id
             WHERE pd.dispute_status IN ("open","under_review")
             ORDER BY pd.created_at DESC LIMIT 8'
        );

        Response::render('dashboards/finance', [
            'pageTitle'          => 'Finance Dashboard',
            'summary'            => $summary,
            'approvedIncentives' => $approvedIncentives,
            'openDisputes'       => $openDisputes,
            'notifications'      => $notifications,
        ]);
    }

    private function opsDashboard(array $user, array $notifications): void
    {
        $stats = [
            'households'       => (int) Database::fetchColumn('SELECT COUNT(*) FROM households'),
            'active_collectors'=> (int) Database::fetchColumn('SELECT COUNT(*) FROM collectors c INNER JOIN users u ON u.user_id = c.user_id WHERE u.account_status = "active"'),
            'pending_requests' => (int) Database::fetchColumn('SELECT COUNT(*) FROM collection_requests WHERE request_status = "pending"'),
            'in_progress'      => (int) Database::fetchColumn('SELECT COUNT(*) FROM collection_requests WHERE request_status IN ("assigned","accepted","scheduled","on_the_way")'),
            'completed_cols'   => (int) Database::fetchColumn('SELECT COUNT(*) FROM collections'),
            'finalized_dels'   => (int) Database::fetchColumn('SELECT COUNT(*) FROM deliveries WHERE delivery_status = "finalized"'),
            'open_complaints'  => (int) Database::fetchColumn('SELECT COUNT(*) FROM operational_complaints WHERE complaint_status IN ("open","under_review")'),
            'open_disputes'    => (int) Database::fetchColumn('SELECT COUNT(*) FROM payment_disputes WHERE dispute_status IN ("open","under_review")'),
        ];

        $opsReport = ReportService::getOperationalSummary();
        $collectors = Database::fetchAll(
            'SELECT c.*, u.full_name, u.phone, u.account_status, ap.name AS default_point_name
             FROM collectors c
             INNER JOIN users u ON u.user_id = c.user_id
             LEFT JOIN aggregation_points ap ON ap.aggregation_point_id = c.default_aggregation_point_id
             ORDER BY u.full_name ASC'
        );
        $pendingRequests = Database::fetchAll(
            'SELECT cr.*, u.full_name AS household_name, h.area
             FROM collection_requests cr
             INNER JOIN households h ON h.household_id = cr.household_id
             INNER JOIN users u ON u.user_id = h.user_id
             WHERE cr.request_status = "pending"
             ORDER BY cr.created_at ASC LIMIT 8'
        );

        Response::render('dashboards/ops', [
            'pageTitle'       => 'Head of Operations Dashboard',
            'stats'           => $stats,
            'opsReport'       => $opsReport,
            'collectors'      => $collectors,
            'pendingRequests' => $pendingRequests,
            'notifications'   => $notifications,
        ]);
    }

    private function adminDashboard(array $user, array $notifications): void
    {
        $usersByRole = Database::fetchAll(
            'SELECT r.display_name, r.role_name, COUNT(u.user_id) AS total,
                    SUM(CASE WHEN u.account_status = "active" THEN 1 ELSE 0 END) AS active_count
             FROM roles r LEFT JOIN users u ON u.role_id = r.role_id
             GROUP BY r.role_id, r.display_name, r.role_name
             ORDER BY r.role_id ASC'
        );
        $statusSummary = Database::fetchAll('SELECT account_status, COUNT(*) AS total FROM users GROUP BY account_status');
        $recentLogs = AuditService::listLogs([], 15, 0);
        $pendingCorrections = (int) Database::fetchColumn('SELECT COUNT(*) FROM correction_requests WHERE status = "pending"');
        $dbVersion = (string) Database::fetchColumn('SELECT VERSION()');

        Response::render('dashboards/admin', [
            'pageTitle'          => 'System Administrator Dashboard',
            'usersByRole'        => $usersByRole,
            'statusSummary'      => $statusSummary,
            'recentLogs'         => $recentLogs,
            'pendingCorrections' => $pendingCorrections,
            'phpVersion'         => PHP_VERSION,
            'dbVersion'          => $dbVersion,
            'notifications'      => $notifications,
        ]);
    }
}
