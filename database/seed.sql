-- ============================================================================
-- BOLAMAN PLASTIC COLLECTION MANAGEMENT SYSTEM
-- Realistic Ghanaian Sample Data & Test Accounts
-- Demo password for ALL test accounts: Bolaman@2026
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. ROLES (Exact 7 roles)
INSERT INTO roles (role_id, role_name, display_name, description) VALUES
(1, 'household',          'Household',            'Households separating recyclable plastics and requesting collection'),
(2, 'collector',          'Collector',            'Collectors picking up separated plastics and delivering to aggregation points'),
(3, 'aggregator',         'Aggregator',           'Aggregation-point staff weighing, classifying, batching and dispatching plastics'),
(4, 'recycling_plant',    'Recycling Plant',      'Destination recycling plants receiving plastic batches and confirming quantities'),
(5, 'finance',            'Finance Staff',        'Finance officers reviewing calculations, recording collector payments and reports'),
(6, 'head_of_operations', 'Head of Operations',   'Operations leadership managing collectors, schedules, points, rates and oversight'),
(7, 'admin',              'System Administrator', 'System administrator managing security, accounts, roles, settings, logs and backups');

-- 2. PERMISSIONS
INSERT INTO permissions (permission_id, permission_key, module_name, description) VALUES
(1,  'requests.create',        'Collection',   'Submit household plastic collection requests'),
(2,  'requests.assign',        'Collection',   'Assign collectors and manage collection schedules'),
(3,  'collections.update',     'Collection',   'Update collection progress and mark household pickups collected'),
(4,  'deliveries.record',      'Aggregation',  'Record, classify, weigh and finalize plastic deliveries'),
(5,  'rates.manage',           'Pricing',      'Create, update and approve plastic purchase rates'),
(6,  'rates.view',             'Pricing',      'View approved plastic purchase rates'),
(7,  'payments.manage',        'Finance',      'Review payable amounts, record payments and update payment status'),
(8,  'payments.approve_adj',   'Finance',      'Approve payment adjustments (maker-checker)'),
(9,  'inventory.manage',       'Inventory',    'Create inventory batches and dispatch transfers to recycling plants'),
(10, 'transfers.confirm',      'Transfers',    'Confirm receipt of transferred plastic batches at recycling plant'),
(11, 'incentives.manage',      'Incentives',   'Configure incentive programmes and approve household rewards'),
(12, 'disputes.resolve',       'Disputes',     'Review and resolve operational complaints, disputes and corrections'),
(13, 'reports.operational',    'Reports',      'View operational analytics and traceability reports'),
(14, 'reports.financial',      'Reports',      'View financial summaries and collector payment reports'),
(15, 'users.manage_ops',       'Users',        'Create and suspend/deactivate operational accounts'),
(16, 'users.manage_all',       'Users',        'Create Admin/Head of Operations accounts and manage role assignments'),
(17, 'audit.view_ops',         'Audit',        'View operational audit trails'),
(18, 'system.admin',           'System',       'Manage system settings, full audit logs, permissions and backups');

-- Default Role-Permission Matrix (Finance & Aggregator do NOT have rates.manage by default!)
INSERT INTO role_permissions (role_id, permission_id) VALUES
-- Household
(1, 1),
-- Collector
(2, 3), (2, 6),
-- Aggregator
(3, 4), (3, 6), (3, 9),
-- Recycling Plant
(4, 10),
-- Finance
(5, 6), (5, 7), (5, 8), (5, 14),
-- Head of Operations
(6, 2), (6, 5), (6, 6), (6, 8), (6, 11), (6, 12), (6, 13), (6, 14), (6, 15), (6, 17),
-- Admin
(7, 2), (7, 5), (7, 6), (7, 8), (7, 11), (7, 12), (7, 13), (7, 14), (7, 15), (7, 16), (7, 17), (7, 18);

-- 3. USERS (Password for all demo accounts: Bolaman@2026)
INSERT INTO users (user_id, full_name, email, username, phone, password_hash, role_id, account_status, created_by) VALUES
(1, 'Kwame Mensah',          'admin@bolaman.com',          'admin',         '+233 24 000 0001', '$2y$10$D2OtzPcEXwieaaS66DIn5.bvJ3A71x3MB2r15qgIr.sQfxVezrPCG', 7, 'active', NULL),
(2, 'Abena Osei',            'ops@bolaman.com',            'head_ops',      '+233 24 000 0002', '$2y$10$D2OtzPcEXwieaaS66DIn5.bvJ3A71x3MB2r15qgIr.sQfxVezrPCG', 6, 'active', 1),
(3, 'Kofi Boateng',          'finance@bolaman.com',        'finance1',      '+233 24 000 0003', '$2y$10$D2OtzPcEXwieaaS66DIn5.bvJ3A71x3MB2r15qgIr.sQfxVezrPCG', 5, 'active', 2),
(4, 'Ama Serwaa',            'aggregator@bolaman.com',     'aggregator1',   '+233 24 000 0004', '$2y$10$D2OtzPcEXwieaaS66DIn5.bvJ3A71x3MB2r15qgIr.sQfxVezrPCG', 3, 'active', 2),
(5, 'Yaw Adjei',             'aggregator2@bolaman.com',    'aggregator2',   '+233 24 000 0005', '$2y$10$D2OtzPcEXwieaaS66DIn5.bvJ3A71x3MB2r15qgIr.sQfxVezrPCG', 3, 'active', 2),
(6, 'Kojo Tetteh',           'collector@bolaman.com',      'collector1',    '+233 24 111 2201', '$2y$10$D2OtzPcEXwieaaS66DIn5.bvJ3A71x3MB2r15qgIr.sQfxVezrPCG', 2, 'active', 2),
(7, 'Esi Nyarko',            'collector2@bolaman.com',     'collector2',    '+233 24 111 2202', '$2y$10$D2OtzPcEXwieaaS66DIn5.bvJ3A71x3MB2r15qgIr.sQfxVezrPCG', 2, 'active', 2),
(8, 'Tema EcoRecycle Ops',   'plant@bolaman.com',          'plant_tema',    '+233 30 220 4400', '$2y$10$D2OtzPcEXwieaaS66DIn5.bvJ3A71x3MB2r15qgIr.sQfxVezrPCG', 4, 'active', 2),
(9, 'Akosua Frimpong',       'household@bolaman.com',      'household1',    '+233 55 330 9901', '$2y$10$D2OtzPcEXwieaaS66DIn5.bvJ3A71x3MB2r15qgIr.sQfxVezrPCG', 1, 'active', NULL),
(10,'Daniel Asante',         'household2@bolaman.com',     'household2',    '+233 55 330 9902', '$2y$10$D2OtzPcEXwieaaS66DIn5.bvJ3A71x3MB2r15qgIr.sQfxVezrPCG', 1, 'active', NULL);

-- 4. SYSTEM SETTINGS (Section 17 Configurable Policies — No Invented Hardcoded Policies)
INSERT INTO system_settings (setting_key, setting_value, setting_type, category, description, ops_editable, updated_by) VALUES
('company_name',                       'Bolaman Plastic Collection Ltd.',         'string', 'general',     'Organization display name', 0, 1),
('default_currency',                   'GHS',                                     'string', 'finance',     'Default currency code (Ghana Cedis)', 0, 1),
('household_collection_fee_mode',      'free',                                    'string', 'finance',     'Household collection billing policy (no household fees unless confirmed by Bolaman)', 0, 1),
('collector_payer_entity',             'bolaman_finance',                         'string', 'finance',     'Entity responsible for collector payouts (bolaman_finance / aggregation_point / configurable)', 1, 1),
('payment_methods',                    '["Mobile Money (MTN MoMo)","Telecel Cash","Bank Transfer","Cash","Cheque"]', 'json', 'finance', 'Configured payment methods accepted by Bolaman Finance', 1, 1),
('allow_consolidated_payments',        'true',                                    'bool',   'finance',     'Allow a single payment transaction to settle multiple verified delivery items', 1, 1),
('require_adjustment_second_approver', 'true',                                    'bool',   'finance',     'Require maker-checker approval for finance payment adjustments', 0, 1),
('rate_effective_date_basis',          'delivery_date',                           'string', 'pricing',     'Date basis used to look up approved plastic rate (delivery_date or collection_date)', 1, 1),
('rate_approval_mode',                 'single_step_ops',                         'string', 'pricing',     'Rate approval policy (single_step_ops or two_step_approval)', 0, 1),
('show_rates_to_households',           'false',                                   'bool',   'pricing',     'Whether plastic purchase rates are visible on household dashboards', 1, 1),
('collector_employment_mode',          'both_configurable',                       'string', 'operations',  'Collector engagement model (employee / independent / both_configurable)', 1, 1),
('allow_alternative_aggregation_point','true',                                    'bool',   'operations',  'Allow collectors to deliver to an authorized alternative aggregation point', 1, 1),
('allow_team_collection',              'false',                                   'bool',   'operations',  'Allow assigning more than one collector to a single collection request', 1, 1),
('require_collector_acceptance',       'true',                                    'bool',   'operations',  'Require collector to accept/acknowledge assignment before pickup', 1, 1),
('auto_assign_available_collector',    'true',                                    'bool',   'operations',  'Automatically assign an available collector when a household submits a request or when a collector declines', 1, 1),
('household_verification_mode',        'instant_active',                          'string', 'operations',  'Household self-registration verification (instant_active or ops_approval_required)', 0, 1),
('household_complaints_enabled',       'true',                                    'bool',   'operations',  'Allow households to submit complaints and weighing discrepancy reports', 1, 1),
('weighing_procedure_notes',           'Weigh separated plastic categories individually on calibrated digital platform scale. Record scale ID and deduct wet/contaminated rejects separately before finalization.', 'string', 'operations', 'Official weighing and verification SOP shown to aggregators', 1, 1),
('dispute_policy_notes',               'Disputed weights, rates, or rejected plastics must be logged with evidence. Finalized records cannot be silently overwritten; authorized corrections require Operations or Admin review.', 'string', 'operations', 'Dispute and rejected plastic handling guidance', 1, 1);

-- 5. AGGREGATION POINTS
INSERT INTO aggregation_points (aggregation_point_id, point_code, name, address, area, contact_phone, status) VALUES
(1, 'AGG-ACC-01', 'Madina Aggregation Hub',   'Plot 14 Zongo Junction Rd, Madina',   'Madina, Accra',   '+233 30 250 1101', 'active'),
(2, 'AGG-ACC-02', 'Spintex Sorting Center',   'No. 88 Flower Pot Lane, Spintex',     'Spintex, Accra',  '+233 30 281 2202', 'active'),
(3, 'AGG-TEM-01', 'Tema Community 1 Depot',   'Heavy Industrial Rd, Community 1',    'Tema',            '+233 30 320 3303', 'active');

-- 6. ROLE PROFILES
INSERT INTO households (household_id, user_id, address, area, additional_location_details, contact_number) VALUES
(1, 9,  'House No. 12 Mango Street, East Legon', 'East Legon, Accra', 'Green gate opposite pharmacy', '+233 55 330 9901'),
(2, 10, 'Plot 45 Baatsona Avenue, Spintex',      'Spintex, Accra',    'Blue two-storey house',        '+233 55 330 9902');

INSERT INTO collectors (collector_id, user_id, default_aggregation_point_id, assigned_area, collector_type, availability_status, availability_notes) VALUES
(1, 6, 1, 'East Legon & Madina', 'independent', 'available', 'Tricycle (Aboboyaa) ready 07:00 - 17:00'),
(2, 7, 2, 'Spintex & Tema West', 'employee',    'available', 'Assigned Bolaman pickup van');

INSERT INTO aggregators (aggregator_id, user_id, status) VALUES
(1, 4, 'active'),
(2, 5, 'active');

INSERT INTO aggregator_point_assignments (assignment_id, aggregator_id, aggregation_point_id, assigned_from, status, assigned_by) VALUES
(1, 1, 1, '2026-01-01', 'active', 2),
(2, 1, 2, '2026-01-01', 'active', 2),
(3, 2, 3, '2026-01-01', 'active', 2);

INSERT INTO recycling_plants (recycling_plant_id, user_id, plant_name, address, contact_information, status) VALUES
(1, 8, 'Tema EcoRecycle Polymers Ltd.', 'Plot 204 Free Zones Enclave, Tema', 'receiving@temaecorecycle.gh | +233 30 220 4400', 'active');

-- 7. PLASTIC CATEGORIES (Editable by Bolaman Ops/Admin)
INSERT INTO plastic_categories (category_id, category_code, category_name, description, unit_of_measurement, status) VALUES
(1, 'PET',   'PET Bottles (Clear & Coloured)', 'Drinking water bottles, soft drink bottles (Code #1). Empty, rinsed, labels optional.', 'kg', 'active'),
(2, 'HDPE',  'HDPE Rigid Plastics',            'Detergent jugs, milk bottles, shampoo containers, jerrycans (Code #2).', 'kg', 'active'),
(3, 'LDPE',  'LDPE Pure Water Sachets & Film', 'Clean, dry pure water sachets and clean polythene wraps (Code #4).', 'kg', 'active'),
(4, 'PP',    'PP Containers & Crates',         'Food tubs, bottle caps, plastic chairs and crates (Code #5).', 'kg', 'active'),
(5, 'MIXED', 'Mixed Clean Recyclable Plastics','Clean household recyclable plastics pending secondary sorting.', 'kg', 'active');

-- 8. PLASTIC SEPARATION GUIDELINES (Module 2 — Plastic-only focus)
INSERT INTO separation_guidelines (guideline_id, category_id, title, instructions, accepted_examples, rejected_examples, display_order, is_active, updated_by) VALUES
(1, 1, '1. Separate PET Beverage Bottles', 'Empty all liquids, lightly rinse if sticky, and crush flat to save space. Keep PET bottles in a dedicated bag separate from organic food waste.', 'Water bottles, soda bottles, clear juice bottles', 'Food scraps, glass bottles, motor oil containers', 1, 1, 2),
(2, 2, '2. Sort Rigid HDPE Containers', 'Drain soap, shampoo, and detergent containers completely before placing in your recyclable plastic bag.', 'Detergent bottles, bleach jugs, milk bottles, clean jerrycans', 'Hazardous chemical drums, painted metal cans', 2, 1, 2),
(3, 3, '3. Keep Pure Water Sachets Dry & Clean', 'Shake out leftover water from pure water sachets and keep them dry and free of sand, tissue, or food waste.', 'Clean pure water sachets, clean bread bags, shrink wrap', 'Wet food-soiled wrappers, diapers, sanitary waste', 3, 1, 2),
(4, NULL, '4. General Rubbish Is Not Collected', 'Bolaman collects ONLY recyclable plastics. Please keep organic kitchen waste, e-waste, glass, paper, and general household rubbish in your regular municipal bin.', 'Clean sorted recyclable plastics (#1 PET, #2 HDPE, #4 LDPE, #5 PP)', 'General household rubbish, organic waste, medical waste, glass, batteries', 4, 1, 2);

-- 9. APPROVED PLASTIC RATES (Collector Purchase Rates + Recycling Plant Sale Rates in GHS/kg)
INSERT INTO plastic_rates (rate_id, category_id, rate_type, rate_per_unit, currency, effective_from, effective_to, status, created_by, approved_by, approved_at, notes) VALUES
(1, 1, 'collector_purchase', 2.2000, 'GHS', '2026-01-01 00:00:00', '2026-05-31 23:59:59', 'superseded', 2, 2, '2026-01-01 08:00:00', 'Q1-Q2 introductory PET collector rate'),
(2, 1, 'collector_purchase', 2.6000, 'GHS', '2026-06-01 00:00:00', NULL,                  'active',     2, 2, '2026-06-01 08:00:00', 'Current approved PET collector purchase rate'),
(3, 2, 'collector_purchase', 3.1000, 'GHS', '2026-01-01 00:00:00', NULL,                  'active',     2, 2, '2026-01-01 08:00:00', 'Current approved HDPE collector purchase rate'),
(4, 3, 'collector_purchase', 1.8000, 'GHS', '2026-01-01 00:00:00', NULL,                  'active',     2, 2, '2026-01-01 08:00:00', 'Current approved LDPE sachet collector purchase rate'),
(5, 4, 'collector_purchase', 2.4000, 'GHS', '2026-01-01 00:00:00', NULL,                  'active',     2, 2, '2026-01-01 08:00:00', 'Current approved PP container collector purchase rate'),
(6, 5, 'collector_purchase', 1.2000, 'GHS', '2026-01-01 00:00:00', NULL,                  'active',     2, 2, '2026-01-01 08:00:00', 'Current approved mixed plastic collector purchase rate'),
-- Wholesale Recycling Plant Sale Rates (What Recycling Plants pay Bolaman per kg)
(7,  1, 'plant_sale',        4.1000, 'GHS', '2026-01-01 00:00:00', NULL,                  'active',     2, 2, '2026-01-01 08:00:00', 'Wholesale PET bale sale rate to recycling plants'),
(8,  2, 'plant_sale',        4.8000, 'GHS', '2026-01-01 00:00:00', NULL,                  'active',     2, 2, '2026-01-01 08:00:00', 'Wholesale HDPE sale rate to recycling plants'),
(9,  3, 'plant_sale',        3.0000, 'GHS', '2026-01-01 00:00:00', NULL,                  'active',     2, 2, '2026-01-01 08:00:00', 'Wholesale dry LDPE sachet sale rate to recycling plants'),
(10, 4, 'plant_sale',        3.8000, 'GHS', '2026-01-01 00:00:00', NULL,                  'active',     2, 2, '2026-01-01 08:00:00', 'Wholesale PP sale rate to recycling plants'),
(11, 5, 'plant_sale',        2.1000, 'GHS', '2026-01-01 00:00:00', NULL,                  'active',     2, 2, '2026-01-01 08:00:00', 'Wholesale mixed clean plastic sale rate to recycling plants');

-- 10. SAMPLE END-TO-END LINKED WORKFLOW DATA (Demonstration Traceability)
-- Request 1: Complete end-to-end (Household -> Collection -> Delivery -> Paid -> Batched -> Dispatched -> Received)
INSERT INTO collection_requests (request_id, request_reference, household_id, assigned_collector_id, collection_address, contact_number, preferred_date, preferred_time_window, scheduled_date, scheduled_time_window, estimated_quantity, estimated_unit, request_status, notes, created_at) VALUES
(1, 'REQ-20261110-A101', 1, 1, 'House No. 12 Mango Street, East Legon', '+233 55 330 9901', '2026-11-10', '09:00 - 12:00', '2026-11-10', '09:00 - 12:00', 40.00, 'kg', 'delivered', 'Three large sacks of clean PET bottles and HDPE jugs by the gate.', '2026-11-09 14:20:00'),
-- Request 2: Collected at household, awaiting delivery & weighing at aggregation point
(2, 'REQ-20261125-B202', 2, 2, 'Plot 45 Baatsona Avenue, Spintex',      '+233 55 330 9902', '2026-11-25', '13:00 - 16:00', '2026-11-25', '13:00 - 16:00', 25.00, 'kg', 'collected', 'Clean pure water sachets and rinsed detergent bottles.', '2026-11-24 10:15:00'),
-- Request 3: Pending assignment for Head of Operations demo
(3, 'REQ-20261128-C303', 1, NULL, 'House No. 12 Mango Street, East Legon', '+233 55 330 9901', '2026-11-30', '08:00 - 11:00', NULL, NULL, 18.50, 'kg', 'pending', 'Sorted PET bottles and plastic tubs ready for pickup.', '2026-11-28 08:30:00');

INSERT INTO request_collector_assignments (request_id, collector_id, is_primary, assigned_by) VALUES
(1, 1, 1, 2),
(2, 2, 1, 2);

INSERT INTO collections (collection_id, collection_reference, request_id, household_id, collector_id, collection_date, collection_status, notes) VALUES
(1, 'COL-20261110-A101', 1, 1, 1, '2026-11-10 10:30:00', 'delivered', 'Picked up 3 sorted sacks from Akosua Frimpong.'),
(2, 'COL-20261125-B202', 2, 2, 2, '2026-11-25 14:15:00', 'collected', 'Collected dry LDPE sachets and HDPE jugs; en route to Spintex Sorting Center.');

-- Verified Delivery 1 at Madina Aggregation Hub (2 plastic categories)
INSERT INTO deliveries (delivery_id, delivery_reference, collection_id, household_id, collector_id, aggregation_point_id, receiving_aggregator_id, is_alternative_point, delivery_date, expected_weight, scale_reference, rejected_weight, rejection_reason, delivery_status, finalized_at, finalized_by, notes) VALUES
(1, 'DEL-20261110-D001', 1, 1, 1, 1, 1, 0, '2026-11-10 12:15:00', 40.000, 'SCALE-MAD-02', 1.200, 'Minor wet labels removed', 'finalized', '2026-11-10 12:30:00', 4, 'Clean well-separated household plastics.');

INSERT INTO delivery_collections (delivery_id, collection_id) VALUES (1, 1);

-- PET: 24.500 kg * GHS 2.60 = GHS 63.70 | HDPE: 14.000 kg * GHS 3.10 = GHS 43.40 (Total = GHS 107.10)
INSERT INTO delivery_items (delivery_item_id, delivery_id, category_id, verified_weight, rejected_weight, unit_of_measurement, rate_id, applied_rate_per_unit, currency, calculated_value, weighing_notes) VALUES
(1, 1, 1, 24.500, 0.800, 'kg', 2, 2.6000, 'GHS', 63.70, 'Clear PET bottles'),
(2, 1, 2, 14.000, 0.400, 'kg', 3, 3.1000, 'GHS', 43.40, 'Clean HDPE containers');

-- Payment 1 recorded by Finance for Delivery 1 (GHS 107.10 paid via MTN MoMo)
INSERT INTO payments (payment_id, payment_reference, collector_id, payer_responsibility, amount, adjustment_amount, currency, payment_method, transaction_reference, payment_status, payment_date, recorded_by, approved_by, notes) VALUES
(1, 'PAY-20261111-P001', 1, 'bolaman_finance', 107.10, 0.00, 'GHS', 'Mobile Money (MTN MoMo)', 'MOMO-261111-88412', 'paid', '2026-11-11 09:45:00', 3, 3, 'Settled verified delivery DEL-20261110-D001.');

INSERT INTO payment_delivery_items (payment_id, delivery_item_id, amount_allocated) VALUES
(1, 1, 63.70),
(1, 2, 43.40);

-- Inventory Batches from Delivery 1 (PET batch partially dispatched; HDPE batch ready for transfer)
INSERT INTO inventory_batches (batch_id, batch_reference, aggregation_point_id, category_id, total_weight, available_weight, unit_of_measurement, batch_status, created_by, notes) VALUES
(1, 'BAT-20261110-PET1', 1, 1, 24.500,  4.500, 'kg', 'partially_dispatched', 4, 'Baled clear PET from Madina Hub'),
(2, 'BAT-20261110-HDP1', 1, 2, 14.000, 14.000, 'kg', 'ready_for_transfer',   4, 'Sorted HDPE rigid stock ready for Tema plant');

INSERT INTO batch_delivery_items (batch_id, delivery_item_id, quantity_allocated) VALUES
(1, 1, 24.500),
(2, 2, 14.000);

-- Transfer 1: 20.000 kg dispatched from PET batch to Tema EcoRecycle Polymers, confirmed with 0.300 kg moisture loss discrepancy
INSERT INTO transfers (transfer_id, transfer_reference, batch_id, aggregation_point_id, recycling_plant_id, dispatched_by, dispatched_weight, dispatch_date, transport_details, transfer_status, notes) VALUES
(1, 'TRF-20261112-T001', 1, 1, 1, 4, 20.000, '2026-11-12 08:00:00', 'Bolaman Truck GW-4421-24', 'partially_received', 'First PET bale transfer to Tema EcoRecycle');

INSERT INTO transfer_receipts (receipt_id, receipt_reference, transfer_id, received_by, received_weight, rejected_weight, damaged_weight, received_date, discrepancy_weight, discrepancy_notes, receipt_status) VALUES
(1, 'RCP-20261112-R001', 1, 8, 19.700, 0.000, 0.300, '2026-11-12 11:20:00', -0.300, '0.30 kg damaged bale strapping / transit loss recorded on plant weighbridge.', 'partially_received');

-- Plant Invoice 1: Tema EcoRecycle owes Bolaman GHS 80.77 (19.700 kg * GHS 4.10/kg) and paid via Bank Transfer
INSERT INTO plant_invoices (invoice_id, invoice_reference, transfer_id, receipt_id, recycling_plant_id, category_id, billed_weight, unit_of_measurement, rate_id, applied_sale_rate, currency, amount_due, amount_paid, payment_method, transaction_reference, invoice_status, paid_at, recorded_by, notes) VALUES
(1, 'INV-20261112-0001', 1, 1, 1, 1, 19.700, 'kg', 7, 4.1000, 'GHS', 80.77, 80.77, 'Bank Transfer', 'GCB-TEMA-261113-091', 'paid', '2026-11-13 10:15:00', 3, 'Settled confirmed PET delivery TRF-20261112-T001.');

-- Note: No active incentive_programmes row is inserted by default, per Section 5 Module 2!

-- Initial Notifications & Audit Log
INSERT INTO notifications (user_id, title, message, notification_type, entity_type, entity_id, is_read) VALUES
(9, 'Verified Plastic Delivery Recorded', 'Your collection COL-20261110-A101 was verified at Madina Aggregation Hub (38.50 kg total recyclable plastics).', 'success', 'delivery', 1, 0),
(6, 'Payment Completed', 'Payment PAY-20261111-P001 for GHS 107.10 has been paid via Mobile Money (MTN MoMo).', 'success', 'payment', 1, 0),
(2, 'Pending Collection Request', 'Request REQ-20261128-C303 from Akosua Frimpong is awaiting collector assignment.', 'info', 'collection_request', 3, 0),
(4, 'Transfer Discrepancy Recorded', 'Tema EcoRecycle confirmed TRF-20261112-T001 with a -0.30 kg discrepancy.', 'warning', 'transfer', 1, 0);

INSERT INTO audit_logs (user_id, action, entity_type, entity_id, old_values, new_values, ip_address, user_agent) VALUES
(1, 'system_seeded', 'system', '1', NULL, '{"version":"1.0.0","currency":"GHS"}', '127.0.0.1', 'CLI Installer'),
(2, 'rate_approved', 'plastic_rate', '2', '{"rate_per_unit":2.2}', '{"rate_per_unit":2.6,"currency":"GHS"}', '127.0.0.1', 'CLI Installer'),
(4, 'delivery_finalized', 'delivery', '1', '{"delivery_status":"weighing"}', '{"delivery_status":"finalized","total_value":107.1}', '127.0.0.1', 'CLI Installer'),
(3, 'payment_recorded', 'payment', '1', NULL, '{"payment_reference":"PAY-20261111-P001","amount":107.1,"status":"paid"}', '127.0.0.1', 'CLI Installer');

SET FOREIGN_KEY_CHECKS = 1;
