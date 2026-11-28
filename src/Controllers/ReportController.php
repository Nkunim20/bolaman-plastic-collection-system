<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\RBAC;
use App\Core\Request;
use App\Core\Response;
use App\Services\ReportService;

class ReportController
{
    public function index(Request $request): void
    {
        $user = RBAC::requireRole(['head_of_operations', 'admin', 'finance', 'aggregator']);

        $filters = [
            'date_from'            => $request->query('date_from'),
            'date_to'              => $request->query('date_to'),
            'category_id'          => $request->query('category_id'),
            'collector_id'         => $request->query('collector_id'),
            'household_id'         => $request->query('household_id'),
            'aggregation_point_id' => $request->query('aggregation_point_id'),
            'recycling_plant_id'   => $request->query('recycling_plant_id'),
        ];

        // Scope aggregator reports strictly to their assigned points
        if ($user['role_name'] === 'aggregator') {
            $pts = RBAC::assignedAggregationPointIds((int) $user['aggregator_id']);
            if (!empty($pts) && (empty($filters['aggregation_point_id']) || !in_array((int) $filters['aggregation_point_id'], $pts, true))) {
                $filters['aggregation_point_id'] = (string) $pts[0];
            }
        }

        $opsReport = ReportService::getOperationalSummary($filters);
        $finReport = in_array($user['role_name'], ['finance', 'head_of_operations', 'admin'], true)
            ? ReportService::getFinancialSummary($filters)
            : null;
        $traceability = ReportService::getTraceabilityLedger($filters);

        if ($request->query('export') === 'csv') {
            $headers = ['Delivery Ref', 'Date', 'Household', 'Collector', 'Aggregation Point', 'Category', 'Verified Weight (kg)', 'Rate', 'Value', 'Payment Ref', 'Batch Ref', 'Transfer Ref', 'Recycling Plant', 'Receipt Ref', 'Receipt Status'];
            $rows = [];
            foreach ($traceability as $r) {
                $rows[] = [
                    $r['delivery_reference'],
                    $r['delivery_date'],
                    $r['household_name'] ?: 'Walk-in / Unspecified',
                    $r['collector_name'],
                    $r['aggregation_point_name'],
                    $r['category_name'],
                    $r['verified_weight'],
                    $r['currency'] . ' ' . $r['applied_rate_per_unit'],
                    $r['currency'] . ' ' . $r['calculated_value'],
                    $r['payment_references'] ?: 'Unpaid',
                    $r['batch_references'] ?: 'Unbatched',
                    $r['transfer_references'] ?: 'Not Dispatched',
                    $r['recycling_plants'] ?: '—',
                    $r['receipt_references'] ?: '—',
                    $r['receipt_statuses'] ?: '—',
                ];
            }
            Response::csv('bolaman_traceability_report_' . date('Ymd') . '.csv', $headers, $rows);
        }

        Response::render('modules/reports', [
            'pageTitle'    => 'Operational, Financial & Traceability Reports',
            'filters'      => $filters,
            'opsReport'    => $opsReport,
            'finReport'    => $finReport,
            'traceability' => $traceability,
            'categories'   => Database::fetchAll('SELECT category_id, category_name FROM plastic_categories ORDER BY category_name'),
            'collectors'   => Database::fetchAll('SELECT c.collector_id, u.full_name, u.account_status FROM collectors c INNER JOIN users u ON u.user_id = c.user_id ORDER BY u.full_name'),
            'households'   => Database::fetchAll('SELECT h.household_id, u.full_name FROM households h INNER JOIN users u ON u.user_id = h.user_id ORDER BY u.full_name'),
            'points'       => Database::fetchAll('SELECT aggregation_point_id, name FROM aggregation_points ORDER BY name'),
            'plants'       => Database::fetchAll('SELECT recycling_plant_id, plant_name FROM recycling_plants ORDER BY plant_name'),
        ]);
    }
}
