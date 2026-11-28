<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\RBAC;
use App\Core\Request;
use App\Core\Response;
use App\Services\AccountService;
use App\Services\CollectionWorkflowService;
use App\Services\DisputeCorrectionService;
use App\Services\PaymentService;
use App\Services\PricingService;
use Throwable;

class CollectorController
{
    public function assignments(Request $request): void
    {
        $user = RBAC::requireRole('collector');
        $colId = (int) $user['collector_id'];

        $collector = Database::fetch(
            'SELECT c.*, ap.name AS default_point_name, ap.address AS default_point_address
             FROM collectors c LEFT JOIN aggregation_points ap ON ap.aggregation_point_id = c.default_aggregation_point_id
             WHERE c.collector_id = ?',
            [$colId]
        );

        $requests = Database::fetchAll(
            'SELECT cr.*, u.full_name AS household_name, h.area, h.additional_location_details,
                    col.collection_reference, col.collection_date
             FROM collection_requests cr
             INNER JOIN households h ON h.household_id = cr.household_id
             INNER JOIN users u ON u.user_id = h.user_id
             LEFT JOIN collections col ON col.request_id = cr.request_id
             WHERE cr.assigned_collector_id = ?
             ORDER BY FIELD(cr.request_status, "assigned","accepted","scheduled","on_the_way","collected","delivered","cancelled"), cr.created_at DESC',
            [$colId]
        );

        $altPoints = Database::fetchAll('SELECT * FROM aggregation_points WHERE status = "active" ORDER BY name ASC');
        $requireAcceptance = (bool) Database::getSetting('require_collector_acceptance', true);

        Response::render('modules/collector_assignments', [
            'pageTitle'         => 'My Collection Assignments',
            'collector'         => $collector,
            'requests'          => $requests,
            'altPoints'         => $altPoints,
            'requireAcceptance' => $requireAcceptance,
        ]);
    }

    public function updateAvailability(Request $request): void
    {
        $user = RBAC::requireRole('collector');
        try {
            AccountService::updateCollectorAvailability(
                $user,
                (int) $user['collector_id'],
                (string) $request->post('availability_status', ''),
                $request->post('availability_notes')
            );
            Auth::flash('success', 'Your availability status has been updated.');
        } catch (Throwable $e) {
            Auth::flash('danger', $e->getMessage());
        }
        Response::redirect('/collector/assignments');
    }

    public function updateProgress(Request $request, array $params): void
    {
        $user = RBAC::requireRole('collector');
        try {
            $res = CollectionWorkflowService::collectorUpdateProgress(
                $user,
                (int) $params['id'],
                (string) $request->post('target_status', ''),
                $request->post('notes'),
                $request->post('_idempotency_token')
            );
            $msg = $res['request_status'] === 'collected'
                ? 'Pickup marked as Collected (' . $res['collection_reference'] . '). Deliver plastics to an authorized aggregation point for verification.'
                : 'Collection status updated to ' . ucwords(str_replace('_', ' ', $res['request_status'])) . '.';
            Auth::flash('success', $msg);
        } catch (Throwable $e) {
            Auth::flash('danger', $e->getMessage());
        }
        Response::redirect('/collector/assignments');
    }

    public function declineAssignment(Request $request, array $params): void
    {
        $user = RBAC::requireRole('collector');
        try {
            $res = CollectionWorkflowService::collectorDeclineAssignment(
                $user,
                (int) $params['id'],
                (string) $request->post('decline_reason', ''),
                $request->post('_idempotency_token')
            );
            if (!empty($res['reassigned_collector_name'])) {
                Auth::flash('info', 'Assignment declined. The system automatically reassigned this request to another available collector.');
            } else {
                Auth::flash('info', 'Assignment declined. No other available collector was found, so it has been returned to Head of Operations for manual reassignment.');
            }
        } catch (Throwable $e) {
            Auth::flash('danger', $e->getMessage());
        }
        Response::redirect('/collector/assignments');
    }

    public function deliveriesAndPayments(Request $request): void
    {
        $user = RBAC::requireRole('collector');
        $colId = (int) $user['collector_id'];

        $deliveries = Database::fetchAll(
            'SELECT d.*, ap.name AS point_name, au.full_name AS aggregator_name, col.collection_reference,
                    COALESCE((SELECT SUM(di.verified_weight) FROM delivery_items di WHERE di.delivery_id = d.delivery_id), 0) AS total_weight,
                    COALESCE((SELECT SUM(di.calculated_value) FROM delivery_items di WHERE di.delivery_id = d.delivery_id), 0) AS total_value
             FROM deliveries d
             INNER JOIN aggregation_points ap ON ap.aggregation_point_id = d.aggregation_point_id
             INNER JOIN aggregators a ON a.aggregator_id = d.receiving_aggregator_id
             INNER JOIN users au ON au.user_id = a.user_id
             LEFT JOIN collections col ON col.collection_id = d.collection_id
             WHERE d.collector_id = ?
             ORDER BY d.delivery_date DESC',
            [$colId]
        );

        $deliveryItems = Database::fetchAll(
            'SELECT di.*, d.delivery_reference, d.delivery_date, pc.category_code, pc.category_name
             FROM delivery_items di
             INNER JOIN deliveries d ON d.delivery_id = di.delivery_id
             INNER JOIN plastic_categories pc ON pc.category_id = di.category_id
             WHERE d.collector_id = ?
             ORDER BY d.delivery_date DESC',
            [$colId]
        );

        $payments = Database::fetchAll(
            'SELECT p.*, rec.full_name AS recorded_by_name
             FROM payments p
             LEFT JOIN users rec ON rec.user_id = p.recorded_by
             WHERE p.collector_id = ?
             ORDER BY p.created_at DESC',
            [$colId]
        );

        $unpaidItems = PaymentService::getUnpaidDeliveryItems($colId);
        $disputes = Database::fetchAll(
            'SELECT pd.*, p.payment_reference, d.delivery_reference
             FROM payment_disputes pd
             LEFT JOIN payments p ON p.payment_id = pd.payment_id
             LEFT JOIN deliveries d ON d.delivery_id = pd.delivery_id
             WHERE pd.raised_by = ?
             ORDER BY pd.created_at DESC',
            [$user['user_id']]
        );

        Response::render('modules/collector_payments', [
            'pageTitle'     => 'My Deliveries, Rates & Payments',
            'deliveries'    => $deliveries,
            'deliveryItems' => $deliveryItems,
            'payments'      => $payments,
            'unpaidItems'   => $unpaidItems,
            'disputes'      => $disputes,
            'rates'         => PricingService::getCurrentActiveRates(),
        ]);
    }

    public function raiseDispute(Request $request): void
    {
        $user = RBAC::requireRole('collector');
        try {
            $res = DisputeCorrectionService::raisePaymentDispute($user, $request->post);
            Auth::flash('success', 'Dispute raised (' . $res['dispute_reference'] . '). Finance & Operations have been notified.');
        } catch (Throwable $e) {
            Auth::flash('danger', $e->getMessage());
        }
        Response::redirect('/collector/payments');
    }
}
