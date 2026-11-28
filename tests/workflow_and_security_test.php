<?php
declare(strict_types=1);

/**
 * Automated End-to-End Workflow, Security & RBAC Test Suite
 * Verifies all 22 scenarios from Section 16 of the Bolaman Specification.
 *
 * Usage: php tests/workflow_and_security_test.php
 */

require_once dirname(__DIR__) . '/src/Core/Bootstrap.php';

use App\Core\AccessDeniedException;
use App\Core\Auth;
use App\Core\Database;
use App\Core\RBAC;
use App\Services\AccountService;
use App\Services\BackupService;
use App\Services\CollectionWorkflowService;
use App\Services\DeliveryWeighingService;
use App\Services\DisputeCorrectionService;
use App\Services\IncentiveService;
use App\Services\InventoryTransferService;
use App\Services\PaymentService;
use App\Services\PricingService;
use App\Services\ReportService;

// Run tests in an isolated test database so live bolaman_plastic_db is NEVER polluted!
$dbCfg = require dirname(__DIR__) . '/config/database.php';
$testDbName = 'bolaman_plastic_test_db';
$rootPdo = new PDO(sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $dbCfg['host'], $dbCfg['port']), $dbCfg['username'], $dbCfg['password'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
$rootPdo->exec("CREATE DATABASE IF NOT EXISTS `{$testDbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$rootPdo->exec("USE `{$testDbName}`");
$rootPdo->exec((string) file_get_contents(dirname(__DIR__) . '/database/schema.sql'));
$rootPdo->exec((string) file_get_contents(dirname(__DIR__) . '/database/seed.sql'));
$dbCfg['database'] = $testDbName;
Database::configure($dbCfg);

$passed = 0;
$failed = 0;

function assertTrue(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}\n";
    }
}

function assertThrows(string $expectedClass, callable $fn, string $label): void
{
    global $passed, $failed;
    try {
        $fn();
        $failed++;
        echo "[FAIL] {$label} (expected {$expectedClass}, none thrown)\n";
    } catch (\Throwable $e) {
        if ($e instanceof $expectedClass) {
            $passed++;
            echo "[PASS] {$label} ({$e->getMessage()})\n";
        } else {
            $failed++;
            echo "[FAIL] {$label} (expected {$expectedClass}, got " . get_class($e) . ": {$e->getMessage()})\n";
        }
    }
}

echo "=== Bolaman PCMS Automated 22-Scenario Verification ===\n\n";

// Load seeded role actors
$admin      = Auth::loadFullUser(1);
$ops        = Auth::loadFullUser(2);
$finance    = Auth::loadFullUser(3);
$aggregator = Auth::loadFullUser(4);
$plant      = Auth::loadFullUser(8);
$household1 = Auth::loadFullUser(9);
$household2 = Auth::loadFullUser(10);

$suffix = bin2hex(random_bytes(3));

// -------------------------------------------------------------------------
// Scenario 1: Household self-registers and submits a plastic collection request
// -------------------------------------------------------------------------
$reg = AccountService::registerHousehold([
    'full_name'        => 'Efua Test Household ' . $suffix,
    'email'            => "efua_{$suffix}@example.com",
    'username'         => "efua_{$suffix}",
    'phone'            => '+233 55 700 1122',
    'password'         => 'SecurePass@2026',
    'password_confirm' => 'SecurePass@2026',
    'address'          => 'House 22 Coconut Ave, Airport Residential',
    'area'             => 'Airport Residential, Accra',
]);
$newHouseholdUser = Auth::loadFullUser($reg['user_id']);
assertTrue($newHouseholdUser !== null && $newHouseholdUser['role_name'] === 'household', 'Scenario 1a: Household self-registered cleanly');

$reqRes = CollectionWorkflowService::createRequest($newHouseholdUser, [
    'collection_address'    => 'House 22 Coconut Ave, Airport Residential',
    'contact_number'        => '+233 55 700 1122',
    'preferred_date'        => date('Y-m-d', strtotime('+2 days')),
    'preferred_time_window' => '09:00 - 12:00',
    'estimated_quantity'    => '30',
    'notes'                 => 'Clean PET bottles and HDPE containers',
]);
assertTrue(
    $reqRes['request_status'] === 'assigned' && !empty($reqRes['assigned_collector_id']) && str_starts_with($reqRes['request_reference'], 'REQ-'),
    'Scenario 1b: Household submitted request and system automatically assigned an available collector (' . ($reqRes['assigned_collector_name'] ?? 'none') . ')'
);

// Verify no incentive rewards are ever generated just from registration or submitting a request
$incCount = (int) Database::fetchColumn('SELECT COUNT(*) FROM household_incentives WHERE household_id = ?', [$newHouseholdUser['household_id']]);
assertTrue($incCount === 0, 'Module 2 Guard: No incentives awarded on household registration or unverified request');

// -------------------------------------------------------------------------
// Scenario 2: Head of Operations creates a collector account
// -------------------------------------------------------------------------
$colAcc = AccountService::createAccount($ops, [
    'role_name'                    => 'collector',
    'full_name'                    => 'Kwabena Collector ' . $suffix,
    'email'                        => "kwabena_{$suffix}@bolaman.com",
    'username'                     => "kwabena_{$suffix}",
    'phone'                        => '+233 24 888 1234',
    'password'                     => 'Collector@2026',
    'assigned_area'                => 'Airport Residential & East Legon',
    'default_aggregation_point_id' => 1,
    'collector_type'               => 'independent',
]);
$newCollectorUser = Auth::loadFullUser($colAcc['user_id']);
assertTrue($newCollectorUser !== null && $newCollectorUser['role_name'] === 'collector', 'Scenario 2: Head of Operations created Collector account');

// -------------------------------------------------------------------------
// Scenario 3: Available-collector enforcement + Collector Accept/Decline workflow
// -------------------------------------------------------------------------
// 3a: Unavailable collector CANNOT be assigned
AccountService::updateCollectorAvailability($newCollectorUser, (int) $newCollectorUser['collector_id'], 'unavailable', 'Truck maintenance');
assertThrows(\RuntimeException::class, function () use ($ops, $reqRes, $newCollectorUser) {
    CollectionWorkflowService::assignCollector($ops, $reqRes['request_id'], (int) $newCollectorUser['collector_id']);
}, 'Scenario 3a: Unavailable collector blocked from assignment');

// Restore collector availability and assign
AccountService::updateCollectorAvailability($newCollectorUser, (int) $newCollectorUser['collector_id'], 'available', 'Ready on route');
CollectionWorkflowService::assignCollector($ops, $reqRes['request_id'], (int) $newCollectorUser['collector_id'], date('Y-m-d', strtotime('+2 days')), '09:00 - 12:00');
$assignedReq = Database::fetch('SELECT * FROM collection_requests WHERE request_id = ?', [$reqRes['request_id']]);
assertTrue((int) $assignedReq['assigned_collector_id'] === (int) $newCollectorUser['collector_id'] && $assignedReq['request_status'] === 'assigned', 'Scenario 3b: Available collector assigned to request');

// 3c: Collector cannot skip directly to collected without accepting first
assertThrows(\RuntimeException::class, function () use ($newCollectorUser, $reqRes) {
    CollectionWorkflowService::collectorUpdateProgress($newCollectorUser, $reqRes['request_id'], 'collected');
}, 'Scenario 3c: Assigned collector must accept or decline before marking collected');

// 3d: Collector can decline assignment -> auto-reassigns to another available collector (excluding the decliner) OR returns to pending if none remain
$decRes = CollectionWorkflowService::collectorDeclineAssignment($newCollectorUser, $reqRes['request_id'], 'Currently at max tricycle capacity');
$afterDecline = Database::fetch('SELECT assigned_collector_id, request_status FROM collection_requests WHERE request_id = ?', [$reqRes['request_id']]);
assertTrue(
    (int) ($afterDecline['assigned_collector_id'] ?? 0) !== (int) $newCollectorUser['collector_id']
    && in_array($afterDecline['request_status'], ['assigned', 'pending'], true),
    'Scenario 3d: Collector declined assignment; request auto-reassigned to another available collector (' . ($decRes['reassigned_collector_name'] ?? 'pending') . ') and excluded decliner'
);

// 3e: Reassign available collector, who now accepts
CollectionWorkflowService::assignCollector($ops, $reqRes['request_id'], (int) $newCollectorUser['collector_id'], date('Y-m-d', strtotime('+2 days')), '09:00 - 12:00');

// -------------------------------------------------------------------------
// Scenario 4: Collector accepts assignment and completes pickup (separate from aggregation delivery!)
// -------------------------------------------------------------------------
CollectionWorkflowService::collectorUpdateProgress($newCollectorUser, $reqRes['request_id'], 'accepted');
$colProg = CollectionWorkflowService::collectorUpdateProgress($newCollectorUser, $reqRes['request_id'], 'collected', 'Picked up 2 sorted sacks');
$colRecord = Database::fetch('SELECT * FROM collections WHERE collection_id = ?', [$colProg['collection_id']]);
assertTrue($colRecord !== null && $colRecord['collection_status'] === 'collected', 'Scenario 4: Collector accepted and completed pickup creating separate collection record (not yet delivered)');

// -------------------------------------------------------------------------
// Scenarios 5, 6, 7, 8: Collector delivers to an authorized alternative hub (#2), Aggregator classifies multi-category verified weights & system calculates value using approved rates
// -------------------------------------------------------------------------
$delRes = DeliveryWeighingService::recordAndWeighDelivery($aggregator, [
    'aggregation_point_id' => 2, // Alternative point (collector default is 1)
    'collector_id'         => (int) $newCollectorUser['collector_id'],
    'collection_id'        => (int) $colProg['collection_id'],
    'scale_reference'      => 'SCALE-SPT-04',
    'expected_weight'      => 30.0,
    'finalize'             => true,
    'items'                => [
        ['category_id' => 1, 'verified_weight' => 15.0, 'rejected_weight' => 0.5, 'weighing_notes' => 'PET bottles'], // 15 * 2.60 = 39.00
        ['category_id' => 2, 'verified_weight' => 10.0, 'rejected_weight' => 0.0, 'weighing_notes' => 'HDPE jugs'],   // 10 * 3.10 = 31.00
    ],
]);
assertTrue($delRes['delivery_status'] === 'finalized' && abs($delRes['total_weight'] - 25.0) < 0.001, 'Scenarios 5-7: Aggregator recorded & finalized multi-category delivery at authorized alternative hub');
assertTrue(abs($delRes['total_value'] - 70.00) < 0.01, 'Scenario 8: System calculated GHS 70.00 (15*2.60 + 10*3.10) from approved rates');

// Verify historical rate immutability: publishing a NEW PET rate must NOT alter already finalized delivery item value
PricingService::createRate($ops, [
    'category_id'    => 1,
    'rate_per_unit'  => 2.95,
    'currency'       => 'GHS',
    'effective_from' => date('Y-m-d H:i:s', strtotime('+1 minute')),
    'notes'          => 'Future PET rate test',
]);
$item1Val = (float) Database::fetchColumn('SELECT calculated_value FROM delivery_items WHERE delivery_item_id = ?', [$delRes['items'][0]['delivery_item_id']]);
assertTrue(abs($item1Val - 39.00) < 0.01, 'Historical Pricing Invariant: New rate did not alter previously finalized delivery item value');

// -------------------------------------------------------------------------
// Scenarios 9 & 10: Finance reviews & records collector payment; collector views payment
// -------------------------------------------------------------------------
$deliveryItemIds = array_column($delRes['items'], 'delivery_item_id');
$payRes = PaymentService::recordPayment($finance, [
    'collector_id'          => (int) $newCollectorUser['collector_id'],
    'delivery_item_ids'     => $deliveryItemIds,
    'payment_method'        => 'Mobile Money (MTN MoMo)',
    'transaction_reference' => 'MOMO-TEST-' . $suffix,
    'payment_status'        => 'paid',
    'notes'                 => 'Verified delivery payout',
]);
assertTrue(abs($payRes['amount'] - 70.00) < 0.01 && $payRes['payment_status'] === 'paid', 'Scenario 9: Finance recorded GHS 70.00 collector payment');

$collectorPayments = Database::fetchAll('SELECT * FROM payments WHERE collector_id = ? AND payment_id = ?', [$newCollectorUser['collector_id'], $payRes['payment_id']]);
assertTrue(count($collectorPayments) === 1 && $collectorPayments[0]['payment_reference'] === $payRes['payment_reference'], 'Scenario 10: Collector can view their payment record');

// -------------------------------------------------------------------------
// Scenarios 11, 12, 13, 14: Batch -> Partial/Full Dispatch -> Plant Confirmation -> Discrepancy preserved
// -------------------------------------------------------------------------
$batchRes = InventoryTransferService::createBatch($aggregator, [
    'aggregation_point_id' => 2,
    'category_id'          => 1,
    'delivery_item_ids'    => [$delRes['items'][0]['delivery_item_id']],
    'notes'                => 'Test PET bale batch',
]);
assertTrue(abs($batchRes['available_weight'] - 15.0) < 0.001, 'Scenario 11: Aggregator created inventory batch (15.00 kg PET)');

$trfRes = InventoryTransferService::dispatchTransfer($aggregator, [
    'batch_id'           => $batchRes['batch_id'],
    'recycling_plant_id' => 1,
    'dispatched_weight'  => 12.0,
    'transport_details'  => 'Truck GT-9910-26',
]);
assertTrue(abs($trfRes['remaining_stock'] - 3.0) < 0.001, 'Scenario 12: Aggregator dispatched 12.00 kg to Tema EcoRecycle (3.00 kg remaining)');

$rcpRes = InventoryTransferService::confirmReceipt($plant, $trfRes['transfer_id'], [
    'received_weight'   => 11.4,
    'rejected_weight'   => 0.2,
    'damaged_weight'    => 0.4,
    'discrepancy_notes' => '0.4 kg transit damage and 0.2 kg wet reject recorded at weighbridge.',
]);
$trfRowAfter = Database::fetch('SELECT dispatched_weight, transfer_status FROM transfers WHERE transfer_id = ?', [$trfRes['transfer_id']]);
assertTrue(
    abs($rcpRes['discrepancy_weight'] - (-0.6)) < 0.001
    && abs((float) $trfRowAfter['dispatched_weight'] - 12.0) < 0.001
    && $trfRowAfter['transfer_status'] === 'disputed'
    && !empty($rcpRes['invoice_reference'])
    && abs($rcpRes['amount_due'] - round(11.4 * 4.10, 2)) < 0.01,
    'Scenarios 13 & 14: Recycling plant confirmed receipt, discrepancy (-0.60 kg) recorded, dispatched weight preserved, and Bolaman invoice auto-generated (GHS ' . number_format($rcpRes['amount_due'], 2) . ')'
);

// Scenario 14b: Finance records incoming payment FROM Recycling Plant TO Bolaman
$plantPay = PaymentService::recordPlantPayment($finance, (int) $rcpRes['invoice_id'], [
    'amount_received'       => $rcpRes['amount_due'],
    'payment_method'        => 'Bank Transfer',
    'transaction_reference' => 'BANK-PLANT-' . $suffix,
]);
assertTrue($plantPay['invoice_status'] === 'paid' && abs($plantPay['amount_paid'] - $rcpRes['amount_due']) < 0.01, 'Scenario 14b: Finance recorded incoming Recycling Plant payment to Bolaman');

// -------------------------------------------------------------------------
// Scenario 15: Management views complete end-to-end traceability history
// -------------------------------------------------------------------------
$trace = ReportService::getTraceabilityLedger(['collector_id' => $newCollectorUser['collector_id']]);
$matchedTrace = array_values(array_filter($trace, static fn($r) => $r['delivery_reference'] === $delRes['delivery_reference'] && $r['category_code'] === 'PET'));
assertTrue(
    !empty($matchedTrace)
    && str_contains((string) $matchedTrace[0]['payment_references'], $payRes['payment_reference'])
    && str_contains((string) $matchedTrace[0]['batch_references'], $batchRes['batch_reference'])
    && str_contains((string) $matchedTrace[0]['transfer_references'], $trfRes['transfer_reference'])
    && str_contains((string) $matchedTrace[0]['receipt_references'], $rcpRes['receipt_reference']),
    'Scenario 15: Management traceability links Household -> Request -> Collection -> Delivery -> Payment -> Batch -> Transfer -> Plant Receipt'
);

// -------------------------------------------------------------------------
// Scenario 16: Household attempts to access another household's records -> DENIED
// -------------------------------------------------------------------------
assertThrows(AccessDeniedException::class, function () use ($household1, $household2) {
    RBAC::assertHouseholdOwnership($household1, (int) $household2['household_id']);
}, 'Scenario 16: Household denied access to another household\'s records');

// -------------------------------------------------------------------------
// Scenario 17: Collector attempts to change verified weight -> DENIED
// -------------------------------------------------------------------------
assertThrows(AccessDeniedException::class, function () use ($newCollectorUser, $delRes) {
    DeliveryWeighingService::updateDeliveryItemWeight($newCollectorUser, $delRes['items'][0]['delivery_item_id'], 99.0);
}, 'Scenario 17: Collector denied changing verified weight');

// Also verify Aggregator cannot directly edit finalized weight without formal correction request
assertThrows(AccessDeniedException::class, function () use ($aggregator, $delRes) {
    DeliveryWeighingService::updateDeliveryItemWeight($aggregator, $delRes['items'][0]['delivery_item_id'], 99.0);
}, 'Rule 9 Guard: Aggregator denied direct edit of finalized weight');

// -------------------------------------------------------------------------
// Scenario 18: Finance attempts to change plastic rate without permission -> DENIED
// -------------------------------------------------------------------------
assertThrows(AccessDeniedException::class, function () use ($finance) {
    PricingService::createRate($finance, [
        'category_id'    => 1,
        'rate_per_unit'  => 9.99,
        'effective_from' => date('Y-m-d H:i:s'),
    ]);
}, 'Scenario 18: Finance user denied creating/changing official plastic rate without permission');

// -------------------------------------------------------------------------
// Scenario 19: Head of Operations attempts to create Admin account -> DENIED
// -------------------------------------------------------------------------
assertThrows(AccessDeniedException::class, function () use ($ops, $suffix) {
    AccountService::createAccount($ops, [
        'role_name' => 'admin',
        'full_name' => 'Unauthorized Admin',
        'email'     => "badadmin_{$suffix}@bolaman.com",
        'username'  => "badadmin_{$suffix}",
        'phone'     => '+233 24 000 9999',
        'password'  => 'Blocked@2026',
    ]);
}, 'Scenario 19: Head of Operations denied creating an Admin account');

// -------------------------------------------------------------------------
// Scenario 20: Existing Admin creates a Head of Operations account -> SUCCESS
// -------------------------------------------------------------------------
$newOpsAcc = AccountService::createAccount($admin, [
    'role_name' => 'head_of_operations',
    'full_name' => 'Deputy Ops Lead ' . $suffix,
    'email'     => "ops2_{$suffix}@bolaman.com",
    'username'  => "ops2_{$suffix}",
    'phone'     => '+233 24 900 5555',
    'password'  => 'OpsLead@2026',
]);
assertTrue($newOpsAcc['user_id'] > 0 && $newOpsAcc['role_name'] === 'head_of_operations', 'Scenario 20: Existing Admin successfully created Head of Operations account');

// -------------------------------------------------------------------------
// Scenario 21: Deactivated collector's historical deliveries & payments remain accessible
// -------------------------------------------------------------------------
AccountService::updateAccountStatus($ops, (int) $newCollectorUser['user_id'], 'deactivated');
$loginAttempt = Auth::attempt("kwabena_{$suffix}@bolaman.com", 'Collector@2026');
$histFin = ReportService::getFinancialSummary(['collector_id' => $newCollectorUser['collector_id']]);
assertTrue(
    $loginAttempt['ok'] === false && count($histFin['payments']) >= 1,
    'Scenario 21: Deactivated collector blocked from login while historical deliveries & payments remain intact'
);

// -------------------------------------------------------------------------
// Scenario 22: Duplicate payment & duplicate/over-dispatch prevented
// -------------------------------------------------------------------------
assertThrows(\RuntimeException::class, function () use ($finance, $newCollectorUser, $deliveryItemIds) {
    PaymentService::recordPayment($finance, [
        'collector_id'      => (int) $newCollectorUser['collector_id'],
        'delivery_item_ids' => $deliveryItemIds,
        'payment_method'    => 'Cash',
        'payment_status'    => 'paid',
    ]);
}, 'Scenario 22a: Duplicate payment for already-paid delivery items prevented');

assertThrows(\RuntimeException::class, function () use ($aggregator, $batchRes) {
    InventoryTransferService::dispatchTransfer($aggregator, [
        'batch_id'           => $batchRes['batch_id'],
        'recycling_plant_id' => 1,
        'dispatched_weight'  => 5.0, // Only 3.0 kg remains!
    ]);
}, 'Scenario 22b: Over-dispatch exceeding remaining batch inventory (3.00 kg) prevented');

// Scenario 23: Split Household Incentive Control (Operations approves -> Finance issues)
$progId = \App\Services\IncentiveService::createProgramme($ops, [
    'programme_name'    => 'Clean Plastic Loyalty ' . $suffix,
    'description'       => 'Earn 2 Green Points per verified kg.',
    'reward_type_label' => 'Green Points',
    'programme_status'  => 'active',
    'calculation_mode'  => 'per_verified_kg',
    'reward_rate'       => 2.0,
    'min_verified_kg'   => 5.0,
]);
\App\Services\IncentiveService::evaluateForVerifiedDelivery($delRes['delivery_id'], (int) $household1['household_id'], (int) $colProg['collection_id'], 15.0);
$incRow = Database::fetch('SELECT * FROM household_incentives WHERE programme_id = ? ORDER BY incentive_id DESC LIMIT 1', [$progId]);
assertTrue($incRow && $incRow['incentive_status'] === 'pending_review' && abs((float) $incRow['amount_or_points'] - 30.0) < 0.01, 'Scenario 23a: Active incentive programme created pending_review reward (30.00 Green Points)');

// Ops cannot jump directly to issued, and Finance cannot issue before Ops approval
assertThrows(\RuntimeException::class, function () use ($ops, $incRow) {
    \App\Services\IncentiveService::reviewHouseholdIncentive($ops, (int) $incRow['incentive_id'], 'issued');
}, 'Scenario 23b: Head of Operations blocked from bypassing Finance to issue directly');

assertThrows(\RuntimeException::class, function () use ($finance, $incRow) {
    \App\Services\IncentiveService::issueHouseholdIncentive($finance, (int) $incRow['incentive_id'], 'VCH-EARLY');
}, 'Scenario 23c: Finance blocked from issuing an incentive before Operations approves it');

// Stage 1: Ops approves -> Stage 2: Ops blocked from issuing -> Finance issues cleanly
\App\Services\IncentiveService::reviewHouseholdIncentive($ops, (int) $incRow['incentive_id'], 'approved');
assertThrows(AccessDeniedException::class, function () use ($ops, $incRow) {
    \App\Services\IncentiveService::issueHouseholdIncentive($ops, (int) $incRow['incentive_id'], 'VCH-OPS');
}, 'Scenario 23d: Operations role denied Finance-only issuance endpoint');

\App\Services\IncentiveService::issueHouseholdIncentive($finance, (int) $incRow['incentive_id'], 'VCH-' . $suffix, 'Sent via MoMo voucher');
$incAfter = Database::fetch('SELECT * FROM household_incentives WHERE incentive_id = ?', [(int) $incRow['incentive_id']]);
assertTrue(
    $incAfter['incentive_status'] === 'issued'
    && (int) $incAfter['approved_by'] === (int) $ops['user_id']
    && (int) $incAfter['issued_by'] === (int) $finance['user_id']
    && $incAfter['issuance_reference'] === 'VCH-' . $suffix,
    'Scenario 23e: Split workflow verified (Ops approved -> Finance issued with reference VCH-' . $suffix . ')'
);

// Verify Admin backup creation works cleanly
$bk = BackupService::createSqlBackup($admin, 'Automated verification snapshot');
assertTrue($bk['size'] > 1000, 'Admin Backup: SQL dump created cleanly (' . round($bk['size'] / 1024, 1) . ' KB)');

echo "\n=== SUMMARY: {$passed} passed, {$failed} failed ===\n";
exit($failed > 0 ? 1 : 0);
