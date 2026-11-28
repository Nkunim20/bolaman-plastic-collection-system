<?php
$role = $currentUser['role_name'] ?? '';
$icons = [
    'dashboard' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/></svg>',
    'request'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="12" y1="18" x2="12" y2="12"/><line x1="9" y1="15" x2="15" y2="15"/></svg>',
    'guide'     => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>',
    'star'      => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>',
    'flag'      => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"/><line x1="4" y1="22" x2="4" y2="15"/></svg>',
    'truck'     => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>',
    'scale'     => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3v18"/><path d="M5 7h14"/><path d="M4 14l2-7 2 7a2 2 0 0 1-4 0z"/><path d="M16 14l2-7 2 7a2 2 0 0 1-4 0z"/></svg>',
    'box'       => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>',
    'tag'       => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg>',
    'wallet'    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>',
    'chart'     => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>',
    'users'     => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
    'settings'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>',
    'shield'    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>',
    'db'        => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/></svg>',
    'user'      => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>',
];

$navItems = [
    ['label' => 'Dashboard', 'href' => '/dashboard', 'icon' => 'dashboard', 'roles' => ['household','collector','aggregator','recycling_plant','finance','head_of_operations','admin']],
    ['label' => 'My Collection Requests', 'href' => '/household/requests', 'icon' => 'request', 'roles' => ['household']],
    ['label' => 'Plastic Separation Guide', 'href' => '/guidelines', 'icon' => 'guide', 'roles' => ['household','collector','aggregator','head_of_operations','admin']],
    ['label' => 'Incentives & Rewards', 'href' => '/household/incentives', 'icon' => 'star', 'roles' => ['household']],
    ['label' => 'Complaints & Reports', 'href' => '/household/complaints', 'icon' => 'flag', 'roles' => ['household']],
    ['label' => 'My Assignments', 'href' => '/collector/assignments', 'icon' => 'truck', 'roles' => ['collector']],
    ['label' => 'Deliveries & Payments', 'href' => '/collector/payments', 'icon' => 'wallet', 'roles' => ['collector']],
    ['label' => 'Deliveries & Weighing', 'href' => '/aggregation/deliveries', 'icon' => 'scale', 'roles' => ['aggregator','head_of_operations','admin']],
    ['label' => 'Inventory & Transfers', 'href' => '/inventory', 'icon' => 'box', 'roles' => ['aggregator','head_of_operations','admin']],
    ['label' => 'Incoming Transfers', 'href' => '/plant/transfers', 'icon' => 'truck', 'roles' => ['recycling_plant']],
    ['label' => 'Categories & Rates', 'href' => '/pricing', 'icon' => 'tag', 'roles' => ['head_of_operations','admin','finance','aggregator','collector']],
    ['label' => 'Payments & Incentives', 'href' => '/finance/payments', 'icon' => 'wallet', 'roles' => ['finance','head_of_operations','admin']],
    ['label' => 'Requests & Scheduling', 'href' => '/ops/requests', 'icon' => 'request', 'roles' => ['head_of_operations','admin']],
    ['label' => 'Points & Fleet Setup', 'href' => '/ops/facilities', 'icon' => 'truck', 'roles' => ['head_of_operations','admin']],
    ['label' => 'Disputes & Corrections', 'href' => '/ops/disputes', 'icon' => 'flag', 'roles' => ['head_of_operations','admin']],
    ['label' => 'Incentive Programmes', 'href' => '/ops/incentives', 'icon' => 'star', 'roles' => ['head_of_operations','admin']],
    ['label' => 'Reports & Traceability', 'href' => '/reports', 'icon' => 'chart', 'roles' => ['head_of_operations','admin','finance','aggregator']],
    ['label' => 'User Accounts', 'href' => '/users', 'icon' => 'users', 'roles' => ['head_of_operations','admin']],
    ['label' => 'System Configuration', 'href' => '/admin/settings', 'icon' => 'settings', 'roles' => ['head_of_operations','admin']],
    ['label' => 'Audit Logs', 'href' => '/admin/audit-logs', 'icon' => 'shield', 'roles' => ['head_of_operations','admin']],
    ['label' => 'Database Backups', 'href' => '/admin/backups', 'icon' => 'db', 'roles' => ['admin']],
];

$roleHelp = [
    'household' => [
        'Separate clean recyclable plastics (PET, HDPE, dry LDPE sachets, PP) from general household rubbish.',
        'Submit a pickup request under My Collection Requests and track your assigned collector and schedule.',
        'Once plastics are weighed at a Bolaman aggregation hub, verified weights appear automatically in your history.',
    ],
    'collector' => [
        'Keep your availability status updated so Head of Operations can assign nearby household pickups.',
        'Mark a request Collected only after physically picking up the plastics from the household.',
        'Deliver collected plastics to your default or authorized aggregation hub to trigger verified weighing and payment calculation.',
    ],
    'aggregator' => [
        'Weigh each plastic category separately on a calibrated scale and record any wet or contaminated rejects.',
        'Finalizing a delivery locks the applicable approved GHS rate and forwards the payable amount to Finance.',
        'Group verified delivery items into inventory batches and dispatch available stock to partner recycling plants.',
    ],
    'recycling_plant' => [
        'Review dispatched plastic batches addressed to your plant under Incoming Transfers.',
        'Enter actual weighbridge received quantities plus any damaged or rejected plastic weights.',
        'If received weight differs from declared dispatched weight, document the reason so Bolaman Operations can review it.',
    ],
    'finance' => [
        'Record incoming recycling plant settlements and disburse collector payments for verified unpaid delivery items.',
        'Issue Operations-approved household incentive rewards under Payments & Incentives with an issuance reference.',
        'The system blocks double payments automatically and requires maker-checker approval for payment adjustments.',
    ],
    'head_of_operations' => [
        'Assign available collectors to pending household requests and manage schedules under Requests & Scheduling.',
        'Publish approved GHS plastic purchase & plant sale rates under Categories & Rates without altering historical records.',
        'Approve qualifying household incentives under Incentive Programmes so Finance Staff can issue them.',
    ],
    'admin' => [
        'Manage all user roles, create Admin or Head of Operations accounts, and adjust RBAC permissions.',
        'Configure Bolaman business policies (rate basis, verification mode, payment methods) in System Configuration.',
        'Review immutable Audit Logs and generate downloadable SQL snapshots under Database Backups.',
    ],
];
$helpSteps = $roleHelp[$role] ?? ['Use the sidebar menu to navigate your Bolaman workspace.'];
$currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/dashboard', PHP_URL_PATH) ?: '/dashboard';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle ?? 'Dashboard') ?> — Bolaman PCMS</title>
    <link rel="stylesheet" href="/assets/css/app.css?v=7">
</head>
<body>
<div class="app-layout">
    <aside class="sidebar" id="appSidebar" aria-label="Main navigation">
        <div class="sidebar-header">
            <a href="/dashboard" class="sidebar-brand">
                <span class="brand-icon" aria-hidden="true">
                    <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 19H4.815a1.83 1.83 0 0 1-1.57-.881 1.785 1.785 0 0 1-.004-1.784L7.196 9.5"/><path d="M11 19h8.2a1.8 1.8 0 0 0 1.55-.89 1.78 1.78 0 0 0 0-1.78L17.2 9.5"/><path d="M14 5.5 12 2 9.8 5.5"/></svg>
                </span>
                <span>
                    <strong>Bolaman</strong>
                    <small>Plastic Collection MS</small>
                </span>
            </a>
            <button type="button" class="sidebar-close" id="sidebarClose" aria-label="Close navigation">&times;</button>
        </div>

        <div class="sidebar-user">
            <div class="user-role-pill"><?= e($currentUser['role_display_name'] ?? '') ?></div>
            <div class="user-name"><?= e($currentUser['full_name'] ?? '') ?></div>
            <div class="user-email"><?= e($currentUser['email'] ?? '') ?></div>
        </div>

        <nav class="sidebar-nav">
            <?php foreach ($navItems as $item): ?>
                <?php if (in_array($role, $item['roles'], true)): ?>
                    <a href="<?= e($item['href']) ?>" class="nav-link <?= active_nav($item['href']) ?>">
                        <?= $icons[$item['icon']] ?? '' ?>
                        <span><?= e($item['label']) ?></span>
                    </a>
                <?php endif; ?>
            <?php endforeach; ?>
        </nav>

        <div class="sidebar-footer">
            <a href="/profile" class="nav-link <?= active_nav('/profile') ?>">
                <?= $icons['user'] ?>
                <span>My Profile</span>
            </a>
            <form method="post" action="/logout" class="logout-form">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-outline-light btn-sm btn-block">Sign Out</button>
            </form>
        </div>
    </aside>

    <div class="sidebar-backdrop" id="sidebarBackdrop" hidden></div>

    <div class="main-wrapper">
        <header class="topbar">
            <div class="topbar-left">
                <button type="button" class="menu-toggle" id="sidebarOpen" aria-label="Open navigation">&#9776;</button>
                <div class="page-title-block">
                    <h1 class="page-heading"><?= e($pageTitle ?? 'Dashboard') ?></h1>
                    <?php if ($currentPath !== '/dashboard'): ?>
                        <div class="breadcrumb-bar">
                            <a href="/dashboard">Dashboard</a>
                            <span>/</span>
                            <span><?= e($pageTitle ?? '') ?></span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="topbar-right">
                <span class="status-pill" title="System online">
                    <span class="status-dot"></span>
                    Online · <?= e($currency) ?>
                </span>
                <button type="button" class="topbar-icon-btn" id="helpDrawerOpen" title="Open Role Guide & Help" aria-label="Open Help">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                    <span class="btn-label">Help</span>
                </button>
                <a href="/notifications" class="topbar-icon-btn" title="Notifications" aria-label="Notifications">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                    <span class="btn-label">Alerts</span>
                    <?php if (!empty($unreadNotifications)): ?>
                        <span class="notif-count"><?= (int) $unreadNotifications ?></span>
                    <?php endif; ?>
                </a>
            </div>
        </header>

        <main class="main-content">
            <?php if (!empty($flashes)): ?>
                <div class="flash-stack">
                    <?php foreach ($flashes as $f): ?>
                        <div class="alert alert-<?= e($f['type']) ?>" role="alert">
                            <span><?= e($f['message']) ?></span>
                            <button type="button" class="alert-close" aria-label="Dismiss">&times;</button>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?= $content ?>
        </main>
    </div>
</div>

<!-- Confirmation Modal (Error Prevention + User Control) -->
<div class="modal-backdrop" id="confirmModal" hidden>
    <div class="modal-dialog" role="dialog" aria-modal="true" aria-labelledby="confirmModalTitle">
        <h3 id="confirmModalTitle">Please Confirm Action</h3>
        <p id="confirmModalMessage">Are you sure you want to proceed?</p>
        <div class="modal-actions">
            <button type="button" class="btn btn-secondary" id="confirmModalCancel">Cancel</button>
            <button type="button" class="btn btn-primary" id="confirmModalOk">Yes, Confirm</button>
        </div>
    </div>
</div>

<!-- Contextual Role Help & Documentation Drawer -->
<div class="help-drawer-backdrop" id="helpDrawerBackdrop" hidden>
    <aside class="help-drawer" role="dialog" aria-modal="true" aria-label="Help and Documentation">
        <div class="help-drawer-header">
            <h3><?= e($currentUser['role_display_name'] ?? '') ?> — Quick Guide</h3>
            <button type="button" class="sidebar-close" style="display:inline-flex" id="helpDrawerClose" aria-label="Close help">&times;</button>
        </div>
        <div class="help-drawer-body">
            <div class="help-section">
                <h4>How Your Role Works</h4>
                <ol>
                    <?php foreach ($helpSteps as $step): ?>
                        <li><?= e($step) ?></li>
                    <?php endforeach; ?>
                </ol>
            </div>

            <div class="help-section">
                <h4>How Plastic Collection Works</h4>
                <p class="text-sm text-muted">Household Pickup Request → Collector Assignment &amp; Pickup → Aggregation Hub Weighing → Collector Payment &amp; Batching → Recycling Plant Delivery &amp; Confirmation.</p>
            </div>

            <div class="help-section">
                <h4>Quick Tips</h4>
                <ul>
                    <li>Press <kbd>/</kbd> to search any table quickly</li>
                    <li>Press <kbd>Esc</kbd> to close popups or this guide</li>
                </ul>
            </div>

            <div class="help-section">
                <h4>User &amp; Operations Handbook</h4>
                <p class="text-sm text-muted mb-8">Need an offline copy of Bolaman's roles, collection workflow, and payment process?</p>
                <a href="/guide/download" class="btn btn-primary btn-sm btn-block">Download Bolaman Guide (.docx)</a>
            </div>

            <div class="help-section">
                <h4>Recyclable Plastics Only</h4>
                <p class="text-sm text-muted">Bolaman collects <strong>separated recyclable plastics only</strong> (PET bottles, HDPE containers, dry LDPE pure water sachets, and PP plastics). Please keep general household rubbish separate.</p>
            </div>
        </div>
    </aside>
</div>

<script src="/assets/js/app.js?v=3"></script>
</body>
</html>
