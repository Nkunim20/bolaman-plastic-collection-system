"""
Generates a clean, formatted Microsoft Word (.docx) guide and Markdown copy
documenting all Bolaman Plastic Collection Management System workflows and
exact 'Who Pays Whom' financial flows. Zero external dependencies required.
"""

import os
import zipfile
from xml.sax.saxutils import escape

PROJECT_ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
DOCS_DIR = os.path.join(PROJECT_ROOT, "docs")
os.makedirs(DOCS_DIR, exist_ok=True)

DOCX_PATH = os.path.join(DOCS_DIR, "Bolaman_Workflows_and_Payment_Guide.docx")
MD_PATH = os.path.join(DOCS_DIR, "Bolaman_Workflows_and_Payment_Guide.md")

SECTIONS = [
    ("title", "BOLAMAN PLASTIC COLLECTION MANAGEMENT SYSTEM"),
    ("subtitle", "Complete Operational Workflows, User Roles & Financial Flow Guide (Who Pays Whom)"),
    ("p", "Version 1.1 | Currency: Ghana Cedis (GHS) | Scope: Recyclable Plastics Only (PET, HDPE, LDPE, PP)"),

    ("h1", "1. Business Overview & System Scope"),
    ("p", "Bolaman is a recyclable plastic collection and aggregation company operating in Ghana. The Bolaman Plastic Collection Management System (PCMS) connects households, collectors, aggregation-point staff, recycling plants, finance officers, operations leadership, and system administrators in one traceable database-driven platform."),
    ("p", "Important Scope Boundary: Bolaman coordinates separated recyclable plastics only (PET beverage bottles, HDPE containers, dry LDPE pure water sachets, PP tubs, and clean mixed recyclable plastics). The system does NOT manage general municipal rubbish collection, and households are NOT charged waste collection fees."),

    ("h1", "2. The 7 User Roles & Their Relationship to Bolaman"),
    ("table", [
        ["Role", "Relationship to Bolaman", "Account Created By", "Core Responsibilities"],
        ["Household", "External public participant", "Public self-registration", "Separates plastics, submits pickup requests, views assigned collector & verified weights, earns optional approved incentives."],
        ["Collector", "Independent or employee (configurable)", "Admin or Head of Operations", "Sets availability, accepts or declines assignments, picks up plastics from households, delivers to aggregation hubs, receives GHS payouts."],
        ["Aggregator", "Internal Bolaman hub staff", "Admin or Head of Operations", "Receives deliveries at assigned hubs, classifies & weighs plastics per category, finalizes verified weights, builds inventory batches, dispatches transfers."],
        ["Recycling Plant", "External partner buyer (or owned plant)", "Admin or Head of Operations", "Receives plastic batches, confirms actual weighbridge weight, logs damaged/rejected quantities, settles invoices owed to Bolaman."],
        ["Finance Staff", "Internal Bolaman finance team", "Admin or Head of Operations", "Records outgoing collector payments, records incoming payments from recycling plants, resolves payment disputes, runs financial reports."],
        ["Head of Operations", "Internal Bolaman operations lead", "Existing Admin only", "Creates operational staff accounts, manages schedules & hubs, publishes approved collector purchase & plant sale rates, approves incentives & corrections."],
        ["System Administrator", "Internal technical/security admin", "Existing Admin only", "Creates Admin & Head of Operations accounts, manages roles/permissions, system policies, audit trails, and SQL database backups."],
    ]),

    ("h1", "3. Who Pays Whom — Complete Financial Flow Matrix"),
    ("p", "Bolaman operates a two-sided circular plastic trade model: Bolaman buys verified recyclable plastics from Collectors at an approved Collector Purchase Rate, sorts and bales them at aggregation hubs, and sells them to partner Recycling Plants at an approved Recycling Plant Sale Rate. The spread between Plant Sales Revenue and Collector Payouts generates Bolaman's gross margin."),
    ("table", [
        ["From (Payer)", "To (Payee)", "Trigger Event", "Formula / Calculation", "Who Records It & Where"],
        ["Recycling Plant", "Bolaman", "Recycling Plant confirms received weight on a dispatched transfer", "Confirmed Received Weight (kg) x Approved Plant Sale Rate (GHS/kg)", "Auto-invoiced (INV-...); Finance Staff records incoming payment at /finance/payments"],
        ["Bolaman", "Collector", "Aggregator finalizes verified plastic weights at an aggregation point", "Sum of (Verified Weight per Category x Approved Collector Purchase Rate)", "Auto-calculated on delivery_items; Finance Staff records payout (PAY-...) at /finance/payments"],
        ["Bolaman (Optional)", "Household", "Verified delivery linked to household when an Incentive Programme is active", "Configurable rule (points, vouchers, or credits) — never cash by default; requires Ops approval", "Auto-queued as pending_review; Head of Operations approves/issues at /ops/incentives"],
        ["Household", "Bolaman / Collector", "None — Collection is FREE", "GHS 0.00 (no household collection fee)", "No household billing unless Bolaman changes policy"],
    ]),

    ("h2", "Worked Example: How Bolaman Earns Margin (GHS)"),
    ("p", "Suppose a Collector picks up and delivers 20.00 kg of clean PET bottles to Madina Aggregation Hub, which Bolaman then bales and ships to Tema EcoRecycle Polymers Ltd.:"),
    ("bullet", "Step A — Bolaman Pays Collector: 20.00 kg PET x GHS 2.60/kg (Collector Purchase Rate) = GHS 52.00 payable to Collector."),
    ("bullet", "Step B — Recycling Plant Pays Bolaman: 20.00 kg PET x GHS 4.10/kg (Plant Sale Rate) = GHS 82.00 billed to Recycling Plant (Invoice INV-...)."),
    ("bullet", "Step C — Bolaman Gross Margin: GHS 82.00 (Plant Revenue) - GHS 52.00 (Collector Payout) = GHS 30.00 gross profit (36.6% gross margin) to cover hub staff, transport, and company profit."),

    ("h2", "Default Seeded Approved Rates (GHS per kg, Editable by Operations)"),
    ("table", [
        ["Plastic Category", "Collector Purchase Rate (Bolaman -> Collector)", "Plant Sale Rate (Plant -> Bolaman)", "Bolaman Gross Margin per kg"],
        ["PET Bottles (Clear & Coloured)", "GHS 2.60 / kg", "GHS 4.10 / kg", "GHS 1.50 / kg"],
        ["HDPE Rigid Plastics", "GHS 3.10 / kg", "GHS 4.80 / kg", "GHS 1.70 / kg"],
        ["LDPE Pure Water Sachets & Film", "GHS 1.80 / kg", "GHS 3.00 / kg", "GHS 1.20 / kg"],
        ["PP Containers & Crates", "GHS 2.40 / kg", "GHS 3.80 / kg", "GHS 1.40 / kg"],
        ["Mixed Clean Recyclable Plastics", "GHS 1.20 / kg", "GHS 2.10 / kg", "GHS 0.90 / kg"],
    ]),

    ("h1", "4. Complete End-to-End Operational Workflows"),

    ("h2", "Workflow 1: Household Request & Automatic Available-Collector Assignment"),
    ("bullet", "1. Household self-registers at /register (or logs in) and reviews the Plastic Separation Guide (/guidelines)."),
    ("bullet", "2. Household submits a plastic collection request (/household/requests) with address, contact number, preferred date/window, and optional estimated kg. System issues a unique reference (REQ-...)."),
    ("bullet", "3. Automatic Assignment: With auto_assign_available_collector enabled, the system immediately searches for active collectors with status = Available, matching the household's area first and balancing by fewest open assignments."),
    ("bullet", "4. If an available collector is found, status becomes Assigned and both the Collector and Household receive live alerts. If no collector is currently available, status stays Pending for Head of Operations (/ops/requests)."),

    ("h2", "Workflow 2: Collector Accept / Decline & Household Pickup"),
    ("bullet", "1. The assigned Collector views the request on /dashboard or /collector/assignments and must explicitly choose Accept Assignment or Decline Assignment (with a reason)."),
    ("bullet", "2. If Declined: The decline reason is recorded, that collector is excluded from the request, and the system automatically reassigns the request to the next best Available collector (or returns it to Pending for Operations with a Previously Declined badge if none remain)."),
    ("bullet", "3. If Accepted: Collector updates progress through Scheduled -> On the Way -> Collected ONLY after physically picking up the separated plastics."),
    ("bullet", "4. Completing pickup creates a separate Collection record (COL-...). It does NOT finalize an aggregation delivery or trigger payment yet."),

    ("h2", "Workflow 3: Aggregation Delivery, Multi-Category Weighing & Rate Locking"),
    ("bullet", "1. Collector delivers the collected plastics to their default aggregation hub (or an authorized alternative hub)."),
    ("bullet", "2. An Aggregator assigned to that hub opens /aggregation/deliveries, selects the collector and optional linked pickup, classifies each plastic category on a calibrated scale, records verified weight + any wet/contaminated rejected weight, and clicks Finalize."),
    ("bullet", "3. Finalization atomically locks the applicable approved Collector Purchase Rate per category, calculates calculated_value = verified_weight x rate, updates the linked pickup & request to Delivered, and notifies Finance, Collector, and Household."),
    ("bullet", "4. Historical Rate Protection: Publishing a new rate later supersedes the old rate by effective date without EVER altering already-finalized deliveries or payments."),
    ("bullet", "5. Finalized Weights Are Immutable: Neither collectors, finance, nor aggregators can directly overwrite finalized weights. Corrections must go through a formal Correction Request approved by Head of Operations or Admin with full before/after audit logging."),

    ("h2", "Workflow 4: Collector Payout Processing (Bolaman -> Collector)"),
    ("bullet", "1. Finance Staff open /finance/payments to view all finalized Unpaid Verified Delivery Items."),
    ("bullet", "2. Finance selects one or more items for a collector (single or consolidated payout), chooses a configured payment method (MTN MoMo, Telecel Cash, Bank Transfer, Cash, Cheque), enters the transaction reference, and records the payment (PAY-...)."),
    ("bullet", "3. Anti-Double-Payment Lock: Row-level database locks (SELECT ... FOR UPDATE) guarantee the same payable delivery item can never be paid twice."),
    ("bullet", "4. Maker-Checker Adjustments: Any manual payment adjustment forces status to pending_review and requires a different authorized approver (another Finance officer, Head of Operations, or Admin)."),

    ("h2", "Workflow 5: Inventory Batching & Transfer to Recycling Plants"),
    ("bullet", "1. Aggregator opens /inventory, selects unbatched finalized delivery items of the same plastic category at their hub, and creates an Inventory Batch (BAT-...)."),
    ("bullet", "2. Aggregator dispatches part or all of a batch to a partner Recycling Plant, generating a Transfer (TRF-...). Row locking prevents dispatching more weight than available_weight."),
    ("bullet", "3. Recycling Plant logs into /plant/transfers, inspects the incoming transfer, and submits actual Received Weight, Rejected Weight, Damaged Weight, and discrepancy notes (generating Receipt RCP-...)."),
    ("bullet", "4. The original dispatched_weight is never overwritten; any variance automatically flags the transfer (partially_received or disputed) for Head of Operations review."),

    ("h2", "Workflow 6: Recycling Plant Billing & Incoming Revenue (Recycling Plant -> Bolaman)"),
    ("bullet", "1. Immediately upon receipt confirmation (when received_weight > 0), the system looks up the active approved Plant Sale Rate for that plastic category and automatically generates a Bolaman Invoice (INV-...) billed to the Recycling Plant."),
    ("bullet", "2. Both the Recycling Plant (on /plant/transfers) and Bolaman Finance Staff (on /finance/payments) see the exact confirmed weight, locked sale rate, and GHS amount due."),
    ("bullet", "3. When the Recycling Plant pays Bolaman (e.g., via Bank Transfer or Cheque), Finance records the incoming payment (partial or full) under Incoming Payments from Recycling Plants."),
    ("bullet", "4. Finance & Operations Dashboards and /reports update live to show Plant Revenue Collected, Plant Receivables, Collector Payouts, and Bolaman Gross Margin."),

    ("h2", "Workflow 7: Household Incentives (Configurable — Approved vs. Issued)"),
    ("bullet", "1. By default, no incentive programme is active and no imaginary rewards are generated."),
    ("bullet", "2. When Head of Operations / Admin activates an approved scheme (/ops/incentives), verified household deliveries automatically queue a pending_review reward transaction."),
    ("bullet", "3. Approved means authorized staff verified the household earned the reward (added to approved balance, awaiting handout/redemption). Issued means the reward/voucher/points have been physically delivered or credited."),

    ("h2", "Workflow 8: Disputes, Complaints, Corrections & Audit Trail"),
    ("bullet", "1. Households can submit collection or weighing complaints (/household/complaints); Collectors can raise pricing, weight, or payment disputes (/collector/payments)."),
    ("bullet", "2. Authorized staff can submit formal Correction Requests on finalized delivery items; Head of Operations or Admin reviews and approves/rejects them on /ops/disputes."),
    ("bullet", "3. Every critical action (logins, account changes, assignments, declines, finalized weights, rate changes, outgoing & incoming payments, transfers, receipts, settings, and backups) is permanently logged in audit_logs."),

    ("h1", "5. Security Rules & Test Accounts"),
    ("bullet", "Account Deactivation: Suspending or deactivating an account immediately blocks login while preserving 100% of historical deliveries, payments, and reports."),
    ("bullet", "Role Boundaries: Households only see their own records; Collectors only see their assignments/payments; Aggregators only manage assigned hubs; Recycling Plants only see transfers addressed to them; only existing Admins can create Admin or Head of Operations accounts."),
    ("table", [
        ["Role", "Demo Email", "Username", "Password"],
        ["Household", "household@bolaman.com", "household1", "Bolaman@2026"],
        ["Collector", "collector@bolaman.com", "collector1", "Bolaman@2026"],
        ["Aggregator", "aggregator@bolaman.com", "aggregator1", "Bolaman@2026"],
        ["Recycling Plant", "plant@bolaman.com", "plant_tema", "Bolaman@2026"],
        ["Finance Staff", "finance@bolaman.com", "finance1", "Bolaman@2026"],
        ["Head of Operations", "ops@bolaman.com", "head_ops", "Bolaman@2026"],
        ["System Administrator", "admin@bolaman.com", "admin", "Bolaman@2026"],
    ]),
]


def build_markdown():
    lines = []
    for kind, content in SECTIONS:
        if kind == "title":
            lines.append(f"# {content}\n")
        elif kind == "subtitle":
            lines.append(f"*{content}*\n")
        elif kind == "h1":
            lines.append(f"\n## {content}\n")
        elif kind == "h2":
            lines.append(f"\n### {content}\n")
        elif kind == "p":
            lines.append(f"{content}\n")
        elif kind == "bullet":
            lines.append(f"- {content}")
        elif kind == "table":
            headers = content[0]
            lines.append("\n| " + " | ".join(headers) + " |")
            lines.append("| " + " | ".join(["---"] * len(headers)) + " |")
            for row in content[1:]:
                lines.append("| " + " | ".join(row) + " |")
            lines.append("")
    with open(MD_PATH, "w", encoding="utf-8") as f:
        f.write("\n".join(lines) + "\n")


def p_xml(text, bold=False, size=21, color="1F2933", space_before=80, space_after=120, italic=False, shading=None):
    b_xml = "<w:b/>" if bold else ""
    i_xml = "<w:i/>" if italic else ""
    shd_xml = f'<w:shd w:val="clear" w:color="auto" w:fill="{shading}"/>' if shading else ""
    return (
        f'<w:p><w:pPr>{shd_xml}<w:spacing w:before="{space_before}" w:after="{space_after}"/></w:pPr>'
        f'<w:r><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri"/>{b_xml}{i_xml}'
        f'<w:color w:val="{color}"/><w:sz w:val="{size}"/><w:szCs w:val="{size}"/></w:rPr>'
        f'<w:t xml:space="preserve">{escape(text)}</w:t></w:r></w:p>'
    )


def table_xml(rows):
    cols = len(rows[0])
    col_w = int(9360 / cols)
    grid = "".join(f'<w:gridCol w:w="{col_w}"/>' for _ in range(cols))
    trs = []
    for r_idx, row in enumerate(rows):
        is_hdr = (r_idx == 0)
        bg = "145A32" if is_hdr else ("F2FAF4" if r_idx % 2 == 0 else "FFFFFF")
        fg = "FFFFFF" if is_hdr else "1F2933"
        tcs = []
        for cell in row:
            tcs.append(
                f'<w:tc><w:tcPr><w:tcW w:w="{col_w}" w:type="dxa"/>'
                f'<w:shd w:val="clear" w:color="auto" w:fill="{bg}"/>'
                f'<w:tcMar><w:top w:w="90" w:type="dxa"/><w:bottom w:w="90" w:type="dxa"/>'
                f'<w:left w:w="120" w:type="dxa"/><w:right w:w="120" w:type="dxa"/></w:tcMar></w:tcPr>'
                + p_xml(cell, bold=is_hdr, size=18, color=fg, space_before=0, space_after=0)
                + "</w:tc>"
            )
        trs.append("<w:tr>" + "".join(tcs) + "</w:tr>")
    return (
        '<w:tbl><w:tblPr><w:tblW w:w="9360" w:type="dxa"/>'
        '<w:tblBorders>'
        '<w:top w:val="single" w:sz="6" w:space="0" w:color="C0D1C7"/>'
        '<w:bottom w:val="single" w:sz="6" w:space="0" w:color="C0D1C7"/>'
        '<w:left w:val="single" w:sz="6" w:space="0" w:color="C0D1C7"/>'
        '<w:right w:val="single" w:sz="6" w:space="0" w:color="C0D1C7"/>'
        '<w:insideH w:val="single" w:sz="4" w:space="0" w:color="DCE6E0"/>'
        '<w:insideV w:val="single" w:sz="4" w:space="0" w:color="DCE6E0"/>'
        '</w:tblBorders></w:tblPr>'
        f'<w:tblGrid>{grid}</w:tblGrid>' + "".join(trs) + "</w:tbl>"
        + p_xml("", size=10, space_before=0, space_after=80)
    )


def build_docx():
    body_parts = []
    for kind, content in SECTIONS:
        if kind == "title":
            body_parts.append(p_xml(content, bold=True, size=34, color="0B3D20", space_before=0, space_after=60))
        elif kind == "subtitle":
            body_parts.append(p_xml(content, bold=True, italic=True, size=22, color="1E7E45", space_before=0, space_after=100))
        elif kind == "h1":
            body_parts.append(p_xml(content, bold=True, size=26, color="0B3D20", space_before=240, space_after=100, shading="E8F5E9"))
        elif kind == "h2":
            body_parts.append(p_xml(content, bold=True, size=22, color="145A32", space_before=180, space_after=80))
        elif kind == "p":
            body_parts.append(p_xml(content, size=20, color="1F2933", space_before=40, space_after=100))
        elif kind == "bullet":
            body_parts.append(p_xml("  •  " + content, size=19, color="1F2933", space_before=20, space_after=60))
        elif kind == "table":
            body_parts.append(table_xml(content))

    document_xml = (
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
        '<w:body>'
        + "".join(body_parts)
        + '<w:sectPr><w:pgSz w:w="12240" w:h="15840"/><w:pgMar w:top="1080" w:right="1080" w:bottom="1080" w:left="1080"/></w:sectPr>'
        '</w:body></w:document>'
    )

    content_types = (
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        '<Default Extension="xml" ContentType="application/xml"/>'
        '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
        '</Types>'
    )

    rels = (
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
        '</Relationships>'
    )

    with zipfile.ZipFile(DOCX_PATH, "w", zipfile.ZIP_DEFLATED) as zf:
        zf.writestr("[Content_Types].xml", content_types)
        zf.writestr("_rels/.rels", rels)
        zf.writestr("word/document.xml", document_xml)

    print(f"[OK] Generated {DOCX_PATH} ({os.path.getsize(DOCX_PATH):,} bytes)")
    print(f"[OK] Generated {MD_PATH} ({os.path.getsize(MD_PATH):,} bytes)")


if __name__ == "__main__":
    build_markdown()
    build_docx()
