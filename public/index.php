<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Core/Bootstrap.php';

use App\Controllers\AdminController;
use App\Controllers\AggregationController;
use App\Controllers\AuthController;
use App\Controllers\CollectorController;
use App\Controllers\DashboardController;
use App\Controllers\FinanceController;
use App\Controllers\HouseholdController;
use App\Controllers\NotificationController;
use App\Controllers\OperationsController;
use App\Controllers\PricingController;
use App\Controllers\ReportController;
use App\Controllers\TransferController;
use App\Core\AccessDeniedException;
use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;

// Let PHP built-in dev server serve static files directly
if (PHP_SAPI === 'cli-server') {
    $staticFile = __DIR__ . parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if (is_file($staticFile)) {
        return false;
    }
}

$router = new Router();

// Public & Auth Routes
$router->get('/', static function (): void {
    if (Auth::check()) {
        Response::redirect('/dashboard');
    }
    Response::redirect('/login');
});
$router->get('/login', [AuthController::class, 'showLogin']);
$router->post('/login', [AuthController::class, 'login']);
$router->get('/register', [AuthController::class, 'showRegister']);
$router->post('/register', [AuthController::class, 'register']);
$router->post('/logout', [AuthController::class, 'logout']);

// Common Authenticated Routes
$router->get('/dashboard', [DashboardController::class, 'index']);
$router->get('/profile', [AuthController::class, 'showProfile']);
$router->post('/profile', [AuthController::class, 'updateProfile']);
$router->get('/guidelines', [HouseholdController::class, 'guidelines']);
$router->get('/notifications', [NotificationController::class, 'index']);
$router->post('/notifications/{id}/read', [NotificationController::class, 'markRead']);
$router->post('/notifications/read-all', [NotificationController::class, 'markAllRead']);
$router->get('/requests/{id}', [HouseholdController::class, 'viewRequest']);

// Household Routes
$router->get('/household/requests', [HouseholdController::class, 'requests']);
$router->post('/household/requests', [HouseholdController::class, 'createRequest']);
$router->post('/household/requests/{id}/cancel', [HouseholdController::class, 'cancelRequest']);
$router->get('/household/incentives', [HouseholdController::class, 'incentives']);
$router->get('/household/complaints', [HouseholdController::class, 'complaints']);
$router->post('/household/complaints', [HouseholdController::class, 'submitComplaint']);

// Collector Routes
$router->get('/collector/assignments', [CollectorController::class, 'assignments']);
$router->post('/collector/availability', [CollectorController::class, 'updateAvailability']);
$router->post('/collector/requests/{id}/progress', [CollectorController::class, 'updateProgress']);
$router->post('/collector/requests/{id}/decline', [CollectorController::class, 'declineAssignment']);
$router->get('/collector/payments', [CollectorController::class, 'deliveriesAndPayments']);
$router->post('/collector/disputes', [CollectorController::class, 'raiseDispute']);

// Aggregation & Weighing Routes
$router->get('/aggregation/deliveries', [AggregationController::class, 'deliveries']);
$router->post('/aggregation/deliveries', [AggregationController::class, 'recordDelivery']);
$router->post('/aggregation/deliveries/{id}/finalize', [AggregationController::class, 'finalizeDelivery']);
$router->get('/deliveries/{id}', [AggregationController::class, 'viewDelivery']);
$router->post('/delivery-items/{id}/request-correction', [AggregationController::class, 'requestWeightCorrection']);

// Pricing Routes
$router->get('/pricing', [PricingController::class, 'index']);
$router->post('/pricing/categories', [PricingController::class, 'createCategory']);
$router->post('/pricing/categories/{id}/status', [PricingController::class, 'toggleCategory']);
$router->post('/pricing/rates', [PricingController::class, 'createRate']);
$router->post('/pricing/rates/{id}/approve', [PricingController::class, 'approveRate']);

// Finance Routes
$router->get('/finance/payments', [FinanceController::class, 'payments']);
$router->post('/finance/payments', [FinanceController::class, 'recordPayment']);
$router->post('/finance/payments/{id}/status', [FinanceController::class, 'updateStatus']);
$router->post('/finance/plant-invoices/{id}/pay', [FinanceController::class, 'recordPlantPayment']);
$router->post('/finance/incentives/{id}/issue', [FinanceController::class, 'issueHouseholdIncentive']);
$router->get('/payments/{id}', [FinanceController::class, 'viewPayment']);
$router->post('/disputes/{id}/resolve', [FinanceController::class, 'resolveDispute']);

// Downloadable Workflow & Payment Guide (.docx) & Printable Systems Analysis Diagrams
$router->get('/guide/download', static function (): void {
    $file = dirname(__DIR__) . '/docs/Bolaman_Workflows_and_Payment_Guide.docx';
    if (!is_file($file)) {
        Response::notFound('Workflow guide document not found.');
        return;
    }
    header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    header('Content-Disposition: attachment; filename="Bolaman_Workflows_and_Payment_Guide.docx"');
    header('Content-Length: ' . filesize($file));
    readfile($file);
    exit;
});

$router->get('/guide/diagrams', static function (): void {
    $file = dirname(__DIR__) . '/docs/Bolaman_Systems_Analysis_Diagrams.html';
    if (!is_file($file)) {
        Response::notFound('Systems Analysis diagrams page not found.');
        return;
    }
    header('Content-Type: text/html; charset=utf-8');
    readfile($file);
    exit;
});

$router->get('/guide/diagrams-zip', static function (): void {
    $file = dirname(__DIR__) . '/docs/Bolaman_Systems_Analysis_Diagrams_PNGs.zip';
    if (!is_file($file)) {
        Response::notFound('Diagrams ZIP archive not found.');
        return;
    }
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="Bolaman_Systems_Analysis_Diagrams_PNGs.zip"');
    header('Content-Length: ' . filesize($file));
    readfile($file);
    exit;
});

$router->get('/guide/diagram/{name}', static function (\App\Core\Request $req, array $params): void {
    $safe = basename((string) ($params['name'] ?? ''));
    if (!str_ends_with($safe, '.png')) {
        Response::notFound('Invalid diagram image.');
        return;
    }
    $file = dirname(__DIR__) . '/docs/diagrams/' . $safe;
    if (!is_file($file)) {
        Response::notFound('Diagram image not found.');
        return;
    }
    header('Content-Type: image/png');
    header('Content-Disposition: attachment; filename="' . $safe . '"');
    header('Content-Length: ' . filesize($file));
    readfile($file);
    exit;
});

// Inventory & Recycling Plant Transfer Routes
$router->get('/inventory', [TransferController::class, 'inventory']);
$router->post('/inventory/batches', [TransferController::class, 'createBatch']);
$router->post('/inventory/transfers', [TransferController::class, 'dispatchTransfer']);
$router->get('/plant/transfers', [TransferController::class, 'plantTransfers']);
$router->post('/plant/transfers/{id}/confirm', [TransferController::class, 'confirmReceipt']);
$router->get('/transfers/{id}/confirmation', [TransferController::class, 'confirmationSlip']);

// Head of Operations Routes
$router->get('/ops/requests', [OperationsController::class, 'requests']);
$router->post('/ops/requests/{id}/assign', [OperationsController::class, 'assignCollector']);
$router->post('/ops/requests/{id}/schedule', [OperationsController::class, 'updateSchedule']);
$router->get('/ops/facilities', [OperationsController::class, 'facilities']);
$router->post('/ops/points', [OperationsController::class, 'createPoint']);
$router->post('/ops/aggregator-assignments', [OperationsController::class, 'assignAggregatorPoint']);
$router->post('/ops/collectors/{id}/defaults', [OperationsController::class, 'updateCollectorDefaults']);
$router->get('/ops/disputes', [OperationsController::class, 'complaintsAndCorrections']);
$router->post('/ops/complaints/{id}/resolve', [OperationsController::class, 'resolveComplaint']);
$router->post('/ops/corrections/{id}/review', [OperationsController::class, 'reviewCorrection']);
$router->get('/ops/incentives', [OperationsController::class, 'incentives']);
$router->post('/ops/incentives/programmes', [OperationsController::class, 'createIncentiveProgramme']);
$router->post('/ops/incentives/programmes/{id}/status', [OperationsController::class, 'updateProgrammeStatus']);
$router->post('/ops/incentives/transactions/{id}/review', [OperationsController::class, 'reviewHouseholdIncentive']);

// Reports Route
$router->get('/reports', [ReportController::class, 'index']);

// User & System Admin Routes
$router->get('/users', [AdminController::class, 'users']);
$router->post('/users', [AdminController::class, 'createUser']);
$router->post('/users/{id}/status', [AdminController::class, 'updateUserStatus']);
$router->post('/users/{id}/role', [AdminController::class, 'updateUserRole']);
$router->get('/admin/settings', [AdminController::class, 'settings']);
$router->post('/admin/settings', [AdminController::class, 'updateSettings']);
$router->post('/admin/role-permissions', [AdminController::class, 'updateRolePermissions']);
$router->get('/admin/audit-logs', [AdminController::class, 'auditLogs']);
$router->get('/admin/backups', [AdminController::class, 'backups']);
$router->post('/admin/backups', [AdminController::class, 'createBackup']);
$router->get('/admin/backups/{id}/download', [AdminController::class, 'downloadBackup']);

try {
    $router->dispatch(new Request());
} catch (AccessDeniedException $e) {
    Response::forbidden($e->getMessage());
} catch (\Throwable $e) {
    $appCfg = require dirname(__DIR__) . '/config/app.php';
    http_response_code(500);
    $msg = !empty($appCfg['debug']) ? $e->getMessage() : 'An unexpected application error occurred.';
    Response::render('partials/error', [
        'pageTitle' => 'Application Error',
        'code'      => 500,
        'message'   => $msg,
    ], Auth::check() ? 'layouts/app' : 'layouts/auth');
}
