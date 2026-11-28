<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Core/Bootstrap.php';

use App\Core\Database;

$pdo = Database::pdo();

// 1. request_collector_assignments columns
$cols = $pdo->query('SHOW COLUMNS FROM request_collector_assignments')->fetchAll(PDO::FETCH_COLUMN);
if (!in_array('response_status', $cols, true)) {
    $pdo->exec(
        "ALTER TABLE request_collector_assignments
         ADD COLUMN response_status ENUM('pending','accepted','declined') NOT NULL DEFAULT 'pending' AFTER is_primary,
         ADD COLUMN response_notes VARCHAR(255) NULL AFTER response_status,
         ADD COLUMN responded_at DATETIME NULL AFTER response_notes"
    );
    echo "[OK] Added response_status columns to request_collector_assignments.\n";
}

// 2. auto_assign_available_collector setting
if (!Database::fetchColumn('SELECT setting_key FROM system_settings WHERE setting_key = "auto_assign_available_collector"')) {
    Database::execute(
        'INSERT INTO system_settings (setting_key, setting_value, setting_type, category, description, ops_editable, updated_by)
         VALUES ("auto_assign_available_collector", "true", "bool", "operations", "Automatically assign an available collector when a household submits a request or when a collector declines", 1, 1)'
    );
    echo "[OK] Added auto_assign_available_collector setting.\n";
}

// 3. plastic_rates.rate_type column
$rateCols = $pdo->query('SHOW COLUMNS FROM plastic_rates')->fetchAll(PDO::FETCH_COLUMN);
if (!in_array('rate_type', $rateCols, true)) {
    $pdo->exec(
        "ALTER TABLE plastic_rates
         ADD COLUMN rate_type ENUM('collector_purchase','plant_sale') NOT NULL DEFAULT 'collector_purchase' AFTER category_id"
    );
    echo "[OK] Added rate_type column to plastic_rates.\n";
}

// 4. plant_invoices table
$tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
if (!in_array('plant_invoices', $tables, true)) {
    $pdo->exec("
        CREATE TABLE plant_invoices (
            invoice_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            invoice_reference VARCHAR(40) NOT NULL UNIQUE,
            transfer_id INT UNSIGNED NOT NULL UNIQUE,
            receipt_id INT UNSIGNED NOT NULL UNIQUE,
            recycling_plant_id INT UNSIGNED NOT NULL,
            category_id INT UNSIGNED NOT NULL,
            billed_weight DECIMAL(12, 3) NOT NULL,
            unit_of_measurement VARCHAR(20) NOT NULL DEFAULT 'kg',
            rate_id INT UNSIGNED NOT NULL,
            applied_sale_rate DECIMAL(12, 4) NOT NULL,
            currency CHAR(3) NOT NULL DEFAULT 'GHS',
            amount_due DECIMAL(14, 2) NOT NULL,
            amount_paid DECIMAL(14, 2) NOT NULL DEFAULT 0.00,
            payment_method VARCHAR(80) NULL,
            transaction_reference VARCHAR(120) NULL,
            invoice_status ENUM('unpaid', 'partially_paid', 'paid', 'disputed', 'cancelled') NOT NULL DEFAULT 'unpaid',
            paid_at DATETIME NULL,
            recorded_by INT UNSIGNED NULL,
            notes TEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_pinv_plant_status (recycling_plant_id, invoice_status),
            CONSTRAINT fk_pinv_transfer FOREIGN KEY (transfer_id) REFERENCES transfers(transfer_id) ON DELETE RESTRICT,
            CONSTRAINT fk_pinv_receipt FOREIGN KEY (receipt_id) REFERENCES transfer_receipts(receipt_id) ON DELETE RESTRICT,
            CONSTRAINT fk_pinv_plant FOREIGN KEY (recycling_plant_id) REFERENCES recycling_plants(recycling_plant_id) ON DELETE RESTRICT,
            CONSTRAINT fk_pinv_category FOREIGN KEY (category_id) REFERENCES plastic_categories(category_id) ON DELETE RESTRICT,
            CONSTRAINT fk_pinv_rate FOREIGN KEY (rate_id) REFERENCES plastic_rates(rate_id) ON DELETE RESTRICT,
            CONSTRAINT fk_pinv_recorded_by FOREIGN KEY (recorded_by) REFERENCES users(user_id) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    echo "[OK] Created plant_invoices table.\n";
}

// 5. Seed approved wholesale plant_sale rates if none exist yet
$plantRateCount = (int) Database::fetchColumn('SELECT COUNT(*) FROM plastic_rates WHERE rate_type = "plant_sale"');
if ($plantRateCount === 0) {
    $defaults = [
        [1, 4.1000, 'Wholesale PET bale sale rate to recycling plants'],
        [2, 4.8000, 'Wholesale HDPE sale rate to recycling plants'],
        [3, 3.0000, 'Wholesale dry LDPE sachet sale rate to recycling plants'],
        [4, 3.8000, 'Wholesale PP sale rate to recycling plants'],
        [5, 2.1000, 'Wholesale mixed clean plastic sale rate to recycling plants'],
    ];
    foreach ($defaults as [$catId, $rate, $note]) {
        Database::execute(
            'INSERT INTO plastic_rates (category_id, rate_type, rate_per_unit, currency, effective_from, status, created_by, approved_by, approved_at, notes)
             VALUES (?, "plant_sale", ?, "GHS", "2026-01-01 00:00:00", "active", 2, 2, "2026-01-01 08:00:00", ?)',
            [$catId, $rate, $note]
        );
    }
    echo "[OK] Seeded 5 approved wholesale plant_sale rates.\n";
}

// 6. Clean up synthetic automated test users & linked synthetic records (preserving #1-#10 and ALL real user accounts like Emmanuel Marfo!)
$testUsers = Database::fetchAll(
    'SELECT user_id, email FROM users WHERE email LIKE "efua_%@example.com" OR email LIKE "kwabena_%@bolaman.com" OR email LIKE "ops2_%@bolaman.com"'
);
if (!empty($testUsers)) {
    $uIds = array_map('intval', array_column($testUsers, 'user_id'));
    $ph = implode(',', array_fill(0, count($uIds), '?'));

    $hhIds = array_map('intval', array_column(Database::fetchAll("SELECT household_id FROM households WHERE user_id IN ({$ph})", $uIds), 'household_id'));
    $colIds = array_map('intval', array_column(Database::fetchAll("SELECT collector_id FROM collectors WHERE user_id IN ({$ph})", $uIds), 'collector_id'));

    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    if (!empty($colIds)) {
        $cPh = implode(',', array_fill(0, count($colIds), '?'));
        $delIds = array_map('intval', array_column(Database::fetchAll("SELECT delivery_id FROM deliveries WHERE collector_id IN ({$cPh})", $colIds), 'delivery_id'));
        $payIds = array_map('intval', array_column(Database::fetchAll("SELECT payment_id FROM payments WHERE collector_id IN ({$cPh})", $colIds), 'payment_id'));

        if (!empty($delIds)) {
            $dPh = implode(',', array_fill(0, count($delIds), '?'));
            $diIds = array_map('intval', array_column(Database::fetchAll("SELECT delivery_item_id FROM delivery_items WHERE delivery_id IN ({$dPh})", $delIds), 'delivery_item_id'));
            if (!empty($diIds)) {
                $diPh = implode(',', array_fill(0, count($diIds), '?'));
                $batIds = array_map('intval', array_column(Database::fetchAll("SELECT DISTINCT batch_id FROM batch_delivery_items WHERE delivery_item_id IN ({$diPh})", $diIds), 'batch_id'));
                if (!empty($batIds)) {
                    $bPh = implode(',', array_fill(0, count($batIds), '?'));
                    $trfIds = array_map('intval', array_column(Database::fetchAll("SELECT transfer_id FROM transfers WHERE batch_id IN ({$bPh})", $batIds), 'transfer_id'));
                    if (!empty($trfIds)) {
                        $tPh = implode(',', array_fill(0, count($trfIds), '?'));
                        Database::execute("DELETE FROM plant_invoices WHERE transfer_id IN ({$tPh})", $trfIds);
                        Database::execute("DELETE FROM transfer_receipts WHERE transfer_id IN ({$tPh})", $trfIds);
                        Database::execute("DELETE FROM transfers WHERE transfer_id IN ({$tPh})", $trfIds);
                    }
                    Database::execute("DELETE FROM batch_delivery_items WHERE batch_id IN ({$bPh})", $batIds);
                    Database::execute("DELETE FROM inventory_batches WHERE batch_id IN ({$bPh})", $batIds);
                }
                Database::execute("DELETE FROM payment_delivery_items WHERE delivery_item_id IN ({$diPh})", $diIds);
                Database::execute("DELETE FROM delivery_items WHERE delivery_item_id IN ({$diPh})", $diIds);
            }
            Database::execute("DELETE FROM household_incentives WHERE related_delivery_id IN ({$dPh})", $delIds);
            Database::execute("DELETE FROM delivery_collections WHERE delivery_id IN ({$dPh})", $delIds);
            Database::execute("DELETE FROM deliveries WHERE delivery_id IN ({$dPh})", $delIds);
        }
        if (!empty($payIds)) {
            $pPh = implode(',', array_fill(0, count($payIds), '?'));
            Database::execute("DELETE FROM payment_delivery_items WHERE payment_id IN ({$pPh})", $payIds);
            Database::execute("DELETE FROM payments WHERE payment_id IN ({$pPh})", $payIds);
        }
        Database::execute("DELETE FROM collections WHERE collector_id IN ({$cPh})", $colIds);
        Database::execute("DELETE FROM request_collector_assignments WHERE collector_id IN ({$cPh})", $colIds);
        Database::execute("DELETE FROM collectors WHERE collector_id IN ({$cPh})", $colIds);
    }
    if (!empty($hhIds)) {
        $hPh = implode(',', array_fill(0, count($hhIds), '?'));
        $reqIds = array_map('intval', array_column(Database::fetchAll("SELECT request_id FROM collection_requests WHERE household_id IN ({$hPh})", $hhIds), 'request_id'));
        if (!empty($reqIds)) {
            $rPh = implode(',', array_fill(0, count($reqIds), '?'));
            Database::execute("DELETE FROM request_collector_assignments WHERE request_id IN ({$rPh})", $reqIds);
            Database::execute("DELETE FROM collections WHERE request_id IN ({$rPh})", $reqIds);
            Database::execute("DELETE FROM collection_requests WHERE request_id IN ({$rPh})", $reqIds);
        }
        Database::execute("DELETE FROM household_incentives WHERE household_id IN ({$hPh})", $hhIds);
        Database::execute("DELETE FROM households WHERE household_id IN ({$hPh})", $hhIds);
    }
    Database::execute("DELETE FROM notifications WHERE user_id IN ({$ph})", $uIds);
    Database::execute("DELETE FROM users WHERE user_id IN ({$ph})", $uIds);

    // Also remove temporary synthetic test PET rates ("Future PET rate test") & restore original active PET rate #2
    Database::execute('DELETE FROM plastic_rates WHERE notes = "Future PET rate test"');
    Database::execute('UPDATE plastic_rates SET status = "active", effective_to = NULL WHERE rate_id = 2');

    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    echo "[OK] Cleaned up " . count($uIds) . " synthetic test user accounts and restored clean PET rate.\n";
}

// 7. Backfill plant invoice for seeded Transfer #1 if missing
$hasInv1 = Database::fetchColumn('SELECT invoice_id FROM plant_invoices WHERE transfer_id = 1');
$rcp1 = Database::fetch('SELECT * FROM transfer_receipts WHERE transfer_id = 1');
if (!$hasInv1 && $rcp1) {
    $petSaleRate = Database::fetch('SELECT * FROM plastic_rates WHERE category_id = 1 AND rate_type = "plant_sale" AND status = "active" LIMIT 1');
    if ($petSaleRate) {
        $due = round((float) $rcp1['received_weight'] * (float) $petSaleRate['rate_per_unit'], 2);
        Database::execute(
            'INSERT INTO plant_invoices (invoice_reference, transfer_id, receipt_id, recycling_plant_id, category_id, billed_weight, unit_of_measurement, rate_id, applied_sale_rate, currency, amount_due, amount_paid, payment_method, transaction_reference, invoice_status, paid_at, recorded_by, notes)
             VALUES ("INV-20261112-0001", 1, ?, 1, 1, ?, "kg", ?, ?, "GHS", ?, ?, "Bank Transfer", "GCB-TEMA-261113-091", "paid", "2026-11-13 10:15:00", 3, "Settled confirmed PET delivery TRF-20261112-T001.")',
            [$rcp1['receipt_id'], $rcp1['received_weight'], $petSaleRate['rate_id'], $petSaleRate['rate_per_unit'], $due, $due]
        );
        echo "[OK] Backfilled plant invoice INV-20261112-0001 (GHS {$due}).\n";
    }
}

// 8. Split incentive approval (Operations) & issuance (Finance) audit columns on household_incentives
$hiCols = $pdo->query('SHOW COLUMNS FROM household_incentives')->fetchAll(PDO::FETCH_COLUMN);
if (!in_array('issued_by', $hiCols, true)) {
    $pdo->exec(
        "ALTER TABLE household_incentives
         ADD COLUMN issued_by INT UNSIGNED NULL AFTER approved_by,
         ADD COLUMN issued_at DATETIME NULL AFTER issued_by,
         ADD COLUMN issuance_reference VARCHAR(120) NULL AFTER issued_at,
         ADD CONSTRAINT fk_hi_issued_by FOREIGN KEY (issued_by) REFERENCES users(user_id) ON DELETE RESTRICT"
    );
    echo "[OK] Added issued_by, issued_at, and issuance_reference columns to household_incentives.\n";
}

$totalUsers = (int) Database::fetchColumn('SELECT COUNT(*) FROM users');
echo "[OK] Live database migration complete. Total users in bolaman_plastic_db: {$totalUsers}\n";
