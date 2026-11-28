<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\RBAC;
use App\Core\Request;
use App\Core\Response;
use App\Services\CollectionWorkflowService;
use App\Services\DisputeCorrectionService;
use App\Services\IncentiveService;
use App\Services\PricingService;
use Throwable;

class HouseholdController
{
    public function requests(Request $request): void
    {
        $user = RBAC::requireRole('household');
        $hhId = (int) $user['household_id'];
        $household = Database::fetch('SELECT * FROM households WHERE household_id = ?', [$hhId]);

        $requests = Database::fetchAll(
            'SELECT cr.*, u.full_name AS collector_name, u.phone AS collector_phone,
                    col.collection_reference, col.collection_date,
                    d.delivery_reference, d.delivery_status,
                    COALESCE((SELECT SUM(di.verified_weight) FROM delivery_items di WHERE di.delivery_id = d.delivery_id), 0) AS verified_kg
             FROM collection_requests cr
             LEFT JOIN collectors c ON c.collector_id = cr.assigned_collector_id
             LEFT JOIN users u ON u.user_id = c.user_id
             LEFT JOIN collections col ON col.request_id = cr.request_id
             LEFT JOIN deliveries d ON d.collection_id = col.collection_id
             WHERE cr.household_id = ?
             ORDER BY cr.created_at DESC',
            [$hhId]
        );

        $verifiedItems = Database::fetchAll(
            'SELECT di.*, d.delivery_reference, d.delivery_date, pc.category_name, ap.name AS point_name
             FROM delivery_items di
             INNER JOIN deliveries d ON d.delivery_id = di.delivery_id
             INNER JOIN plastic_categories pc ON pc.category_id = di.category_id
             INNER JOIN aggregation_points ap ON ap.aggregation_point_id = d.aggregation_point_id
             WHERE d.household_id = ? AND d.delivery_status = "finalized"
             ORDER BY d.delivery_date DESC',
            [$hhId]
        );

        Response::render('modules/household_requests', [
            'pageTitle'     => 'My Plastic Collection Requests',
            'household'     => $household,
            'requests'      => $requests,
            'verifiedItems' => $verifiedItems,
        ]);
    }

    public function createRequest(Request $request): void
    {
        $user = RBAC::requireRole('household');
        try {
            $res = CollectionWorkflowService::createRequest($user, $request->post);
            if (!empty($res['assigned_collector_name'])) {
                Auth::flash('success', sprintf(
                    'Plastic collection request submitted (%s) and automatically assigned to %s (awaiting collector acceptance).',
                    $res['request_reference'],
                    $res['assigned_collector_name']
                ));
            } else {
                Auth::flash('success', 'Plastic collection request submitted! Reference: ' . $res['request_reference'] . ' (awaiting an available collector).');
            }
        } catch (Throwable $e) {
            Auth::flash('danger', $e->getMessage());
        }
        Response::redirect('/household/requests');
    }

    public function cancelRequest(Request $request, array $params): void
    {
        $user = RBAC::requireRole('household');
        try {
            CollectionWorkflowService::cancelRequest($user, (int) $params['id'], (string) $request->post('reason', 'Cancelled by household'));
            Auth::flash('info', 'Collection request cancelled.');
        } catch (Throwable $e) {
            Auth::flash('danger', $e->getMessage());
        }
        Response::redirect('/household/requests');
    }

    public function viewRequest(Request $request, array $params): void
    {
        $user = RBAC::requireAuth();
        $reqId = (int) $params['id'];
        $req = Database::fetch(
            'SELECT cr.*, h.user_id AS household_user_id, hu.full_name AS household_name, h.area,
                    cu.full_name AS collector_name, cu.phone AS collector_phone,
                    col.collection_reference, col.collection_date, col.notes AS collection_notes,
                    d.delivery_id, d.delivery_reference, d.delivery_date, d.delivery_status
             FROM collection_requests cr
             INNER JOIN households h ON h.household_id = cr.household_id
             INNER JOIN users hu ON hu.user_id = h.user_id
             LEFT JOIN collectors c ON c.collector_id = cr.assigned_collector_id
             LEFT JOIN users cu ON cu.user_id = c.user_id
             LEFT JOIN collections col ON col.request_id = cr.request_id
             LEFT JOIN deliveries d ON d.collection_id = col.collection_id
             WHERE cr.request_id = ?',
            [$reqId]
        );
        if (!$req) {
            Response::notFound('Collection request not found.');
            return;
        }

        // Strict ownership enforcement (Test 16!)
        if ($user['role_name'] === 'household') {
            RBAC::assertHouseholdOwnership($user, (int) $req['household_id']);
        } elseif ($user['role_name'] === 'collector' && (int) $req['assigned_collector_id'] !== (int) $user['collector_id']) {
            Response::forbidden('You can only view collection requests assigned to you.');
            return;
        } elseif (!in_array($user['role_name'], ['household', 'collector', 'head_of_operations', 'admin'], true)) {
            Response::forbidden('You are not authorized to view this collection request.');
            return;
        }

        $deliveryItems = !empty($req['delivery_id']) ? Database::fetchAll(
            'SELECT di.*, pc.category_code, pc.category_name FROM delivery_items di
             INNER JOIN plastic_categories pc ON pc.category_id = di.category_id
             WHERE di.delivery_id = ?',
            [$req['delivery_id']]
        ) : [];

        Response::render('modules/request_detail', [
            'pageTitle'     => 'Request ' . $req['request_reference'],
            'req'           => $req,
            'deliveryItems' => $deliveryItems,
        ]);
    }

    public function guidelines(Request $request): void
    {
        RBAC::requireAuth();
        $guidelines = Database::fetchAll(
            'SELECT sg.*, pc.category_code, pc.category_name
             FROM separation_guidelines sg
             LEFT JOIN plastic_categories pc ON pc.category_id = sg.category_id
             WHERE sg.is_active = 1
             ORDER BY sg.display_order ASC'
        );
        $showRates = (bool) Database::getSetting('show_rates_to_households', false)
            || !RBAC::hasRole('household');
        $rates = $showRates ? PricingService::getCurrentActiveRates() : [];

        Response::render('modules/guidelines', [
            'pageTitle'  => 'Plastic Separation Guidelines',
            'guidelines' => $guidelines,
            'showRates'  => $showRates,
            'rates'      => $rates,
        ]);
    }

    public function incentives(Request $request): void
    {
        $user = RBAC::requireRole('household');
        $hhId = (int) $user['household_id'];
        $activeProgramme = IncentiveService::getActiveProgramme();

        $transactions = Database::fetchAll(
            'SELECT hi.*, ip.programme_name, col.collection_reference, d.delivery_reference
             FROM household_incentives hi
             INNER JOIN incentive_programmes ip ON ip.programme_id = hi.programme_id
             LEFT JOIN collections col ON col.collection_id = hi.related_collection_id
             LEFT JOIN deliveries d ON d.delivery_id = hi.related_delivery_id
             WHERE hi.household_id = ?
             ORDER BY hi.created_at DESC',
            [$hhId]
        );
        $balance = (float) Database::fetchColumn(
            'SELECT COALESCE(SUM(amount_or_points), 0) FROM household_incentives WHERE household_id = ? AND incentive_status IN ("approved","issued")',
            [$hhId]
        );

        Response::render('modules/household_incentives', [
            'pageTitle'       => 'Household Incentives & Rewards',
            'activeProgramme' => $activeProgramme,
            'transactions'    => $transactions,
            'balance'         => $balance,
        ]);
    }

    public function complaints(Request $request): void
    {
        $user = RBAC::requireRole('household');
        $hhId = (int) $user['household_id'];
        $enabled = (bool) Database::getSetting('household_complaints_enabled', true);

        $complaints = Database::fetchAll(
            'SELECT oc.*, cr.request_reference
             FROM operational_complaints oc
             LEFT JOIN collection_requests cr ON cr.request_id = oc.request_id
             WHERE oc.household_id = ?
             ORDER BY oc.created_at DESC',
            [$hhId]
        );
        $myRequests = Database::fetchAll(
            'SELECT request_id, request_reference, preferred_date, request_status FROM collection_requests WHERE household_id = ? ORDER BY created_at DESC LIMIT 20',
            [$hhId]
        );

        Response::render('modules/household_complaints', [
            'pageTitle'  => 'Complaints & Discrepancy Reports',
            'enabled'    => $enabled,
            'complaints' => $complaints,
            'myRequests' => $myRequests,
        ]);
    }

    public function submitComplaint(Request $request): void
    {
        $user = RBAC::requireRole('household');
        try {
            $res = DisputeCorrectionService::submitHouseholdComplaint($user, $request->post);
            Auth::flash('success', 'Complaint submitted (' . $res['complaint_reference'] . '). Operations will review it shortly.');
        } catch (Throwable $e) {
            Auth::flash('danger', $e->getMessage());
        }
        Response::redirect('/household/complaints');
    }
}
