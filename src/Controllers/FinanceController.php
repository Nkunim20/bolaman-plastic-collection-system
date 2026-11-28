<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\RBAC;
use App\Core\Request;
use App\Core\Response;
use App\Services\DisputeCorrectionService;
use App\Services\IncentiveService;
use App\Services\PaymentService;
use App\Services\ReportService;
use Throwable;

class FinanceController
{
    public function payments(Request $request): void
    {
        $user = RBAC::requireRole(['finance', 'head_of_operations', 'admin']);
        $canRecord = $user['role_name'] === 'finance';

        $filters = [
            'collector_id' => $request->query('collector_id'),
            'date_from'    => $request->query('date_from'),
            'date_to'      => $request->query('date_to'),
        ];

        $summary = ReportService::getFinancialSummary($filters);
        $collectors = Database::fetchAll(
            'SELECT c.collector_id, u.full_name, u.account_status FROM collectors c INNER JOIN users u ON u.user_id = c.user_id ORDER BY u.full_name ASC'
        );
        $paymentMethods = Database::getSetting('payment_methods', ['Mobile Money (MTN MoMo)', 'Bank Transfer', 'Cash']);
        $disputes = Database::fetchAll(
            'SELECT pd.*, u.full_name AS raised_by_name, p.payment_reference, d.delivery_reference
             FROM payment_disputes pd
             INNER JOIN users u ON u.user_id = pd.raised_by
             LEFT JOIN payments p ON p.payment_id = pd.payment_id
             LEFT JOIN deliveries d ON d.delivery_id = pd.delivery_id
             ORDER BY FIELD(pd.dispute_status, "open","under_review","resolved","rejected"), pd.created_at DESC'
        );

        $householdIncentives = IncentiveService::getTransactions(['approved', 'issued'], 50);
        $pendingIssueCount = count(array_filter($householdIncentives, static fn($i) => $i['incentive_status'] === 'approved'));

        Response::render('modules/finance_payments', [
            'pageTitle'           => 'Payments & Incentive Issuance',
            'summary'             => $summary,
            'collectors'          => $collectors,
            'paymentMethods'      => $paymentMethods,
            'disputes'            => $disputes,
            'householdIncentives' => $householdIncentives,
            'pendingIssueCount'   => $pendingIssueCount,
            'filters'             => $filters,
            'canRecord'           => $canRecord,
        ]);
    }

    public function recordPayment(Request $request): void
    {
        $user = RBAC::requireRole('finance', 'Only authorized Finance staff can record collector payments.');
        try {
            $res = PaymentService::recordPayment($user, $request->post);
            Auth::flash('success', sprintf(
                'Payment %s recorded (%s %.2f, status: %s).',
                $res['payment_reference'],
                Database::getSetting('default_currency', 'GHS'),
                $res['amount'],
                str_replace('_', ' ', $res['payment_status'])
            ));
        } catch (Throwable $e) {
            Auth::flash('danger', $e->getMessage());
        }
        Response::redirect('/finance/payments');
    }

    public function updateStatus(Request $request, array $params): void
    {
        $user = RBAC::requireRole(['finance', 'head_of_operations', 'admin']);
        try {
            PaymentService::updatePaymentStatus(
                $user,
                (int) $params['id'],
                (string) $request->post('payment_status', ''),
                $request->post('transaction_reference'),
                $request->post('notes')
            );
            Auth::flash('success', 'Payment status updated and audited.');
        } catch (Throwable $e) {
            Auth::flash('danger', $e->getMessage());
        }
        Response::redirect('/finance/payments');
    }

    public function viewPayment(Request $request, array $params): void
    {
        $user = RBAC::requireRole(['finance', 'collector', 'head_of_operations', 'admin']);
        $paymentId = (int) $params['id'];

        $payment = Database::fetch(
            'SELECT p.*, cu.full_name AS collector_name, cu.phone AS collector_phone,
                    rec.full_name AS recorded_by_name, app.full_name AS approved_by_name
             FROM payments p
             INNER JOIN collectors c ON c.collector_id = p.collector_id
             INNER JOIN users cu ON cu.user_id = c.user_id
             LEFT JOIN users rec ON rec.user_id = p.recorded_by
             LEFT JOIN users app ON app.user_id = p.approved_by
             WHERE p.payment_id = ?',
            [$paymentId]
        );
        if (!$payment) {
            Response::notFound('Payment record not found.');
            return;
        }
        if ($user['role_name'] === 'collector' && (int) $payment['collector_id'] !== (int) $user['collector_id']) {
            Response::forbidden('You can only view your own payment records.');
            return;
        }

        $items = Database::fetchAll(
            'SELECT pdi.amount_allocated, di.*, d.delivery_reference, d.delivery_date,
                    pc.category_code, pc.category_name, ap.name AS point_name
             FROM payment_delivery_items pdi
             INNER JOIN delivery_items di ON di.delivery_item_id = pdi.delivery_item_id
             INNER JOIN deliveries d ON d.delivery_id = di.delivery_id
             INNER JOIN plastic_categories pc ON pc.category_id = di.category_id
             INNER JOIN aggregation_points ap ON ap.aggregation_point_id = d.aggregation_point_id
             WHERE pdi.payment_id = ?',
            [$paymentId]
        );

        Response::render('modules/payment_detail', [
            'pageTitle' => 'Payment ' . $payment['payment_reference'],
            'payment'   => $payment,
            'items'     => $items,
        ]);
    }

    public function resolveDispute(Request $request, array $params): void
    {
        $user = RBAC::requireRole(['finance', 'head_of_operations', 'admin']);
        try {
            DisputeCorrectionService::resolvePaymentDispute(
                $user,
                (int) $params['id'],
                (string) $request->post('dispute_status', 'resolved'),
                (string) $request->post('resolution_notes', '')
            );
            Auth::flash('success', 'Dispute status updated.');
        } catch (Throwable $e) {
            Auth::flash('danger', $e->getMessage());
        }
        Response::redirect($request->post('return_to', '/finance/payments'));
    }

    public function recordPlantPayment(Request $request, array $params): void
    {
        $user = RBAC::requireRole('finance', 'Only authorized Finance staff can record incoming payments from recycling plants.');
        try {
            $res = PaymentService::recordPlantPayment($user, (int) $params['id'], $request->post);
            Auth::flash('success', sprintf(
                'Incoming plant payment recorded for %s (Total paid: %s %.2f, Status: %s).',
                $res['invoice_reference'],
                Database::getSetting('default_currency', 'GHS'),
                $res['amount_paid'],
                str_replace('_', ' ', $res['invoice_status'])
            ));
        } catch (Throwable $e) {
            Auth::flash('danger', $e->getMessage());
        }
        Response::redirect('/finance/payments');
    }

    public function issueHouseholdIncentive(Request $request, array $params): void
    {
        $user = RBAC::requireRole('finance', 'Only authorized Finance Staff can issue approved household incentives.');
        try {
            IncentiveService::issueHouseholdIncentive(
                $user,
                (int) $params['id'],
                (string) $request->post('issuance_reference', ''),
                (string) $request->post('issuance_notes', '')
            );
            Auth::flash('success', 'Approved household incentive marked as issued and household notified.');
        } catch (Throwable $e) {
            Auth::flash('danger', $e->getMessage());
        }
        Response::redirect('/finance/payments#household-incentives');
    }
}
