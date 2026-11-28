<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\RBAC;
use App\Core\Request;
use App\Core\Response;
use App\Services\InventoryTransferService;
use Throwable;

class TransferController
{
    public function inventory(Request $request): void
    {
        $user = RBAC::requireRole(['aggregator', 'head_of_operations', 'admin']);
        $isAgg = $user['role_name'] === 'aggregator';

        $pointIds = $isAgg
            ? RBAC::assignedAggregationPointIds((int) $user['aggregator_id'])
            : array_map('intval', array_column(Database::fetchAll('SELECT aggregation_point_id FROM aggregation_points'), 'aggregation_point_id'));

        $assignedPoints = empty($pointIds) ? [] : Database::fetchAll(
            'SELECT * FROM aggregation_points WHERE aggregation_point_id IN (' . implode(',', array_fill(0, count($pointIds), '?')) . ') ORDER BY name ASC',
            $pointIds
        );

        $unbatchedItems = InventoryTransferService::getUnbatchedDeliveryItems($pointIds);

        $batches = empty($pointIds) ? [] : Database::fetchAll(
            'SELECT ib.*, ap.name AS point_name, pc.category_code, pc.category_name, u.full_name AS created_by_name
             FROM inventory_batches ib
             INNER JOIN aggregation_points ap ON ap.aggregation_point_id = ib.aggregation_point_id
             INNER JOIN plastic_categories pc ON pc.category_id = ib.category_id
             LEFT JOIN users u ON u.user_id = ib.created_by
             WHERE ib.aggregation_point_id IN (' . implode(',', array_fill(0, count($pointIds), '?')) . ')
             ORDER BY ib.created_at DESC',
            $pointIds
        );

        $transfers = empty($pointIds) ? [] : Database::fetchAll(
            'SELECT t.*, ib.batch_reference, pc.category_name, ap.name AS point_name, rp.plant_name,
                    tr.receipt_reference, tr.received_weight, tr.rejected_weight, tr.damaged_weight,
                    tr.discrepancy_weight, tr.discrepancy_notes, tr.receipt_status, tr.received_date
             FROM transfers t
             INNER JOIN inventory_batches ib ON ib.batch_id = t.batch_id
             INNER JOIN plastic_categories pc ON pc.category_id = ib.category_id
             INNER JOIN aggregation_points ap ON ap.aggregation_point_id = t.aggregation_point_id
             INNER JOIN recycling_plants rp ON rp.recycling_plant_id = t.recycling_plant_id
             LEFT JOIN transfer_receipts tr ON tr.transfer_id = t.transfer_id
             WHERE t.aggregation_point_id IN (' . implode(',', array_fill(0, count($pointIds), '?')) . ')
             ORDER BY t.dispatch_date DESC',
            $pointIds
        );

        $plants = Database::fetchAll('SELECT * FROM recycling_plants WHERE status = "active" ORDER BY plant_name ASC');
        $categories = Database::fetchAll('SELECT * FROM plastic_categories WHERE status = "active" ORDER BY category_name ASC');

        Response::render('modules/inventory_transfers', [
            'pageTitle'      => 'Aggregation Inventory & Plant Transfers',
            'assignedPoints' => $assignedPoints,
            'unbatchedItems' => $unbatchedItems,
            'batches'        => $batches,
            'transfers'      => $transfers,
            'plants'         => $plants,
            'categories'     => $categories,
            'canCreateBatch' => $isAgg,
        ]);
    }

    public function createBatch(Request $request): void
    {
        $user = RBAC::requireRole('aggregator');
        try {
            $res = InventoryTransferService::createBatch($user, $request->post);
            Auth::flash('success', sprintf('Inventory batch %s created with %.2f kg available stock.', $res['batch_reference'], $res['available_weight']));
        } catch (Throwable $e) {
            Auth::flash('danger', $e->getMessage());
        }
        Response::redirect('/inventory');
    }

    public function dispatchTransfer(Request $request): void
    {
        $user = RBAC::requireRole(['aggregator', 'head_of_operations', 'admin']);
        try {
            $res = InventoryTransferService::dispatchTransfer($user, $request->post);
            Auth::flash('success', sprintf(
                'Transfer %s dispatched (%.2f kg). Remaining batch stock: %.2f kg.',
                $res['transfer_reference'],
                $res['dispatched_weight'],
                $res['remaining_stock']
            ));
        } catch (Throwable $e) {
            Auth::flash('danger', $e->getMessage());
        }
        Response::redirect('/inventory');
    }

    public function plantTransfers(Request $request): void
    {
        $user = RBAC::requireRole('recycling_plant');
        $plantId = (int) $user['recycling_plant_id'];

        $transfers = Database::fetchAll(
            'SELECT t.*, ib.batch_reference, pc.category_code, pc.category_name, ap.name AS point_name, ap.address AS point_address,
                    du.full_name AS dispatched_by_name,
                    tr.receipt_id, tr.receipt_reference, tr.received_weight, tr.rejected_weight, tr.damaged_weight,
                    tr.discrepancy_weight, tr.discrepancy_notes, tr.receipt_status, tr.received_date,
                    pi.invoice_reference, pi.applied_sale_rate, pi.amount_due, pi.amount_paid, pi.invoice_status, pi.currency AS invoice_currency
             FROM transfers t
             INNER JOIN inventory_batches ib ON ib.batch_id = t.batch_id
             INNER JOIN plastic_categories pc ON pc.category_id = ib.category_id
             INNER JOIN aggregation_points ap ON ap.aggregation_point_id = t.aggregation_point_id
             LEFT JOIN users du ON du.user_id = t.dispatched_by
             LEFT JOIN transfer_receipts tr ON tr.transfer_id = t.transfer_id
             LEFT JOIN plant_invoices pi ON pi.transfer_id = t.transfer_id
             WHERE t.recycling_plant_id = ?
             ORDER BY FIELD(t.transfer_status, "dispatched","partially_received","disputed","received","cancelled"), t.dispatch_date DESC',
            [$plantId]
        );

        Response::render('modules/plant_transfers', [
            'pageTitle' => 'Incoming Plastic Transfers & Receipts',
            'transfers' => $transfers,
        ]);
    }

    public function confirmReceipt(Request $request, array $params): void
    {
        $user = RBAC::requireRole('recycling_plant');
        try {
            $res = InventoryTransferService::confirmReceipt($user, (int) $params['id'], $request->post);
            $msg = abs($res['discrepancy_weight']) > 0.009
                ? sprintf('Receipt %s confirmed with discrepancy (%+.2f kg) and flagged for review.', $res['receipt_reference'], $res['discrepancy_weight'])
                : sprintf('Receipt %s confirmed cleanly (%.2f kg received).', $res['receipt_reference'], $res['received_weight']);
            Auth::flash('success', $msg);
        } catch (Throwable $e) {
            Auth::flash('danger', $e->getMessage());
        }
        Response::redirect('/plant/transfers');
    }

    public function confirmationSlip(Request $request, array $params): void
    {
        $user = RBAC::requireRole(['recycling_plant', 'aggregator', 'head_of_operations', 'admin']);
        $transferId = (int) $params['id'];

        $t = Database::fetch(
            'SELECT t.*, ib.batch_reference, pc.category_code, pc.category_name, ib.unit_of_measurement,
                    ap.name AS point_name, ap.address AS point_address,
                    rp.plant_name, rp.address AS plant_address, rp.contact_information AS plant_contact,
                    du.full_name AS dispatched_by_name,
                    tr.receipt_reference, tr.received_weight, tr.rejected_weight, tr.damaged_weight,
                    tr.discrepancy_weight, tr.discrepancy_notes, tr.receipt_status, tr.received_date,
                    ru.full_name AS received_by_name
             FROM transfers t
             INNER JOIN inventory_batches ib ON ib.batch_id = t.batch_id
             INNER JOIN plastic_categories pc ON pc.category_id = ib.category_id
             INNER JOIN aggregation_points ap ON ap.aggregation_point_id = t.aggregation_point_id
             INNER JOIN recycling_plants rp ON rp.recycling_plant_id = t.recycling_plant_id
             LEFT JOIN users du ON du.user_id = t.dispatched_by
             LEFT JOIN transfer_receipts tr ON tr.transfer_id = t.transfer_id
             LEFT JOIN users ru ON ru.user_id = tr.received_by
             WHERE t.transfer_id = ?',
            [$transferId]
        );
        if (!$t) {
            Response::notFound('Transfer not found.');
            return;
        }
        if ($user['role_name'] === 'recycling_plant') {
            RBAC::assertPlantOwnership($user, (int) $t['recycling_plant_id']);
        } elseif ($user['role_name'] === 'aggregator') {
            RBAC::assertAggregatorPointAccess($user, (int) $t['aggregation_point_id']);
        }

        Response::render('modules/transfer_confirmation', [
            'pageTitle' => 'Transfer Confirmation — ' . $t['transfer_reference'],
            't'         => $t,
        ]);
    }
}
