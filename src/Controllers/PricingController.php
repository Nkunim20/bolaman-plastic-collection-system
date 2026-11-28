<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\RBAC;
use App\Core\Request;
use App\Core\Response;
use App\Services\PricingService;
use Throwable;

class PricingController
{
    public function index(Request $request): void
    {
        $user = RBAC::requireRole(['head_of_operations', 'admin', 'finance', 'aggregator', 'collector']);
        $canManageRates = RBAC::hasPermission('rates.manage', $user);
        $canManageCategories = in_array($user['role_name'], ['head_of_operations', 'admin'], true);

        $categories = Database::fetchAll('SELECT * FROM plastic_categories ORDER BY status ASC, category_name ASC');
        $rates = Database::fetchAll(
            'SELECT pr.*, pc.category_code, pc.category_name, pc.unit_of_measurement,
                    u1.full_name AS created_by_name, u2.full_name AS approved_by_name
             FROM plastic_rates pr
             INNER JOIN plastic_categories pc ON pc.category_id = pr.category_id
             LEFT JOIN users u1 ON u1.user_id = pr.created_by
             LEFT JOIN users u2 ON u2.user_id = pr.approved_by
             ORDER BY FIELD(pr.status, "pending_approval","active","draft","superseded","expired","rejected"), pr.effective_from DESC'
        );

        Response::render('modules/pricing', [
            'pageTitle'           => 'Plastic Categories & Purchase Rates',
            'categories'          => $categories,
            'rates'               => $rates,
            'canManageRates'      => $canManageRates,
            'canManageCategories' => $canManageCategories,
            'rateApprovalMode'    => Database::getSetting('rate_approval_mode', 'single_step_ops'),
            'rateDateBasis'       => Database::getSetting('rate_effective_date_basis', 'delivery_date'),
        ]);
    }

    public function createCategory(Request $request): void
    {
        $user = RBAC::requireRole(['head_of_operations', 'admin']);
        try {
            PricingService::createCategory($user, $request->post);
            Auth::flash('success', 'Plastic category created successfully.');
        } catch (Throwable $e) {
            Auth::flash('danger', $e->getMessage());
        }
        Response::redirect('/pricing');
    }

    public function toggleCategory(Request $request, array $params): void
    {
        $user = RBAC::requireRole(['head_of_operations', 'admin']);
        try {
            PricingService::toggleCategoryStatus($user, (int) $params['id'], (string) $request->post('status', 'active'));
            Auth::flash('success', 'Plastic category status updated.');
        } catch (Throwable $e) {
            Auth::flash('danger', $e->getMessage());
        }
        Response::redirect('/pricing');
    }

    public function createRate(Request $request): void
    {
        $user = RBAC::requireAuth();
        // Backend RBAC enforces rates.manage inside PricingService (throws AccessDeniedException -> 403 if unauthorized!)
        $res = PricingService::createRate($user, $request->post);
        Auth::flash('success', $res['status'] === 'active'
            ? 'New approved plastic purchase rate is now active. Prior rates remain preserved for history.'
            : 'Draft rate submitted and pending second-step approval.');
        Response::redirect('/pricing');
    }

    public function approveRate(Request $request, array $params): void
    {
        $user = RBAC::requireAuth();
        PricingService::approveRate($user, (int) $params['id']);
        Auth::flash('success', 'Plastic purchase rate approved and activated.');
        Response::redirect('/pricing');
    }
}
