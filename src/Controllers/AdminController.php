<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\RBAC;
use App\Core\Request;
use App\Core\Response;
use App\Services\AccountService;
use App\Services\AuditService;
use App\Services\BackupService;
use Throwable;

class AdminController
{
    public function users(Request $request): void
    {
        $actor = RBAC::requireRole(['admin', 'head_of_operations']);
        $roleFilter = (string) $request->query('role', '');
        $search = (string) $request->query('q', '');

        $where = ['1 = 1'];
        $params = [];
        if ($roleFilter !== '') {
            $where[] = 'r.role_name = ?';
            $params[] = $roleFilter;
        }
        if ($search !== '') {
            $where[] = '(u.full_name LIKE ? OR u.email LIKE ? OR u.username LIKE ?)';
            $params[] = '%' . $search . '%';
            $params[] = '%' . $search . '%';
            $params[] = '%' . $search . '%';
        }

        $users = Database::fetchAll(
            'SELECT u.user_id, u.full_name, u.email, u.username, u.phone, u.account_status, u.created_at, u.last_login_at,
                    r.role_name, r.display_name AS role_display_name
             FROM users u
             INNER JOIN roles r ON r.role_id = u.role_id
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY u.user_id DESC',
            $params
        );

        $permCfg = require dirname(__DIR__, 2) . '/config/permissions.php';
        $creatableRoles = $permCfg['account_creation_matrix'][$actor['role_name']] ?? [];
        $allRoles = Database::fetchAll('SELECT * FROM roles ORDER BY role_id ASC');
        $points = Database::fetchAll('SELECT * FROM aggregation_points WHERE status = "active" ORDER BY name ASC');

        Response::render('modules/users_manage', [
            'pageTitle'      => 'User & Account Management',
            'users'          => $users,
            'allRoles'       => $allRoles,
            'creatableRoles' => $creatableRoles,
            'points'         => $points,
            'roleFilter'     => $roleFilter,
            'search'         => $search,
            'isAdmin'        => $actor['role_name'] === 'admin',
        ]);
    }

    public function createUser(Request $request): void
    {
        $actor = RBAC::requireRole(['admin', 'head_of_operations']);
        // AccountService::createAccount strictly enforces Section 4 matrix (AccessDeniedException -> HTTP 403 if HoO attempts Admin/HoO!)
        $res = AccountService::createAccount($actor, $request->post);
        Auth::flash('success', sprintf('New %s account created successfully (User #%d).', ucwords(str_replace('_', ' ', $res['role_name'])), $res['user_id']));
        Response::redirect('/users');
    }

    public function updateUserStatus(Request $request, array $params): void
    {
        $actor = RBAC::requireRole(['admin', 'head_of_operations']);
        AccountService::updateAccountStatus($actor, (int) $params['id'], (string) $request->post('account_status', ''));
        Auth::flash('success', 'Account status updated. All historical records have been preserved.');
        Response::redirect('/users');
    }

    public function updateUserRole(Request $request, array $params): void
    {
        $actor = RBAC::requireRole('admin', 'Only a System Administrator can change role assignments.');
        AccountService::updateUserRole($actor, (int) $params['id'], (string) $request->post('role_name', ''));
        Auth::flash('success', 'User role assignment updated and audited.');
        Response::redirect('/users');
    }

    public function settings(Request $request): void
    {
        $actor = RBAC::requireRole(['admin', 'head_of_operations']);
        $settings = Database::getAllSettings();
        $isAdmin = $actor['role_name'] === 'admin';

        $roles = $isAdmin ? Database::fetchAll('SELECT * FROM roles ORDER BY role_id') : [];
        $permissions = $isAdmin ? Database::fetchAll('SELECT * FROM permissions ORDER BY module_name, permission_id') : [];
        $rolePermMap = [];
        if ($isAdmin) {
            foreach (Database::fetchAll('SELECT role_id, permission_id FROM role_permissions') as $rp) {
                $rolePermMap[(int) $rp['role_id']][(int) $rp['permission_id']] = true;
            }
        }

        Response::render('modules/admin_settings', [
            'pageTitle'   => 'System Configuration & Permissions',
            'settings'    => $settings,
            'isAdmin'     => $isAdmin,
            'roles'       => $roles,
            'permissions' => $permissions,
            'rolePermMap' => $rolePermMap,
        ]);
    }

    public function updateSettings(Request $request): void
    {
        $actor = RBAC::requireRole(['admin', 'head_of_operations']);
        $isAdmin = $actor['role_name'] === 'admin';
        $submitted = (array) ($request->post['settings'] ?? []);

        $existing = Database::getAllSettings();
        $updated = [];

        foreach ($submitted as $key => $val) {
            if (!isset($existing[$key])) {
                continue;
            }
            if (!$isAdmin && !(bool) $existing[$key]['ops_editable']) {
                continue;
            }
            $newVal = trim((string) $val);
            if ($newVal !== (string) $existing[$key]['setting_value']) {
                Database::execute(
                    'UPDATE system_settings SET setting_value = ?, updated_by = ? WHERE setting_key = ?',
                    [$newVal, (int) $actor['user_id'], $key]
                );
                $updated[$key] = ['old' => $existing[$key]['setting_value'], 'new' => $newVal];
            }
        }

        if (!empty($updated)) {
            AuditService::log((int) $actor['user_id'], 'system_settings_updated', 'system_settings', 'bulk', null, $updated);
            Auth::flash('success', count($updated) . ' system configuration setting(s) updated.');
        } else {
            Auth::flash('info', 'No settings were changed.');
        }
        Response::redirect('/admin/settings');
    }

    public function updateRolePermissions(Request $request): void
    {
        $actor = RBAC::requireRole('admin', 'Only System Administrators can modify role permissions.');
        $roleId = $request->int('role_id');
        $permIds = array_map('intval', (array) ($request->post['permission_ids'] ?? []));

        $role = Database::fetch('SELECT * FROM roles WHERE role_id = ?', [$roleId]);
        if (!$role) {
            Auth::flash('danger', 'Role not found.');
            Response::redirect('/admin/settings');
        }
        if ($role['role_name'] === 'admin') {
            Auth::flash('warning', 'Administrator core permissions cannot be stripped.');
            Response::redirect('/admin/settings');
        }

        Database::transaction(function () use ($actor, $role, $permIds) {
            $oldPerms = Database::fetchAll('SELECT permission_id FROM role_permissions WHERE role_id = ?', [$role['role_id']]);
            Database::execute('DELETE FROM role_permissions WHERE role_id = ?', [$role['role_id']]);
            foreach (array_unique(array_filter($permIds)) as $pid) {
                Database::execute('INSERT INTO role_permissions (role_id, permission_id) VALUES (?, ?)', [$role['role_id'], $pid]);
            }
            AuditService::log((int) $actor['user_id'], 'role_permissions_updated', 'role', (int) $role['role_id'], [
                'permission_ids' => array_column($oldPerms, 'permission_id'),
            ], [
                'role_name'      => $role['role_name'],
                'permission_ids' => $permIds,
            ]);
        });

        Auth::flash('success', 'Permissions updated for role: ' . $role['display_name']);
        Response::redirect('/admin/settings');
    }

    public function auditLogs(Request $request): void
    {
        $actor = RBAC::requireRole(['admin', 'head_of_operations']);
        $filters = [
            'entity_type' => $request->query('entity_type'),
            'action'      => $request->query('action'),
            'date_from'   => $request->query('date_from'),
            'date_to'     => $request->query('date_to'),
            'ops_only'    => $actor['role_name'] === 'head_of_operations',
        ];
        $logs = AuditService::listLogs($filters, 100, 0);

        Response::render('modules/audit_logs', [
            'pageTitle' => 'Audit Trail & Activity Logs',
            'logs'      => $logs,
            'filters'   => $filters,
        ]);
    }

    public function backups(Request $request): void
    {
        RBAC::requireRole('admin', 'Only System Administrators can manage database backups.');
        Response::render('modules/admin_backups', [
            'pageTitle' => 'Database Backup & Recovery',
            'backups'   => BackupService::listBackups(),
        ]);
    }

    public function createBackup(Request $request): void
    {
        $actor = RBAC::requireRole('admin');
        try {
            $res = BackupService::createSqlBackup($actor, (string) $request->post('notes', ''));
            Auth::flash('success', sprintf('SQL backup "%s" created (%.1f KB).', $res['filename'], $res['size'] / 1024));
        } catch (Throwable $e) {
            Auth::flash('danger', $e->getMessage());
        }
        Response::redirect('/admin/backups');
    }

    public function downloadBackup(Request $request, array $params): void
    {
        RBAC::requireRole('admin');
        $backup = Database::fetch('SELECT * FROM backup_logs WHERE backup_id = ?', [(int) $params['id']]);
        if (!$backup) {
            Response::notFound('Backup record not found.');
            return;
        }
        $appCfg = require dirname(__DIR__, 2) . '/config/app.php';
        $safeName = basename((string) $backup['filename']);
        $fullPath = $appCfg['backup_path'] . DIRECTORY_SEPARATOR . $safeName;
        if (!is_file($fullPath)) {
            Response::notFound('Backup file missing on disk.');
            return;
        }
        header('Content-Type: application/sql');
        header('Content-Disposition: attachment; filename="' . $safeName . '"');
        header('Content-Length: ' . filesize($fullPath));
        readfile($fullPath);
        exit;
    }
}
