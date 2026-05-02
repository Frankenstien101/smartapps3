<?php
require_once 'config/db.php';
require_once 'includes/auth.php';
require_login();
$user = current_user();
include 'includes/header.php';

$role = $user['role'] ?? '';
$totalItems = (int)$pdo->query('SELECT COUNT(*) AS cnt FROM items')->fetch()['cnt'];
$totalStock = (int)$pdo->query('SELECT COALESCE(SUM(quantity),0) AS total_stock FROM items')->fetch()['total_stock'];
$lowStockItems = [];
$outStockItems = [];

$stmtGeneralAlerts = $pdo->query("SELECT item_name, quantity FROM items WHERE COALESCE(category,'') NOT IN ('sfa','laptop','system_unit','monitor','ups','printer','scanner') ORDER BY item_name ASC");
foreach ($stmtGeneralAlerts->fetchAll() as $row) {
    $qty = (int)$row['quantity'];
    $entry = [
        'name' => (string)$row['item_name'],
        'qty' => $qty,
        'group' => 'General Item',
    ];
    if ($qty <= 0) {
        $outStockItems[] = $entry;
    } elseif ($qty <= 5) {
        $lowStockItems[] = $entry;
    }
}

$serializedCategories = ['sfa','laptop','system_unit','monitor','ups','printer','scanner'];
$serializedAvailableTotal = (int)$pdo->query("SELECT COALESCE(SUM(CASE WHEN quantity > 0 THEN quantity ELSE 0 END),0) AS total FROM items WHERE category IN ('sfa','laptop','system_unit','monitor','ups','printer','scanner')")->fetch()['total'];
$generalStock = max(0, $totalStock - $serializedAvailableTotal);
$generalLineCount = (int)$pdo->query("SELECT COUNT(*) AS cnt FROM items WHERE COALESCE(category,'') NOT IN ('sfa','laptop','system_unit','monitor','ups','printer','scanner')")->fetch()['cnt'];
$generalItems = $pdo->query("SELECT item_name, quantity FROM items WHERE COALESCE(category,'') NOT IN ('sfa','laptop','system_unit','monitor','ups','printer','scanner') ORDER BY item_name ASC")->fetchAll();

$categoryLabels = [
    'sfa' => 'SFA Device',
    'laptop' => 'Laptop',
    'system_unit' => 'System Unit',
    'monitor' => 'Monitor',
    'ups' => 'UPS',
    'printer' => 'Printer',
    'scanner' => 'Scanner',
];

$serializedSummary = array_fill_keys($serializedCategories, ['lines' => 0, 'available' => 0]);
$stmtSerialized = $pdo->query("SELECT category, COUNT(*) AS line_count, COALESCE(SUM(CASE WHEN quantity > 0 THEN quantity ELSE 0 END),0) AS available_count FROM items WHERE category IN ('sfa','laptop','system_unit','monitor','ups','printer','scanner') GROUP BY category");
foreach ($stmtSerialized->fetchAll() as $row) {
    $cat = strtolower((string)$row['category']);
    if (isset($serializedSummary[$cat])) {
        $lines = (int)$row['line_count'];
        $available = (int)$row['available_count'];
        $serializedSummary[$cat] = [
            'lines' => $lines,
            'available' => $available,
        ];

        if ($lines > 0) {
            $entry = [
                'name' => $categoryLabels[$cat] ?? ucfirst(str_replace('_', ' ', $cat)),
                'qty' => $available,
                'group' => 'Serialized Device',
            ];

            if ($available <= 0) {
                $outStockItems[] = $entry;
            } elseif ($available <= 5) {
                $lowStockItems[] = $entry;
            }
        }
    }
}

$lowStock = count($lowStockItems);
$outStock = count($outStockItems);

$pendingBySite = $pdo->query("SELECT site, COUNT(*) AS cnt FROM stock_transactions WHERE transaction_type='out' AND receive_status IN ('pending','to_deliver') GROUP BY site ORDER BY site")->fetchAll();
$siteCount = count($pendingBySite);
$myPending = 0;
$myReceived = 0;
$recentLogs = [];
$userStockView = [];
$activeSite = current_user_site();
$userSites = current_user_sites();

if ($role === 'user') {
    $requestedName = $user['full_name'] ?? '';
    $requestedUsername = $user['username'] ?? '';
    $site = $activeSite;

    if ($site !== '') {
        $stmt = $pdo->prepare("SELECT COUNT(*) AS cnt FROM stock_transactions WHERE transaction_type='out' AND site=? AND receive_status IN ('pending','to_deliver')");
        $stmt->execute([$site]);
        $myPending = (int)$stmt->fetch()['cnt'];

        $stmt = $pdo->prepare("SELECT COUNT(*) AS cnt FROM stock_transactions WHERE transaction_type='out' AND site=? AND receive_status='received'");
        $stmt->execute([$site]);
        $myReceived = (int)$stmt->fetch()['cnt'];
    }

    $stmt = $pdo->prepare("SELECT TOP 15 t.transaction_date, i.item_name, t.serial_number, t.quantity, t.site, t.receive_status, t.requested_by, COALESCE(i.quantity,0) AS stock_left
        FROM stock_transactions t
        JOIN items i ON t.item_id = i.id
        WHERE t.transaction_type='out' AND (t.requested_by = ? OR t.requested_by = ? OR t.site = ?)
        ORDER BY t.transaction_date DESC");
    $stmt->execute([$requestedName, $requestedUsername, $site]);
    $recentLogs = $stmt->fetchAll();

    $userStockView = $pdo->query("SELECT TOP 20 item_name, COALESCE(SUM(quantity),0) AS quantity
        FROM items
        WHERE COALESCE(quantity,0) > 0
        GROUP BY item_name
        ORDER BY quantity DESC, item_name ASC")->fetchAll();
} else {
    $recentLogs = $pdo->query("SELECT TOP 15 t.*, i.item_name, u.full_name AS input_by_name
        FROM stock_transactions t
        JOIN items i ON t.item_id = i.id
        JOIN users u ON t.processed_by = u.id
        ORDER BY t.transaction_date DESC")->fetchAll();
}
?>
<style>
.dashboard-hero{background:linear-gradient(135deg,#0f1f53 0%,#1d4ed8 52%,#60a5fa 100%);border-radius:28px;padding:28px;color:#fff;box-shadow:0 20px 45px rgba(37,99,235,.16);display:flex;justify-content:space-between;gap:18px;align-items:flex-start;flex-wrap:wrap;margin-bottom:18px}
.dashboard-hero h2{margin:10px 0 8px;font-size:clamp(34px,4vw,52px);line-height:1.05;color:#fff}
.dashboard-hero p{margin:0;color:rgba(255,255,255,.88);max-width:760px}
.dashboard-pill{display:inline-flex;align-items:center;padding:8px 12px;border-radius:999px;background:rgba(255,255,255,.14);font-size:12px;font-weight:700;letter-spacing:.08em;text-transform:uppercase}
.dashboard-hero-stats{display:grid;grid-template-columns:repeat(2,minmax(150px,1fr));gap:12px;min-width:300px}
.dashboard-hero-stat{background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.18);border-radius:22px;padding:18px}
.dashboard-hero-stat strong{display:block;font-size:38px;line-height:1;margin-bottom:6px}
.dashboard-hero-stat span{font-size:13px;color:rgba(255,255,255,.82)}
.dashboard-kpi-grid{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:14px;margin-bottom:18px}
.dashboard-kpi-card{background:#fff;border:1px solid #dbe7f8;border-radius:24px;padding:20px;box-shadow:0 12px 28px rgba(15,23,42,.05)}
.dashboard-kpi-card h4{margin:0 0 10px;font-size:12px;letter-spacing:.12em;text-transform:uppercase;color:#64748b}.dashboard-kpi-value{font-size:42px;line-height:1;font-weight:800;color:#0f172a}.dashboard-kpi-text{margin-top:8px;color:#64748b;font-size:14px}
.dashboard-kpi-card.warn{border-color:#fed7aa;background:linear-gradient(180deg,#fff 0%,#fff7ed 100%)}
.dashboard-kpi-card.danger{border-color:#fecaca;background:linear-gradient(180deg,#fff 0%,#fff1f2 100%)}
.dashboard-serial-card,.dashboard-site-card,.dashboard-table-card{background:#fff;border:1px solid #dbe7f8;border-radius:24px;padding:20px;box-shadow:0 12px 28px rgba(15,23,42,.05);margin-bottom:18px}
.dashboard-section-head{display:flex;justify-content:space-between;gap:12px;align-items:flex-start;flex-wrap:wrap;margin-bottom:14px}
.dashboard-section-head h3{margin:0;color:#0f172a;font-size:28px}
.dashboard-section-head p{margin:6px 0 0;color:#64748b;max-width:760px}
.dashboard-serial-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}
.dashboard-serial-item{border:1px solid #e6eef8;border-radius:20px;padding:16px;background:linear-gradient(180deg,#fff 0%,#f8fbff 100%)}
.dashboard-serial-item .chip{display:inline-flex;border-radius:999px;padding:5px 10px;background:#eaf2ff;color:#1d4ed8;font-size:11px;font-weight:700;margin-bottom:10px}
.dashboard-serial-item strong{display:block;font-size:30px;line-height:1;color:#0f172a}
.dashboard-serial-item span{display:block;margin-top:8px;color:#64748b;font-size:13px}
.dashboard-split{display:grid;grid-template-columns:1.25fr .95fr;gap:16px;margin-bottom:18px}
.dashboard-site-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
.dashboard-site-item{border:1px solid #e6eef8;border-radius:20px;padding:16px;background:linear-gradient(180deg,#fff 0%,#f8fbff 100%)}
.dashboard-site-item strong{display:block;font-size:30px;line-height:1;color:#0f172a}
.dashboard-site-item span{display:block;margin-top:8px;color:#64748b;font-size:13px}
.dashboard-table-card .table-wrap{margin:0;border:none;box-shadow:none;background:transparent;padding:0}.dashboard-table-card h3{margin:0 0 6px;color:#0f172a;font-size:28px}.dashboard-table-card p{margin:0 0 14px;color:#64748b}
.dashboard-recent-wrap{max-height:460px;overflow-y:auto;overflow-x:auto;border:1px solid #e6eef8;border-radius:18px;background:#fff}
.dashboard-recent-wrap table{margin:0}
.dashboard-recent-wrap thead th{position:sticky;top:0;z-index:2;background:#f8fbff;box-shadow:0 1px 0 #dbe7f8}
.dashboard-recent-wrap::-webkit-scrollbar{width:10px;height:10px}
.dashboard-recent-wrap::-webkit-scrollbar-thumb{background:#cbd5e1;border-radius:999px}
.dashboard-recent-wrap::-webkit-scrollbar-track{background:transparent}

.dashboard-kpi-card.clickable{cursor:pointer;transition:transform .15s ease, box-shadow .15s ease}
.dashboard-kpi-card.clickable:hover{transform:translateY(-2px);box-shadow:0 16px 32px rgba(15,23,42,.08)}
.stock-alert-list{display:grid;gap:10px;margin-top:12px}
.stock-alert-item{border:1px solid #e6eef8;border-radius:16px;padding:12px 14px;background:#f8fbff;display:flex;justify-content:space-between;gap:16px;align-items:center}
.stock-alert-item strong{color:#0f172a;font-size:15px}
.stock-alert-item span{color:#64748b;font-size:13px}
.stock-alert-empty{padding:14px;border:1px dashed #cbd5e1;border-radius:14px;color:#64748b;background:#fff}
.dashboard-modal-overlay{position:fixed;inset:0;background:rgba(15,23,42,.45);display:none;align-items:center;justify-content:center;z-index:9999;padding:20px}
.dashboard-modal-overlay.open{display:flex}
.dashboard-modal-card{width:min(640px,100%);max-height:80vh;overflow:auto;background:#fff;border-radius:24px;padding:20px;box-shadow:0 24px 60px rgba(15,23,42,.22)}
.dashboard-modal-head{display:flex;justify-content:space-between;gap:12px;align-items:center;margin-bottom:6px}
.dashboard-modal-head h3{margin:0;color:#0f172a;font-size:26px}
.dashboard-modal-close{border:none;background:#e2e8f0;color:#0f172a;border-radius:999px;width:38px;height:38px;font-size:22px;cursor:pointer}
.dashboard-modal-desc{margin:0 0 8px;color:#64748b}
@media (max-width:1200px){.dashboard-kpi-grid{grid-template-columns:repeat(3,minmax(0,1fr))}.dashboard-serial-grid{grid-template-columns:repeat(3,minmax(0,1fr))}.dashboard-split{grid-template-columns:1fr}.dashboard-site-grid{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media (max-width:900px){.dashboard-hero-stats,.dashboard-kpi-grid,.dashboard-serial-grid,.dashboard-site-grid{grid-template-columns:1fr}}
</style>

<?php if (in_array($role, ['finance','admin'], true)): ?>
<section class="dashboard-hero">
    <div>
        <span class="dashboard-pill">Operations overview</span>
        <h2>Inventory control at a glance</h2>

    </div>
    <div class="dashboard-hero-stats">
        <div class="dashboard-hero-stat"><strong><?= $totalStock ?></strong><span>Total units ready</span></div>
        <div class="dashboard-hero-stat"><strong><?= $siteCount ?></strong><span>Sites with pending demand</span></div>
    </div>
</section>

<section class="dashboard-kpi-grid">
    <div class="dashboard-kpi-card"><h4>Total Items</h4><div class="dashboard-kpi-value"><?= $totalItems ?></div><div class="dashboard-kpi-text">All registered asset lines.</div></div>
    <div class="dashboard-kpi-card"><h4>Available Stock</h4><div class="dashboard-kpi-value"><?= $totalStock ?></div><div class="dashboard-kpi-text">Combined stock of general items and serialized devices.</div></div>
    <div class="dashboard-kpi-card"><h4>General Item Stock</h4><div class="dashboard-kpi-value"><?= $generalStock ?></div><div class="dashboard-kpi-text">Non-serialized items ready for inventory release.</div></div>
    <div class="dashboard-kpi-card"><h4>Serialized Stock</h4><div class="dashboard-kpi-value"><?= $serializedAvailableTotal ?></div><div class="dashboard-kpi-text">Serial-tracked devices ready for dispatch.</div></div>
    <button type="button" class="dashboard-kpi-card warn clickable" data-stock-modal="low"><h4>Low Stock</h4><div class="dashboard-kpi-value"><?= $lowStock ?></div><div class="dashboard-kpi-text">Needs replenishment soon. Click to view items.</div></button>
    <button type="button" class="dashboard-kpi-card danger clickable" data-stock-modal="out"><h4>Out of Stock</h4><div class="dashboard-kpi-value"><?= $outStock ?></div><div class="dashboard-kpi-text">Requires urgent action. Click to view items.</div></button>
</section>

<div class="dashboard-split">
    <section class="dashboard-serial-card">
        <div class="dashboard-section-head">
            <div>
                <h3>Serialized device stock left</h3>
                <p>Breakdown of the serialized stock shown above. This helps explain the total available stock on the dashboard.</p>
            </div>
        </div>
        <div class="dashboard-serial-grid">
            <?php foreach ($serializedCategories as $category): $summary = $serializedSummary[$category]; ?>
                <div class="dashboard-serial-item">
                    <span class="chip"><?= htmlspecialchars($categoryLabels[$category]) ?></span>
                    <strong><?= (int)$summary['available'] ?></strong>
                    <span><?= (int)$summary['lines'] ?> asset line(s) registered</span>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="dashboard-site-card">
        <div class="dashboard-section-head">
            <div>
                <h3>General item summary</h3>
                <p>Quick view of non-serialized items handled through Inventory Release.</p>
            </div>
        </div>
        <div class="dashboard-serial-grid">
            <?php if (!$generalItems): ?>
                <div class="dashboard-serial-item">
                    <span class="chip">General</span>
                    <strong>0</strong>
                    <span>No general items registered</span>
                </div>
            <?php else: foreach ($generalItems as $generalItem): ?>
                <div class="dashboard-serial-item">
                    <span class="chip"><?= htmlspecialchars($generalItem['item_name']) ?></span>
                    <strong><?= (int)$generalItem['quantity'] ?></strong>
                    <span>stock available</span>
                </div>
            <?php endforeach; endif; ?>
        </div>
    </section>
</div>

<div class="dashboard-split">
    <section class="dashboard-site-card">
        <div class="dashboard-section-head">
            <div>
                <h3>Pending requests per site</h3>
                <p>Quick view of sites that still have pending or to-deliver requests.</p>
            </div>
        </div>
        <div class="dashboard-site-grid">
            <?php if (!$pendingBySite): ?>
                <div class="dashboard-site-item"><strong>0</strong><span>No pending site requests.</span></div>
            <?php else: foreach ($pendingBySite as $row): ?>
                <div class="dashboard-site-item"><span class="chip"><?= htmlspecialchars($row['site'] ?: 'N/A') ?></span><strong><?= (int)$row['cnt'] ?></strong><span>pending request(s)</span></div>
            <?php endforeach; endif; ?>
        </div>
    </section>
</div>

<section class="dashboard-table-card">
    <h3>Recent transactions</h3>
    <p>Latest stock movement across inventory release, asset dispatch, and finance request activity.</p>
    <div class="table-wrap dashboard-recent-wrap">
        <table>
            <thead>
                <tr>
                    <th>Date</th><th>Item</th><th>Type</th><th>Qty</th><th>Site</th><th>Receive Status</th><th>Requested By</th><th>Processed By</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($recentLogs as $log): ?>
                <tr>
                    <td><?= htmlspecialchars($log['transaction_date']) ?></td>
                    <td><?php $itemDisplay = $log['item_name'] ?? ''; if (!empty($log['serial_number']) && stripos($itemDisplay, (string)$log['serial_number']) === false) { $itemDisplay .= ' - ' . $log['serial_number']; } ?><?= htmlspecialchars($itemDisplay) ?></td>
                    <td><?= htmlspecialchars(strtoupper($log['transaction_type'])) ?></td>
                    <td><?= (int)$log['quantity'] ?></td>
                    <td><?= htmlspecialchars($log['site'] ?: '-') ?></td>
                    <td><?php $displayStatus = ($log['receive_status'] ?? ''); ?><span class="status-badge <?= $displayStatus === 'received' ? 'status-received' : ($displayStatus === 'pending' ? 'status-pending' : ($displayStatus === 'to_deliver' ? 'status-to-deliver' : 'status-neutral')) ?>"><?= htmlspecialchars($displayStatus === 'to_deliver' ? 'To Deliver' : ucfirst($displayStatus ?: '-')) ?></span></td>
                    <td><?= htmlspecialchars($log['requested_by'] ?: '-') ?></td>
                    <td><?= htmlspecialchars($log['input_by_name']) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<div class="dashboard-modal-overlay" id="stockAlertModal" aria-hidden="true">
    <div class="dashboard-modal-card" role="dialog" aria-modal="true" aria-labelledby="stockAlertTitle">
        <div class="dashboard-modal-head">
            <div>
                <h3 id="stockAlertTitle">Stock alerts</h3>
                <p class="dashboard-modal-desc" id="stockAlertDesc">Click a dashboard card to view stock alerts.</p>
            </div>
            <button type="button" class="dashboard-modal-close" id="stockAlertClose" aria-label="Close">&times;</button>
        </div>
        <div class="stock-alert-list" id="stockAlertList"></div>
    </div>
</div>
<script>
(function(){
    const stockData = {
        low: {title: 'Low Stock Items', desc: 'These items still have stock, but they are already running low.', items: <?= json_encode($lowStockItems, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT) ?>},
        out: {title: 'Out of Stock Items', desc: 'These items currently have no available stock left.', items: <?= json_encode($outStockItems, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT) ?>}
    };
    const modal = document.getElementById('stockAlertModal');
    if (!modal) return;
    const title = document.getElementById('stockAlertTitle');
    const desc = document.getElementById('stockAlertDesc');
    const list = document.getElementById('stockAlertList');
    const closeBtn = document.getElementById('stockAlertClose');

    function renderItems(kind){
        const payload = stockData[kind] || stockData.low;
        title.textContent = payload.title;
        desc.textContent = payload.desc;
        if (!payload.items || !payload.items.length) {
            list.innerHTML = '<div class="stock-alert-empty">No items in this list right now.</div>';
            return;
        }
        list.innerHTML = payload.items.map(function(item){
            const label = item.group ? '<span>'+item.group+'</span>' : '';
            return '<div class="stock-alert-item"><div><strong>'+item.name+'</strong>'+label+'</div><div><strong>'+item.qty+'</strong><span> stock left</span></div></div>';
        }).join('');
    }
    document.querySelectorAll('[data-stock-modal]').forEach(function(btn){
        btn.addEventListener('click', function(){
            renderItems(btn.getAttribute('data-stock-modal'));
            modal.classList.add('open');
            modal.setAttribute('aria-hidden','false');
        });
    });
    function closeModal(){
        modal.classList.remove('open');
        modal.setAttribute('aria-hidden','true');
    }
    closeBtn.addEventListener('click', closeModal);
    modal.addEventListener('click', function(e){ if (e.target === modal) closeModal(); });
    document.addEventListener('keydown', function(e){ if (e.key === 'Escape' && modal.classList.contains('open')) closeModal(); });
})();
</script>

<?php else: ?>
<div class="mini-grid">
    <div class="metric-box"><span class="site-pill"><?= htmlspecialchars($activeSite ?: 'No Site') ?></span><strong><?= (int)$myPending ?></strong>Pending Receive</div>
    <div class="metric-box"><span class="site-pill"><?= htmlspecialchars($activeSite ?: 'No Site') ?></span><strong><?= (int)$myReceived ?></strong>Received</div>
    <div class="metric-box"><span class="site-pill">Finance Stock</span><strong><?= (int)$totalStock ?></strong>Available Total</div>
</div>
<div class="mini-grid">
    <?php foreach ($serializedCategories as $category): ?>
        <div class="metric-box"><span class="site-pill"><?= htmlspecialchars($categoryLabels[$category]) ?> Stock Left</span><strong><?= (int)$serializedSummary[$category]['available'] ?></strong>serial devices available</div>
    <?php endforeach; ?>
</div>

<h2>My Requests</h2>
<div class="table-wrap dashboard-user-table-wrap">
<table>
    <thead>
        <tr>
            <th>Date</th><th>Item</th><th>Qty</th><th>Site</th><th>Receive Status</th><th>Stock Left</th>
        </tr>
    </thead>
    <tbody>
        <?php if (!$recentLogs): ?>
            <tr><td colspan="6" class="empty-state">No requests found for your account/site yet.</td></tr>
        <?php else: foreach ($recentLogs as $log): ?>
        <tr>
            <td><?= htmlspecialchars($log['transaction_date']) ?></td>
            <td><?php $itemDisplay = $log['item_name'] ?? ''; if (!empty($log['serial_number']) && stripos($itemDisplay, (string)$log['serial_number']) === false) { $itemDisplay .= ' - ' . $log['serial_number']; } ?><?= htmlspecialchars($itemDisplay) ?></td>
            <td><?= (int)$log['quantity'] ?></td>
            <td><?= htmlspecialchars($log['site'] ?: '-') ?></td>
            <td><?php $displayStatus = ($log['receive_status'] ?? ''); ?><span class="status-badge <?= $displayStatus === 'received' ? 'status-received' : ($displayStatus === 'pending' ? 'status-pending' : ($displayStatus === 'to_deliver' ? 'status-to-deliver' : 'status-neutral')) ?>"><?= htmlspecialchars($displayStatus === 'to_deliver' ? 'To Deliver' : ucfirst($displayStatus ?: '-')) ?></span></td>
            <td><?= (int)$log['stock_left'] ?></td>
        </tr>
        <?php endforeach; endif; ?>
    </tbody>
</table>
</div>
<div class="dashboard-user-mobile-list">
    <?php if (!$recentLogs): ?>
        <div class="dashboard-mobile-card"><div class="empty-state">No requests found for your account/site yet.</div></div>
    <?php else: foreach ($recentLogs as $log): ?>
        <?php $displayStatus = ($log['receive_status'] ?? ''); ?>
        <div class="dashboard-mobile-card">
            <div class="dashboard-mobile-head">
                <div class="dashboard-mobile-title"><?= htmlspecialchars($log['item_name']) ?></div>
                <span class="status-badge <?= $displayStatus === 'received' ? 'status-received' : ($displayStatus === 'pending' ? 'status-pending' : ($displayStatus === 'to_deliver' ? 'status-to-deliver' : 'status-neutral')) ?>"><?= htmlspecialchars($displayStatus === 'to_deliver' ? 'To Deliver' : ucfirst($displayStatus ?: '-')) ?></span>
            </div>
            <div class="dashboard-mobile-grid">
                <div><strong>Date</strong><span><?= htmlspecialchars($log['transaction_date']) ?></span></div>
                <div><strong>Qty</strong><span><?= (int)$log['quantity'] ?></span></div>
                <div><strong>Site</strong><span><?= htmlspecialchars($log['site'] ?: '-') ?></span></div>
                <div><strong>Stock Left</strong><span><?= (int)$log['stock_left'] ?></span></div>
            </div>
        </div>
    <?php endforeach; endif; ?>
</div>

<h2>Available Stock</h2>
<div class="table-wrap dashboard-stock-table-wrap">
<table>
    <thead>
        <tr><th>Item</th><th>Stock Left</th></tr>
    </thead>
    <tbody>
        <?php foreach ($userStockView as $stock): ?>
        <tr>
            <td><?= htmlspecialchars($stock['item_name']) ?></td>
            <td><?= (int)$stock['quantity'] ?></td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>
</div>
<div class="dashboard-stock-mobile-list">
    <?php foreach ($userStockView as $stock): ?>
        <div class="dashboard-stock-mobile-item">
            <div><?= htmlspecialchars($stock['item_name']) ?></div>
            <strong><?= (int)$stock['quantity'] ?></strong>
        </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<style>
.dashboard-user-mobile-list,.dashboard-stock-mobile-list{display:none}
.dashboard-mobile-card{background:#fff;border:1px solid #e2e8f0;border-radius:18px;padding:14px;box-shadow:0 8px 24px rgba(15,23,42,.05);margin-bottom:12px}
.dashboard-mobile-head{display:flex;justify-content:space-between;gap:10px;align-items:flex-start;margin-bottom:12px}
.dashboard-mobile-title{font-size:18px;font-weight:800;line-height:1.25}
.dashboard-mobile-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px 12px}
.dashboard-mobile-grid strong{display:block;font-size:12px;letter-spacing:.04em;text-transform:uppercase;color:#64748b;margin-bottom:4px}
.dashboard-mobile-grid span{display:block;color:#0f172a;word-break:break-word}
.dashboard-stock-mobile-item{display:flex;justify-content:space-between;align-items:center;gap:12px;background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:12px 14px;box-shadow:0 8px 24px rgba(15,23,42,.04);margin-bottom:10px}
.dashboard-stock-mobile-item strong{font-size:20px}
@media (max-width: 980px){
  body.phone-view .dashboard-user-table-wrap,
  body.phone-view .dashboard-stock-table-wrap{display:none !important}
  body.phone-view .dashboard-user-mobile-list,
  body.phone-view .dashboard-stock-mobile-list{display:block !important}
}
@media (max-width: 640px){
  .dashboard-mobile-grid{grid-template-columns:1fr}
}
</style>

<?php include 'includes/footer.php'; ?>
