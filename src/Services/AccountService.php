<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\RBAC;
use App\Core\Validator;
use RuntimeException;

class AccountService
{
    public static function registerHousehold(array $data): array
    {
        $v = new Validator();
        $v->required('full_name', $data['full_name'] ?? '', 'Full name')
          ->required('email', $data['email'] ?? '', 'Email')
          ->email('email', $data['email'] ?? '')
          ->required('username', $data['username'] ?? '', 'Username')
          ->minLength('username', $data['username'] ?? '', 3, 'Username')
          ->required('phone', $data['phone'] ?? '', 'Phone number')
          ->required('password', $data['password'] ?? '', 'Password')
          ->minLength('password', $data['password'] ?? '', 8, 'Password')
          ->required('address', $data['address'] ?? '', 'Collection address')
          ->required('area', $data['area'] ?? '', 'Area / Neighbourhood');

        if ($v->fails()) {
            throw new RuntimeException($v->firstError());
        }

        if (isset($data['password_confirm']) && $data['password'] !== $data['password_confirm']) {
            throw new RuntimeException('Password confirmation does not match.');
        }

        self::assertUniqueIdentity($data['email'], $data['username']);

        $verificationMode = (string) Database::getSetting('household_verification_mode', 'instant_active');
        $status = $verificationMode === 'ops_approval_required' ? 'pending_verification' : 'active';

        return Database::transaction(function () use ($data, $status) {
            $roleId = (int) Database::fetchColumn('SELECT role_id FROM roles WHERE role_name = "household"');
            $hash = password_hash((string) $data['password'], PASSWORD_BCRYPT);

            Database::execute(
                'INSERT INTO users (full_name, email, username, phone, password_hash, role_id, account_status)
                 VALUES (?, ?, ?, ?, ?, ?, ?)',
                [
                    trim((string) $data['full_name']),
                    strtolower(trim((string) $data['email'])),
                    strtolower(trim((string) $data['username'])),
                    trim((string) $data['phone']),
                    $hash,
                    $roleId,
                    $status,
                ]
            );
            $userId = Database::lastInsertId();

            Database::execute(
                'INSERT INTO households (user_id, address, area, additional_location_details, contact_number)
                 VALUES (?, ?, ?, ?, ?)',
                [
                    $userId,
                    trim((string) $data['address']),
                    trim((string) $data['area']),
                    trim((string) ($data['additional_location_details'] ?? '')),
                    trim((string) ($data['contact_number'] ?? $data['phone'])),
                ]
            );
            $householdId = Database::lastInsertId();

            AuditService::log($userId, 'household_registered', 'user', $userId, null, [
                'role' => 'household',
                'area' => trim((string) $data['area']),
                'account_status' => $status,
            ]);

            NotificationService::notify(
                $userId,
                'Welcome to Bolaman Plastic Collection',
                'Your household account has been created. Review our plastic separation guide before submitting your first plastic collection request.',
                'success',
                'household',
                $householdId
            );
            NotificationService::notifyRole(
                'head_of_operations',
                'New Household Registered',
                sprintf('%s (%s) registered a household account.', trim((string) $data['full_name']), trim((string) $data['area'])),
                'info',
                'household',
                $householdId
            );

            return [
                'user_id'        => $userId,
                'household_id'   => $householdId,
                'account_status' => $status,
            ];
        });
    }

    public static function createAccount(array $actor, array $data): array
    {
        $targetRole = trim((string) ($data['role_name'] ?? ''));
        RBAC::assertCanCreateAccountRole($actor, $targetRole);

        $v = new Validator();
        $v->required('full_name', $data['full_name'] ?? '', 'Full name')
          ->required('email', $data['email'] ?? '', 'Email')
          ->email('email', $data['email'] ?? '')
          ->required('username', $data['username'] ?? '', 'Username')
          ->minLength('username', $data['username'] ?? '', 3, 'Username')
          ->required('phone', $data['phone'] ?? '', 'Phone number')
          ->required('password', $data['password'] ?? '', 'Password')
          ->minLength('password', $data['password'] ?? '', 8, 'Password');

        if ($targetRole === 'recycling_plant') {
            $v->required('plant_name', $data['plant_name'] ?? '', 'Recycling plant name')
              ->required('plant_address', $data['plant_address'] ?? '', 'Plant address');
        }
        if ($targetRole === 'household') {
            $v->required('address', $data['address'] ?? '', 'Address')
              ->required('area', $data['area'] ?? '', 'Area');
        }
        if ($v->fails()) {
            throw new RuntimeException($v->firstError());
        }

        self::assertUniqueIdentity($data['email'], $data['username']);

        return Database::transaction(function () use ($actor, $data, $targetRole) {
            $roleId = (int) Database::fetchColumn('SELECT role_id FROM roles WHERE role_name = ?', [$targetRole]);
            if ($roleId <= 0) {
                throw new RuntimeException('Invalid role specified.');
            }

            $hash = password_hash((string) $data['password'], PASSWORD_BCRYPT);
            Database::execute(
                'INSERT INTO users (full_name, email, username, phone, password_hash, role_id, account_status, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, "active", ?)',
                [
                    trim((string) $data['full_name']),
                    strtolower(trim((string) $data['email'])),
                    strtolower(trim((string) $data['username'])),
                    trim((string) $data['phone']),
                    $hash,
                    $roleId,
                    (int) $actor['user_id'],
                ]
            );
            $userId = Database::lastInsertId();
            $profileId = null;

            switch ($targetRole) {
                case 'collector':
                    $defaultPointId = !empty($data['default_aggregation_point_id']) ? (int) $data['default_aggregation_point_id'] : null;
                    $collectorType = in_array($data['collector_type'] ?? 'unspecified', ['unspecified', 'employee', 'independent'], true)
                        ? $data['collector_type'] : 'unspecified';
                    Database::execute(
                        'INSERT INTO collectors (user_id, default_aggregation_point_id, assigned_area, collector_type, availability_status)
                         VALUES (?, ?, ?, ?, "available")',
                        [$userId, $defaultPointId, trim((string) ($data['assigned_area'] ?? '')), $collectorType]
                    );
                    $profileId = Database::lastInsertId();
                    break;

                case 'aggregator':
                    Database::execute('INSERT INTO aggregators (user_id, status) VALUES (?, "active")', [$userId]);
                    $profileId = Database::lastInsertId();
                    $pointIds = $data['aggregation_point_ids'] ?? [];
                    if (!empty($data['aggregation_point_id'])) {
                        $pointIds[] = (int) $data['aggregation_point_id'];
                    }
                    foreach (array_unique(array_filter(array_map('intval', (array) $pointIds))) as $ptId) {
                        Database::execute(
                            'INSERT INTO aggregator_point_assignments (aggregator_id, aggregation_point_id, assigned_from, status, assigned_by)
                             VALUES (?, ?, CURDATE(), "active", ?)',
                            [$profileId, $ptId, (int) $actor['user_id']]
                        );
                    }
                    break;

                case 'recycling_plant':
                    Database::execute(
                        'INSERT INTO recycling_plants (user_id, plant_name, address, contact_information, status)
                         VALUES (?, ?, ?, ?, "active")',
                        [
                            $userId,
                            trim((string) $data['plant_name']),
                            trim((string) $data['plant_address']),
                            trim((string) ($data['contact_information'] ?? $data['phone'])),
                        ]
                    );
                    $profileId = Database::lastInsertId();
                    break;

                case 'household':
                    Database::execute(
                        'INSERT INTO households (user_id, address, area, additional_location_details, contact_number)
                         VALUES (?, ?, ?, ?, ?)',
                        [
                            $userId,
                            trim((string) $data['address']),
                            trim((string) $data['area']),
                            trim((string) ($data['additional_location_details'] ?? '')),
                            trim((string) ($data['contact_number'] ?? $data['phone'])),
                        ]
                    );
                    $profileId = Database::lastInsertId();
                    break;
            }

            AuditService::log((int) $actor['user_id'], 'account_created', 'user', $userId, null, [
                'full_name' => trim((string) $data['full_name']),
                'email'     => strtolower(trim((string) $data['email'])),
                'role_name' => $targetRole,
                'profile_id' => $profileId,
            ]);

            NotificationService::notify(
                $userId,
                'Account Created',
                sprintf('Your %s account on Bolaman Plastic Collection Management System is now active.', ucwords(str_replace('_', ' ', $targetRole))),
                'success',
                'user',
                $userId
            );

            return ['user_id' => $userId, 'profile_id' => $profileId, 'role_name' => $targetRole];
        });
    }

    public static function updateAccountStatus(array $actor, int $targetUserId, string $newStatus): void
    {
        if (!in_array($newStatus, ['active', 'suspended', 'deactivated'], true)) {
            throw new RuntimeException('Invalid account status.');
        }

        $target = Database::fetch(
            'SELECT u.*, r.role_name FROM users u INNER JOIN roles r ON r.role_id = u.role_id WHERE u.user_id = ?',
            [$targetUserId]
        );
        if (!$target) {
            throw new RuntimeException('Target user not found.');
        }

        RBAC::assertCanManageTargetUser($actor, $target, false);

        Database::transaction(function () use ($actor, $target, $newStatus) {
            Database::execute('UPDATE users SET account_status = ? WHERE user_id = ?', [$newStatus, $target['user_id']]);

            AuditService::log((int) $actor['user_id'], 'account_status_changed', 'user', (int) $target['user_id'], [
                'account_status' => $target['account_status'],
            ], [
                'account_status' => $newStatus,
            ]);

            NotificationService::notify(
                (int) $target['user_id'],
                'Account Status Updated',
                sprintf('Your account status was changed to "%s".', ucfirst($newStatus)),
                $newStatus === 'active' ? 'success' : 'warning',
                'user',
                (int) $target['user_id']
            );
        });
    }

    public static function updateUserRole(array $actor, int $targetUserId, string $newRoleName): void
    {
        $target = Database::fetch(
            'SELECT u.*, r.role_name FROM users u INNER JOIN roles r ON r.role_id = u.role_id WHERE u.user_id = ?',
            [$targetUserId]
        );
        if (!$target) {
            throw new RuntimeException('Target user not found.');
        }

        RBAC::assertCanManageTargetUser($actor, $target, true);
        RBAC::assertCanCreateAccountRole($actor, $newRoleName);

        $newRoleId = (int) Database::fetchColumn('SELECT role_id FROM roles WHERE role_name = ?', [$newRoleName]);
        if ($newRoleId <= 0) {
            throw new RuntimeException('Invalid role selected.');
        }

        Database::transaction(function () use ($actor, $target, $newRoleId, $newRoleName) {
            Database::execute('UPDATE users SET role_id = ? WHERE user_id = ?', [$newRoleId, $target['user_id']]);

            // Ensure role profile exists if promoted/moved
            if ($newRoleName === 'collector' && !Database::fetchColumn('SELECT collector_id FROM collectors WHERE user_id = ?', [$target['user_id']])) {
                Database::execute('INSERT INTO collectors (user_id, availability_status) VALUES (?, "available")', [$target['user_id']]);
            } elseif ($newRoleName === 'aggregator' && !Database::fetchColumn('SELECT aggregator_id FROM aggregators WHERE user_id = ?', [$target['user_id']])) {
                Database::execute('INSERT INTO aggregators (user_id, status) VALUES (?, "active")', [$target['user_id']]);
            }

            AuditService::log((int) $actor['user_id'], 'user_role_changed', 'user', (int) $target['user_id'], [
                'role_name' => $target['role_name'],
            ], [
                'role_name' => $newRoleName,
            ]);

            NotificationService::notify(
                (int) $target['user_id'],
                'Role Assignment Updated',
                sprintf('Your system role has been updated to %s.', ucwords(str_replace('_', ' ', $newRoleName))),
                'info',
                'user',
                (int) $target['user_id']
            );
        });
    }

    public static function updateOwnProfile(array $actor, array $data): void
    {
        $v = new Validator();
        $v->required('full_name', $data['full_name'] ?? '', 'Full name')
          ->required('phone', $data['phone'] ?? '', 'Phone number');
        if ($v->fails()) {
            throw new RuntimeException($v->firstError());
        }

        Database::transaction(function () use ($actor, $data) {
            Database::execute(
                'UPDATE users SET full_name = ?, phone = ? WHERE user_id = ?',
                [trim((string) $data['full_name']), trim((string) $data['phone']), (int) $actor['user_id']]
            );

            if (!empty($data['new_password'])) {
                if (mb_strlen((string) $data['new_password']) < 8) {
                    throw new RuntimeException('New password must be at least 8 characters.');
                }
                $currentHash = (string) Database::fetchColumn('SELECT password_hash FROM users WHERE user_id = ?', [$actor['user_id']]);
                if (!password_verify((string) ($data['current_password'] ?? ''), $currentHash)) {
                    throw new RuntimeException('Current password is incorrect.');
                }
                Database::execute(
                    'UPDATE users SET password_hash = ? WHERE user_id = ?',
                    [password_hash((string) $data['new_password'], PASSWORD_BCRYPT), (int) $actor['user_id']]
                );
            }

            if ($actor['role_name'] === 'household' && !empty($actor['household_id'])) {
                Database::execute(
                    'UPDATE households SET address = ?, area = ?, additional_location_details = ?, contact_number = ? WHERE household_id = ?',
                    [
                        trim((string) ($data['address'] ?? '')),
                        trim((string) ($data['area'] ?? '')),
                        trim((string) ($data['additional_location_details'] ?? '')),
                        trim((string) ($data['contact_number'] ?? $data['phone'])),
                        (int) $actor['household_id'],
                    ]
                );
            }

            AuditService::log((int) $actor['user_id'], 'profile_updated', 'user', (int) $actor['user_id'], null, [
                'full_name' => trim((string) $data['full_name']),
                'phone'     => trim((string) $data['phone']),
            ]);
        });
    }

    public static function updateCollectorAvailability(array $actor, int $collectorId, string $availabilityStatus, ?string $notes = null): void
    {
        if (!in_array($availabilityStatus, ['available', 'busy', 'unavailable', 'on_leave'], true)) {
            throw new RuntimeException('Invalid availability status.');
        }

        if ($actor['role_name'] === 'collector') {
            if ((int) ($actor['collector_id'] ?? 0) !== $collectorId) {
                throw new \App\Core\AccessDeniedException('Collectors can only update their own availability.');
            }
        } elseif (!in_array($actor['role_name'], ['head_of_operations', 'admin'], true)) {
            throw new \App\Core\AccessDeniedException('Not authorized to update collector availability.');
        }

        $old = Database::fetch('SELECT availability_status, availability_notes FROM collectors WHERE collector_id = ?', [$collectorId]);
        if (!$old) {
            throw new RuntimeException('Collector record not found.');
        }

        Database::execute(
            'UPDATE collectors SET availability_status = ?, availability_notes = ? WHERE collector_id = ?',
            [$availabilityStatus, $notes !== null ? trim($notes) : null, $collectorId]
        );

        AuditService::log((int) $actor['user_id'], 'collector_availability_updated', 'collector', $collectorId, $old, [
            'availability_status' => $availabilityStatus,
            'availability_notes'  => $notes,
        ]);
    }

    private static function assertUniqueIdentity(string $email, string $username): void
    {
        $exists = Database::fetch(
            'SELECT user_id FROM users WHERE email = ? OR username = ? LIMIT 1',
            [strtolower(trim($email)), strtolower(trim($username))]
        );
        if ($exists) {
            throw new RuntimeException('An account with that email address or username already exists.');
        }
    }
}
