"""
Precision Systems Analysis & Design Diagram Generator for Bolaman PCMS.
Generates 6 clean, textbook-arranged, non-crossing SVG diagrams, renders each to
2x Retina PNG via headless Chrome, updates the printable HTML pack, and bundles a ZIP.
"""

import os
import subprocess
import tempfile
import zipfile
from xml.sax.saxutils import escape

DOCS_DIR = r"C:\xampp\htdocs\bolaman\docs"
OUT_DIR = os.path.join(DOCS_DIR, "diagrams")
ZIP_PATH = os.path.join(DOCS_DIR, "Bolaman_Systems_Analysis_Diagrams_PNGs.zip")
HTML_PACK_PATH = os.path.join(DOCS_DIR, "Bolaman_Systems_Analysis_Diagrams.html")

CHROME = r"C:\Program Files\Google\Chrome\Application\chrome.exe"
if not os.path.exists(CHROME):
    CHROME = r"C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe"

os.makedirs(OUT_DIR, exist_ok=True)

FONT = "Segoe UI, Inter, Arial, sans-serif"

COMMON_DEFS = """
<defs>
  <marker id="arr" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto-start-reverse">
    <path d="M 0 1 L 10 5 L 0 9 z" fill="#145a32"/>
  </marker>
  <marker id="arr-amber" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto-start-reverse">
    <path d="M 0 1 L 10 5 L 0 9 z" fill="#b45309"/>
  </marker>
  <marker id="arr-blue" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto-start-reverse">
    <path d="M 0 1 L 10 5 L 0 9 z" fill="#0369a1"/>
  </marker>
  <marker id="arr-red" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto-start-reverse">
    <path d="M 0 1 L 10 5 L 0 9 z" fill="#b91c1c"/>
  </marker>
  <filter id="shadow" x="-6%" y="-6%" width="112%" height="118%">
    <feDropShadow dx="0" dy="2" stdDeviation="2.5" flood-color="#062814" flood-opacity="0.08"/>
  </filter>
</defs>
"""


def svg_wrap(w, h, title, subtitle, inner):
    return f"""<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {w} {h}" width="{w}" height="{h}" style="background:#ffffff;font-family:{FONT}">
{COMMON_DEFS}
<rect x="0" y="0" width="{w}" height="{h}" fill="#ffffff"/>
<rect x="24" y="18" width="{w-48}" height="58" rx="10" fill="#0b3d20"/>
<text x="44" y="45" fill="#ffffff" font-size="20" font-weight="800">{escape(title)}</text>
<text x="44" y="65" fill="#b8ebd0" font-size="12.5" font-weight="500">{escape(subtitle)}</text>
{inner}
</svg>"""


def pill_label(x, y, text, bg="#ffffff", fg="#145a32", border="#cfe3d6", fs=11.5):
    w = max(62, int(len(text) * (fs * 0.56)) + 16)
    h = 22
    return (
        f'<rect x="{x - w/2:.1f}" y="{y - h/2:.1f}" width="{w}" height="{h}" rx="5" fill="{bg}" stroke="{border}" stroke-width="1"/>'
        f'<text x="{x:.1f}" y="{y + 4:.1f}" text-anchor="middle" fill="{fg}" font-size="{fs}" font-weight="600">{escape(text)}</text>'
    )


def box(x, y, w, h, lines, fill="#eefaf2", stroke="#1e7e45", fg="#0b3d20", rx=8, fs=13, bold_first=True):
    parts = [f'<rect x="{x}" y="{y}" width="{w}" height="{h}" rx="{rx}" fill="{fill}" stroke="{stroke}" stroke-width="1.8" filter="url(#shadow)"/>']
    line_h = fs + 4
    start_y = y + (h - len(lines) * line_h) / 2 + fs - 1
    for i, ln in enumerate(lines):
        fw = "700" if (i == 0 and bold_first) else "500"
        size = fs if i == 0 else max(11, fs - 1.5)
        col = fg if i == 0 else "#3b5245"
        parts.append(f'<text x="{x + w/2:.1f}" y="{start_y + i*line_h:.1f}" text-anchor="middle" fill="{col}" font-size="{size}" font-weight="{fw}">{escape(ln)}</text>')
    return "\n".join(parts)


def datastore(x, y, w, h, code, name):
    """Standard textbook open-right DFD data store symbol."""
    return (
        f'<rect x="{x}" y="{y}" width="{w}" height="{h}" fill="#fffbeb" stroke="none" filter="url(#shadow)"/>'
        f'<line x1="{x}" y1="{y}" x2="{x+w}" y2="{y}" stroke="#b45309" stroke-width="2"/>'
        f'<line x1="{x}" y1="{y+h}" x2="{x+w}" y2="{y+h}" stroke="#b45309" stroke-width="2"/>'
        f'<line x1="{x}" y1="{y}" x2="{x}" y2="{y+h}" stroke="#b45309" stroke-width="2"/>'
        f'<line x1="{x+38}" y1="{y}" x2="{x+38}" y2="{y+h}" stroke="#d97706" stroke-width="1.4"/>'
        f'<text x="{x+19}" y="{y+h/2+4.5:.1f}" text-anchor="middle" fill="#92400e" font-size="12" font-weight="800">{escape(code)}</text>'
        f'<text x="{x+48}" y="{y+h/2+4.5:.1f}" fill="#78350f" font-size="12" font-weight="700">{escape(name)}</text>'
    )


def stick_actor(cx, cy, label, color="#0b3d20"):
    return (
        f'<circle cx="{cx}" cy="{cy-22}" r="9" fill="#dff7e8" stroke="{color}" stroke-width="2"/>'
        f'<line x1="{cx}" y1="{cy-13}" x2="{cx}" y2="{cy+8}" stroke="{color}" stroke-width="2"/>'
        f'<line x1="{cx-13}" y1="{cy-6}" x2="{cx+13}" y2="{cy-6}" stroke="{color}" stroke-width="2"/>'
        f'<line x1="{cx}" y1="{cy+8}" x2="{cx-11}" y2="{cy+22}" stroke="{color}" stroke-width="2"/>'
        f'<line x1="{cx}" y1="{cy+8}" x2="{cx+11}" y2="{cy+22}" stroke="{color}" stroke-width="2"/>'
        f'<text x="{cx}" y="{cy+38}" text-anchor="middle" fill="{color}" font-size="12.5" font-weight="800">{escape(label)}</text>'
    )


# ============================================================================
# DIAGRAM 1: CONTEXT DIAGRAM (DFD LEVEL 0) — Symmetrical Star (ZERO CROSSINGS)
# ============================================================================
def build_context_dfd():
    w, h = 1520, 920
    cx, cy, r = 760, 495, 118
    parts = []

    # Central Process 0.0
    parts.append(f'<circle cx="{cx}" cy="{cy}" r="{r}" fill="#dff7e8" stroke="#0b3d20" stroke-width="3" filter="url(#shadow)"/>')
    parts.append(f'<circle cx="{cx}" cy="{cy}" r="{r-8}" fill="none" stroke="#1e7e45" stroke-width="1" stroke-dasharray="4 3"/>')
    parts.append(f'<text x="{cx}" y="{cy-26}" text-anchor="middle" fill="#1e7e45" font-size="16" font-weight="800">0.0</text>')
    parts.append(f'<text x="{cx}" y="{cy+2}" text-anchor="middle" fill="#0b3d20" font-size="18" font-weight="800">Bolaman Plastic</text>')
    parts.append(f'<text x="{cx}" y="{cy+24}" text-anchor="middle" fill="#0b3d20" font-size="18" font-weight="800">Collection MS</text>')
    parts.append(f'<text x="{cx}" y="{cy+48}" text-anchor="middle" fill="#3b5245" font-size="12">(Recyclable Plastics Only)</text>')

    # Left 3 external entities
    left_entities = [
        (170, "Household", "Registration, Pickup Requests & Complaints", "Schedule, Collector Details & Verified kg"),
        (465, "Collector", "Availability, Accept/Decline & Pickup Status", "Auto-Assignments, Approved Rates & Payouts"),
        (760, "Aggregator", "Classified Weights, Batches & Dispatches", "Expected Pickups, Stock & Plant Confirmations"),
    ]
    for ey, name, in_lbl, out_lbl in left_entities:
        parts.append(box(40, ey - 32, 190, 64, [name, "External Entity"], fill="#e0f2fe", stroke="#0369a1", fg="#075985", rx=6, fs=14))
        # Two clean parallel elbow channels entering the left side of the central circle
        y_in = ey - 13
        y_out = ey + 13
        # Compute clean entry y on circle left edge
        target_y_in = cy + (ey - cy) * 0.28 - 10
        target_y_out = cy + (ey - cy) * 0.28 + 10
        elbow_x = 575

        parts.append(f'<polyline points="230,{y_in} {elbow_x},{y_in} {cx - r - 4},{target_y_in:.1f}" fill="none" stroke="#145a32" stroke-width="2" marker-end="url(#arr)"/>')
        parts.append(pill_label(402, y_in - 13, in_lbl, bg="#f0fbf4", fg="#0b3d20", border="#a7e3bc", fs=11))

        parts.append(f'<polyline points="{cx - r - 2},{target_y_out:.1f} {elbow_x},{y_out} 232,{y_out}" fill="none" stroke="#0369a1" stroke-width="2" marker-end="url(#arr-blue)"/>')
        parts.append(pill_label(402, y_out + 14, out_lbl, bg="#f0f9ff", fg="#075985", border="#bae6fd", fs=11))

    # Right 4 external entities
    right_entities = [
        (150, "Recycling Plant", "Confirmed Received kg & Discrepancies", "Incoming Transfers & Plant Invoices (GHS)"),
        (380, "Finance Staff", "Collector Payouts & Incoming Plant Payments", "Verified Unpaid Items & Plant Receivables"),
        (610, "Head of Operations", "Ops Accounts, Rates, Schedules & Incentives", "KPI Dashboards, Discrepancies & Ops Reports"),
        (825, "System Administrator", "Admin/Ops Accounts, RBAC & System Policies", "Audit Logs, System Health & SQL Backups"),
    ]
    for ey, name, in_lbl, out_lbl in right_entities:
        parts.append(box(1285, ey - 32, 195, 64, [name, "External Entity"], fill="#e0f2fe", stroke="#0369a1", fg="#075985", rx=6, fs=14))
        y_out = ey - 13
        y_in = ey + 13
        target_y_out = cy + (ey - cy) * 0.28 - 10
        target_y_in = cy + (ey - cy) * 0.28 + 10
        elbow_x = 945

        # System -> Entity (top arrow)
        parts.append(f'<polyline points="{cx + r + 2},{target_y_out:.1f} {elbow_x},{y_out} 1283,{y_out}" fill="none" stroke="#0369a1" stroke-width="2" marker-end="url(#arr-blue)"/>')
        parts.append(pill_label(1115, y_out - 13, out_lbl, bg="#f0f9ff", fg="#075985", border="#bae6fd", fs=11))

        # Entity -> System (bottom arrow)
        parts.append(f'<polyline points="1285,{y_in} {elbow_x},{y_in} {cx + r + 4},{target_y_in:.1f}" fill="none" stroke="#145a32" stroke-width="2" marker-end="url(#arr)"/>')
        parts.append(pill_label(1115, y_in + 14, in_lbl, bg="#f0fbf4", fg="#0b3d20", border="#a7e3bc", fs=11))

    # Legend
    parts.append('<rect x="575" y="852" width="370" height="38" rx="8" fill="#f7faf8" stroke="#dce6e0"/>')
    parts.append('<line x1="595" y1="871" x2="635" y2="871" stroke="#145a32" stroke-width="2.2" marker-end="url(#arr)"/>')
    parts.append('<text x="645" y="875" fill="#0b3d20" font-size="11.5" font-weight="600">Input to System</text>')
    parts.append('<line x1="770" y1="871" x2="810" y2="871" stroke="#0369a1" stroke-width="2.2" marker-end="url(#arr-blue)"/>')
    parts.append('<text x="820" y="875" fill="#075985" font-size="11.5" font-weight="600">Output from System</text>')

    return svg_wrap(w, h, "1. Context Diagram (DFD Level 0)", "Bolaman Plastic Collection Management System — System Boundary & All 7 External Entities (Zero Crossings)", "\n".join(parts))


# ============================================================================
# DIAGRAM 2: DFD LEVEL 1 — Clean 3-Row Layered Architecture (ZERO CROSSINGS)
# ============================================================================
def build_dfd_level1():
    w, h = 1580, 1020
    parts = []

    # Subtle lane backgrounds for visual structure
    lanes = [
        (95, 275, "STAGE 1: ONBOARDING, REQUEST INTAKE & HOUSEHOLD PICKUP", "#f6fbf8"),
        (390, 275, "STAGE 2: HUB WEIGHING, COLLECTOR PAYOUTS & INVENTORY DISPATCH", "#f5f9fc"),
        (685, 290, "STAGE 3: RECYCLING PLANT RECEIPT, BOLAMAN REVENUE & GOVERNANCE", "#fbfaf5"),
    ]
    for ly, lh, ltitle, lbg in lanes:
        parts.append(f'<rect x="24" y="{ly}" width="{w-48}" height="{lh}" rx="12" fill="{lbg}" stroke="#dce6e0" stroke-width="1.2"/>')
        parts.append(f'<text x="42" y="{ly+22}" fill="#4c6356" font-size="11.5" font-weight="800" letter-spacing="0.6">{escape(ltitle)}</text>')

    # --- ROW 1 ---
    # Actors
    parts.append(box(44, 155, 130, 52, ["Household"], fill="#e0f2fe", stroke="#0369a1", fg="#075985", rx=6, fs=13))
    parts.append(box(1400, 155, 134, 52, ["Collector"], fill="#e0f2fe", stroke="#0369a1", fg="#075985", rx=6, fs=13))

    # Processes & Data Stores Row 1
    parts.append(box(240, 145, 200, 72, ["1.0 Auth, Accounts", "& RBAC Control"], fill="#dff7e8", stroke="#1e7e45", rx=14, fs=13))
    parts.append(datastore(230, 285, 220, 44, "D1", "Users, Roles & Profiles"))

    parts.append(box(540, 145, 235, 72, ["2.0 Collection Request", "& Auto-Assignment"], fill="#dff7e8", stroke="#1e7e45", rx=14, fs=13))
    parts.append(datastore(540, 285, 235, 44, "D2", "Requests & Collections"))

    parts.append(box(920, 145, 235, 72, ["3.0 Collector Accept,", "Decline & Pickup"], fill="#dff7e8", stroke="#1e7e45", rx=14, fs=13))

    # Row 1 arrows (strictly horizontal/vertical — zero crossings!)
    parts.append('<line x1="174" y1="181" x2="238" y2="181" stroke="#145a32" stroke-width="2" marker-end="url(#arr)"/>')
    parts.append(pill_label(206, 162, "Register", fs=10.5))
    parts.append('<line x1="340" y1="217" x2="340" y2="283" stroke="#b45309" stroke-width="1.8" marker-end="url(#arr-amber)" marker-start="url(#arr-amber)"/>')

    # Household -> P2 (clean overhead route)
    parts.append('<polyline points="109,155 109,126 657,126 657,143" fill="none" stroke="#145a32" stroke-width="2" marker-end="url(#arr)"/>')
    parts.append(pill_label(525, 126, "Plastic Pickup Request (REQ)", fs=11))

    # D1 -> P2 (Available Collectors)
    parts.append('<polyline points="450,307 492,307 492,188 538,188" fill="none" stroke="#b45309" stroke-width="1.8" marker-end="url(#arr-amber)"/>')
    parts.append(pill_label(492, 248, "Available Collectors", bg="#fffbeb", fg="#92400e", border="#fde68a", fs=10.5))

    # P2 <-> D2
    parts.append('<line x1="657" y1="217" x2="657" y2="283" stroke="#b45309" stroke-width="1.8" marker-end="url(#arr-amber)" marker-start="url(#arr-amber)"/>')

    # P2 -> P3 (Assigned) & P3 -> P2 (Declined -> Auto-Reassign)
    parts.append('<line x1="775" y1="168" x2="918" y2="168" stroke="#145a32" stroke-width="2" marker-end="url(#arr)"/>')
    parts.append(pill_label(846, 152, "Auto-Assigned", fs=10.5))
    parts.append('<line x1="920" y1="196" x2="777" y2="196" stroke="#b45309" stroke-width="1.8" stroke-dasharray="5 3" marker-end="url(#arr-amber)"/>')
    parts.append(pill_label(846, 214, "Decline -> Reassign", bg="#fffbeb", fg="#92400e", border="#fde68a", fs=10.5))

    # Collector <-> P3
    parts.append('<line x1="1400" y1="168" x2="1157" y2="168" stroke="#145a32" stroke-width="2" marker-end="url(#arr)"/>')
    parts.append(pill_label(1278, 152, "Accept / Decline / Collected", fs=10.5))
    parts.append('<line x1="1155" y1="196" x2="1398" y2="196" stroke="#0369a1" stroke-width="2" marker-end="url(#arr-blue)"/>')
    parts.append(pill_label(1278, 214, "Assigned Location & Window", bg="#f0f9ff", fg="#075985", border="#bae6fd", fs=10.5))

    # P3 -> D2 (Collection record COL)
    parts.append('<polyline points="1037,217 1037,307 777,307" fill="none" stroke="#b45309" stroke-width="1.8" marker-end="url(#arr-amber)"/>')
    parts.append(pill_label(920, 307, "Pickup Record (COL)", bg="#fffbeb", fg="#92400e", border="#fde68a", fs=10.5))

    # --- ROW 2 ---
    parts.append(box(44, 460, 130, 52, ["Aggregator"], fill="#e0f2fe", stroke="#0369a1", fg="#075985", rx=6, fs=13))
    parts.append(box(240, 450, 235, 72, ["4.0 Hub Classification,", "Weighing & Rate Lock"], fill="#dff7e8", stroke="#1e7e45", rx=14, fs=13))
    parts.append(datastore(240, 580, 235, 44, "D3", "Rates & Deliveries (DEL)"))

    parts.append(box(605, 450, 230, 72, ["5.0 Collector Payouts", "(Bolaman -> Collector)"], fill="#dff7e8", stroke="#1e7e45", rx=14, fs=13))
    parts.append(box(605, 576, 150, 48, ["Finance Staff"], fill="#e0f2fe", stroke="#0369a1", fg="#075985", rx=6, fs=13))

    parts.append(box(965, 450, 230, 72, ["6.0 Inventory Batching", "& Transfer Dispatch"], fill="#dff7e8", stroke="#1e7e45", rx=14, fs=13))
    parts.append(datastore(965, 580, 235, 44, "D5", "Batches & Transfers"))

    # D2 -> P4 (clean straight drop)
    parts.append('<polyline points="590,329 590,418 357,418 357,448" fill="none" stroke="#145a32" stroke-width="2" marker-end="url(#arr)"/>')
    parts.append(pill_label(515, 418, "Collected Pickups", fs=10.5))

    # Aggregator -> P4
    parts.append('<line x1="174" y1="486" x2="238" y2="486" stroke="#145a32" stroke-width="2" marker-end="url(#arr)"/>')
    # P4 <-> D3
    parts.append('<line x1="357" y1="522" x2="357" y2="578" stroke="#b45309" stroke-width="1.8" marker-end="url(#arr-amber)" marker-start="url(#arr-amber)"/>')

    # P4 -> P5 (Verified Payable Items)
    parts.append('<line x1="475" y1="486" x2="603" y2="486" stroke="#145a32" stroke-width="2" marker-end="url(#arr)"/>')
    parts.append(pill_label(540, 469, "Verified GHS Value", fs=10.5))

    # Finance <-> P5
    parts.append('<line x1="680" y1="576" x2="680" y2="524" stroke="#145a32" stroke-width="2" marker-end="url(#arr)"/>')

    # P4 -> P6 (Verified Unbatched Plastic via clean upper Stage 2 rail)
    parts.append('<polyline points="420,450 420,428 1080,428 1080,448" fill="none" stroke="#145a32" stroke-width="2" marker-end="url(#arr)"/>')
    parts.append(pill_label(790, 428, "Verified Stock Weight (kg)", fs=10.5))

    # P6 <-> D5
    parts.append('<line x1="1080" y1="522" x2="1080" y2="578" stroke="#b45309" stroke-width="1.8" marker-end="url(#arr-amber)" marker-start="url(#arr-amber)"/>')

    # --- ROW 3 ---
    parts.append(box(44, 755, 165, 52, ["Head of Operations"], fill="#e0f2fe", stroke="#0369a1", fg="#075985", rx=6, fs=13))
    parts.append(box(44, 845, 165, 52, ["System Admin"], fill="#e0f2fe", stroke="#0369a1", fg="#075985", rx=6, fs=13))

    parts.append(box(270, 770, 235, 76, ["8.0 Reports, Incentives,", "Corrections & Audit"], fill="#dff7e8", stroke="#1e7e45", rx=14, fs=13))
    parts.append(datastore(270, 895, 235, 44, "D6", "Audit, Incentives & Config"))

    parts.append(datastore(605, 785, 240, 48, "D4", "Payments & Plant Invoices"))

    parts.append(box(965, 770, 235, 76, ["7.0 Plant Receipt,", "Discrepancy & Invoicing"], fill="#dff7e8", stroke="#1e7e45", rx=14, fs=13))
    parts.append(box(1370, 782, 164, 52, ["Recycling Plant"], fill="#e0f2fe", stroke="#0369a1", fg="#075985", rx=6, fs=13))

    # P5 -> D4 (straight down right side of Finance box)
    parts.append('<polyline points="795,522 795,783" fill="none" stroke="#b45309" stroke-width="2" marker-end="url(#arr-amber)"/>')
    parts.append(pill_label(795, 655, "Collector Payout (PAY)", bg="#fffbeb", fg="#92400e", border="#fde68a", fs=10.5))

    # Finance -> D4 (Incoming Plant Payment)
    parts.append('<polyline points="680,624 680,783" fill="none" stroke="#145a32" stroke-width="2" marker-end="url(#arr)"/>')
    parts.append(pill_label(680, 718, "Record Plant Paid", fs=10.5))

    # D5 -> P7 (Dispatched Transfers)
    parts.append('<line x1="1080" y1="624" x2="1080" y2="768" stroke="#145a32" stroke-width="2" marker-end="url(#arr)"/>')
    parts.append(pill_label(1080, 718, "Dispatched Batch (TRF)", fs=10.5))

    # P7 <-> Recycling Plant
    parts.append('<line x1="1200" y1="795" x2="1368" y2="795" stroke="#0369a1" stroke-width="2" marker-end="url(#arr-blue)"/>')
    parts.append(pill_label(1284, 779, "Transfer & Invoice (INV)", bg="#f0f9ff", fg="#075985", border="#bae6fd", fs=10.5))
    parts.append('<line x1="1370" y1="822" x2="1202" y2="822" stroke="#145a32" stroke-width="2" marker-end="url(#arr)"/>')
    parts.append(pill_label(1284, 839, "Confirmed kg & Rejects", fs=10.5))

    # P7 -> D4 (Auto-Generated Plant Invoice — Plant owes Bolaman)
    parts.append('<line x1="965" y1="808" x2="847" y2="808" stroke="#b45309" stroke-width="2" marker-end="url(#arr-amber)"/>')
    parts.append(pill_label(906, 788, "Auto Invoice", bg="#fffbeb", fg="#92400e", border="#fde68a", fs=10.5))

    # D3 & D4 -> P8 (Traceability & Financial Feeds)
    parts.append('<line x1="357" y1="624" x2="357" y2="768" stroke="#145a32" stroke-width="1.8" marker-end="url(#arr)"/>')
    parts.append(pill_label(357, 718, "Deliveries & Rates", fs=10.5))
    parts.append('<line x1="605" y1="808" x2="507" y2="808" stroke="#145a32" stroke-width="1.8" marker-end="url(#arr)"/>')
    parts.append(pill_label(556, 788, "P&L / Ledger", fs=10.5))

    # P8 <-> D6
    parts.append('<line x1="387" y1="846" x2="387" y2="893" stroke="#b45309" stroke-width="1.8" marker-end="url(#arr-amber)" marker-start="url(#arr-amber)"/>')

    # P8 -> Ops & Admin
    parts.append('<polyline points="270,792 211,792" fill="none" stroke="#0369a1" stroke-width="2" marker-end="url(#arr-blue)"/>')
    parts.append('<polyline points="270,828 235,828 235,871 211,871" fill="none" stroke="#0369a1" stroke-width="2" marker-end="url(#arr-blue)"/>')

    return svg_wrap(w, h, "2. Data Flow Diagram (DFD Level 1)", "8 Core Processes & 6 Data Stores — Arranged in 3 Clean Non-Crossing Operational Stages", "\n".join(parts))


# ============================================================================
# DIAGRAM 3: USE CASE DIAGRAM — True UML Stick Figures (ZERO CROSSINGS)
# ============================================================================
def build_use_case():
    w, h = 1520, 1080
    parts = []

    # System Boundary Box (Center)
    parts.append('<rect x="290" y="100" width="940" height="945" rx="16" fill="#f7fbf8" stroke="#145a32" stroke-width="2.5"/>')
    parts.append('<rect x="290" y="100" width="940" height="40" rx="16" fill="#145a32"/>')
    parts.append('<rect x="290" y="122" width="940" height="18" fill="#145a32"/>')
    parts.append('<text x="760" y="126" text-anchor="middle" fill="#ffffff" font-size="15" font-weight="800">Bolaman Plastic Collection Management System (System Boundary)</text>')

    # Left Column Use Cases (x=340..710, cx=525) aligned directly beside Left Actors (cx=125)
    left_groups = [
        ("Household", 240, [
            (180, "Self-Register & Manage Profile"),
            (235, "Submit & Track Plastic Collection Request"),
            (290, "View Separation Guide & Incentive Balance"),
            (345, "Submit Operational Complaint"),
        ]),
        ("Collector", 480, [
            (415, "Update Availability Status"),
            (470, "Accept or Decline Auto-Assignment"),
            (525, "Update Pickup Progress to Collected"),
            (580, "View Verified Earnings & Raise Dispute"),
        ]),
        ("Aggregator", 705, [
            (650, "Classify, Weigh & Finalize Delivery"),
            (705, "Request Authorized Weight Correction"),
            (760, "Create Inventory Batch & Dispatch Transfer"),
        ]),
        ("Recycling Plant", 900, [
            (845, "Confirm Receipt & Record Discrepancy"),
            (905, "View Plant Invoices (Owed to Bolaman)"),
            (965, "Download Transfer Confirmation Slips"),
        ]),
    ]

    for actor_name, ay, ucs in left_groups:
        parts.append(stick_actor(125, ay, actor_name))
        for uy, ulabel in ucs:
            # Clean non-crossing straight line from actor right shoulder to oval left edge
            parts.append(f'<line x1="162" y1="{ay-4}" x2="345" y2="{uy}" stroke="#145a32" stroke-width="1.6"/>')
            parts.append(f'<ellipse cx="535" cy="{uy}" rx="190" ry="22" fill="#dff7e8" stroke="#1e7e45" stroke-width="1.7" filter="url(#shadow)"/>')
            parts.append(f'<text x="535" y="{uy+4.5}" text-anchor="middle" fill="#0b3d20" font-size="12.5" font-weight="700">{escape(ulabel)}</text>')

    # Vertical divider hint inside boundary between Operational Use Cases & Management Use Cases
    parts.append('<line x1="760" y1="158" x2="760" y2="1025" stroke="#cfe3d6" stroke-width="1.3" stroke-dasharray="5 5"/>')

    # Right Column Use Cases (cx=985) aligned directly beside Right Actors (cx=1390)
    # Ordered specifically so Finance (top), Shared Ops/Finance, Head of Ops (middle), Shared Ops/Admin, Admin (bottom) have ZERO crossings!
    right_ucs = [
        (205, "Record Collector Payouts (Bolaman -> Collector)", ["fin"]),
        (270, "Record Incoming Plant Payments (Plant -> Bolaman)", ["fin"]),
        (335, "Review & Resolve Payment Disputes", ["fin", "ops"]),
        (405, "View Financial & Traceability Reports", ["fin", "ops"]),
        (485, "Assign Available Collectors, Hubs & Schedules", ["ops"]),
        (555, "Create Operational Staff Accounts", ["ops"]),
        (625, "Publish Collector Purchase & Plant Sale Rates", ["ops", "adm"]),
        (695, "Configure Incentives & Approve Corrections", ["ops", "adm"]),
        (765, "View Operational & System Audit Logs", ["ops", "adm"]),
        (845, "Create Admin & Head of Operations Accounts", ["adm"]),
        (915, "Manage Roles, RBAC & Configurable Policies", ["adm"]),
        (985, "Generate & Download SQL Database Backups", ["adm"]),
    ]

    right_actors = {
        "fin": (1395, 290, "Finance Staff"),
        "ops": (1395, 585, "Head of Operations"),
        "adm": (1395, 865, "System Administrator"),
    }

    for key, (ax, ay, aname) in right_actors.items():
        parts.append(stick_actor(ax, ay, aname))

    for uy, ulabel, keys in right_ucs:
        parts.append(f'<ellipse cx="990" cy="{uy}" rx="205" ry="23" fill="#e0f2fe" stroke="#0369a1" stroke-width="1.7" filter="url(#shadow)"/>')
        parts.append(f'<text x="990" y="{uy+4.5}" text-anchor="middle" fill="#075985" font-size="12.2" font-weight="700">{escape(ulabel)}</text>')
        for k in keys:
            ax, ay, _ = right_actors[k]
            parts.append(f'<line x1="1195" y1="{uy}" x2="{ax-42}" y2="{ay-4}" stroke="#0369a1" stroke-width="1.6"/>')

    return svg_wrap(w, h, "3. Use Case Diagram (All 7 Actors)", "UML Use Case Boundary — Ordered by Actor Group for Clean, Zero-Crossing Associations", "\n".join(parts))


# ============================================================================
# DIAGRAM 4: END-TO-END SEQUENCE DIAGRAM — Clean Chronological Lifelines
# ============================================================================
def build_sequence():
    w, h = 1520, 1080
    parts = []
    xs = [125, 390, 650, 910, 1170, 1410]
    names = ["Household", "Bolaman PCMS", "Collector", "Aggregator", "Finance Staff", "Recycling Plant"]

    # Lifelines & Headers/Footers
    for x, name in zip(xs, names):
        parts.append(f'<line x1="{x}" y1="158" x2="{x}" y2="995" stroke="#9ab8a6" stroke-width="2" stroke-dasharray="6 4"/>')
        fill = "#0b3d20" if name == "Bolaman PCMS" else "#dff7e8"
        fg = "#ffffff" if name == "Bolaman PCMS" else "#0b3d20"
        parts.append(box(x - 76, 105, 152, 46, [name], fill=fill, stroke="#145a32", fg=fg, rx=8, fs=13))
        parts.append(box(x - 76, 995, 152, 42, [name], fill=fill, stroke="#145a32", fg=fg, rx=8, fs=12.5))

    def msg(y, i_from, i_to, num, text, dashed=False, color="#145a32", marker="arr"):
        x1, x2 = xs[i_from], xs[i_to]
        dash = ' stroke-dasharray="6 4"' if dashed else ''
        if i_from == i_to:
            # Self-call loop
            return (
                f'<path d="M {x1},{y} H {x1+58} V {y+24} H {x1+4}" fill="none" stroke="{color}" stroke-width="1.8"{dash} marker-end="url(#{marker})"/>'
                f'<rect x="{x1+66}" y="{y-2}" width="{max(160, len(text)*6.6+28):.0f}" height="24" rx="5" fill="#f0fbf4" stroke="#b7e4c7"/>'
                f'<text x="{x1+74}" y="{y+14}" fill="{color}" font-size="11.5" font-weight="700">{num}. {escape(text)}</text>'
            )
        mid = (x1 + x2) / 2
        x2_adj = x2 - 4 if x2 > x1 else x2 + 4
        return (
            f'<line x1="{x1}" y1="{y}" x2="{x2_adj}" y2="{y}" stroke="{color}" stroke-width="2"{dash} marker-end="url(#{marker})"/>'
            + pill_label(mid, y - 13, f"{num}. {text}", bg="#ffffff", fg=color, border="#d8e6dd", fs=11)
        )

    # Alt block background (Collector Accept vs Decline)
    parts.append('<rect x="85" y="295" width="615" height="175" rx="8" fill="#fffdf5" stroke="#d97706" stroke-width="1.6" stroke-dasharray="6 3"/>')
    parts.append('<rect x="85" y="295" width="160" height="24" rx="5" fill="#d97706"/>')
    parts.append('<text x="95" y="311" fill="#ffffff" font-size="11.5" font-weight="800">alt [Collector Declines]</text>')
    parts.append('<line x1="85" y1="378" x2="700" y2="378" stroke="#1e7e45" stroke-width="1.4" stroke-dasharray="5 3"/>')
    parts.append('<rect x="85" y="378" width="160" height="22" rx="4" fill="#1e7e45"/>')
    parts.append('<text x="95" y="393" fill="#ffffff" font-size="11.5" font-weight="800">else [Collector Accepts]</text>')

    # Messages ordered cleanly top-to-bottom
    parts.append(msg(192, 0, 1, 1, "Submit plastic request (REQ)"))
    parts.append(msg(218, 1, 1, 2, "Auto-match best Available collector (area + load)"))
    parts.append(msg(272, 1, 2, 3, "Notify assignment (Assigned)", dashed=True, color="#0369a1", marker="arr-blue"))

    # Inside ALT: Decline
    parts.append(msg(345, 2, 1, 4, "Decline assignment + reason -> Auto-reassign next collector", color="#b45309", marker="arr-amber"))
    # Inside ELSE: Accept
    parts.append(msg(425, 2, 1, 5, "Accept assignment (Accepted)"))
    parts.append(msg(455, 2, 0, 6, "Pick up separated plastics & mark Collected (COL)"))

    # Hub Delivery & Weighing
    parts.append(msg(510, 2, 3, 7, "Deliver plastics to assigned / alt hub"))
    parts.append(msg(552, 3, 1, 8, "Classify, weigh & Finalize Delivery (DEL) — Locks Collector Rate"))
    parts.append(msg(598, 1, 4, 9, "Queue verified unpaid items (GHS)", dashed=True, color="#0369a1", marker="arr-blue"))

    # Collector Payout (Bolaman -> Collector)
    parts.append('<rect x="355" y="618" width="850" height="66" rx="8" fill="#f0fbf4" stroke="#86efac" stroke-width="1.4"/>')
    parts.append(msg(646, 4, 1, 10, "Record Collector Payout (PAY) [Row-locked, No Double Pay]"))
    parts.append(msg(672, 1, 2, 11, "Bolaman -> Collector Payment Disbursed (GHS)", dashed=True, color="#145a32", marker="arr"))

    # Batching & Transfer to Recycling Plant
    parts.append(msg(724, 3, 1, 12, "Create Batch (BAT) & Dispatch Transfer (TRF)"))
    parts.append(msg(768, 1, 5, 13, "Notify incoming plastic transfer", dashed=True, color="#0369a1", marker="arr-blue"))
    parts.append(msg(816, 5, 1, 14, "Confirm received kg, rejects & discrepancies (RCP)"))
    parts.append(msg(844, 1, 1, 15, "Preserve dispatched_weight & auto-create Plant Invoice (INV)"))

    # Plant Revenue (Recycling Plant -> Bolaman)
    parts.append('<rect x="355" y="892" width="1090" height="84" rx="8" fill="#eff6ff" stroke="#93c5fd" stroke-width="1.4"/>')
    parts.append(msg(922, 5, 4, 16, "Settle Bolaman Invoice (Recycling Plant -> Bolaman, GHS)", color="#0369a1", marker="arr-blue"))
    parts.append(msg(958, 4, 1, 17, "Record Incoming Plant Payment (INV = Paid) & Update Gross Margin", color="#0369a1", marker="arr-blue"))

    return svg_wrap(w, h, "4. End-to-End Sequence Diagram (Plastic & Financial Flows)", "Chronological Interactions Including Collector Accept/Decline, Collector Payout & Recycling Plant Payment to Bolaman", "\n".join(parts))


# ============================================================================
# DIAGRAM 5: STATE TRANSITION DIAGRAM — Horizontal Spine + Top/Bottom Rails
# ============================================================================
def build_state_diagram():
    w, h = 1520, 620
    parts = []

    # Start & End states
    parts.append('<circle cx="58" cy="315" r="13" fill="#0b3d20"/>')
    parts.append('<circle cx="1462" cy="315" r="15" fill="#ffffff" stroke="#0b3d20" stroke-width="2.5"/>')
    parts.append('<circle cx="1462" cy="315" r="9" fill="#0b3d20"/>')

    # Main Horizontal Happy-Path States (y=285..345, cy=315)
    states = [
        (120, 125, "Pending", "Submitted"),
        (305, 140, "Assigned", "Awaiting Accept"),
        (515, 135, "Accepted", "Confirmed"),
        (715, 135, "Scheduled", "Time Agreed"),
        (910, 135, "On the Way", "En Route"),
        (1105, 140, "Collected", "COL Created"),
        (1295, 125, "Delivered", "DEL Finalized"),
    ]
    for sx, sw, title, sub in states:
        fill = "#dff7e8" if title in ("Accepted", "Delivered") else ("#fef3c7" if title in ("Pending", "Assigned") else "#e0f2fe")
        stroke = "#1e7e45" if title in ("Accepted", "Delivered") else ("#d97706" if title in ("Pending", "Assigned") else "#0369a1")
        parts.append(box(sx, 282, sw, 66, [title, sub], fill=fill, stroke=stroke, rx=12, fs=13.5))

    # Happy-path horizontal arrows (ZERO crossings!)
    arrows = [
        (71, 118, ""),
        (245, 303, "Auto / Ops"),
        (445, 513, "Accept"),
        (650, 713, "Schedule"),
        (850, 908, "Depart"),
        (1045, 1103, "Pick Up"),
        (1245, 1293, "Hub Finalize"),
        (1420, 1445, ""),
    ]
    for x1, x2, lbl in arrows:
        parts.append(f'<line x1="{x1}" y1="315" x2="{x2}" y2="315" stroke="#145a32" stroke-width="2.2" marker-end="url(#arr)"/>')
        if lbl:
            parts.append(pill_label((x1+x2)/2, 265, lbl, fs=10.5))

    # TOP RAIL: Decline & Release Loops (completely above happy path — ZERO crossings!)
    # 1. Self-loop on Assigned (Declined -> Auto-Reassigned to next Available collector)
    parts.append('<path d="M 365,282 V 210 H 415 V 279" fill="none" stroke="#b45309" stroke-width="2" marker-end="url(#arr-amber)"/>')
    parts.append(pill_label(445, 195, "Declined (Auto-Reassigned)", bg="#fffbeb", fg="#92400e", border="#fde68a", fs=11))

    # 2. Assigned -> Pending (Declined & no other available collector)
    parts.append('<path d="M 330,282 V 145 H 182 V 279" fill="none" stroke="#b45309" stroke-width="2" stroke-dasharray="5 3" marker-end="url(#arr-amber)"/>')
    parts.append(pill_label(256, 130, "Declined (No Backup -> Pending)", bg="#fffbeb", fg="#92400e", border="#fde68a", fs=11))

    # 3. Accepted -> Pending (Collector releases)
    parts.append('<path d="M 582,282 V 105 H 152 V 279" fill="none" stroke="#b45309" stroke-width="1.8" stroke-dasharray="5 3" marker-end="url(#arr-amber)"/>')
    parts.append(pill_label(450, 105, "Collector Releases Assignment -> Reassign", bg="#fffbeb", fg="#92400e", border="#fde68a", fs=10.5))

    # 4. Direct Pickup shortcut: Accepted -> Collected (upper clean rail)
    parts.append('<path d="M 620,282 V 185 H 1175 V 279" fill="none" stroke="#0369a1" stroke-width="1.8" stroke-dasharray="4 3" marker-end="url(#arr-blue)"/>')
    parts.append(pill_label(900, 185, "Direct Pickup Completed (Optional Skip of Intermediate Steps)", bg="#f0f9ff", fg="#075985", border="#bae6fd", fs=10.5))

    # BOTTOM RAIL: Cancellation Flow (completely below happy path — ZERO crossings!)
    parts.append(box(690, 485, 165, 62, ["Cancelled", "Authorized Cancel"], fill="#fee2e2", stroke="#b91c1c", fg="#991b1b", rx=12, fs=13.5))
    parts.append('<circle cx="945" cy="516" r="14" fill="#ffffff" stroke="#b91c1c" stroke-width="2.5"/>')
    parts.append('<circle cx="945" cy="516" r="8" fill="#b91c1c"/>')
    parts.append('<line x1="855" y1="516" x2="928" y2="516" stroke="#b91c1c" stroke-width="2" marker-end="url(#arr-red)"/>')

    # Pending, Assigned, Scheduled drop straight into a clean horizontal collector rail at y=432 -> Cancelled
    parts.append('<line x1="182" y1="348" x2="182" y2="432" stroke="#b91c1c" stroke-width="1.8"/>')
    parts.append('<line x1="375" y1="348" x2="375" y2="432" stroke="#b91c1c" stroke-width="1.8"/>')
    parts.append('<line x1="772" y1="348" x2="772" y2="482" stroke="#b91c1c" stroke-width="1.8" marker-end="url(#arr-red)"/>')
    parts.append('<line x1="182" y1="432" x2="772" y2="432" stroke="#b91c1c" stroke-width="1.8"/>')
    parts.append(pill_label(480, 432, "Household (Pending/Assigned) or Operations Cancels Request", bg="#fef2f2", fg="#991b1b", border="#fecaca", fs=11))

    return svg_wrap(w, h, "5. Collection Request State Transition Diagram", "Horizontal Happy Path with Dedicated Top Decline/Reassign Rail & Bottom Cancellation Rail (Zero Crossings)", "\n".join(parts))


# ============================================================================
# DIAGRAM 6: ENTITY RELATIONSHIP DIAGRAM (ERD) — 4-Row Orthogonal Grid (ZERO CROSSINGS)
# ============================================================================
def build_erd():
    w, h = 1620, 1080
    parts = []

    def entity(x, y, bw, bh, title, fields, hdr="#145a32", bg="#ffffff"):
        res = [
            f'<rect x="{x}" y="{y}" width="{bw}" height="{bh}" rx="7" fill="{bg}" stroke="{hdr}" stroke-width="1.7" filter="url(#shadow)"/>',
            f'<rect x="{x}" y="{y}" width="{bw}" height="25" rx="7" fill="{hdr}"/>',
            f'<rect x="{x}" y="{y+15}" width="{bw}" height="10" fill="{hdr}"/>',
            f'<text x="{x+bw/2:.1f}" y="{y+17}" text-anchor="middle" fill="#ffffff" font-size="11.5" font-weight="800">{escape(title)}</text>',
        ]
        for idx, fl in enumerate(fields):
            res.append(f'<text x="{x+9}" y="{y+41 + idx*15}" fill="#1f2933" font-size="10.5" font-family="Consolas, monospace">{escape(fl)}</text>')
        return "\n".join(res)

    def rel_line(pts, lbl="", lx=0, ly=0, c1="", c1x=0, c1y=0, c2="", c2x=0, c2y=0, color="#145a32"):
        out = [f'<polyline points="{pts}" fill="none" stroke="{color}" stroke-width="1.7"/>']
        if lbl:
            out.append(pill_label(lx, ly, lbl, bg="#ffffff", fg=color, border="#dce6e0", fs=10))
        if c1:
            out.append(f'<text x="{c1x}" y="{c1y}" fill="{color}" font-size="10.5" font-weight="800">{escape(c1)}</text>')
        if c2:
            out.append(f'<text x="{c2x}" y="{c2y}" fill="{color}" font-size="10.5" font-weight="800">{escape(c2)}</text>')
        return "\n".join(out)

    # Subtle domain band dividers
    bands = [
        (92, 218, "DOMAIN 1: IDENTITY, ROLES & FACILITY PROFILES", "#f6fbf8"),
        (325, 220, "DOMAIN 2: HOUSEHOLD REQUESTS, PICKUPS & VERIFIED AGGREGATION DELIVERIES", "#f5f9fc"),
        (560, 225, "DOMAIN 3: DUAL HISTORICAL PRICING, COLLECTOR PAYOUTS & INCENTIVES", "#fbfaf5"),
        (800, 248, "DOMAIN 4: INVENTORY BATCHES, RECYCLING PLANT TRANSFERS & BOLAMAN REVENUE INVOICES", "#f8f6fc"),
    ]
    for by, bh, btitle, bbg in bands:
        parts.append(f'<rect x="24" y="{by}" width="{w-48}" height="{bh}" rx="11" fill="{bbg}" stroke="#dce6e0"/>')
        parts.append(f'<text x="40" y="{by+19}" fill="#4c6356" font-size="11" font-weight="800" letter-spacing="0.5">{escape(btitle)}</text>')

    # --- BAND 1 (y=128..288) ---
    parts.append(entity(42,  128, 175, 92, "roles", ["PK role_id", "UK role_name", "   display_name"], "#0b3d20"))
    parts.append(entity(275, 128, 200, 122, "users", ["PK user_id", "FK role_id", "UK email / username", "   password_hash", "   account_status"], "#0b3d20"))
    parts.append(entity(545, 128, 185, 106, "households", ["PK household_id", "FK user_id (UK)", "   address, area", "   contact_number"], "#1e7e45"))
    parts.append(entity(790, 128, 205, 106, "collectors", ["PK collector_id", "FK user_id (UK)", "FK default_point_id", "   availability_status"], "#1e7e45"))
    parts.append(entity(1055, 128, 215, 106, "aggregation_points", ["PK aggregation_point_id", "UK point_code", "   name, area", "   status"], "#0369a1"))
    parts.append(entity(1335, 128, 235, 106, "aggregator_point_assign", ["PK assignment_id", "FK aggregator_id", "FK aggregation_point_id", "   status (M:N link)"], "#0369a1"))
    parts.append(entity(42, 236, 175, 62, "role_permissions", ["PK/FK role_id", "PK/FK permission_id"], "#475569"))

    # Band 1 links (zero crossings)
    parts.append(rel_line("217,172 275,172", "", 0, 0, "1", 224, 166, "0..*", 248, 166))
    parts.append(rel_line("130,220 130,236", "", 0, 0, "1", 136, 232))
    parts.append(rel_line("475,168 545,168", "1:1", 510, 155))
    parts.append(rel_line("375,250 375,274 892,274 892,234", "1:1 collector profile", 640, 274))
    parts.append(rel_line("995,172 1055,172", "default", 1025, 158, "0..*", 1000, 186, "0..1", 1033, 186))
    parts.append(rel_line("1270,172 1335,172", "M:N", 1302, 158, "1", 1276, 186, "0..*", 1308, 186))

    # --- BAND 2 (y=360..520) ---
    parts.append(entity(42,  362, 240, 124, "collection_requests", ["PK request_id", "UK request_reference", "FK household_id", "FK assigned_collector_id", "   request_status"], "#0369a1"))
    parts.append(entity(345, 362, 235, 124, "req_collector_assign", ["PK id", "FK request_id", "FK collector_id", "   response_status", "   response_notes"], "#0369a1"))
    parts.append(entity(645, 362, 215, 124, "collections", ["PK collection_id", "UK collection_reference", "FK request_id (UK)", "FK collector_id", "   collection_status"], "#1e7e45"))
    parts.append(entity(925, 362, 250, 124, "deliveries", ["PK delivery_id", "UK delivery_reference", "FK collection_id (null)", "FK collector_id, point_id", "   delivery_status"], "#1e7e45"))
    parts.append(entity(1245, 362, 255, 124, "delivery_items", ["PK delivery_item_id", "FK delivery_id", "FK category_id, rate_id", "   verified_weight (kg)", "   calculated_value (GHS)"], "#145a32"))

    # Band 2 horizontal spine (ZERO crossings!)
    parts.append(rel_line("282,422 345,422", "1:N", 313, 408))
    parts.append(rel_line("162,486 162,516 752,516 752,486", "1:1 pickup (COL)", 460, 516))
    parts.append(rel_line("860,422 925,422", "1:N", 892, 408))
    parts.append(rel_line("1175,422 1245,422", "1:N items", 1210, 408))
    # Clean vertical link from Band 1 households -> Band 2 collection_requests
    parts.append(rel_line("637,234 637,306 162,306 162,362", "1:N submits", 385, 306))

    # --- BAND 3 (y=595..760) ---
    parts.append(entity(42,  598, 220, 110, "incentive_programmes", ["PK programme_id", "   programme_name", "   reward_type_label", "   programme_status"], "#b45309"))
    parts.append(entity(325, 598, 235, 110, "household_incentives", ["PK incentive_id", "FK household_id", "FK programme_id", "   approved / issued"], "#b45309"))
    parts.append(entity(635, 598, 210, 110, "plastic_categories", ["PK category_id", "UK category_code", "   category_name", "   unit_of_measurement"], "#145a32"))
    parts.append(entity(905, 598, 250, 124, "plastic_rates", ["PK rate_id", "FK category_id", "   rate_type (buy / sale)", "   rate_per_unit (GHS)", "   effective_from / to"], "#145a32"))
    parts.append(entity(1225, 598, 175, 110, "payment_deliv_items", ["PK payment_item_id", "FK payment_id", "FK delivery_item_id", "   amount_allocated"], "#0369a1"))
    parts.append(entity(1430, 598, 150, 124, "payments", ["PK payment_id", "UK payment_ref", "FK collector_id", "   amount (GHS)", "   payment_status"], "#0369a1"))

    # Band 3 clean links
    parts.append(rel_line("262,652 325,652", "1:N", 293, 638, color="#b45309"))
    parts.append(rel_line("845,652 905,652", "1:N", 875, 638))
    parts.append(rel_line("1155,640 1195,640 1195,455 1245,455", "locks rate", 1195, 550))
    parts.append(rel_line("1312,486 1312,598", "1:N paid", 1312, 542, color="#0369a1"))
    parts.append(rel_line("1400,652 1430,652", "", 0, 0, color="#0369a1"))

    # --- BAND 4 (y=835..1020) ---
    parts.append(entity(42,  842, 225, 124, "inventory_batches", ["PK batch_id", "UK batch_reference", "FK aggregation_point_id", "FK category_id", "   available_weight"], "#6d28d9"))
    parts.append(entity(325, 842, 225, 110, "batch_delivery_items", ["PK id", "FK batch_id", "FK delivery_item_id", "   quantity_allocated"], "#6d28d9"))
    parts.append(entity(610, 842, 225, 124, "transfers", ["PK transfer_id", "UK transfer_reference", "FK batch_id", "FK recycling_plant_id", "   dispatched_weight"], "#6d28d9"))
    parts.append(entity(895, 842, 230, 124, "transfer_receipts", ["PK receipt_id", "UK receipt_reference", "FK transfer_id (UK)", "   received_weight", "   discrepancy_weight"], "#0369a1"))
    parts.append(entity(1185, 842, 225, 124, "plant_invoices", ["PK invoice_id", "UK invoice_reference", "FK transfer_id, rate_id", "   amount_due / paid", "   invoice_status"], "#0b3d20"))
    parts.append(entity(1445, 842, 138, 110, "recycling_plants", ["PK plant_id", "FK user_id", "   plant_name", "   status"], "#0b3d20"))

    # Band 4 horizontal spine (ZERO crossings!)
    parts.append(rel_line("267,896 325,896", "1:N", 296, 882, color="#6d28d9"))
    parts.append(rel_line("154,966 154,1006 722,1006 722,966", "1:N dispatched from batch", 440, 1006, color="#6d28d9"))
    parts.append(rel_line("835,896 895,896", "1:1", 865, 882, color="#0369a1"))
    parts.append(rel_line("1125,896 1185,896", "1:1 INV", 1155, 882, color="#0b3d20"))
    parts.append(rel_line("1410,896 1445,896", "", 0, 0, color="#0b3d20"))

    # Footer note covering governance/supporting tables
    parts.append('<rect x="42" y="1020" width="1540" height="22" rx="4" fill="#edf4ef"/>')
    parts.append('<text x="54" y="1035" fill="#3b5245" font-size="11" font-weight="600">Governance &amp; Supporting Tables (also linked to users): payment_disputes · operational_complaints · correction_requests · separation_guidelines · notifications · audit_logs · system_settings · idempotency_tokens · backup_logs (33 tables total)</text>')

    return svg_wrap(w, h, "6. Entity Relationship Diagram (ERD — 33-Table Relational Schema)", "Grouped into 4 Clean Architectural Domains with Orthogonal Connectors & Zero Clutter", "\n".join(parts))


DIAGRAMS = [
    ("1_Context_DFD_Level0.png", "1. Context Diagram (DFD Level 0)", 1520, 920, build_context_dfd()),
    ("2_DFD_Level1.png", "2. Data Flow Diagram (DFD Level 1)", 1580, 1020, build_dfd_level1()),
    ("3_Use_Case_Diagram.png", "3. Use Case Diagram (All 7 Actors)", 1520, 1080, build_use_case()),
    ("4_End_to_End_Sequence_Diagram.png", "4. End-to-End Sequence Diagram", 1520, 1080, build_sequence()),
    ("5_Request_State_Transition_Diagram.png", "5. Collection Request State Transition Diagram", 1520, 620, build_state_diagram()),
    ("6_Entity_Relationship_Diagram_ERD.png", "6. Entity Relationship Diagram (ERD)", 1620, 1080, build_erd()),
]


def render_all():
    rendered = []
    with tempfile.TemporaryDirectory() as tmpdir:
        for filename, title, w, h, svg_code in DIAGRAMS:
            html_path = os.path.join(tmpdir, filename.replace(".png", ".html"))
            png_path = os.path.join(OUT_DIR, filename)
            svg_path = os.path.join(OUT_DIR, filename.replace(".png", ".svg"))
            with open(svg_path, "w", encoding="utf-8") as sf:
                sf.write(svg_code)
            with open(html_path, "w", encoding="utf-8") as hf:
                hf.write(f"<!DOCTYPE html><html><body style='margin:0;padding:0;background:#fff;overflow:hidden'>{svg_code}</body></html>")

            file_url = "file:///" + html_path.replace("\\", "/")
            cmd = [
                CHROME,
                "--headless=new",
                "--disable-gpu",
                "--hide-scrollbars",
                f"--window-size={w},{h}",
                "--force-device-scale-factor=2",
                f"--screenshot={png_path}",
                file_url,
            ]
            res = subprocess.run(cmd, capture_output=True, text=True, timeout=45)
            if os.path.exists(png_path) and os.path.getsize(png_path) > 5000:
                print(f"[OK] {filename} ({os.path.getsize(png_path):,} bytes)")
                rendered.append(png_path)
            else:
                print(f"[ERR] {filename}: {res.stderr}")

    with zipfile.ZipFile(ZIP_PATH, "w", zipfile.ZIP_DEFLATED) as zf:
        for p in rendered:
            zf.write(p, arcname=os.path.basename(p))
    print(f"[OK] Bundled {len(rendered)} PNGs into {ZIP_PATH} ({os.path.getsize(ZIP_PATH):,} bytes)")

    # Also update the printable HTML viewer with embedded crisp inline SVGs (works offline!)
    sections_html = []
    for filename, title, w, h, svg_code in DIAGRAMS:
        sections_html.append(
            f'<div style="display:flex;justify-content:space-between;align-items:center;margin:28px 0 10px">'
            f'<h2 style="margin:0;flex:1">{escape(title)}</h2>'
            f'<a href="/bolaman/guide/diagram/{filename}" class="btn no-print" style="margin-left:12px;padding:7px 13px;font-size:0.82rem">Download PNG</a>'
            f'</div>'
            f'<div class="diagram-box">{svg_code}</div>'
        )

    html_doc = f"""<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Bolaman PCMS — Systems Analysis &amp; Design Diagrams Pack</title>
<style>
  body {{ font-family: "Segoe UI", Roboto, sans-serif; color: #16241c; background: #f3f7f4; margin: 0; padding: 24px 18px; line-height: 1.5; }}
  .doc-wrap {{ max-width: 1180px; margin: 0 auto; background: #fff; padding: 32px 38px; border-radius: 14px; box-shadow: 0 8px 28px rgba(6,40,20,0.08); border: 1px solid #d9e5de; }}
  .doc-header {{ display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; border-bottom: 3px solid #145a32; padding-bottom: 16px; margin-bottom: 20px; flex-wrap: wrap; }}
  h1 {{ margin: 0 0 6px; color: #0b3d20; font-size: 1.7rem; }}
  h2 {{ color: #0b3d20; background: #e8f5e9; padding: 8px 14px; border-left: 4px solid #1e7e45; border-radius: 6px; font-size: 1.15rem; page-break-after: avoid; }}
  .subtitle {{ color: #4c6356; margin: 0; font-size: 0.94rem; }}
  .btn {{ background: #1e7e45; color: #fff; border: 0; padding: 9px 15px; border-radius: 8px; font-weight: 700; cursor: pointer; text-decoration: none; font-size: 0.88rem; display: inline-block; }}
  .btn:hover {{ background: #145a32; }}
  .diagram-box {{ background: #fff; border: 1px solid #dce6e0; border-radius: 10px; padding: 10px; margin-bottom: 20px; overflow-x: auto; page-break-inside: avoid; }}
  .diagram-box svg {{ width: 100%; height: auto; display: block; }}
  @media print {{
    body {{ background: #fff; padding: 0; }}
    .doc-wrap {{ box-shadow: none; border: 0; padding: 0; max-width: 100%; }}
    .no-print {{ display: none !important; }}
  }}
</style>
</head>
<body>
<div class="doc-wrap">
  <div class="doc-header">
    <div>
      <h1>Bolaman Plastic Collection Management System</h1>
      <p class="subtitle">Clean, Non-Crossing Systems Analysis &amp; Design Diagrams Pack (High-Resolution Vector &amp; PNG)</p>
    </div>
    <div class="no-print" style="display:flex;gap:8px;flex-wrap:wrap">
      <a href="/bolaman/guide/diagrams-zip" class="btn">Download All 6 PNGs (.zip)</a>
      <button type="button" class="btn" style="background:#145a32" onclick="window.print()">Print / Save PDF</button>
      <a href="/bolaman/guide/download" class="btn" style="background:#0d9488">Word Guide (.docx)</a>
    </div>
  </div>
  {"".join(sections_html)}
</div>
</body>
</html>"""
    with open(HTML_PACK_PATH, "w", encoding="utf-8") as f:
        f.write(html_doc)
    print(f"[OK] Updated printable HTML viewer at {HTML_PACK_PATH}")


if __name__ == "__main__":
    render_all()
