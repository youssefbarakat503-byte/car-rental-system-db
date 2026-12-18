<?php
require_once __DIR__ . "/auth.php";

function render_header(string $title, string $active_key = ""): void {
    $role = $_SESSION["role"] ?? "";
    $user_name = $_SESSION["full_name"] ?? "User";
    $flash = get_flash();
    $favicon = "data:image/svg+xml," . rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32"><rect width="32" height="32" rx="8" fill="#0f2547"/><path d="M7 20l2.2-6.2A2 2 0 0 1 11.1 12h9.8a2 2 0 0 1 1.9 1.8L25 20v3a1 1 0 0 1-1 1h-1a1 1 0 0 1-1-1v-1H10v1a1 1 0 0 1-1 1H8a1 1 0 0 1-1-1v-3zm3.5-2a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3zm11 0a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3z" fill="#0d9488"/></svg>');

    $is_admin = ($role === "admin");
    $initial = mb_strtoupper(mb_substr($user_name, 0, 1, "UTF-8"), "UTF-8");
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($title) ?> — DriveDesk Car Rental</title>
    <link rel="icon" type="image/svg+xml" href="<?= htmlspecialchars($favicon, ENT_QUOTES, 'UTF-8') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="<?= $is_admin ? 'layout-admin' : 'layout-customer' ?>">

<?php if ($is_admin): ?>
    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>
    <aside class="sidebar" id="appSidebar" aria-label="Admin Navigation">
        <div class="sidebar-brand">
            <span class="brand-logo" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 17h2c.6 0 1-.4 1-1v-3c0-.9-.7-1.7-1.5-1.9C18.7 10.6 16 10 16 10s-1.3-1.4-2.2-2.3c-.5-.4-1.1-.7-1.8-.7H5c-.6 0-1.1.4-1.4.9l-1.4 2.9A3.7 3.7 0 0 0 2 12v4c0 .6.4 1 1 1h2"/><circle cx="7" cy="17" r="2"/><path d="M9 17h6"/><circle cx="17" cy="17" r="2"/></svg>
            </span>
            <div>
                <div class="brand-name">DriveDesk</div>
                <div class="brand-sub">Admin Console</div>
            </div>
        </div>

        <nav class="sidebar-nav">
            <a href="index.php" class="<?= $active_key === 'dashboard' ? 'active' : '' ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg>
                <span>Dashboard</span>
            </a>
            <a href="customers.php" class="<?= $active_key === 'customers' ? 'active' : '' ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                <span>Customers</span>
            </a>
            <a href="cars.php" class="<?= $active_key === 'cars' ? 'active' : '' ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 17h2c.6 0 1-.4 1-1v-3c0-.9-.7-1.7-1.5-1.9C18.7 10.6 16 10 16 10s-1.3-1.4-2.2-2.3c-.5-.4-1.1-.7-1.8-.7H5c-.6 0-1.1.4-1.4.9l-1.4 2.9A3.7 3.7 0 0 0 2 12v4c0 .6.4 1 1 1h2"/><circle cx="7" cy="17" r="2"/><path d="M9 17h6"/><circle cx="17" cy="17" r="2"/></svg>
                <span>Cars</span>
            </a>
            <a href="reservations.php" class="<?= $active_key === 'reservations' ? 'active' : '' ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                <span>Reservations &amp; Payments</span>
            </a>
            <a href="reports.php" class="<?= $active_key === 'reports' ? 'active' : '' ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                <span>Reports</span>
            </a>
            <div class="sidebar-divider"></div>
            <a href="logout.php" class="nav-logout">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                <span>Logout</span>
            </a>
        </nav>
    </aside>

    <div class="main-shell">
        <header class="topbar">
            <div class="topbar-left">
                <button type="button" class="icon-btn menu-toggle" id="menuToggle" aria-label="Toggle navigation" aria-expanded="false">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
                </button>
                <span class="topbar-title"><?= htmlspecialchars($title) ?></span>
            </div>
            <div class="topbar-right">
                <div class="user-chip">
                    <span class="user-avatar"><?= htmlspecialchars($initial) ?></span>
                    <div class="user-meta">
                        <span class="user-name"><?= htmlspecialchars($user_name) ?></span>
                        <span class="user-role"><?= htmlspecialchars(ucfirst($role)) ?></span>
                    </div>
                </div>
            </div>
        </header>
        <main class="page-content">
<?php else: ?>
    <header class="customer-topbar">
        <div class="customer-topbar-inner">
            <a href="customer_dashboard.php" class="brand-link">
                <span class="brand-logo" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 17h2c.6 0 1-.4 1-1v-3c0-.9-.7-1.7-1.5-1.9C18.7 10.6 16 10 16 10s-1.3-1.4-2.2-2.3c-.5-.4-1.1-.7-1.8-.7H5c-.6 0-1.1.4-1.4.9l-1.4 2.9A3.7 3.7 0 0 0 2 12v4c0 .6.4 1 1 1h2"/><circle cx="7" cy="17" r="2"/><path d="M9 17h6"/><circle cx="17" cy="17" r="2"/></svg>
                </span>
                <span class="brand-name-dark">DriveDesk</span>
            </a>

            <button type="button" class="icon-btn menu-toggle" id="customerMenuToggle" aria-label="Toggle menu" aria-expanded="false">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
            </button>

            <nav class="customer-nav" id="customerNav">
                <a href="customer_dashboard.php#search-section" class="<?= $active_key === 'search' ? 'active' : '' ?>">Search &amp; Reserve</a>
                <a href="customer_dashboard.php#my-reservations" class="<?= $active_key === 'my_reservations' ? 'active' : '' ?>">My Reservations</a>
                <div class="user-chip">
                    <span class="user-avatar"><?= htmlspecialchars($initial) ?></span>
                    <div class="user-meta">
                        <span class="user-name"><?= htmlspecialchars($user_name) ?></span>
                        <span class="user-role">Customer</span>
                    </div>
                </div>
                <a href="logout.php" class="btn btn-secondary btn-sm">Logout</a>
            </nav>
        </div>
    </header>
    <main class="customer-content">
<?php endif; ?>

<?php if ($flash): ?>
    <div class="alert alert-<?= $flash['type'] === 'error' ? 'error' : 'success' ?>" role="alert">
        <span class="alert-icon" aria-hidden="true">
            <?php if ($flash["type"] === "error"): ?>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
            <?php else: ?>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
            <?php endif; ?>
        </span>
        <span class="alert-text"><?= htmlspecialchars($flash["message"]) ?></span>
        <button type="button" class="alert-close" aria-label="Dismiss alert" onclick="this.parentElement.remove();">&times;</button>
    </div>
<?php endif; ?>
<?php
}

function render_footer(): void {
    $is_admin = (($_SESSION["role"] ?? "") === "admin");
    ?>
        </main>
        <footer class="app-footer">
            <span>DriveDesk Car Rental System &middot; Alexandria National University (00200N)</span>
        </footer>
    <?php if ($is_admin): ?>
    </div>
    <?php endif; ?>

<script>
(function () {
    var menuToggle = document.getElementById('menuToggle');
    var sidebar = document.getElementById('appSidebar');
    var backdrop = document.getElementById('sidebarBackdrop');

    if (menuToggle && sidebar && backdrop) {
        function closeSidebar() {
            sidebar.classList.remove('open');
            backdrop.classList.remove('open');
            menuToggle.setAttribute('aria-expanded', 'false');
        }
        menuToggle.addEventListener('click', function () {
            var isOpen = sidebar.classList.toggle('open');
            backdrop.classList.toggle('open', isOpen);
            menuToggle.setAttribute('aria-expanded', String(isOpen));
        });
        backdrop.addEventListener('click', closeSidebar);
    }

    var cToggle = document.getElementById('customerMenuToggle');
    var cNav = document.getElementById('customerNav');
    if (cToggle && cNav) {
        cToggle.addEventListener('click', function () {
            var isOpen = cNav.classList.toggle('open');
            cToggle.setAttribute('aria-expanded', String(isOpen));
        });
    }
})();
</script>
</body>
</html>
<?php
}
?>