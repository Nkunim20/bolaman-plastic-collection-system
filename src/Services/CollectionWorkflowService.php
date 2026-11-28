<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\AccessDeniedException;
use App\Core\Database;
use App\Core\Idempotency;
use App\Core\RBAC;
use App\Core\Validator;
use RuntimeException;

class CollectionWorkflowService
{
    public static function createRequest(array $actor, array $data): array
    {
        if ($actor['role_name'] !== 'household' || empty($actor['household_id'])) {
            throw new AccessDeniedException('Only registered households can submit plastic collection requests.');
        }

        $v = new Validator();
        $v->required('collection_address', $data['collection_address'] ?? '', 'Collection address')
          ->required('contact_number', $data['contact_number'] ?? '', 'Contact number')
          ->required('preferred_date', $data['preferred_date'] ?? '', 'Preferred collection date')
          ->date('preferred_date', $data['preferred_date'] ?? '', 'Preferred collection date')
          ->required('preferred_time_window', $data['preferred_time_window'] ?? '', 'Preferred time window');

        if (!empty($data['estimated_quantity'])) {
            $v->positiveNumber('estimated_quantity', $data['estimated_quantity'], 'Estimated plastic quantity');
        }
        if ($v->fails()) {
            throw new RuntimeException($v->firstError());
        }

        return Database::transaction(function () use ($actor, $data) {
            Idempotency::claim((int) $actor['user_id'], 'create_request', $data['_idempotency_token'] ?? null);

            $ref = Database::generateReference('REQ');
            $estQty = isset($data['estimated_quantity']) && $data['estimated_quantity'] !== ''
                ? (float) $data['estimated_quantity']
                : null;

            Database::execute(
                'INSERT INTO collection_requests
                 (request_reference, household_id, collection_address, contact_number, preferred_date, preferred_time_window, estimated_quantity, estimated_unit, request_status, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, "pending", ?)',
                [
                    $ref,
                    (int) $actor['household_id'],
                    trim((string) $data['collection_address']),
                    trim((string) $data['contact_number']),
                    trim((string) $data['preferred_date']),
                    trim((string) $data['preferred_time_window']),
                    $estQty,
                    trim((string) ($data['estimated_unit'] ?? 'kg')),
                    trim((string) ($data['notes'] ?? '')),
                ]
            );
            $requestId = Database::lastInsertId();

            AuditService::log((int) $actor['user_id'], 'collection_request_created', 'collection_request', $requestId, null, [
                'request_reference' => $ref,
                'preferred_date'    => $data['preferred_date'],
                'status'            => 'pending',
            ]);

            $autoAssignedCollector = null;
            $finalStatus = 'pending';

            // Automatically assign the best available collector if enabled in system settings
            if ((bool) Database::getSetting('auto_assign_available_collector', true)) {
                $hhArea = (string) (Database::fetchColumn('SELECT area FROM households WHERE household_id = ?', [$actor['household_id']]) ?: '');
                $candidate = self::findBestAvailableCollector($requestId, $hhArea);
                if ($candidate) {
                    $autoAssignedCollector = $candidate;
                    $finalStatus = 'assigned';

                    Database::execute(
                        'UPDATE collection_requests
                         SET assigned_collector_id = ?, scheduled_date = ?, scheduled_time_window = ?, request_status = "assigned"
                         WHERE request_id = ?',
                        [
                            (int) $candidate['collector_id'],
                            trim((string) $data['preferred_date']),
                            trim((string) $data['preferred_time_window']),
                            $requestId,
                        ]
                    );

                    Database::execute(
                        'INSERT INTO request_collector_assignments (request_id, collector_id, is_primary, response_status, assigned_by)
                         VALUES (?, ?, 1, "pending", NULL)',
                        [$requestId, (int) $candidate['collector_id']]
                    );

                    AuditService::log(null, 'collector_auto_assigned', 'collection_request', $requestId, [
                        'request_status' => 'pending',
                    ], [
                        'assigned_collector_id' => (int) $candidate['collector_id'],
                        'collector_name'        => $candidate['full_name'],
                        'request_status'        => 'assigned',
                    ]);

                    NotificationService::notify(
                        (int) $candidate['user_id'],
                        'New Auto-Assigned Plastic Collection (' . $ref . ')',
                        sprintf('Request %s at %s (%s) was automatically assigned to you. Please Accept or Decline on your dashboard.', $ref, trim((string) $data['collection_address']), trim((string) $data['preferred_date'])),
                        'info',
                        'collection_request',
                        $requestId
                    );
                }
            }

            if ($autoAssignedCollector) {
                NotificationService::notify(
                    (int) $actor['user_id'],
                    'Request Submitted & Collector Assigned',
                    sprintf('Your request %s has been automatically assigned to %s (awaiting collector acceptance).', $ref, $autoAssignedCollector['full_name']),
                    'success',
                    'collection_request',
                    $requestId
                );
                NotificationService::notifyRole(
                    'head_of_operations',
                    'New Request Auto-Assigned (' . $ref . ')',
                    sprintf('Request %s was automatically assigned to available collector %s (pending collector acceptance).', $ref, $autoAssignedCollector['full_name']),
                    'info',
                    'collection_request',
                    $requestId
                );
            } else {
                NotificationService::notify(
                    (int) $actor['user_id'],
                    'Plastic Collection Request Submitted',
                    sprintf('Your request %s has been submitted and is pending collector assignment (no collectors currently available).', $ref),
                    'success',
                    'collection_request',
                    $requestId
                );
                NotificationService::notifyRole(
                    'head_of_operations',
                    'New Collection Request Pending',
                    sprintf('Request %s submitted for %s (%s) — awaiting manual collector assignment.', $ref, $data['preferred_date'], trim((string) $data['collection_address'])),
                    'warning',
                    'collection_request',
                    $requestId
                );
            }

            return [
                'request_id'              => $requestId,
                'request_reference'       => $ref,
                'request_status'          => $finalStatus,
                'assigned_collector_id'   => $autoAssignedCollector ? (int) $autoAssignedCollector['collector_id'] : null,
                'assigned_collector_name' => $autoAssignedCollector ? (string) $autoAssignedCollector['full_name'] : null,
            ];
        });
    }

    /**
     * Selects the best available active collector for a request:
     * 1. Excludes any collector who previously declined this request (or explicit exclusions).
     * 2. Prefers collectors whose assigned_area matches the household's area.
     * 3. Load-balances by fewest active open assignments.
     */
    public static function findBestAvailableCollector(int $requestId, string $householdArea = '', array $excludeCollectorIds = []): ?array
    {
        $declined = Database::fetchAll(
            'SELECT collector_id FROM request_collector_assignments WHERE request_id = ? AND response_status = "declined"',
            [$requestId]
        );
        $excluded = array_values(array_unique(array_merge(
            array_map('intval', array_column($declined, 'collector_id')),
            array_map('intval', $excludeCollectorIds)
        )));

        $where = ['u.account_status = "active"', 'c.availability_status = "available"'];
        $params = [];
        if (!empty($excluded)) {
            $placeholders = implode(',', array_fill(0, count($excluded), '?'));
            $where[] = "c.collector_id NOT IN ({$placeholders})";
            $params = array_merge($params, $excluded);
        }

        $candidates = Database::fetchAll(
            'SELECT c.collector_id, c.user_id, c.assigned_area, u.full_name, u.phone,
                    (SELECT COUNT(*) FROM collection_requests cr
                     WHERE cr.assigned_collector_id = c.collector_id
                       AND cr.request_status IN ("assigned","accepted","scheduled","on_the_way")) AS active_load
             FROM collectors c
             INNER JOIN users u ON u.user_id = c.user_id
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY active_load ASC, c.collector_id ASC',
            $params
        );

        if (empty($candidates)) {
            return null;
        }

        // Score area match first (e.g. "East Legon, Accra" matches "East Legon & Madina"), then lowest active_load
        $hhAreaLower = strtolower(trim($householdArea));
        $hhPrimaryToken = trim(explode(',', $hhAreaLower)[0] ?? '');

        usort($candidates, static function (array $a, array $b) use ($hhAreaLower, $hhPrimaryToken): int {
            $aArea = strtolower((string) ($a['assigned_area'] ?? ''));
            $bArea = strtolower((string) ($b['assigned_area'] ?? ''));

            $aMatch = ($hhPrimaryToken !== '' && ($aArea !== '' && (str_contains($aArea, $hhPrimaryToken) || str_contains($hhAreaLower, $aArea)))) ? 1 : 0;
            $bMatch = ($hhPrimaryToken !== '' && ($bArea !== '' && (str_contains($bArea, $hhPrimaryToken) || str_contains($hhAreaLower, $bArea)))) ? 1 : 0;

            if ($aMatch !== $bMatch) {
                return $bMatch <=> $aMatch; // Area match wins
            }
            if ((int) $a['active_load'] !== (int) $b['active_load']) {
                return (int) $a['active_load'] <=> (int) $b['active_load'];
            }
            return (int) $a['collector_id'] <=> (int) $b['collector_id'];
        });

        return $candidates[0];
    }

    public static function assignCollector(
        array $actor,
        int $requestId,
        int $collectorId,
        ?string $scheduledDate = null,
        ?string $scheduledWindow = null
    ): void {
        if (!in_array($actor['role_name'], ['head_of_operations', 'admin'], true)) {
            throw new AccessDeniedException('Only Head of Operations or Admin can assign collectors.');
        }

        $req = Database::fetch('SELECT * FROM collection_requests WHERE request_id = ?', [$requestId]);
        if (!$req) {
            throw new RuntimeException('Collection request not found.');
        }
        if (in_array($req['request_status'], ['collected', 'delivered', 'cancelled'], true)) {
            throw new RuntimeException('Cannot reassign a request that is already collected, delivered, or cancelled.');
        }

        $collector = Database::fetch(
            'SELECT c.*, u.user_id, u.full_name, u.account_status
             FROM collectors c INNER JOIN users u ON u.user_id = c.user_id
             WHERE c.collector_id = ?',
            [$collectorId]
        );
        if (!$collector || $collector['account_status'] !== 'active') {
            throw new RuntimeException('Selected collector is not active.');
        }
        if ($collector['availability_status'] !== 'available') {
            throw new RuntimeException(
                sprintf('Collector %s is currently "%s". Only available collectors can be assigned to household requests.', $collector['full_name'], str_replace('_', ' ', $collector['availability_status']))
            );
        }

        $householdUserId = (int) Database::fetchColumn('SELECT user_id FROM households WHERE household_id = ?', [$req['household_id']]);
        $requireAcceptance = (bool) Database::getSetting('require_collector_acceptance', true);
        $newStatus = ($scheduledDate && !$requireAcceptance) ? 'scheduled' : 'assigned';

        Database::transaction(function () use ($actor, $req, $collector, $householdUserId, $scheduledDate, $scheduledWindow, $newStatus) {
            Database::execute(
                'UPDATE collection_requests
                 SET assigned_collector_id = ?, scheduled_date = ?, scheduled_time_window = ?, request_status = ?
                 WHERE request_id = ?',
                [
                    (int) $collector['collector_id'],
                    $scheduledDate ?: $req['preferred_date'],
                    $scheduledWindow ?: $req['preferred_time_window'],
                    $newStatus,
                    (int) $req['request_id'],
                ]
            );

            // Track assignment & preserve any prior declined history while marking this collector pending response
            $allowTeam = (bool) Database::getSetting('allow_team_collection', false);
            if (!$allowTeam) {
                Database::execute(
                    'UPDATE request_collector_assignments SET is_primary = 0 WHERE request_id = ? AND collector_id <> ?',
                    [$req['request_id'], $collector['collector_id']]
                );
            }
            Database::execute(
                'INSERT INTO request_collector_assignments (request_id, collector_id, is_primary, response_status, response_notes, responded_at, assigned_by)
                 VALUES (?, ?, 1, "pending", NULL, NULL, ?)
                 ON DUPLICATE KEY UPDATE is_primary = 1, response_status = "pending", response_notes = NULL, responded_at = NULL, assigned_by = VALUES(assigned_by), assigned_at = NOW()',
                [$req['request_id'], $collector['collector_id'], (int) $actor['user_id']]
            );

            AuditService::log((int) $actor['user_id'], 'collector_assigned', 'collection_request', (int) $req['request_id'], [
                'assigned_collector_id' => $req['assigned_collector_id'],
                'request_status'        => $req['request_status'],
            ], [
                'assigned_collector_id' => (int) $collector['collector_id'],
                'request_status'        => $newStatus,
                'scheduled_date'        => $scheduledDate ?: $req['preferred_date'],
            ]);

            NotificationService::notify(
                (int) $collector['user_id'],
                'New Collection Assignment',
                sprintf('You have been assigned request %s at %s for %s.', $req['request_reference'], $req['collection_address'], $scheduledDate ?: $req['preferred_date']),
                'info',
                'collection_request',
                (int) $req['request_id']
            );
            NotificationService::notify(
                $householdUserId,
                'Collector Assigned to Your Request',
                sprintf('Collector %s has been assigned to request %s (scheduled %s).', $collector['full_name'], $req['request_reference'], $scheduledDate ?: $req['preferred_date']),
                'success',
                'collection_request',
                (int) $req['request_id']
            );
        });
    }

    public static function updateSchedule(array $actor, int $requestId, string $scheduledDate, string $scheduledWindow): void
    {
        if (!in_array($actor['role_name'], ['head_of_operations', 'admin'], true)) {
            throw new AccessDeniedException('Only Head of Operations or Admin can modify collection schedules.');
        }

        $req = Database::fetch('SELECT * FROM collection_requests WHERE request_id = ?', [$requestId]);
        if (!$req) {
            throw new RuntimeException('Collection request not found.');
        }
        if (in_array($req['request_status'], ['collected', 'delivered', 'cancelled'], true)) {
            throw new RuntimeException('Cannot reschedule a completed or cancelled request.');
        }

        $householdUserId = (int) Database::fetchColumn('SELECT user_id FROM households WHERE household_id = ?', [$req['household_id']]);
        $collectorUserId = $req['assigned_collector_id']
            ? (int) Database::fetchColumn('SELECT user_id FROM collectors WHERE collector_id = ?', [$req['assigned_collector_id']])
            : null;

        Database::transaction(function () use ($actor, $req, $scheduledDate, $scheduledWindow, $householdUserId, $collectorUserId) {
            $nextStatus = in_array($req['request_status'], ['assigned', 'accepted'], true) ? 'scheduled' : $req['request_status'];
            Database::execute(
                'UPDATE collection_requests SET scheduled_date = ?, scheduled_time_window = ?, request_status = ? WHERE request_id = ?',
                [$scheduledDate, $scheduledWindow, $nextStatus, $req['request_id']]
            );

            AuditService::log((int) $actor['user_id'], 'collection_schedule_updated', 'collection_request', (int) $req['request_id'], [
                'scheduled_date'        => $req['scheduled_date'],
                'scheduled_time_window' => $req['scheduled_time_window'],
            ], [
                'scheduled_date'        => $scheduledDate,
                'scheduled_time_window' => $scheduledWindow,
            ]);

            NotificationService::notify(
                $householdUserId,
                'Collection Schedule Updated',
                sprintf('Collection schedule for %s has been updated to %s (%s).', $req['request_reference'], $scheduledDate, $scheduledWindow),
                'warning',
                'collection_request',
                (int) $req['request_id']
            );
            if ($collectorUserId) {
                NotificationService::notify(
                    $collectorUserId,
                    'Collection Schedule Updated',
                    sprintf('Schedule for assigned request %s changed to %s (%s).', $req['request_reference'], $scheduledDate, $scheduledWindow),
                    'warning',
                    'collection_request',
                    (int) $req['request_id']
                );
            }
        });
    }

    /**
     * Collector updates collection progress up to "collected".
     * Marking "collected" creates a separate `collections` record, NOT an aggregation delivery!
     */
    public static function collectorUpdateProgress(array $actor, int $requestId, string $targetStatus, ?string $notes = null, ?string $idemToken = null): array
    {
        if ($actor['role_name'] !== 'collector' || empty($actor['collector_id'])) {
            throw new AccessDeniedException('Only the assigned collector can update collection progress.');
        }

        $allowedTargets = ['accepted', 'scheduled', 'on_the_way', 'collected'];
        if (!in_array($targetStatus, $allowedTargets, true)) {
            throw new RuntimeException('Invalid collection status update. Aggregation deliveries must be recorded by an aggregator.');
        }

        $req = Database::fetch('SELECT * FROM collection_requests WHERE request_id = ?', [$requestId]);
        if (!$req) {
            throw new RuntimeException('Collection request not found.');
        }
        if ((int) $req['assigned_collector_id'] !== (int) $actor['collector_id']) {
            throw new AccessDeniedException('You can only update requests assigned to you.');
        }

        $requireAcceptance = (bool) Database::getSetting('require_collector_acceptance', true);
        $transitions = [
            'assigned'   => $requireAcceptance ? ['accepted'] : ['accepted', 'scheduled', 'on_the_way', 'collected'],
            'accepted'   => ['scheduled', 'on_the_way', 'collected'],
            'scheduled'  => ['on_the_way', 'collected'],
            'on_the_way' => ['collected'],
        ];
        $current = $req['request_status'];
        if (!isset($transitions[$current]) || !in_array($targetStatus, $transitions[$current], true)) {
            if ($current === 'assigned' && $requireAcceptance) {
                throw new RuntimeException('You must explicitly Accept or Decline this assignment before progressing collection.');
            }
            throw new RuntimeException("Cannot transition request from '{$current}' to '{$targetStatus}'.");
        }

        $householdUserId = (int) Database::fetchColumn('SELECT user_id FROM households WHERE household_id = ?', [$req['household_id']]);

        return Database::transaction(function () use ($actor, $req, $targetStatus, $notes, $idemToken, $householdUserId) {
            Idempotency::claim((int) $actor['user_id'], 'collector_progress_' . $req['request_id'], $idemToken);

            Database::execute(
                'UPDATE collection_requests SET request_status = ? WHERE request_id = ?',
                [$targetStatus, $req['request_id']]
            );

            if ($targetStatus === 'accepted') {
                Database::execute(
                    'UPDATE request_collector_assignments
                     SET response_status = "accepted", response_notes = ?, responded_at = NOW()
                     WHERE request_id = ? AND collector_id = ?',
                    [$notes !== null ? trim($notes) : null, $req['request_id'], (int) $actor['collector_id']]
                );
                NotificationService::notifyRole(
                    'head_of_operations',
                    'Assignment Accepted by Collector',
                    sprintf('Collector %s accepted collection request %s.', $actor['full_name'], $req['request_reference']),
                    'success',
                    'collection_request',
                    (int) $req['request_id']
                );
            }

            $collectionId = null;
            $collectionRef = null;

            if ($targetStatus === 'collected') {
                // Prevent duplicate collection records for the same request
                $existingCol = Database::fetch('SELECT collection_id, collection_reference FROM collections WHERE request_id = ?', [$req['request_id']]);
                if ($existingCol) {
                    $collectionId = (int) $existingCol['collection_id'];
                    $collectionRef = (string) $existingCol['collection_reference'];
                } else {
                    $collectionRef = Database::generateReference('COL');
                    Database::execute(
                        'INSERT INTO collections (collection_reference, request_id, household_id, collector_id, collection_date, collection_status, notes)
                         VALUES (?, ?, ?, ?, NOW(), "collected", ?)',
                        [
                            $collectionRef,
                            (int) $req['request_id'],
                            (int) $req['household_id'],
                            (int) $actor['collector_id'],
                            $notes !== null ? trim($notes) : null,
                        ]
                    );
                    $collectionId = Database::lastInsertId();
                }

                NotificationService::notify(
                    $householdUserId,
                    'Plastics Collected',
                    sprintf('Your separated plastics for request %s have been collected (%s). Verified weights will appear after aggregation weighing.', $req['request_reference'], $collectionRef),
                    'success',
                    'collection',
                    $collectionId
                );
                NotificationService::notifyRole(
                    'head_of_operations',
                    'Household Collection Completed',
                    sprintf('Collector %s completed pickup %s for request %s.', $actor['full_name'], $collectionRef, $req['request_reference']),
                    'info',
                    'collection',
                    $collectionId
                );
            } else {
                NotificationService::notify(
                    $householdUserId,
                    'Collection Status Updated',
                    sprintf('Request %s status is now "%s".', $req['request_reference'], ucwords(str_replace('_', ' ', $targetStatus))),
                    'info',
                    'collection_request',
                    (int) $req['request_id']
                );
            }

            AuditService::log((int) $actor['user_id'], 'collection_status_' . $targetStatus, 'collection_request', (int) $req['request_id'], [
                'request_status' => $req['request_status'],
            ], [
                'request_status' => $targetStatus,
                'collection_id'  => $collectionId,
                'notes'          => $notes,
            ]);

            return [
                'request_id'           => (int) $req['request_id'],
                'request_status'       => $targetStatus,
                'collection_id'        => $collectionId,
                'collection_reference' => $collectionRef,
            ];
        });
    }

    /**
     * Allows an assigned collector to decline a household collection assignment with a reason.
     * Returns the request to "pending" (unassigned) so Head of Operations can assign another available collector.
     */
    public static function collectorDeclineAssignment(array $actor, int $requestId, string $reason, ?string $idemToken = null): array
    {
        if ($actor['role_name'] !== 'collector' || empty($actor['collector_id'])) {
            throw new AccessDeniedException('Only the assigned collector can decline an assignment.');
        }

        $reason = trim($reason);
        if ($reason === '') {
            throw new RuntimeException('Please provide a brief reason for declining this assignment.');
        }

        $req = Database::fetch('SELECT * FROM collection_requests WHERE request_id = ?', [$requestId]);
        if (!$req) {
            throw new RuntimeException('Collection request not found.');
        }
        if ((int) $req['assigned_collector_id'] !== (int) $actor['collector_id']) {
            throw new AccessDeniedException('You can only decline collection requests currently assigned to you.');
        }
        if (!in_array($req['request_status'], ['assigned', 'accepted', 'scheduled'], true)) {
            throw new RuntimeException('Cannot decline a request that is already in transit, collected, delivered, or cancelled.');
        }

        $householdUserId = (int) Database::fetchColumn('SELECT user_id FROM households WHERE household_id = ?', [$req['household_id']]);

        return Database::transaction(function () use ($actor, $req, $reason, $idemToken, $householdUserId) {
            Idempotency::claim((int) $actor['user_id'], 'collector_decline_' . $req['request_id'], $idemToken);

            // Record decline response history so Operations sees who declined and why
            Database::execute(
                'INSERT INTO request_collector_assignments (request_id, collector_id, is_primary, response_status, response_notes, responded_at)
                 VALUES (?, ?, 0, "declined", ?, NOW())
                 ON DUPLICATE KEY UPDATE is_primary = 0, response_status = "declined", response_notes = VALUES(response_notes), responded_at = NOW()',
                [$req['request_id'], (int) $actor['collector_id'], mb_substr($reason, 0, 250)]
            );

            // Return request to Pending first, then try auto-reassigning to another available collector
            Database::execute(
                'UPDATE collection_requests
                 SET assigned_collector_id = NULL, request_status = "pending"
                 WHERE request_id = ?',
                [$req['request_id']]
            );

            AuditService::log((int) $actor['user_id'], 'collector_assignment_declined', 'collection_request', (int) $req['request_id'], [
                'assigned_collector_id' => (int) $actor['collector_id'],
                'request_status'        => $req['request_status'],
            ], [
                'assigned_collector_id' => null,
                'request_status'        => 'pending',
                'decline_reason'        => $reason,
            ]);

            $reassigned = null;
            $finalStatus = 'pending';
            if ((bool) Database::getSetting('auto_assign_available_collector', true)) {
                $hhArea = (string) (Database::fetchColumn('SELECT area FROM households WHERE household_id = ?', [$req['household_id']]) ?: '');
                $nextCollector = self::findBestAvailableCollector((int) $req['request_id'], $hhArea, [(int) $actor['collector_id']]);
                if ($nextCollector) {
                    $reassigned = $nextCollector;
                    $finalStatus = 'assigned';
                    Database::execute(
                        'UPDATE collection_requests
                         SET assigned_collector_id = ?, request_status = "assigned"
                         WHERE request_id = ?',
                        [(int) $nextCollector['collector_id'], $req['request_id']]
                    );
                    Database::execute(
                        'INSERT INTO request_collector_assignments (request_id, collector_id, is_primary, response_status, assigned_by)
                         VALUES (?, ?, 1, "pending", NULL)
                         ON DUPLICATE KEY UPDATE is_primary = 1, response_status = "pending", response_notes = NULL, responded_at = NULL, assigned_at = NOW()',
                        [$req['request_id'], (int) $nextCollector['collector_id']]
                    );

                    AuditService::log(null, 'collector_auto_reassigned', 'collection_request', (int) $req['request_id'], [
                        'previous_collector_id' => (int) $actor['collector_id'],
                    ], [
                        'assigned_collector_id' => (int) $nextCollector['collector_id'],
                        'collector_name'        => $nextCollector['full_name'],
                        'request_status'        => 'assigned',
                    ]);

                    NotificationService::notify(
                        (int) $nextCollector['user_id'],
                        'New Auto-Assigned Plastic Collection (' . $req['request_reference'] . ')',
                        sprintf('Request %s at %s was automatically reassigned to you. Please Accept or Decline on your dashboard.', $req['request_reference'], $req['collection_address']),
                        'info',
                        'collection_request',
                        (int) $req['request_id']
                    );
                }
            }

            if ($reassigned) {
                NotificationService::notifyRole(
                    'head_of_operations',
                    'Collector Declined — Auto-Reassigned (' . $req['request_reference'] . ')',
                    sprintf('Collector %s declined request %s (%s). System automatically reassigned it to %s (pending acceptance).', $actor['full_name'], $req['request_reference'], $reason, $reassigned['full_name']),
                    'info',
                    'collection_request',
                    (int) $req['request_id']
                );
                NotificationService::notify(
                    $householdUserId,
                    'Collector Reassigned to Your Request',
                    sprintf('Your collection request %s has been reassigned to %s (awaiting collector confirmation).', $req['request_reference'], $reassigned['full_name']),
                    'info',
                    'collection_request',
                    (int) $req['request_id']
                );
            } else {
                NotificationService::notifyRole(
                    'head_of_operations',
                    'Collector Declined Assignment (' . $req['request_reference'] . ')',
                    sprintf('Collector %s declined request %s. Reason: %s. No other available collector found — returned to Pending for manual assignment.', $actor['full_name'], $req['request_reference'], $reason),
                    'warning',
                    'collection_request',
                    (int) $req['request_id']
                );
                NotificationService::notify(
                    $householdUserId,
                    'Collection Request Being Reassigned',
                    sprintf('Your plastic collection request %s is being assigned to another available collector. We will notify you once confirmed.', $req['request_reference']),
                    'info',
                    'collection_request',
                    (int) $req['request_id']
                );
            }

            return [
                'request_id'                => (int) $req['request_id'],
                'request_status'            => $finalStatus,
                'decline_reason'            => $reason,
                'reassigned_collector_id'   => $reassigned ? (int) $reassigned['collector_id'] : null,
                'reassigned_collector_name' => $reassigned ? (string) $reassigned['full_name'] : null,
            ];
        });
    }

    public static function cancelRequest(array $actor, int $requestId, string $reason): void
    {
        $req = Database::fetch('SELECT * FROM collection_requests WHERE request_id = ?', [$requestId]);
        if (!$req) {
            throw new RuntimeException('Collection request not found.');
        }

        if ($actor['role_name'] === 'household') {
            RBAC::assertHouseholdOwnership($actor, (int) $req['household_id']);
            if (!in_array($req['request_status'], ['pending', 'assigned'], true)) {
                throw new RuntimeException('Households can only cancel requests before a collector has accepted them. Please contact operations for accepted or scheduled requests.');
            }
        } elseif (!in_array($actor['role_name'], ['head_of_operations', 'admin'], true)) {
            throw new AccessDeniedException('You are not authorized to cancel this request.');
        }

        if (in_array($req['request_status'], ['collected', 'delivered', 'cancelled'], true)) {
            throw new RuntimeException('Cannot cancel a request that is already collected, delivered, or cancelled.');
        }

        Database::transaction(function () use ($actor, $req, $reason) {
            Database::execute(
                'UPDATE collection_requests SET request_status = "cancelled", cancellation_reason = ?, cancelled_by = ? WHERE request_id = ?',
                [trim($reason) ?: 'Cancelled by authorized user', (int) $actor['user_id'], $req['request_id']]
            );
            AuditService::log((int) $actor['user_id'], 'collection_request_cancelled', 'collection_request', (int) $req['request_id'], [
                'request_status' => $req['request_status'],
            ], [
                'request_status'      => 'cancelled',
                'cancellation_reason' => $reason,
            ]);
        });
    }
}
