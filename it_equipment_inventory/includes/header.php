<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$user = $_SESSION['user'] ?? null;
$currentPage = basename($_SERVER['PHP_SELF'] ?? '');
$reportPages = ['reports.php','general_inventory_report.php','sfa_lcd_report.php','device_dispatch_report.php','po_items_report.php'];
$activeSite = function_exists('current_user_site') ? current_user_site() : trim((string)($user['site'] ?? ''));
$siteAccessList = function_exists('current_user_sites') ? current_user_sites() : normalize_site_codes($user['site'] ?? '');
function nav_active($files, $currentPage) {
    $files = (array)$files;
    return in_array($currentPage, $files, true) ? 'active' : '';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1">
    <title>BSMS Stock Management System</title>
    <link rel="stylesheet" href="assets/style.css?v=20260411mobilefix">

<style>
@media (max-width: 980px){
  html,body{overflow-x:hidden!important}
  .layout{display:block!important;min-height:100vh!important}
  .sidebar{
    position:fixed!important;
    top:0!important;left:0!important;bottom:0!important;
    width:min(82vw,300px)!important;
    height:100vh!important;
    transform:translateX(-110%)!important;
    transition:transform .22s ease!important;
    z-index:2000!important;
    overflow:auto!important;
    box-shadow:0 24px 60px rgba(2,6,23,.35)!important;
  }
  .sidebar.mobile-open{transform:translateX(0)!important}
  .content{width:100%!important;margin:0!important;padding:10px!important}
  .topbar{margin-bottom:12px!important}
  .mobile-fab{
    position:fixed!important;
    right:14px!important;
    bottom:18px!important;
    z-index:2100!important;
    width:54px!important;
    height:54px!important;
    border:none!important;
    border-radius:999px!important;
    background:linear-gradient(135deg,#2563eb,#1d4ed8)!important;
    color:#fff!important;
    font-size:22px!important;
    box-shadow:0 18px 34px rgba(37,99,235,.35)!important;
    display:flex!important;
    align-items:center!important;
    justify-content:center!important;
  }
  .sidebar-overlay{
    position:fixed!important;
    inset:0!important;
    background:rgba(2,6,23,.45)!important;
    z-index:1990!important;
    opacity:0!important;
    visibility:hidden!important;
  }
  .sidebar-overlay.show{opacity:1!important;visibility:visible!important}
  .site-receive-table-wrap{display:none!important}
  .site-receive-mobile-list{display:block!important}
  .modal-overlay{padding:0!important;align-items:flex-end!important}
  .modal-dialog{
    width:100%!important;
    max-width:100%!important;
    margin:0!important;
    max-height:90vh!important;
    overflow:auto!important;
    border-radius:20px 20px 0 0!important;
  }
  #proofModalImage,#receiveProofFinanceImage{max-height:44vh!important}
}
@media (min-width: 981px){
  .mobile-fab{display:none!important}
}
</style>

</head>
<body>
<div class="layout">
    <aside class="sidebar">
        <div class="sidebar-brand">
            <div class="sidebar-brand-mark">BSMS</div>
            <div>
                <h2>BSMS</h2>
                <p>Stock Management System</p>
            </div>
        </div>
        <?php if ($user): ?>
        <nav class="sidebar-nav">
            <a class="<?= nav_active('dashboard.php', $currentPage) ?>" href="dashboard.php"><span class="nav-icon">🏠</span><span>Dashboard</span></a>
            <?php if (in_array(($user['role'] ?? ''), ['finance','admin'], true)): ?>
                <a class="<?= nav_active(['items.php'], $currentPage) ?>" href="items.php"><span class="nav-icon">🗂️</span><span>Asset Registry</span></a>
                <a class="<?= nav_active(['stock_out.php'], $currentPage) ?>" href="stock_out.php"><span class="nav-icon">📦</span><span>Inventory Release</span></a>
                <a class="<?= nav_active(['device_dispatch.php'], $currentPage) ?>" href="device_dispatch.php"><span class="nav-icon">🚚</span><span>Asset Dispatch</span></a>
                <a class="<?= nav_active('finance_requests.php', $currentPage) ?>" href="finance_requests.php"><span class="nav-icon">💼</span><span>Finance Requests</span></a>
                <details class="nav-group <?= in_array($currentPage, $reportPages, true) ? 'open active' : '' ?>" <?= in_array($currentPage, $reportPages, true) ? 'open' : '' ?>>
                    <summary><span class="summary-label"><span class="nav-icon">📊</span><span>Reports</span></span></summary>
                    <div class="nav-submenu">
                        <a class="<?= nav_active('reports.php', $currentPage) ?>" href="reports.php"><span class="nav-icon">▦</span><span>All Reports</span></a>
                        <a class="<?= nav_active('general_inventory_report.php', $currentPage) ?>" href="general_inventory_report.php"><span class="nav-icon">▣</span><span>General Inventory</span></a>
                        <a class="<?= nav_active('device_dispatch_report.php', $currentPage) ?>" href="device_dispatch_report.php"><span class="nav-icon">▤</span><span>Device Dispatch</span></a>
                        <a class="<?= nav_active('sfa_lcd_report.php', $currentPage) ?>" href="sfa_lcd_report.php"><span class="nav-icon">▥</span><span>SFA LCD</span></a>
                        <a class="<?= nav_active('po_items_report.php', $currentPage) ?>" href="po_items_report.php"><span class="nav-icon">▧</span><span>Invoice Items</span></a>
                    </div>
                </details>
            <?php else: ?>
                <a class="<?= nav_active(['stock_out.php'], $currentPage) ?>" href="stock_out.php"><span class="nav-icon">📦</span><span>Inventory Release</span></a>
                <a class="<?= nav_active(['device_dispatch.php'], $currentPage) ?>" href="device_dispatch.php"><span class="nav-icon">🚚</span><span>Asset Request</span></a>
                <a class="<?= nav_active('site_receive.php', $currentPage) ?>" href="site_receive.php"><span class="nav-icon">✅</span><span>Site Receive</span></a>
            <?php endif; ?>


            <?php if (($user['role'] ?? '') === 'admin'): ?>
                <a class="<?= nav_active('users.php', $currentPage) ?>" href="users.php"><span class="nav-icon">👥</span><span>Users</span></a>
            <?php endif; ?>
            <a href="logout.php" class="nav-logout"><span class="nav-icon">↪</span><span>Logout</span></a>
        </nav>
        <?php endif; ?>
    </aside>
    <button type="button" class="sidebar-overlay" id="sidebarOverlay" aria-label="Close menu"></button>
    <button type="button" class="mobile-fab" id="mobileFabMenu" aria-label="Open menu">☰</button>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        var sidebar = document.querySelector('.sidebar');
        var overlay = document.getElementById('sidebarOverlay');
        var fab = document.getElementById('mobileFabMenu');

        function closeMenu() {
            if (!sidebar || !overlay) return;
            sidebar.classList.remove('mobile-open');
            overlay.classList.remove('show');
            document.body.classList.remove('sidebar-open');
        }

        function openMenu() {
            if (!sidebar || !overlay) return;
            sidebar.classList.add('mobile-open');
            overlay.classList.add('show');
            document.body.classList.add('sidebar-open');
        }

        if (window.innerWidth <= 980) {
            closeMenu();
        }

        if (fab) {
            fab.addEventListener('click', function (event) {
                event.preventDefault();
                event.stopPropagation();
                if (sidebar && sidebar.classList.contains('mobile-open')) {
                    closeMenu();
                } else {
                    openMenu();
                }
            });
        }

        if (overlay) {
            overlay.addEventListener('click', function () {
                closeMenu();
            });
        }

        window.addEventListener('resize', function () {
            if (window.innerWidth > 980) {
                closeMenu();
            }
        });
    });
    </script>

    <main class="content">
        <?php if ($user): ?>
        <div class="topbar">
            <div class="topbar-left">
                <button type="button" class="mobile-nav-btn" id="mobileNavToggle" aria-label="Open menu">☰</button>
                <button type="button" class="mobile-view-btn" id="mobileViewToggle" aria-label="Toggle phone view">📱 Mobile</button>
                <span>Welcome, <strong><?= htmlspecialchars($user['full_name']) ?></strong><?= $activeSite !== '' ? ' - <span class="muted-site">' . htmlspecialchars($activeSite) . '</span>' : '' ?></span>
                <?php if (count($siteAccessList) > 1): ?>
                    <form method="POST" class="site-switch-form" style="display:inline-flex;align-items:center;gap:8px;margin-left:12px;">
                        <input type="hidden" name="set_active_site" value="1">
                        <input type="hidden" name="redirect_to" value="<?= htmlspecialchars(basename($_SERVER['PHP_SELF'] ?? 'dashboard.php')) ?>">
                        <select name="active_site" onchange="this.form.submit()" style="border:1px solid #d8e2f0;border-radius:10px;padding:8px 10px;">
                            <?php foreach ($siteAccessList as $siteOption): ?>
                                <option value="<?= htmlspecialchars($siteOption) ?>" <?= $activeSite === $siteOption ? 'selected' : '' ?>><?= htmlspecialchars($siteOption) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                <?php endif; ?>
            </div>
            <div class="topbar-right">
                <button type="button" class="notif-trigger" id="notifTrigger" aria-label="Open notifications" aria-expanded="false">
                    <span class="notif-trigger-icon">🔔</span>
                    <span class="notif-trigger-count" id="notifTriggerCount" hidden>0</span>
                </button>
                <span class="badge role-<?= htmlspecialchars($user['role']) ?>"><?= strtoupper(htmlspecialchars($user['role'])) ?></span>
            </div>
        </div>
        <script>
        (function () {
            var body = document.body;
            var sidebar = document.querySelector('.sidebar');
            var overlay = document.getElementById('sidebarOverlay');
            var navBtn = document.getElementById('mobileNavToggle');
            var viewBtn = document.getElementById('mobileViewToggle');
            var mobileStorageKey = 'itInventoryPhoneView';

            function setSidebar(open) {
                if (!sidebar || !overlay) return;
                sidebar.classList.toggle('mobile-open', !!open);
                overlay.classList.toggle('show', !!open);
                body.classList.toggle('sidebar-open', !!open);
            }

            function setPhoneView(enabled) {
                body.classList.toggle('phone-view', !!enabled);
                if (viewBtn) {
                    viewBtn.classList.toggle('active', !!enabled);
                    viewBtn.textContent = enabled ? '🖥 Standard View' : '📱 Mobile';
                }
                try {
                    localStorage.setItem(mobileStorageKey, enabled ? '1' : '0');
                } catch (e) {}
            }

            try {
                var saved = localStorage.getItem(mobileStorageKey);
                if (saved === '1') {
                    setPhoneView(true);
                } else if (window.innerWidth <= 980) {
                    setPhoneView(true);
                }
            } catch (e) {
                if (window.innerWidth <= 980) setPhoneView(true);
            }

            if (navBtn) {
                navBtn.addEventListener('click', function () {
                    setSidebar(!(sidebar && sidebar.classList.contains('mobile-open')));
                });
            }
            if (overlay) {
                overlay.addEventListener('click', function () {
                    setSidebar(false);
                });
            }
            if (viewBtn) {
                viewBtn.addEventListener('click', function () {
                    setPhoneView(!body.classList.contains('phone-view'));
                    if (!body.classList.contains('phone-view')) {
                        setSidebar(false);
                    }
                });
            }
            window.addEventListener('resize', function () {
                if (window.innerWidth > 900) {
                    setSidebar(false);
                }
            });
        })();
        </script>

        <div class="notif-modal-overlay" id="notifOverlay" hidden>
            <div class="notif-modal-card" role="dialog" aria-modal="true" aria-labelledby="notifTitle">
                <div class="notif-modal-head">
                    <div>
                        <h3 id="notifTitle">Notifications</h3>
                        <p>Requests, delivery updates, serial device alerts, and general stock alerts.</p>
                    </div>
                    <div class="notif-modal-head-actions">
                        <button type="button" class="notif-mark-read-btn" id="notifMarkReadBtn">Mark all as read</button>
                        <button type="button" class="notif-close-btn" id="notifCloseBtn" aria-label="Close notifications">×</button>
                    </div>
                </div>
                <div class="notif-tab-row" id="notifTabRow">
                    <button type="button" class="notif-tab active" data-kind="all">All</button>
                    <button type="button" class="notif-tab" data-kind="requests">Requests</button>
                    <button type="button" class="notif-tab" data-kind="delivery">Delivery</button>
                    <button type="button" class="notif-tab" data-kind="devices">Serial Devices</button>
                    <button type="button" class="notif-tab" data-kind="stock">Stock</button>
                </div>
                <div class="notif-modal-body" id="notifModalBody">
                    <div class="notif-empty-state">Loading notifications...</div>
                </div>
            </div>
        </div>

        <script>
        (function(){
            var trigger = document.getElementById('notifTrigger');
            var overlay = document.getElementById('notifOverlay');
            var closeBtn = document.getElementById('notifCloseBtn');
            var countEl = document.getElementById('notifTriggerCount');
            var bodyEl = document.getElementById('notifModalBody');
            var markBtn = document.getElementById('notifMarkReadBtn');
            var tabRow = document.getElementById('notifTabRow');
            if (!trigger || !overlay || !closeBtn || !countEl || !bodyEl || !markBtn || !tabRow) return;

            var storageKey = 'it_inventory_notif_read_' + <?= json_encode(($user['role'] ?? '') . '_' . ($activeSite ?? '') . '_' . ($user['username'] ?? '')) ?>;
            var activeKind = 'all';
            var items = [];

            function escapeHtml(value){
                return String(value).replace(/[&<>"']/g, function(ch){
                    return {'&':'&amp;','<':'&lt;','>':'&gt;','\"':'&quot;',"'":'&#039;'}[ch];
                });
            }
            function itemKey(item){
                return [item.id || '', item.kind || '', item.title || '', item.meta || '', item.link || ''].join('|');
            }
            function getReadMap(){
                try { return JSON.parse(localStorage.getItem(storageKey) || '{}') || {}; } catch (e) { return {}; }
            }
            function setReadMap(map){
                localStorage.setItem(storageKey, JSON.stringify(map));
            }
            function updateCount(){
                var readMap = getReadMap();
                var unread = items.filter(function(item){ return !readMap[itemKey(item)]; }).length;
                countEl.textContent = String(unread);
                countEl.hidden = unread === 0;
            }
            function render(){
                updateCount();
                var readMap = getReadMap();
                var filtered = items.filter(function(item){ return activeKind === 'all' || item.kind === activeKind; });
                if (!filtered.length) {
                    bodyEl.innerHTML = '<div class="notif-empty-state">No notifications in this section.</div>';
                    return;
                }
                bodyEl.innerHTML = filtered.map(function(item){
                    var unread = !readMap[itemKey(item)];
                    return ''
                        + '<a class="notif-item-row ' + (unread ? 'is-unread' : 'is-read') + '" href="' + escapeHtml(item.link || '#') + '">'
                        + '  <span class="notif-type-dot notif-type-' + escapeHtml(item.kind || 'devices') + '"></span>'
                        + '  <span class="notif-item-copy">'
                        + '    <strong>' + escapeHtml(item.title || '') + '</strong>'
                        + '    <small>' + escapeHtml(item.meta || '') + '</small>'
                        + '  </span>'
                        + (unread ? '<span class="notif-new-pill">New</span>' : '')
                        + '</a>';
                }).join('');
            }
            function fetchNotifications(){
                fetch('notifications_feed.php', { credentials: 'same-origin', cache: 'no-store' })
                    .then(function(res){ return res.json(); })
                    .then(function(data){
                        items = Array.isArray(data.items) ? data.items : [];
                        render();
                    })
                    .catch(function(){
                        bodyEl.innerHTML = '<div class="notif-empty-state">Unable to load notifications.</div>';
                        countEl.hidden = true;
                    });
            }
            function openModal(){
                overlay.hidden = false;
                requestAnimationFrame(function(){ overlay.classList.add('is-open'); });
                trigger.setAttribute('aria-expanded', 'true');
            }
            function closeModal(){
                overlay.classList.remove('is-open');
                trigger.setAttribute('aria-expanded', 'false');
                setTimeout(function(){ if (!overlay.classList.contains('is-open')) overlay.hidden = true; }, 180);
            }
            trigger.addEventListener('click', function(){
                if (overlay.hidden) openModal(); else closeModal();
            });
            closeBtn.addEventListener('click', closeModal);
            overlay.addEventListener('click', function(e){ if (e.target === overlay) closeModal(); });
            document.addEventListener('keydown', function(e){ if (e.key === 'Escape' && !overlay.hidden) closeModal(); });
            markBtn.addEventListener('click', function(){
                var readMap = {};
                items.forEach(function(item){ readMap[itemKey(item)] = true; });
                setReadMap(readMap);
                render();
            });
            Array.prototype.forEach.call(tabRow.querySelectorAll('.notif-tab'), function(tab){
                tab.addEventListener('click', function(){
                    Array.prototype.forEach.call(tabRow.querySelectorAll('.notif-tab'), function(btn){ btn.classList.remove('active'); });
                    tab.classList.add('active');
                    activeKind = tab.getAttribute('data-kind') || 'all';
                    render();
                });
            });
            fetchNotifications();
            setInterval(fetchNotifications, 30000);
        })();
        </script>
        <?php endif; ?>
