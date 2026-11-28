# BOLAMAN PLASTIC COLLECTION MANAGEMENT SYSTEM

*Complete Operational Workflows, User Roles & Financial Flow Guide (Who Pays Whom)*

Version 1.1 | Currency: Ghana Cedis (GHS) | Scope: Recyclable Plastics Only (PET, HDPE, LDPE, PP)


## 1. Business Overview & System Scope

Bolaman is a recyclable plastic collection and aggregation company operating in Ghana. The Bolaman Plastic Collection Management System (PCMS) connects households, collectors, aggregation-point staff, recycling plants, finance officers, operations leadership, and system administrators in one traceable database-driven platform.

Important Scope Boundary: Bolaman coordinates separated recyclable plastics only (PET beverage bottles, HDPE containers, dry LDPE pure water sachets, PP tubs, and clean mixed recyclable plastics). The system does NOT manage general municipal rubbish collection, and households are NOT charged waste collection fees.


## 2. The 7 User Roles & Their Relationship to Bolaman


| Role | Relationship to Bolaman | Account Created By | Core Responsibilities |
| --- | --- | --- | --- |
| Household | External public participant | Public self-registration | Separates plastics, submits pickup requests, views assigned collector & verified weights, earns optional approved incentives. |
| Collector | Independent or employee (configurable) | Admin or Head of Operations | Sets availability, accepts or declines assignments, picks up plastics from households, delivers to aggregation hubs, receives GHS payouts. |
| Aggregator | Internal Bolaman hub staff | Admin or Head of Operations | Receives deliveries at assigned hubs, classifies & weighs plastics per category, finalizes verified weights, builds inventory batches, dispatches transfers. |
| Recycling Plant | External partner buyer (or owned plant) | Admin or Head of Operations | Receives plastic batches, confirms actual weighbridge weight, logs damaged/rejected quantities, settles invoices owed to Bolaman. |
| Finance Staff | Internal Bolaman finance team | Admin or Head of Operations | Records outgoing collector payments, records incoming payments from recycling plants, resolves payment disputes, runs financial reports. |
| Head of Operations | Internal Bolaman operations lead | Existing Admin only | Creates operational staff accounts, manages schedules & hubs, publishes approved collector purchase & plant sale rates, approves incentives & corrections. |
| System Administrator | Internal technical/security admin | Existing Admin only | Creates Admin & Head of Operations accounts, manages roles/permissions, system policies, audit trails, and SQL database backups. |


## 3. Who Pays Whom — Complete Financial Flow Matrix

Bolaman operates a two-sided circular plastic trade model: Bolaman buys verified recyclable plastics from Collectors at an approved Collector Purchase Rate, sorts and bales them at aggregation hubs, and sells them to partner Recycling Plants at an approved Recycling Plant Sale Rate. The spread between Plant Sales Revenue and Collector Payouts generates Bolaman's gross margin.


| From (Payer) | To (Payee) | Trigger Event | Formula / Calculation | Who Records It & Where |
| --- | --- | --- | --- | --- |
| Recycling Plant | Bolaman | Recycling Plant confirms received weight on a dispatched transfer | Confirmed Received Weight (kg) x Approved Plant Sale Rate (GHS/kg) | Auto-invoiced (INV-...); Finance Staff records incoming payment at /finance/payments |
| Bolaman | Collector | Aggregator finalizes verified plastic weights at an aggregation point | Sum of (Verified Weight per Category x Approved Collector Purchase Rate) | Auto-calculated on delivery_items; Finance Staff records payout (PAY-...) at /finance/payments |
| Bolaman (Optional) | Household | Verified delivery linked to household when an Incentive Programme is active | Configurable rule (points, vouchers, or credits) — never cash by default; requires Ops approval | Auto-queued as pending_review; Head of Operations approves/issues at /ops/incentives |
| Household | Bolaman / Collector | None — Collection is FREE | GHS 0.00 (no household collection fee) | No household billing unless Bolaman changes policy |


### Worked Example: How Bolaman Earns Margin (GHS)

Suppose a Collector picks up and delivers 20.00 kg of clean PET bottles to Madina Aggregation Hub, which Bolaman then bales and ships to Tema EcoRecycle Polymers Ltd.:

- Step A — Bolaman Pays Collector: 20.00 kg PET x GHS 2.60/kg (Collector Purchase Rate) = GHS 52.00 payable to Collector.
- Step B — Recycling Plant Pays Bolaman: 20.00 kg PET x GHS 4.10/kg (Plant Sale Rate) = GHS 82.00 billed to Recycling Plant (Invoice INV-...).
- Step C — Bolaman Gross Margin: GHS 82.00 (Plant Revenue) - GHS 52.00 (Collector Payout) = GHS 30.00 gross profit (36.6% gross margin) to cover hub staff, transport, and company profit.

### Default Seeded Approved Rates (GHS per kg, Editable by Operations)


| Plastic Category | Collector Purchase Rate (Bolaman -> Collector) | Plant Sale Rate (Plant -> Bolaman) | Bolaman Gross Margin per kg |
| --- | --- | --- | --- |
| PET Bottles (Clear & Coloured) | GHS 2.60 / kg | GHS 4.10 / kg | GHS 1.50 / kg |
| HDPE Rigid Plastics | GHS 3.10 / kg | GHS 4.80 / kg | GHS 1.70 / kg |
| LDPE Pure Water Sachets & Film | GHS 1.80 / kg | GHS 3.00 / kg | GHS 1.20 / kg |
| PP Containers & Crates | GHS 2.40 / kg | GHS 3.80 / kg | GHS 1.40 / kg |
| Mixed Clean Recyclable Plastics | GHS 1.20 / kg | GHS 2.10 / kg | GHS 0.90 / kg |


## 4. Complete End-to-End Operational Workflows


### Workflow 1: Household Request & Automatic Available-Collector Assignment

- 1. Household self-registers at /register (or logs in) and reviews the Plastic Separation Guide (/guidelines).
- 2. Household submits a plastic collection request (/household/requests) with address, contact number, preferred date/window, and optional estimated kg. System issues a unique reference (REQ-...).
- 3. Automatic Assignment: With auto_assign_available_collector enabled, the system immediately searches for active collectors with status = Available, matching the household's area first and balancing by fewest open assignments.
- 4. If an available collector is found, status becomes Assigned and both the Collector and Household receive live alerts. If no collector is currently available, status stays Pending for Head of Operations (/ops/requests).

### Workflow 2: Collector Accept / Decline & Household Pickup

- 1. The assigned Collector views the request on /dashboard or /collector/assignments and must explicitly choose Accept Assignment or Decline Assignment (with a reason).
- 2. If Declined: The decline reason is recorded, that collector is excluded from the request, and the system automatically reassigns the request to the next best Available collector (or returns it to Pending for Operations with a Previously Declined badge if none remain).
- 3. If Accepted: Collector updates progress through Scheduled -> On the Way -> Collected ONLY after physically picking up the separated plastics.
- 4. Completing pickup creates a separate Collection record (COL-...). It does NOT finalize an aggregation delivery or trigger payment yet.

### Workflow 3: Aggregation Delivery, Multi-Category Weighing & Rate Locking

- 1. Collector delivers the collected plastics to their default aggregation hub (or an authorized alternative hub).
- 2. An Aggregator assigned to that hub opens /aggregation/deliveries, selects the collector and optional linked pickup, classifies each plastic category on a calibrated scale, records verified weight + any wet/contaminated rejected weight, and clicks Finalize.
- 3. Finalization atomically locks the applicable approved Collector Purchase Rate per category, calculates calculated_value = verified_weight x rate, updates the linked pickup & request to Delivered, and notifies Finance, Collector, and Household.
- 4. Historical Rate Protection: Publishing a new rate later supersedes the old rate by effective date without EVER altering already-finalized deliveries or payments.
- 5. Finalized Weights Are Immutable: Neither collectors, finance, nor aggregators can directly overwrite finalized weights. Corrections must go through a formal Correction Request approved by Head of Operations or Admin with full before/after audit logging.

### Workflow 4: Collector Payout Processing (Bolaman -> Collector)

- 1. Finance Staff open /finance/payments to view all finalized Unpaid Verified Delivery Items.
- 2. Finance selects one or more items for a collector (single or consolidated payout), chooses a configured payment method (MTN MoMo, Telecel Cash, Bank Transfer, Cash, Cheque), enters the transaction reference, and records the payment (PAY-...).
- 3. Anti-Double-Payment Lock: Row-level database locks (SELECT ... FOR UPDATE) guarantee the same payable delivery item can never be paid twice.
- 4. Maker-Checker Adjustments: Any manual payment adjustment forces status to pending_review and requires a different authorized approver (another Finance officer, Head of Operations, or Admin).

### Workflow 5: Inventory Batching & Transfer to Recycling Plants

- 1. Aggregator opens /inventory, selects unbatched finalized delivery items of the same plastic category at their hub, and creates an Inventory Batch (BAT-...).
- 2. Aggregator dispatches part or all of a batch to a partner Recycling Plant, generating a Transfer (TRF-...). Row locking prevents dispatching more weight than available_weight.
- 3. Recycling Plant logs into /plant/transfers, inspects the incoming transfer, and submits actual Received Weight, Rejected Weight, Damaged Weight, and discrepancy notes (generating Receipt RCP-...).
- 4. The original dispatched_weight is never overwritten; any variance automatically flags the transfer (partially_received or disputed) for Head of Operations review.

### Workflow 6: Recycling Plant Billing & Incoming Revenue (Recycling Plant -> Bolaman)

- 1. Immediately upon receipt confirmation (when received_weight > 0), the system looks up the active approved Plant Sale Rate for that plastic category and automatically generates a Bolaman Invoice (INV-...) billed to the Recycling Plant.
- 2. Both the Recycling Plant (on /plant/transfers) and Bolaman Finance Staff (on /finance/payments) see the exact confirmed weight, locked sale rate, and GHS amount due.
- 3. When the Recycling Plant pays Bolaman (e.g., via Bank Transfer or Cheque), Finance records the incoming payment (partial or full) under Incoming Payments from Recycling Plants.
- 4. Finance & Operations Dashboards and /reports update live to show Plant Revenue Collected, Plant Receivables, Collector Payouts, and Bolaman Gross Margin.

### Workflow 7: Household Incentives (Configurable — Approved vs. Issued)

- 1. By default, no incentive programme is active and no imaginary rewards are generated.
- 2. When Head of Operations / Admin activates an approved scheme (/ops/incentives), verified household deliveries automatically queue a pending_review reward transaction.
- 3. Approved means authorized staff verified the household earned the reward (added to approved balance, awaiting handout/redemption). Issued means the reward/voucher/points have been physically delivered or credited.

### Workflow 8: Disputes, Complaints, Corrections & Audit Trail

- 1. Households can submit collection or weighing complaints (/household/complaints); Collectors can raise pricing, weight, or payment disputes (/collector/payments).
- 2. Authorized staff can submit formal Correction Requests on finalized delivery items; Head of Operations or Admin reviews and approves/rejects them on /ops/disputes.
- 3. Every critical action (logins, account changes, assignments, declines, finalized weights, rate changes, outgoing & incoming payments, transfers, receipts, settings, and backups) is permanently logged in audit_logs.

## 5. Security Rules & Test Accounts

- Account Deactivation: Suspending or deactivating an account immediately blocks login while preserving 100% of historical deliveries, payments, and reports.
- Role Boundaries: Households only see their own records; Collectors only see their assignments/payments; Aggregators only manage assigned hubs; Recycling Plants only see transfers addressed to them; only existing Admins can create Admin or Head of Operations accounts.

| Role | Demo Email | Username | Password |
| --- | --- | --- | --- |
| Household | household@bolaman.com | household1 | Bolaman@2026 |
| Collector | collector@bolaman.com | collector1 | Bolaman@2026 |
| Aggregator | aggregator@bolaman.com | aggregator1 | Bolaman@2026 |
| Recycling Plant | plant@bolaman.com | plant_tema | Bolaman@2026 |
| Finance Staff | finance@bolaman.com | finance1 | Bolaman@2026 |
| Head of Operations | ops@bolaman.com | head_ops | Bolaman@2026 |
| System Administrator | admin@bolaman.com | admin | Bolaman@2026 |

