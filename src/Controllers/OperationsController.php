<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\RBAC;
use App\Core\Request;
use App\Core\Response;
use App\Services\AuditService;
use App\Services\CollectionWorkflowService;
use App\Services\DisputeCorrectionService;
use App\Services\IncentiveService;
use Throwable;

class OperationsController
{
    public function requests(Request $request): void
    {
        RBAC::requireRole(['head_of_operations', 'admin']);
        $statusFilter = (string) $request->query('status', '');

        $where = ['1 = 1'];
        $params = [];
        if ($statusFilter !== '') {
            $where[] = 'cr.request_status = ?';
            $params[] = $statusFilter;
        }

        $requests = Database::fetchAll(
            'SELECT cr.*, hu.full_name AS household_name, h.area,
                    cu.full_name AS collector_name, c.availability_status AS collector_availability,
                    col.collection_reference,
                    (SELECT CONCAT(du.full_name, " — ", COALESCE(rca.response_notes, "No reason"))
                     FROM request_collector_assignments rca
                     INNER JOIN collectors dc ON dc.collector_id = rca.collector_id
                     INNER JOIN users du ON du.user_id = dc.user_id
                     WHERE rca.request_id = cr.request_id AND rca.response_status = "declined"
                     ORDER BY rca.responded_at DESC LIMIT 1) AS last_decline_summary
             FROM collection_requests cr
             INNER JOIN households h ON h.household_id = cr.household_id
             INNER JOIN users hu ON hu.user_id = h.user_id
             LEFT JOIN collectors c ON c.collector_id = cr.assigned_collector_id
             LEFT JOIN users cu ON cu.user_id = c.user_id
             LEFT JOIN collections col ON col.request_id = cr.request_id
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY FIELD(cr.request_status, "pending","assigned","accepted","scheduled","on_the_way","collected","delivered","cancelled"), cr.created_at DESC',
            $params
        );

        $availableCollectors = Database::fetchAll(
            'SELECT c.*, u.full_name, u.phone, ap.name AS default_point_name
             FROM collectors c
             INNER JOIN users u ON u.user_id = c.user_id
             LEFT JOIN aggregation_points ap ON ap.aggregation_point_id = c.default_aggregation_point_id
             WHERE u.account_status = "active" AND c.availability_status = "available"
             ORDER BY c.assigned_area ASC, u.full_name ASC'
        );

        $unavailableCount = (int) Database::fetchColumn(
            'SELECT COUNT(*) FROM collectors c INNER JOIN users u ON u.user_id = c.user_id WHERE u.account_status = "active" AND c.availability_status <> "available"'
        );

        Response::render('modules/ops_requests', [
            'pageTitle'        => 'Collection Requests & Scheduling',
            'requests'         => $requests,
            'collectors'       => $availableCollectors,
            'unavailableCount' => $unavailableCount,
            'statusFilter'     => $statusFilter,
        ]);
    }

    public function assignCollector(Request $request, array $params): void
    {
        $user = RBAC::requireRole(['head_of_operations', 'admin']);
        try {
            CollectionWorkflowService::assignCollector(
                $user,
                (int) $params['id'],
                $request->int('collector_id'),
                $request->post('scheduled_date'),
                $request->post('scheduled_time_window')
            );
            Auth::flash('success', 'Collector assigned and notifications dispatched.');
        } catch (Throwable $e) {
            Auth::flash('danger', $e->getMessage());
        }
        Response::redirect('/ops/requests');
    }

    public function updateSchedule(Request $request, array $params): void
    {
        $user = RBAC::requireRole(['head_of_operations', 'admin']);
        try {
            CollectionWorkflowService::updateSchedule(
                $user,
                (int) $params['id'],
                (string) $request->post('scheduled_date', ''),
                (string) $request->post('scheduled_time_window', '')
            );
            Auth::flash('success', 'Collection schedule updated.');
        } catch (Throwable $e) {
            Auth::flash('danger', $e->getMessage());
        }
        Response::redirect('/ops/requests');
    }

    public function facilities(Request $request): void
    {
        RBAC::requireRole(['head_of_operations', 'admin']);
        $points = Database::fetchAll('SELECT * FROM aggregation_points ORDER BY name ASC');
        $aggregators = Database::fetchAll(
            'SELECT a.aggregator_id, u.full_name, u.email, u.account_status,
                    GROUP_CONCAT(CASE WHEN apa.status="active" THEN ap.name END SEPARATOR ", ") AS assigned_points
             FROM aggregators a
             INNER JOIN users u ON u.user_id = a.user_id
             LEFT JOIN aggregator_point_assignments apa ON apa.aggregator_id = a.aggregator_id
             LEFT JOIN aggregation_points ap ON ap.aggregation_point_id = apa.aggregation_point_id
             GROUP BY a.aggregator_id, u.full_name, u.email, u.account_status'
        );
        $collectors = Database::fetchAll(
            'SELECT c.*, u.full_name, u.account_status, ap.name AS default_point_name
             FROM collectors c
             INNER JOIN users u ON u.user_id = c.user_id
             LEFT JOIN aggregation_points ap ON ap.aggregation_point_id = c.default_aggregation_point_id
             ORDER BY u.full_name ASC'
        );
        $plants = Database::fetchAll(
            'SELECT rp.*, u.full_name AS contact_user, u.email, u.account_status
             FROM recycling_plants rp INNER JOIN users u ON u.user_id = rp.user_id ORDER BY rp.plant_name ASC'
        );

        Response::render('modules/ops_facilities', [
            'pageTitle'   => 'Aggregation Points, Collectors & Plants',
            'points'      => $points,
            'aggregators' => $aggregators,
            'collectors'  => $collectors,
            'plants'      => $plants,
        ]);
    }

    public function createPoint(Request $request): void
    {
        $user = RBAC::requireRole(['head_of_operations', 'admin']);
        try {
            $code = strtoupper(trim((string) $request->post('point_code', '')));
            $name = trim((string) $request->post('name', ''));
            $address = trim((string) $request->post('address', ''));
            $area = trim((string) $request->post('area', ''));
            if ($code === '' || $name === '' || $address === '' || $area === '') {
                throw new \RuntimeException('Code, name, address, and area are required.');
            }
            Database::execute(
                'INSERT INTO aggregation_points (point_code, name, address, area, contact_phone, status) VALUES (?, ?, ?, ?, ?, "active")',
                [$code, $name, $address, $area, trim((string) $request->post('contact_phone', ''))]
            );
            $id = Database::lastInsertId();
            AuditService::log((int) $user['user_id'], 'aggregation_point_created', 'aggregation_point', $id, null, ['point_code' => $code, 'name' => $name]);
            Auth::flash('success', "Aggregation point '{$name}' created.");
        } catch (Throwable $e) {
            Auth::flash('danger', $e->getMessage());
        }
        Response::redirect('/ops/facilities');
    }

    public function assignAggregatorPoint(Request $request): void
    {
        $user = RBAC::requireRole(['head_of_operations', 'admin']);
        try {
            $aggId = $request->int('aggregator_id');
            $ptId = $request->int('aggregation_point_id');
            if ($aggId <= 0 || $ptId <= 0) {
                throw new \RuntimeException('Select both an aggregator and an aggregation point.');
            }
            $exists = Database::fetchColumn(
                'SELECT assignment_id FROM aggregator_point_assignments WHERE aggregator_id = ? AND aggregation_point_id = ? AND status = "active"',
                [$aggId, $ptId]
            );
            if (!$exists) {
                Database::execute(
                    'INSERT INTO aggregator_point_assignments (aggregator_id, aggregation_point_id, assigned_from, status, assigned_by) VALUES (?, ?, CURDATE(), "active", ?)',
                    [$aggId, $ptId, (int) $user['user_id']]
                );
                AuditService::log((int) $user['user_id'], 'aggregator_assigned_to_point', 'aggregator', $aggId, null, ['aggregation_point_id' => $ptId]);
            }
            Auth::flash('success', 'Aggregator assigned to aggregation point.');
        } catch (Throwable $e) {
            Auth::flash('danger', $e->getMessage());
        }
        Response::redirect('/ops/facilities');
    }

    public function updateCollectorDefaults(Request $request, array $params): void
    {
        $user = RBAC::requireRole(['head_of_operations', 'admin']);
        try {
            $colId = (int) $params['id'];
            $ptId = $request->int('default_aggregation_point_id') ?: null;
            $area = trim((string) $request->post('assigned_area', ''));
            Database::execute(
                'UPDATE collectors SET default_aggregation_point_id = ?, assigned_area = ? WHERE collector_id = ?',
                [$ptId, $area, $colId]
            );
            AuditService::log((int) $user['user_id'], 'collector_defaults_updated', 'collector', $colId, null, [
                'default_aggregation_point_id' => $ptId,
                'assigned_area'                => $area,
            ]);
            Auth::flash('success', 'Collector default aggregation point and area updated.');
        } catch (Throwable $e) {
            Auth::flash('danger', $e->getMessage());
        }
        Response::redirect('/ops/facilities');
    }

    public function complaintsAndCorrections(Request $request): void
    {
        RBAC::requireRole(['head_of_operations', 'admin']);
        $complaints = Database::fetchAll(
            'SELECT oc.*, u.full_name AS submitted_by_name, cr.request_reference
             FROM operational_complaints oc
             INNER JOIN users u ON u.user_id = oc.submitted_by
             LEFT JOIN collection_requests cr ON cr.request_id = oc.request_id
             ORDER BY FIELD(oc.complaint_status, "open","under_review","resolved","dismissed"), oc.created_at DESC'
        );
        $disputes = Database::fetchAll(
            'SELECT pd.*, u.full_name AS raised_by_name, p.payment_reference, d.delivery_reference
             FROM payment_disputes pd
             INNER JOIN users u ON u.user_id = pd.raised_by
             LEFT JOIN payments p ON p.payment_id = pd.payment_id
             LEFT JOIN deliveries d ON d.delivery_id = pd.delivery_id
             ORDER BY FIELD(pd.dispute_status, "open","under_review","resolved","rejected"), pd.created_at DESC'
        );
        $corrections = Database::fetchAll(
            'SELECT cr.*, u.full_name AS requested_by_name, rev.full_name AS reviewed_by_name
             FROM correction_requests cr
             INNER JOIN users u ON u.user_id = cr.requested_by
             LEFT JOIN users rev ON rev.user_id = cr.reviewed_by
             ORDER BY FIELD(cr.status, "pending","approved","rejected"), cr.created_at DESC'
        );

        Response::render('modules/ops_disputes', [
            'pageTitle'   => 'Complaints, Disputes & Corrections',
            'complaints'  => $complaints,
            'disputes'    => $disputes,
            'corrections' => $corrections,
        ]);
    }

    public function resolveComplaint(Request $request, array $params): void
    {
        $user = RBAC::requireRole(['head_of_operations', 'admin']);
        try {
            DisputeCorrectionService::resolveComplaint($user, (int) $params['id'], (string) $request->post('complaint_status', 'resolved'), (string) $request->post('resolution_notes', ''));
            Auth::flash('success', 'Operational complaint updated.');
        } catch (Throwable $e) {
            Auth::flash('danger', $e->getMessage());
        }
        Response::redirect('/ops/disputes');
    }

    public function reviewCorrection(Request $request, array $params): void
    {
        $user = RBAC::requireRole(['head_of_operations', 'admin']);
        try {
            DisputeCorrectionService::reviewCorrection($user, (int) $params['id'], (string) $request->post('decision', ''), (string) $request->post('review_notes', ''));
            Auth::flash('success', 'Correction request reviewed and recorded in the audit log.');
        } catch (Throwable $e) {
            Auth::flash('danger', $e->getMessage());
        }
        Response::redirect('/ops/disputes');
    }

    public function incentives(Request $request): void
    {
        RBAC::requireRole(['head_of_operations', 'admin']);
        $programmes = Database::fetchAll(
            'SELECT ip.*, u.full_name AS created_by_name FROM incentive_programmes ip LEFT JOIN users u ON u.user_id = ip.created_by ORDER BY ip.programme_id DESC'
        );
        $transactions = Database::fetchAll(
            'SELECT hi.*, hu.full_name AS household_name, ip.programme_name, col.collection_reference, d.delivery_reference
             FROM household_incentives hi
             INNER JOIN households h ON h.household_id = hi.household_id
             INNER JOIN users hu ON hu.user_id = h.user_id
             INNER JOIN incentive_programmes ip ON ip.programme_id = hi.programme_id
             LEFT JOIN collections col ON col.collection_id = hi.related_collection_id
             LEFT JOIN deliveries d ON d.delivery_id = hi.related_delivery_id
             ORDER BY hi.created_at DESC LIMIT 40'
        );

        Response::render('modules/ops_incentives', [
            'pageTitle'    => 'Incentive Programmes & Approvals',
            'programmes'   => $programmes,
            'transactions' => $transactions,
        ]);
    }

    public function createIncentiveProgramme(Request $request): void
    {
        $user = RBAC::requireRole(['head_of_operations', 'admin']);
        try {
            IncentiveService::createProgramme($user, $request->post);
            Auth::flash('success', 'Incentive programme configuration saved.');
        } catch (Throwable $e) {
            Auth::flash('danger', $e->getMessage());
        }
        Response::redirect('/ops/incentives');
    }

    public function updateProgrammeStatus(Request $request, array $params): void
    {
        $user = RBAC::requireRole(['head_of_operations', 'admin']);
        try {
            IncentiveService::updateProgrammeStatus($user, (int) $params['id'], (string) $request->post('programme_status', 'inactive'));
            Auth::flash('success', 'Incentive programme status updated.');
        } catch (Throwable $e) {
            Auth::flash('danger', $e->getMessage());
        }
        Response::redirect('/ops/incentives');
    }

    public function reviewHouseholdIncentive(Request $request, array $params): void
    {
        $user = RBAC::requireRole(['head_of_operations', 'admin']);
        try {
            IncentiveService::reviewHouseholdIncentive($user, (int) $params['id'], (string) $request->post('decision', 'approved'));
            Auth::flash('success', 'Household incentive transaction updated.');
        } catch (Throwable $e) {
            Auth::flash('danger', $e->getMessage());
        }
        Response::redirect('/ops/incentives');
    }
}
