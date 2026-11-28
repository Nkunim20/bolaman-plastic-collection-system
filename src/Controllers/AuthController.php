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
use Throwable;

class AuthController
{
    public function showLogin(Request $request): void
    {
        if (Auth::check()) {
            Response::redirect('/dashboard');
        }
        Response::render('auth/login', [
            'pageTitle' => 'Sign In — Bolaman PCMS',
        ], 'layouts/auth');
    }

    public function login(Request $request): void
    {
        $identity = (string) $request->post('identity', '');
        $password = (string) $request->post('password', '');

        $result = Auth::attempt($identity, $password);
        if (!$result['ok']) {
            Auth::flash('danger', $result['error']);
            Response::redirect('/login');
        }

        $user = $result['user'];
        AuditService::log((int) $user['user_id'], 'user_login', 'user', (int) $user['user_id'], null, [
            'role' => $user['role_name'],
        ]);
        Auth::flash('success', 'Welcome back, ' . $user['full_name'] . '!');
        Response::redirect('/dashboard');
    }

    public function showRegister(Request $request): void
    {
        if (Auth::check()) {
            Response::redirect('/dashboard');
        }
        $guidelines = Database::fetchAll('SELECT * FROM separation_guidelines WHERE is_active = 1 ORDER BY display_order ASC');
        Response::render('auth/register', [
            'pageTitle'  => 'Household Registration — Bolaman PCMS',
            'guidelines' => $guidelines,
        ], 'layouts/auth');
    }

    public function register(Request $request): void
    {
        try {
            $res = AccountService::registerHousehold($request->post);
            if ($res['account_status'] === 'active') {
                $user = Auth::loadFullUser($res['user_id']);
                Auth::loginUser($user);
                Auth::flash('success', 'Registration successful! Welcome to Bolaman Plastic Collection.');
                Response::redirect('/dashboard');
            }
            Auth::flash('info', 'Account registered and awaiting verification by Bolaman operations.');
            Response::redirect('/login');
        } catch (Throwable $e) {
            Auth::flash('danger', $e->getMessage());
            Response::redirect('/register');
        }
    }

    public function logout(Request $request): void
    {
        $user = Auth::user();
        if ($user) {
            AuditService::log((int) $user['user_id'], 'user_logout', 'user', (int) $user['user_id']);
        }
        Auth::logout();
        Auth::flash('info', 'You have been securely logged out.');
        Response::redirect('/login');
    }

    public function showProfile(Request $request): void
    {
        $user = RBAC::requireAuth();
        $household = null;
        $collector = null;
        $plant = null;
        $assignedPoints = [];

        if ($user['role_name'] === 'household' && $user['household_id']) {
            $household = Database::fetch('SELECT * FROM households WHERE household_id = ?', [$user['household_id']]);
        } elseif ($user['role_name'] === 'collector' && $user['collector_id']) {
            $collector = Database::fetch(
                'SELECT c.*, ap.name AS default_point_name, ap.address AS default_point_address
                 FROM collectors c LEFT JOIN aggregation_points ap ON ap.aggregation_point_id = c.default_aggregation_point_id
                 WHERE c.collector_id = ?',
                [$user['collector_id']]
            );
        } elseif ($user['role_name'] === 'recycling_plant' && $user['recycling_plant_id']) {
            $plant = Database::fetch('SELECT * FROM recycling_plants WHERE recycling_plant_id = ?', [$user['recycling_plant_id']]);
        } elseif ($user['role_name'] === 'aggregator' && $user['aggregator_id']) {
            $assignedPoints = Database::fetchAll(
                'SELECT ap.*, apa.assigned_from FROM aggregator_point_assignments apa
                 INNER JOIN aggregation_points ap ON ap.aggregation_point_id = apa.aggregation_point_id
                 WHERE apa.aggregator_id = ? AND apa.status = "active"',
                [$user['aggregator_id']]
            );
        }

        Response::render('modules/profile', [
            'pageTitle'      => 'My Profile',
            'household'      => $household,
            'collector'      => $collector,
            'plant'          => $plant,
            'assignedPoints' => $assignedPoints,
        ]);
    }

    public function updateProfile(Request $request): void
    {
        $user = RBAC::requireAuth();
        try {
            AccountService::updateOwnProfile($user, $request->post);
            Auth::flash('success', 'Your profile has been updated.');
        } catch (Throwable $e) {
            Auth::flash('danger', $e->getMessage());
        }
        Response::redirect('/profile');
    }
}
