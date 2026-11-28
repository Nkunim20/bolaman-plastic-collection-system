<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

class ReportService
{
    public static function getOperationalSummary(array $filters = []): array
    {
        $delWhere = ['d.delivery_status = "finalized"'];
        $delParams = [];
        self::applyDeliveryFilters($filters, $delWhere, $delParams);
        $delWhereSql = implode(' AND ', $delWhere);

        $totalVerifiedKg = (float) Database::fetchColumn(
            "SELECT COALESCE(SUM(di.verified_weight), 0)
             FROM delivery_items di
             INNER JOIN deliveries d ON d.delivery_id = di.delivery_id
             WHERE {$delWhereSql}",
            $delParams
        );

        $totalPayable = (float) Database::fetchColumn(
            "SELECT COALESCE(SUM(di.calculated_value), 0)
             FROM delivery_items di
             INNER JOIN deliveries d ON d.delivery_id = di.delivery_id
             WHERE {$delWhereSql}",
            $delParams
        );

        $byCategory = Database::fetchAll(
            "SELECT pc.category_code, pc.category_name, pc.unit_of_measurement,
                    COUNT(DISTINCT d.delivery_id) AS deliveries_count,
                    COALESCE(SUM(di.verified_weight), 0) AS total_weight,
                    COALESCE(SUM(di.calculated_value), 0) AS total_value
             FROM delivery_items di
             INNER JOIN deliveries d ON d.delivery_id = di.delivery_id
             INNER JOIN plastic_categories pc ON pc.category_id = di.category_id
             WHERE {$delWhereSql}
             GROUP BY pc.category_id, pc.category_code, pc.category_name, pc.unit_of_measurement
             ORDER BY total_weight DESC",
            $delParams
        );

        $byHousehold = Database::fetchAll(
            "SELECT h.household_id, u.full_name AS household_name, h.area,
                    COUNT(DISTINCT d.delivery_id) AS verified_deliveries,
                    COALESCE(SUM(di.verified_weight), 0) AS total_weight
             FROM delivery_items di
             INNER JOIN deliveries d ON d.delivery_id = di.delivery_id
             INNER JOIN households h ON h.household_id = d.household_id
             INNER JOIN users u ON u.user_id = h.user_id
             WHERE {$delWhereSql}
             GROUP BY h.household_id, u.full_name, h.area
             ORDER BY total_weight DESC",
            $delParams
        );

        $byCollector = Database::fetchAll(
            "SELECT c.collector_id, u.full_name AS collector_name, u.account_status, c.assigned_area,
                    COUNT(DISTINCT d.delivery_id) AS deliveries_count,
                    COALESCE(SUM(di.verified_weight), 0) AS total_weight,
                    COALESCE(SUM(di.calculated_value), 0) AS total_earned
             FROM collectors c
             INNER JOIN users u ON u.user_id = c.user_id
             LEFT JOIN deliveries d ON d.collector_id = c.collector_id AND d.delivery_status = 'finalized'
             LEFT JOIN delivery_items di ON di.delivery_id = d.delivery_id
             GROUP BY c.collector_id, u.full_name, u.account_status, c.assigned_area
             ORDER BY total_weight DESC"
        );

        $byPoint = Database::fetchAll(
            "SELECT ap.aggregation_point_id, ap.point_code, ap.name, ap.area,
                    COUNT(DISTINCT d.delivery_id) AS deliveries_count,
                    COALESCE(SUM(di.verified_weight), 0) AS total_received_weight,
                    COALESCE((SELECT SUM(ib.available_weight) FROM inventory_batches ib WHERE ib.aggregation_point_id = ap.aggregation_point_id), 0) AS current_stock_weight
             FROM aggregation_points ap
             LEFT JOIN deliveries d ON d.aggregation_point_id = ap.aggregation_point_id AND d.delivery_status = 'finalized'
             LEFT JOIN delivery_items di ON di.delivery_id = d.delivery_id
             GROUP BY ap.aggregation_point_id, ap.point_code, ap.name, ap.area
             ORDER BY total_received_weight DESC"
        );

        $requestStatusCounts = Database::fetchAll(
            'SELECT request_status, COUNT(*) AS total FROM collection_requests GROUP BY request_status ORDER BY total DESC'
        );

        $trfWhere = ['1 = 1'];
        $trfParams = [];
        if (!empty($filters['date_from'])) {
            $trfWhere[] = 'DATE(t.dispatch_date) >= ?';
            $trfParams[] = $filters['date_from'];
        }
        if (!empty($filters['date_to'])) {
            $trfWhere[] = 'DATE(t.dispatch_date) <= ?';
            $trfParams[] = $filters['date_to'];
        }
        if (!empty($filters['recycling_plant_id'])) {
            $trfWhere[] = 't.recycling_plant_id = ?';
            $trfParams[] = (int) $filters['recycling_plant_id'];
        }
        if (!empty($filters['aggregation_point_id'])) {
            $trfWhere[] = 't.aggregation_point_id = ?';
            $trfParams[] = (int) $filters['aggregation_point_id'];
        }

        $transfers = Database::fetchAll(
            'SELECT t.*, ib.batch_reference, pc.category_name, ap.name AS point_name, rp.plant_name,
                    tr.receipt_reference, tr.received_weight, tr.rejected_weight, tr.damaged_weight,
                    tr.discrepancy_weight, tr.discrepancy_notes, tr.receipt_status, tr.received_date
             FROM transfers t
             INNER JOIN inventory_batches ib ON ib.batch_id = t.batch_id
             INNER JOIN plastic_categories pc ON pc.category_id = ib.category_id
             INNER JOIN aggregation_points ap ON ap.aggregation_point_id = t.aggregation_point_id
             INNER JOIN recycling_plants rp ON rp.recycling_plant_id = t.recycling_plant_id
             LEFT JOIN transfer_receipts tr ON tr.transfer_id = t.transfer_id
             WHERE ' . implode(' AND ', $trfWhere) . '
             ORDER BY t.dispatch_date DESC',
            $trfParams
        );

        $discrepancies = array_values(array_filter($transfers, static function (array $t): bool {
            return $t['receipt_reference'] !== null
                && (abs((float) ($t['discrepancy_weight'] ?? 0)) > 0.009
                    || (float) ($t['rejected_weight'] ?? 0) > 0
                    || (float) ($t['damaged_weight'] ?? 0) > 0);
        }));

        $incentiveSummary = Database::fetchAll(
            'SELECT ip.programme_name, ip.programme_status, ip.reward_type_label,
                    COUNT(hi.incentive_id) AS transactions_count,
                    COALESCE(SUM(CASE WHEN hi.incentive_status IN ("approved","issued") THEN hi.amount_or_points ELSE 0 END), 0) AS approved_total
             FROM incentive_programmes ip
             LEFT JOIN household_incentives hi ON hi.programme_id = ip.programme_id
             GROUP BY ip.programme_id, ip.programme_name, ip.programme_status, ip.reward_type_label'
        );

        return [
            'total_verified_kg'     => $totalVerifiedKg,
            'total_payable'         => $totalPayable,
            'by_category'           => $byCategory,
            'by_household'          => $byHousehold,
            'by_collector'          => $byCollector,
            'by_point'              => $byPoint,
            'request_status_counts' => $requestStatusCounts,
            'transfers'             => $transfers,
            'transfer_discrepancies'=> $discrepancies,
            'incentive_summary'     => $incentiveSummary,
        ];
    }

    public static function getFinancialSummary(array $filters = []): array
    {
        $payWhere = ['1 = 1'];
        $payParams = [];
        if (!empty($filters['date_from'])) {
            $payWhere[] = 'DATE(p.created_at) >= ?';
            $payParams[] = $filters['date_from'];
        }
        if (!empty($filters['date_to'])) {
            $payWhere[] = 'DATE(p.created_at) <= ?';
            $payParams[] = $filters['date_to'];
        }
        if (!empty($filters['collector_id'])) {
            $payWhere[] = 'p.collector_id = ?';
            $payParams[] = (int) $filters['collector_id'];
        }

        $payments = Database::fetchAll(
            'SELECT p.*, u.full_name AS collector_name, u.account_status AS collector_account_status,
                    rec.full_name AS recorded_by_name, app.full_name AS approved_by_name
             FROM payments p
             INNER JOIN collectors c ON c.collector_id = p.collector_id
             INNER JOIN users u ON u.user_id = c.user_id
             LEFT JOIN users rec ON rec.user_id = p.recorded_by
             LEFT JOIN users app ON app.user_id = p.approved_by
             WHERE ' . implode(' AND ', $payWhere) . '
             ORDER BY p.created_at DESC',
            $payParams
        );

        $unpaidItems = PaymentService::getUnpaidDeliveryItems(!empty($filters['collector_id']) ? (int) $filters['collector_id'] : null);
        $outstandingTotal = array_sum(array_map(static fn($i) => (float) $i['remaining_payable'], $unpaidItems));

        $totalsByStatus = [];
        foreach ($payments as $p) {
            $st = $p['payment_status'];
            $totalsByStatus[$st] = ($totalsByStatus[$st] ?? 0.0) + (float) $p['amount'];
        }

        // Incoming Revenue from Recycling Plants (Who Pays Bolaman)
        $invWhere = ['1 = 1'];
        $invParams = [];
        if (!empty($filters['date_from'])) {
            $invWhere[] = 'DATE(pi.created_at) >= ?';
            $invParams[] = $filters['date_from'];
        }
        if (!empty($filters['date_to'])) {
            $invWhere[] = 'DATE(pi.created_at) <= ?';
            $invParams[] = $filters['date_to'];
        }
        if (!empty($filters['recycling_plant_id'])) {
            $invWhere[] = 'pi.recycling_plant_id = ?';
            $invParams[] = (int) $filters['recycling_plant_id'];
        }

        $plantInvoices = Database::fetchAll(
            'SELECT pi.*, rp.plant_name, pc.category_code, pc.category_name,
                    t.transfer_reference, tr.receipt_reference, rec.full_name AS recorded_by_name
             FROM plant_invoices pi
             INNER JOIN recycling_plants rp ON rp.recycling_plant_id = pi.recycling_plant_id
             INNER JOIN plastic_categories pc ON pc.category_id = pi.category_id
             INNER JOIN transfers t ON t.transfer_id = pi.transfer_id
             INNER JOIN transfer_receipts tr ON tr.receipt_id = pi.receipt_id
             LEFT JOIN users rec ON rec.user_id = pi.recorded_by
             WHERE ' . implode(' AND ', $invWhere) . '
             ORDER BY FIELD(pi.invoice_status, "unpaid","partially_paid","disputed","paid","cancelled"), pi.created_at DESC',
            $invParams
        );

        $plantBilledTotal = 0.0;
        $plantReceivedTotal = 0.0;
        foreach ($plantInvoices as $pi) {
            if ($pi['invoice_status'] !== 'cancelled') {
                $plantBilledTotal += (float) $pi['amount_due'];
                $plantReceivedTotal += (float) $pi['amount_paid'];
            }
        }
        $plantReceivableTotal = max(0.0, round($plantBilledTotal - $plantReceivedTotal, 2));
        $paidTotal = round($totalsByStatus['paid'] ?? 0.0, 2);

        return [
            'payments'              => $payments,
            'unpaid_items'          => $unpaidItems,
            'outstanding_total'     => round($outstandingTotal, 2),
            'totals_by_status'      => $totalsByStatus,
            'paid_total'            => $paidTotal,
            'disputed_total'        => round($totalsByStatus['disputed'] ?? 0.0, 2),
            'processing_total'      => round(($totalsByStatus['processing'] ?? 0.0) + ($totalsByStatus['approved'] ?? 0.0), 2),
            'pending_total'         => round($totalsByStatus['pending_review'] ?? 0.0, 2),
            'plant_invoices'        => $plantInvoices,
            'plant_billed_total'    => round($plantBilledTotal, 2),
            'plant_received_total'  => round($plantReceivedTotal, 2),
            'plant_receivable_total'=> $plantReceivableTotal,
            'bolaman_cash_margin'   => round($plantReceivedTotal - $paidTotal, 2),
            'bolaman_billed_margin' => round($plantBilledTotal - ($paidTotal + $outstandingTotal), 2),
        ];
    }

    /**
     * Full plastic movement traceability from Household -> Collection -> Delivery -> Payment -> Batch -> Transfer -> Plant Receipt.
     */
    public static function getTraceabilityLedger(array $filters = []): array
    {
        $where = ['1 = 1'];
        $params = [];
        self::applyDeliveryFilters($filters, $where, $params);

        return Database::fetchAll(
            'SELECT di.delivery_item_id, di.verified_weight, di.unit_of_measurement, di.applied_rate_per_unit, di.currency, di.calculated_value,
                    pc.category_code, pc.category_name,
                    d.delivery_id, d.delivery_reference, d.delivery_date, d.delivery_status,
                    ap.name AS aggregation_point_name,
                    cu.full_name AS collector_name, cu.account_status AS collector_status,
                    hu.full_name AS household_name,
                    cr.request_reference, col.collection_reference,
                    GROUP_CONCAT(DISTINCT p.payment_reference SEPARATOR ", ") AS payment_references,
                    GROUP_CONCAT(DISTINCT p.payment_status SEPARATOR ", ") AS payment_statuses,
                    GROUP_CONCAT(DISTINCT ib.batch_reference SEPARATOR ", ") AS batch_references,
                    GROUP_CONCAT(DISTINCT t.transfer_reference SEPARATOR ", ") AS transfer_references,
                    GROUP_CONCAT(DISTINCT rp.plant_name SEPARATOR ", ") AS recycling_plants,
                    GROUP_CONCAT(DISTINCT tr.receipt_reference SEPARATOR ", ") AS receipt_references,
                    GROUP_CONCAT(DISTINCT tr.receipt_status SEPARATOR ", ") AS receipt_statuses
             FROM delivery_items di
             INNER JOIN deliveries d ON d.delivery_id = di.delivery_id
             INNER JOIN plastic_categories pc ON pc.category_id = di.category_id
             INNER JOIN aggregation_points ap ON ap.aggregation_point_id = d.aggregation_point_id
             INNER JOIN collectors c ON c.collector_id = d.collector_id
             INNER JOIN users cu ON cu.user_id = c.user_id
             LEFT JOIN collections col ON col.collection_id = d.collection_id
             LEFT JOIN collection_requests cr ON cr.request_id = col.request_id
             LEFT JOIN households h ON h.household_id = COALESCE(d.household_id, col.household_id)
             LEFT JOIN users hu ON hu.user_id = h.user_id
             LEFT JOIN payment_delivery_items pdi ON pdi.delivery_item_id = di.delivery_item_id
             LEFT JOIN payments p ON p.payment_id = pdi.payment_id
             LEFT JOIN batch_delivery_items bdi ON bdi.delivery_item_id = di.delivery_item_id
             LEFT JOIN inventory_batches ib ON ib.batch_id = bdi.batch_id
             LEFT JOIN transfers t ON t.batch_id = ib.batch_id
             LEFT JOIN recycling_plants rp ON rp.recycling_plant_id = t.recycling_plant_id
             LEFT JOIN transfer_receipts tr ON tr.transfer_id = t.transfer_id
             WHERE ' . implode(' AND ', $where) . '
             GROUP BY di.delivery_item_id
             ORDER BY d.delivery_date DESC, di.delivery_item_id DESC',
            $params
        );
    }

    private static function applyDeliveryFilters(array $filters, array &$where, array &$params): void
    {
        if (!empty($filters['date_from'])) {
            $where[] = 'DATE(d.delivery_date) >= ?';
            $params[] = $filters['date_from'];
        }
        if (!empty($filters['date_to'])) {
            $where[] = 'DATE(d.delivery_date) <= ?';
            $params[] = $filters['date_to'];
        }
        if (!empty($filters['category_id'])) {
            $where[] = 'di.category_id = ?';
            $params[] = (int) $filters['category_id'];
        }
        if (!empty($filters['collector_id'])) {
            $where[] = 'd.collector_id = ?';
            $params[] = (int) $filters['collector_id'];
        }
        if (!empty($filters['household_id'])) {
            $where[] = 'd.household_id = ?';
            $params[] = (int) $filters['household_id'];
        }
        if (!empty($filters['aggregation_point_id'])) {
            $where[] = 'd.aggregation_point_id = ?';
            $params[] = (int) $filters['aggregation_point_id'];
        }
    }
}
