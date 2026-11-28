-- ============================================================================
-- BOLAMAN PLASTIC COLLECTION MANAGEMENT SYSTEM
-- Complete Relational Database Schema (MySQL 8.0 / MariaDB 10.6+)
-- Engine: InnoDB | Charset: utf8mb4_unicode_ci
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. ROLES & PERMISSIONS
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS backup_logs;
DROP TABLE IF EXISTS audit_logs;
DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS correction_requests;
DROP TABLE IF EXISTS household_incentives;
DROP TABLE IF EXISTS incentive_programmes;
DROP TABLE IF EXISTS plant_invoices;
DROP TABLE IF EXISTS transfer_receipts;
DROP TABLE IF EXISTS transfers;
DROP TABLE IF EXISTS batch_delivery_items;
DROP TABLE IF EXISTS inventory_batches;
DROP TABLE IF EXISTS operational_complaints;
DROP TABLE IF EXISTS payment_disputes;
DROP TABLE IF EXISTS payment_delivery_items;
DROP TABLE IF EXISTS payments;
DROP TABLE IF EXISTS delivery_items;
DROP TABLE IF EXISTS delivery_collections;
DROP TABLE IF EXISTS deliveries;
DROP TABLE IF EXISTS plastic_rates;
DROP TABLE IF EXISTS separation_guidelines;
DROP TABLE IF EXISTS plastic_categories;
DROP TABLE IF EXISTS collections;
DROP TABLE IF EXISTS request_collector_assignments;
DROP TABLE IF EXISTS collection_requests;
DROP TABLE IF EXISTS recycling_plants;
DROP TABLE IF EXISTS aggregator_point_assignments;
DROP TABLE IF EXISTS aggregators;
DROP TABLE IF EXISTS collectors;
DROP TABLE IF EXISTS aggregation_points;
DROP TABLE IF EXISTS households;
DROP TABLE IF EXISTS idempotency_tokens;
DROP TABLE IF EXISTS system_settings;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS role_permissions;
DROP TABLE IF EXISTS permissions;
DROP TABLE IF EXISTS roles;

CREATE TABLE roles (
    role_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    role_name VARCHAR(50) NOT NULL UNIQUE,
    display_name VARCHAR(100) NOT NULL,
    description TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE permissions (
    permission_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    permission_key VARCHAR(100) NOT NULL UNIQUE,
    module_name VARCHAR(80) NOT NULL,
    description VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE role_permissions (
    role_id INT UNSIGNED NOT NULL,
    permission_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (role_id, permission_id),
    CONSTRAINT fk_rp_role FOREIGN KEY (role_id) REFERENCES roles(role_id) ON DELETE CASCADE,
    CONSTRAINT fk_rp_perm FOREIGN KEY (permission_id) REFERENCES permissions(permission_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. USERS, SYSTEM SETTINGS & IDEMPOTENCY
-- ----------------------------------------------------------------------------
CREATE TABLE users (
    user_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(150) NOT NULL,
    email VARCHAR(180) NOT NULL UNIQUE,
    username VARCHAR(80) NOT NULL UNIQUE,
    phone VARCHAR(40) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role_id INT UNSIGNED NOT NULL,
    account_status ENUM('active', 'pending_verification', 'suspended', 'deactivated') NOT NULL DEFAULT 'active',
    created_by INT UNSIGNED NULL,
    last_login_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_users_role_status (role_id, account_status),
    CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles(role_id) ON DELETE RESTRICT,
    CONSTRAINT fk_users_created_by FOREIGN KEY (created_by) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE system_settings (
    setting_key VARCHAR(100) PRIMARY KEY,
    setting_value TEXT NOT NULL,
    setting_type ENUM('string', 'bool', 'int', 'decimal', 'json') NOT NULL DEFAULT 'string',
    category VARCHAR(60) NOT NULL DEFAULT 'general',
    description VARCHAR(255) NOT NULL,
    ops_editable TINYINT(1) NOT NULL DEFAULT 0,
    updated_by INT UNSIGNED NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_settings_updated_by FOREIGN KEY (updated_by) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE idempotency_tokens (
    token_key VARCHAR(128) PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    action_scope VARCHAR(100) NOT NULL,
    response_reference VARCHAR(120) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at DATETIME NOT NULL,
    INDEX idx_idem_user_exp (user_id, expires_at),
    CONSTRAINT fk_idem_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. ROLE PROFILES & FACILITIES
-- ----------------------------------------------------------------------------
CREATE TABLE households (
    household_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL UNIQUE,
    address VARCHAR(255) NOT NULL,
    area VARCHAR(120) NOT NULL,
    additional_location_details TEXT NULL,
    contact_number VARCHAR(40) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_households_area (area),
    CONSTRAINT fk_households_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE aggregation_points (
    aggregation_point_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    point_code VARCHAR(30) NOT NULL UNIQUE,
    name VARCHAR(150) NOT NULL,
    address VARCHAR(255) NOT NULL,
    area VARCHAR(120) NOT NULL,
    contact_phone VARCHAR(40) NULL,
    status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_agg_points_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE collectors (
    collector_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL UNIQUE,
    default_aggregation_point_id INT UNSIGNED NULL,
    assigned_area VARCHAR(120) NULL,
    collector_type ENUM('unspecified', 'employee', 'independent') NOT NULL DEFAULT 'unspecified',
    availability_status ENUM('available', 'busy', 'unavailable', 'on_leave') NOT NULL DEFAULT 'available',
    availability_notes VARCHAR(255) NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_collectors_avail (availability_status, assigned_area),
    CONSTRAINT fk_collectors_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE RESTRICT,
    CONSTRAINT fk_collectors_default_pt FOREIGN KEY (default_aggregation_point_id) REFERENCES aggregation_points(aggregation_point_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE aggregators (
    aggregator_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL UNIQUE,
    status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_aggregators_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE aggregator_point_assignments (
    assignment_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    aggregator_id INT UNSIGNED NOT NULL,
    aggregation_point_id INT UNSIGNED NOT NULL,
    assigned_from DATE NOT NULL,
    assigned_to DATE NULL,
    status ENUM('active', 'ended') NOT NULL DEFAULT 'active',
    assigned_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_apa_agg_status (aggregator_id, status),
    INDEX idx_apa_point_status (aggregation_point_id, status),
    CONSTRAINT fk_apa_aggregator FOREIGN KEY (aggregator_id) REFERENCES aggregators(aggregator_id) ON DELETE RESTRICT,
    CONSTRAINT fk_apa_point FOREIGN KEY (aggregation_point_id) REFERENCES aggregation_points(aggregation_point_id) ON DELETE RESTRICT,
    CONSTRAINT fk_apa_assigned_by FOREIGN KEY (assigned_by) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE recycling_plants (
    recycling_plant_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL UNIQUE,
    plant_name VARCHAR(180) NOT NULL,
    address VARCHAR(255) NOT NULL,
    contact_information VARCHAR(255) NOT NULL,
    status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_plants_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. COLLECTION REQUESTS & COLLECTIONS (SEPARATE FROM AGGREGATION DELIVERIES)
-- ----------------------------------------------------------------------------
CREATE TABLE collection_requests (
    request_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    request_reference VARCHAR(40) NOT NULL UNIQUE,
    household_id INT UNSIGNED NOT NULL,
    assigned_collector_id INT UNSIGNED NULL,
    collection_address VARCHAR(255) NOT NULL,
    contact_number VARCHAR(40) NOT NULL,
    preferred_date DATE NOT NULL,
    preferred_time_window VARCHAR(60) NOT NULL,
    scheduled_date DATE NULL,
    scheduled_time_window VARCHAR(60) NULL,
    estimated_quantity DECIMAL(10, 2) NULL,
    estimated_unit VARCHAR(20) NOT NULL DEFAULT 'kg',
    request_status ENUM('pending', 'assigned', 'accepted', 'scheduled', 'on_the_way', 'collected', 'delivered', 'cancelled') NOT NULL DEFAULT 'pending',
    notes TEXT NULL,
    cancellation_reason VARCHAR(255) NULL,
    cancelled_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_req_household_status (household_id, request_status),
    INDEX idx_req_collector_status (assigned_collector_id, request_status),
    INDEX idx_req_status_date (request_status, preferred_date),
    CONSTRAINT fk_req_household FOREIGN KEY (household_id) REFERENCES households(household_id) ON DELETE RESTRICT,
    CONSTRAINT fk_req_collector FOREIGN KEY (assigned_collector_id) REFERENCES collectors(collector_id) ON DELETE RESTRICT,
    CONSTRAINT fk_req_cancelled_by FOREIGN KEY (cancelled_by) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE request_collector_assignments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    request_id INT UNSIGNED NOT NULL,
    collector_id INT UNSIGNED NOT NULL,
    is_primary TINYINT(1) NOT NULL DEFAULT 1,
    response_status ENUM('pending', 'accepted', 'declined') NOT NULL DEFAULT 'pending',
    response_notes VARCHAR(255) NULL,
    responded_at DATETIME NULL,
    assigned_by INT UNSIGNED NULL,
    assigned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_req_collector (request_id, collector_id),
    CONSTRAINT fk_rca_req FOREIGN KEY (request_id) REFERENCES collection_requests(request_id) ON DELETE CASCADE,
    CONSTRAINT fk_rca_collector FOREIGN KEY (collector_id) REFERENCES collectors(collector_id) ON DELETE RESTRICT,
    CONSTRAINT fk_rca_assigned_by FOREIGN KEY (assigned_by) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE collections (
    collection_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    collection_reference VARCHAR(40) NOT NULL UNIQUE,
    request_id INT UNSIGNED NOT NULL UNIQUE,
    household_id INT UNSIGNED NOT NULL,
    collector_id INT UNSIGNED NOT NULL,
    collection_date DATETIME NOT NULL,
    collection_status ENUM('collected', 'delivered', 'cancelled') NOT NULL DEFAULT 'collected',
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_col_household (household_id, collection_date),
    INDEX idx_col_collector (collector_id, collection_status),
    CONSTRAINT fk_col_request FOREIGN KEY (request_id) REFERENCES collection_requests(request_id) ON DELETE RESTRICT,
    CONSTRAINT fk_col_household FOREIGN KEY (household_id) REFERENCES households(household_id) ON DELETE RESTRICT,
    CONSTRAINT fk_col_collector FOREIGN KEY (collector_id) REFERENCES collectors(collector_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. PLASTIC CATEGORIES, SEPARATION GUIDELINES & HISTORICAL PRICING
-- ----------------------------------------------------------------------------
CREATE TABLE plastic_categories (
    category_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_code VARCHAR(30) NOT NULL UNIQUE,
    category_name VARCHAR(120) NOT NULL UNIQUE,
    description TEXT NULL,
    unit_of_measurement VARCHAR(20) NOT NULL DEFAULT 'kg',
    status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE separation_guidelines (
    guideline_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id INT UNSIGNED NULL,
    title VARCHAR(150) NOT NULL,
    instructions TEXT NOT NULL,
    accepted_examples TEXT NULL,
    rejected_examples TEXT NULL,
    display_order INT UNSIGNED NOT NULL DEFAULT 1,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    updated_by INT UNSIGNED NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_sg_category FOREIGN KEY (category_id) REFERENCES plastic_categories(category_id) ON DELETE SET NULL,
    CONSTRAINT fk_sg_updated_by FOREIGN KEY (updated_by) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE plastic_rates (
    rate_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id INT UNSIGNED NOT NULL,
    rate_type ENUM('collector_purchase', 'plant_sale') NOT NULL DEFAULT 'collector_purchase',
    rate_per_unit DECIMAL(12, 4) NOT NULL,
    currency CHAR(3) NOT NULL DEFAULT 'GHS',
    effective_from DATETIME NOT NULL,
    effective_to DATETIME NULL,
    status ENUM('draft', 'pending_approval', 'active', 'expired', 'superseded', 'rejected') NOT NULL DEFAULT 'active',
    created_by INT UNSIGNED NOT NULL,
    approved_by INT UNSIGNED NULL,
    approved_at DATETIME NULL,
    notes VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_rates_lookup (category_id, rate_type, status, effective_from, effective_to),
    CONSTRAINT chk_rate_positive CHECK (rate_per_unit > 0),
    CONSTRAINT fk_rates_category FOREIGN KEY (category_id) REFERENCES plastic_categories(category_id) ON DELETE RESTRICT,
    CONSTRAINT fk_rates_created_by FOREIGN KEY (created_by) REFERENCES users(user_id) ON DELETE RESTRICT,
    CONSTRAINT fk_rates_approved_by FOREIGN KEY (approved_by) REFERENCES users(user_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. AGGREGATION DELIVERIES & MULTI-CATEGORY VERIFIED WEIGHING
-- ----------------------------------------------------------------------------
CREATE TABLE deliveries (
    delivery_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    delivery_reference VARCHAR(40) NOT NULL UNIQUE,
    collection_id INT UNSIGNED NULL,
    household_id INT UNSIGNED NULL,
    collector_id INT UNSIGNED NOT NULL,
    aggregation_point_id INT UNSIGNED NOT NULL,
    receiving_aggregator_id INT UNSIGNED NOT NULL,
    is_alternative_point TINYINT(1) NOT NULL DEFAULT 0,
    alternative_authorized_by INT UNSIGNED NULL,
    delivery_date DATETIME NOT NULL,
    expected_weight DECIMAL(12, 3) NULL,
    scale_reference VARCHAR(100) NULL,
    discrepancy_notes TEXT NULL,
    rejected_weight DECIMAL(12, 3) NOT NULL DEFAULT 0.000,
    rejection_reason VARCHAR(255) NULL,
    delivery_status ENUM('expected', 'weighing', 'finalized', 'disputed') NOT NULL DEFAULT 'weighing',
    finalized_at DATETIME NULL,
    finalized_by INT UNSIGNED NULL,
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_del_collector (collector_id, delivery_date),
    INDEX idx_del_point_status (aggregation_point_id, delivery_status),
    INDEX idx_del_collection (collection_id),
    INDEX idx_del_household (household_id),
    CONSTRAINT fk_del_collection FOREIGN KEY (collection_id) REFERENCES collections(collection_id) ON DELETE RESTRICT,
    CONSTRAINT fk_del_household FOREIGN KEY (household_id) REFERENCES households(household_id) ON DELETE RESTRICT,
    CONSTRAINT fk_del_collector FOREIGN KEY (collector_id) REFERENCES collectors(collector_id) ON DELETE RESTRICT,
    CONSTRAINT fk_del_point FOREIGN KEY (aggregation_point_id) REFERENCES aggregation_points(aggregation_point_id) ON DELETE RESTRICT,
    CONSTRAINT fk_del_aggregator FOREIGN KEY (receiving_aggregator_id) REFERENCES aggregators(aggregator_id) ON DELETE RESTRICT,
    CONSTRAINT fk_del_alt_auth FOREIGN KEY (alternative_authorized_by) REFERENCES users(user_id) ON DELETE SET NULL,
    CONSTRAINT fk_del_finalized_by FOREIGN KEY (finalized_by) REFERENCES users(user_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE delivery_collections (
    delivery_id INT UNSIGNED NOT NULL,
    collection_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (delivery_id, collection_id),
    CONSTRAINT fk_dc_delivery FOREIGN KEY (delivery_id) REFERENCES deliveries(delivery_id) ON DELETE CASCADE,
    CONSTRAINT fk_dc_collection FOREIGN KEY (collection_id) REFERENCES collections(collection_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE delivery_items (
    delivery_item_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    delivery_id INT UNSIGNED NOT NULL,
    category_id INT UNSIGNED NOT NULL,
    verified_weight DECIMAL(12, 3) NOT NULL,
    rejected_weight DECIMAL(12, 3) NOT NULL DEFAULT 0.000,
    unit_of_measurement VARCHAR(20) NOT NULL DEFAULT 'kg',
    rate_id INT UNSIGNED NOT NULL,
    applied_rate_per_unit DECIMAL(12, 4) NOT NULL,
    currency CHAR(3) NOT NULL DEFAULT 'GHS',
    calculated_value DECIMAL(14, 2) NOT NULL,
    weighing_notes VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_di_delivery (delivery_id),
    INDEX idx_di_category (category_id),
    CONSTRAINT chk_di_weight_pos CHECK (verified_weight > 0),
    CONSTRAINT chk_di_val_nonneg CHECK (calculated_value >= 0),
    CONSTRAINT fk_di_delivery FOREIGN KEY (delivery_id) REFERENCES deliveries(delivery_id) ON DELETE RESTRICT,
    CONSTRAINT fk_di_category FOREIGN KEY (category_id) REFERENCES plastic_categories(category_id) ON DELETE RESTRICT,
    CONSTRAINT fk_di_rate FOREIGN KEY (rate_id) REFERENCES plastic_rates(rate_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. COLLECTOR PAYMENTS, DISPUTES & OPERATIONAL COMPLAINTS
-- ----------------------------------------------------------------------------
CREATE TABLE payments (
    payment_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    payment_reference VARCHAR(40) NOT NULL UNIQUE,
    collector_id INT UNSIGNED NOT NULL,
    payer_responsibility VARCHAR(60) NOT NULL DEFAULT 'bolaman_finance',
    amount DECIMAL(14, 2) NOT NULL,
    adjustment_amount DECIMAL(14, 2) NOT NULL DEFAULT 0.00,
    adjustment_reason VARCHAR(255) NULL,
    currency CHAR(3) NOT NULL DEFAULT 'GHS',
    payment_method VARCHAR(80) NOT NULL,
    transaction_reference VARCHAR(120) NULL,
    payment_status ENUM('pending_review', 'approved', 'processing', 'paid', 'failed', 'disputed', 'cancelled') NOT NULL DEFAULT 'pending_review',
    payment_date DATETIME NULL,
    recorded_by INT UNSIGNED NOT NULL,
    approved_by INT UNSIGNED NULL,
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_pay_collector_status (collector_id, payment_status),
    INDEX idx_pay_status_date (payment_status, payment_date),
    CONSTRAINT chk_pay_amount_pos CHECK (amount > 0),
    CONSTRAINT fk_pay_collector FOREIGN KEY (collector_id) REFERENCES collectors(collector_id) ON DELETE RESTRICT,
    CONSTRAINT fk_pay_recorded_by FOREIGN KEY (recorded_by) REFERENCES users(user_id) ON DELETE RESTRICT,
    CONSTRAINT fk_pay_approved_by FOREIGN KEY (approved_by) REFERENCES users(user_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payment_delivery_items (
    payment_item_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    payment_id INT UNSIGNED NOT NULL,
    delivery_item_id INT UNSIGNED NOT NULL,
    amount_allocated DECIMAL(14, 2) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_pay_delivery_item (payment_id, delivery_item_id),
    INDEX idx_pdi_delivery_item (delivery_item_id),
    CONSTRAINT chk_pdi_alloc_pos CHECK (amount_allocated > 0),
    CONSTRAINT fk_pdi_payment FOREIGN KEY (payment_id) REFERENCES payments(payment_id) ON DELETE RESTRICT,
    CONSTRAINT fk_pdi_delivery_item FOREIGN KEY (delivery_item_id) REFERENCES delivery_items(delivery_item_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payment_disputes (
    dispute_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    dispute_reference VARCHAR(40) NOT NULL UNIQUE,
    payment_id INT UNSIGNED NULL,
    delivery_id INT UNSIGNED NULL,
    raised_by INT UNSIGNED NOT NULL,
    dispute_type ENUM('pricing', 'weight', 'payment', 'rejected_plastic', 'other') NOT NULL,
    description TEXT NOT NULL,
    dispute_status ENUM('open', 'under_review', 'resolved', 'rejected') NOT NULL DEFAULT 'open',
    resolution_notes TEXT NULL,
    resolved_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolved_at DATETIME NULL,
    INDEX idx_dispute_status (dispute_status, created_at),
    CONSTRAINT fk_disp_payment FOREIGN KEY (payment_id) REFERENCES payments(payment_id) ON DELETE RESTRICT,
    CONSTRAINT fk_disp_delivery FOREIGN KEY (delivery_id) REFERENCES deliveries(delivery_id) ON DELETE RESTRICT,
    CONSTRAINT fk_disp_raised_by FOREIGN KEY (raised_by) REFERENCES users(user_id) ON DELETE RESTRICT,
    CONSTRAINT fk_disp_resolved_by FOREIGN KEY (resolved_by) REFERENCES users(user_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE operational_complaints (
    complaint_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    complaint_reference VARCHAR(40) NOT NULL UNIQUE,
    submitted_by INT UNSIGNED NOT NULL,
    household_id INT UNSIGNED NULL,
    request_id INT UNSIGNED NULL,
    delivery_id INT UNSIGNED NULL,
    complaint_type ENUM('collection_delay', 'weighing_discrepancy', 'collector_conduct', 'schedule_change', 'other') NOT NULL,
    description TEXT NOT NULL,
    complaint_status ENUM('open', 'under_review', 'resolved', 'dismissed') NOT NULL DEFAULT 'open',
    resolution_notes TEXT NULL,
    resolved_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolved_at DATETIME NULL,
    INDEX idx_complaint_status (complaint_status, created_at),
    CONSTRAINT fk_comp_submitted_by FOREIGN KEY (submitted_by) REFERENCES users(user_id) ON DELETE RESTRICT,
    CONSTRAINT fk_comp_household FOREIGN KEY (household_id) REFERENCES households(household_id) ON DELETE RESTRICT,
    CONSTRAINT fk_comp_request FOREIGN KEY (request_id) REFERENCES collection_requests(request_id) ON DELETE RESTRICT,
    CONSTRAINT fk_comp_delivery FOREIGN KEY (delivery_id) REFERENCES deliveries(delivery_id) ON DELETE RESTRICT,
    CONSTRAINT fk_comp_resolved_by FOREIGN KEY (resolved_by) REFERENCES users(user_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. AGGREGATION INVENTORY BATCHES & RECYCLING PLANT TRANSFERS
-- ----------------------------------------------------------------------------
CREATE TABLE inventory_batches (
    batch_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    batch_reference VARCHAR(40) NOT NULL UNIQUE,
    aggregation_point_id INT UNSIGNED NOT NULL,
    category_id INT UNSIGNED NOT NULL,
    total_weight DECIMAL(12, 3) NOT NULL DEFAULT 0.000,
    available_weight DECIMAL(12, 3) NOT NULL DEFAULT 0.000,
    unit_of_measurement VARCHAR(20) NOT NULL DEFAULT 'kg',
    batch_status ENUM('open', 'ready_for_transfer', 'partially_dispatched', 'depleted', 'closed') NOT NULL DEFAULT 'open',
    created_by INT UNSIGNED NOT NULL,
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_batch_point_cat (aggregation_point_id, category_id, batch_status),
    CONSTRAINT chk_batch_avail_nonneg CHECK (available_weight >= 0),
    CONSTRAINT chk_batch_avail_le_total CHECK (available_weight <= total_weight),
    CONSTRAINT fk_batch_point FOREIGN KEY (aggregation_point_id) REFERENCES aggregation_points(aggregation_point_id) ON DELETE RESTRICT,
    CONSTRAINT fk_batch_category FOREIGN KEY (category_id) REFERENCES plastic_categories(category_id) ON DELETE RESTRICT,
    CONSTRAINT fk_batch_created_by FOREIGN KEY (created_by) REFERENCES users(user_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE batch_delivery_items (
    batch_delivery_item_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    batch_id INT UNSIGNED NOT NULL,
    delivery_item_id INT UNSIGNED NOT NULL,
    quantity_allocated DECIMAL(12, 3) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_batch_di (batch_id, delivery_item_id),
    INDEX idx_bdi_delivery_item (delivery_item_id),
    CONSTRAINT chk_bdi_qty_pos CHECK (quantity_allocated > 0),
    CONSTRAINT fk_bdi_batch FOREIGN KEY (batch_id) REFERENCES inventory_batches(batch_id) ON DELETE RESTRICT,
    CONSTRAINT fk_bdi_di FOREIGN KEY (delivery_item_id) REFERENCES delivery_items(delivery_item_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE transfers (
    transfer_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    transfer_reference VARCHAR(40) NOT NULL UNIQUE,
    batch_id INT UNSIGNED NOT NULL,
    aggregation_point_id INT UNSIGNED NOT NULL,
    recycling_plant_id INT UNSIGNED NOT NULL,
    dispatched_by INT UNSIGNED NOT NULL,
    dispatched_weight DECIMAL(12, 3) NOT NULL,
    dispatch_date DATETIME NOT NULL,
    transport_details VARCHAR(255) NULL,
    transfer_status ENUM('draft', 'ready_for_dispatch', 'dispatched', 'partially_received', 'received', 'disputed', 'cancelled') NOT NULL DEFAULT 'dispatched',
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_trf_plant_status (recycling_plant_id, transfer_status),
    INDEX idx_trf_point_status (aggregation_point_id, transfer_status),
    INDEX idx_trf_batch (batch_id),
    CONSTRAINT chk_trf_weight_pos CHECK (dispatched_weight > 0),
    CONSTRAINT fk_trf_batch FOREIGN KEY (batch_id) REFERENCES inventory_batches(batch_id) ON DELETE RESTRICT,
    CONSTRAINT fk_trf_point FOREIGN KEY (aggregation_point_id) REFERENCES aggregation_points(aggregation_point_id) ON DELETE RESTRICT,
    CONSTRAINT fk_trf_plant FOREIGN KEY (recycling_plant_id) REFERENCES recycling_plants(recycling_plant_id) ON DELETE RESTRICT,
    CONSTRAINT fk_trf_dispatched_by FOREIGN KEY (dispatched_by) REFERENCES users(user_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE transfer_receipts (
    receipt_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    receipt_reference VARCHAR(40) NOT NULL UNIQUE,
    transfer_id INT UNSIGNED NOT NULL UNIQUE,
    received_by INT UNSIGNED NOT NULL,
    received_weight DECIMAL(12, 3) NOT NULL,
    rejected_weight DECIMAL(12, 3) NOT NULL DEFAULT 0.000,
    damaged_weight DECIMAL(12, 3) NOT NULL DEFAULT 0.000,
    received_date DATETIME NOT NULL,
    discrepancy_weight DECIMAL(12, 3) NOT NULL DEFAULT 0.000,
    discrepancy_notes TEXT NULL,
    receipt_status ENUM('received', 'partially_received', 'disputed') NOT NULL DEFAULT 'received',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_rcp_weight_nonneg CHECK (received_weight >= 0),
    CONSTRAINT fk_rcp_transfer FOREIGN KEY (transfer_id) REFERENCES transfers(transfer_id) ON DELETE RESTRICT,
    CONSTRAINT fk_rcp_received_by FOREIGN KEY (received_by) REFERENCES users(user_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
    CONSTRAINT chk_pinv_due_nonneg CHECK (amount_due >= 0),
    CONSTRAINT chk_pinv_paid_le_due CHECK (amount_paid <= amount_due + 0.01),
    CONSTRAINT fk_pinv_transfer FOREIGN KEY (transfer_id) REFERENCES transfers(transfer_id) ON DELETE RESTRICT,
    CONSTRAINT fk_pinv_receipt FOREIGN KEY (receipt_id) REFERENCES transfer_receipts(receipt_id) ON DELETE RESTRICT,
    CONSTRAINT fk_pinv_plant FOREIGN KEY (recycling_plant_id) REFERENCES recycling_plants(recycling_plant_id) ON DELETE RESTRICT,
    CONSTRAINT fk_pinv_category FOREIGN KEY (category_id) REFERENCES plastic_categories(category_id) ON DELETE RESTRICT,
    CONSTRAINT fk_pinv_rate FOREIGN KEY (rate_id) REFERENCES plastic_rates(rate_id) ON DELETE RESTRICT,
    CONSTRAINT fk_pinv_recorded_by FOREIGN KEY (recorded_by) REFERENCES users(user_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. INCENTIVES, AUTHORIZED CORRECTIONS, NOTIFICATIONS, AUDIT & BACKUPS
-- ----------------------------------------------------------------------------
CREATE TABLE incentive_programmes (
    programme_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    programme_name VARCHAR(150) NOT NULL,
    description TEXT NOT NULL,
    programme_status ENUM('inactive', 'draft', 'active', 'paused', 'ended') NOT NULL DEFAULT 'inactive',
    reward_type_label VARCHAR(80) NOT NULL,
    eligibility_rules TEXT NULL,
    reward_configuration TEXT NULL,
    start_date DATE NULL,
    end_date DATE NULL,
    created_by INT UNSIGNED NOT NULL,
    approved_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_incp_created_by FOREIGN KEY (created_by) REFERENCES users(user_id) ON DELETE RESTRICT,
    CONSTRAINT fk_incp_approved_by FOREIGN KEY (approved_by) REFERENCES users(user_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE household_incentives (
    incentive_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    household_id INT UNSIGNED NOT NULL,
    programme_id INT UNSIGNED NOT NULL,
    related_collection_id INT UNSIGNED NULL,
    related_delivery_id INT UNSIGNED NULL,
    amount_or_points DECIMAL(12, 2) NOT NULL,
    reward_type VARCHAR(80) NOT NULL,
    incentive_status ENUM('pending_review', 'approved', 'issued', 'rejected', 'cancelled') NOT NULL DEFAULT 'pending_review',
    approved_by INT UNSIGNED NULL,
    issued_by INT UNSIGNED NULL,
    issued_at DATETIME NULL,
    issuance_reference VARCHAR(120) NULL,
    notes VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_hi_household (household_id, incentive_status),
    CONSTRAINT fk_hi_household FOREIGN KEY (household_id) REFERENCES households(household_id) ON DELETE RESTRICT,
    CONSTRAINT fk_hi_programme FOREIGN KEY (programme_id) REFERENCES incentive_programmes(programme_id) ON DELETE RESTRICT,
    CONSTRAINT fk_hi_collection FOREIGN KEY (related_collection_id) REFERENCES collections(collection_id) ON DELETE RESTRICT,
    CONSTRAINT fk_hi_delivery FOREIGN KEY (related_delivery_id) REFERENCES deliveries(delivery_id) ON DELETE RESTRICT,
    CONSTRAINT fk_hi_approved_by FOREIGN KEY (approved_by) REFERENCES users(user_id) ON DELETE RESTRICT,
    CONSTRAINT fk_hi_issued_by FOREIGN KEY (issued_by) REFERENCES users(user_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE correction_requests (
    correction_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    correction_reference VARCHAR(40) NOT NULL UNIQUE,
    entity_type ENUM('delivery', 'delivery_item', 'payment', 'transfer_receipt') NOT NULL,
    entity_id INT UNSIGNED NOT NULL,
    requested_by INT UNSIGNED NOT NULL,
    reason TEXT NOT NULL,
    proposed_changes TEXT NOT NULL,
    status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    reviewed_by INT UNSIGNED NULL,
    review_notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_at DATETIME NULL,
    INDEX idx_corr_status (status, entity_type),
    CONSTRAINT fk_corr_req_by FOREIGN KEY (requested_by) REFERENCES users(user_id) ON DELETE RESTRICT,
    CONSTRAINT fk_corr_rev_by FOREIGN KEY (reviewed_by) REFERENCES users(user_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notifications (
    notification_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    title VARCHAR(160) NOT NULL,
    message TEXT NOT NULL,
    notification_type VARCHAR(50) NOT NULL DEFAULT 'info',
    entity_type VARCHAR(50) NULL,
    entity_id INT UNSIGNED NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_notif_user_read (user_id, is_read, created_at),
    CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE audit_logs (
    audit_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NULL,
    action VARCHAR(100) NOT NULL,
    entity_type VARCHAR(60) NOT NULL,
    entity_id VARCHAR(60) NULL,
    old_values TEXT NULL,
    new_values TEXT NULL,
    ip_address VARCHAR(45) NULL,
    user_agent VARCHAR(255) NULL,
    timestamp DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_audit_entity (entity_type, entity_id),
    INDEX idx_audit_user_time (user_id, timestamp),
    INDEX idx_audit_action (action),
    CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE backup_logs (
    backup_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    filename VARCHAR(255) NOT NULL,
    file_size_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
    backup_type ENUM('sql_dump', 'restore_check') NOT NULL DEFAULT 'sql_dump',
    status ENUM('success', 'failed') NOT NULL DEFAULT 'success',
    created_by INT UNSIGNED NOT NULL,
    notes VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_backup_user FOREIGN KEY (created_by) REFERENCES users(user_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
