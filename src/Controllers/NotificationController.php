<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\RBAC;
use App\Core\Request;
use App\Core\Response;
use App\Services\NotificationService;

class NotificationController
{
    public function index(Request $request): void
    {
        $user = RBAC::requireAuth();
        $notifications = NotificationService::forUser((int) $user['user_id'], 60);

        Response::render('modules/notifications', [
            'pageTitle'     => 'Notifications',
            'notifications' => $notifications,
        ]);
    }

    public function markRead(Request $request, array $params): void
    {
        $user = RBAC::requireAuth();
        NotificationService::markRead((int) $user['user_id'], (int) $params['id']);
        Response::redirect('/notifications');
    }

    public function markAllRead(Request $request): void
    {
        $user = RBAC::requireAuth();
        NotificationService::markAllRead((int) $user['user_id']);
        Auth::flash('info', 'All notifications marked as read.');
        Response::redirect('/notifications');
    }
}
