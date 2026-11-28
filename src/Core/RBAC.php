<?php
declare(strict_types=1);

namespace App\Core;

class AccessDeniedException extends \RuntimeException
{
}

class RBAC
{
    private static ?array $permConfig = null;

    private static function config(): array
    {
        if (self::$permConfig === null) {
            self::$permConfig = require dirname(__DIR__, 2) . '/config/permissions.php';
        }
        return self::$permConfig;
    }

    public static function requireAuth(): array
    {
        $user = Auth::user();
        if (!$user) {
            if (PHP_SAPI === 'cli') {
                throw new AccessDeniedException('Authentication required.');
            }
            Auth::flash('warning', 'Please log in to continue.');
            Response::redirect('/login');
        }
        return $user;
    }

    public static function hasRole(string|array $roles, ?array $user = null): bool
    {
        $user = $user ?? Auth::user();
        if (!$user) {
            return false;
        }
        $roles = (array) $roles;
        return in_array($user['role_name'], $roles, true);
    }

    public static function requireRole(string|array $roles, string $message = 'You are not authorized to access this area.'): array
    {
        $user = self::requireAuth();
        if (!self::hasRole($roles, $user)) {
            throw new AccessDeniedException($message);
        }
        return $user;
    }

    public static function hasPermission(string $permissionKey, ?array $user = null): bool
    {
        $user = $user ?? Auth::user();
        if (!$user) {
            return false;
        }
        return in_array($permissionKey, $user['permissions'] ?? [], true);
    }

    public static function requirePermission(string $permissionKey, string $message = 'Insufficient permissions for this action.'): array
    {
        $user = self::requireAuth();
        if (!self::hasPermission($permissionKey, $user)) {
            throw new AccessDeniedException($message);
        }
        return $user;
    }

    /**
     * Enforces Section 4 Account Creation Rules strictly at the backend.
     */
    public static function canCreateAccountRole(array $actor, string $targetRoleName): bool
    {
        $matrix = self::config()['account_creation_matrix'];
        $allowed = $matrix[$actor['role_name']] ?? [];
        return in_array($targetRoleName, $allowed, true);
    }

    public static function assertCanCreateAccountRole(array $actor, string $targetRoleName): void
    {
        if (!self::canCreateAccountRole($actor, $targetRoleName)) {
            throw new AccessDeniedException(
                sprintf('Role "%s" is not authorized to create "%s" accounts.', $actor['role_display_name'], $targetRoleName)
            );
        }
    }

    /**
     * Enforces that no user can change their own role, and Head of Operations
     * cannot suspend/deactivate/modify Admin or Head of Operations accounts.
     */
    public static function assertCanManageTargetUser(array $actor, array $targetUser, bool $isRoleChange = false): void
    {
        if ((int) $actor['user_id'] === (int) $targetUser['user_id']) {
            throw new AccessDeniedException('Users cannot change their own role or deactivate their own account.');
        }

        if ($actor['role_name'] === 'admin') {
            return;
        }

        if ($actor['role_name'] === 'head_of_operations') {
            if ($isRoleChange) {
                throw new AccessDeniedException('Only a System Administrator can change user role assignments.');
            }
            $manageable = self::config()['ops_manageable_roles'];
            if (!in_array($targetUser['role_name'], $manageable, true)) {
                throw new AccessDeniedException('Head of Operations cannot manage Admin or Head of Operations accounts.');
            }
            return;
        }

        throw new AccessDeniedException('You are not authorized to manage other user accounts.');
    }

    /**
     * Returns aggregation_point_ids actively assigned to an aggregator.
     */
    public static function assignedAggregationPointIds(int $aggregatorId): array
    {
        $rows = Database::fetchAll(
            'SELECT aggregation_point_id
             FROM aggregator_point_assignments
             WHERE aggregator_id = ? AND status = "active"
               AND (assigned_to IS NULL OR assigned_to >= CURDATE())',
            [$aggregatorId]
        );
        return array_map('intval', array_column($rows, 'aggregation_point_id'));
    }

    public static function assertAggregatorPointAccess(array $user, int $pointId): void
    {
        if (in_array($user['role_name'], ['admin', 'head_of_operations'], true)) {
            return;
        }
        if ($user['role_name'] !== 'aggregator' || empty($user['aggregator_id'])) {
            throw new AccessDeniedException('Only authorized aggregators can manage this aggregation point.');
        }
        $allowed = self::assignedAggregationPointIds((int) $user['aggregator_id']);
        if (!in_array($pointId, $allowed, true)) {
            throw new AccessDeniedException('You are not assigned to this aggregation point.');
        }
    }

    public static function assertHouseholdOwnership(array $user, int $householdId): void
    {
        if (in_array($user['role_name'], ['admin', 'head_of_operations'], true)) {
            return;
        }
        if ($user['role_name'] === 'household' && (int) ($user['household_id'] ?? 0) === $householdId) {
            return;
        }
        throw new AccessDeniedException('Access denied: you may only access your own household records.');
    }

    public static function assertPlantOwnership(array $user, int $plantId): void
    {
        if (in_array($user['role_name'], ['admin', 'head_of_operations'], true)) {
            return;
        }
        if ($user['role_name'] === 'recycling_plant' && (int) ($user['recycling_plant_id'] ?? 0) === $plantId) {
            return;
        }
        throw new AccessDeniedException('Access denied: this transfer belongs to a different recycling plant.');
    }
}
