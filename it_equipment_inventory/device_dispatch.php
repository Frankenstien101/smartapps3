<?php
require_once 'config/db.php';
require_once 'includes/auth.php';
require_login();

$user = current_user();
$userSites = current_user_sites();
$activeSite = current_user_site();
$role = $user['role'] ?? 'user';
$message = '';
$error = '';
$sites = ['DVO','KOR','BXU','CDO','OZA','ZAM'];

$requesters = $pdo->query("SELECT full_name, username, site FROM users WHERE role <> 'admin' ORDER BY full_name ASC, username ASC")->fetchAll();
$assetCategories = ['sfa','laptop','system_unit','monitor','ups','printer','scanner'];
$categorySql = "'" . implode("','", $assetCategories) . "'";
$devices = $pdo->query("SELECT id, item_name, category, brand, model, serial_number, quantity
    FROM items
    WHERE category IN ($categorySql) AND quantity > 0
    ORDER BY CASE category
        WHEN 'sfa' THEN 1
        WHEN 'laptop' THEN 2
        WHEN 'system_unit' THEN 3
        WHEN 'monitor' THEN 4
        WHEN 'ups' THEN 5
        WHEN 'printer' THEN 6
        WHEN 'scanner' THEN 7
        ELSE 99
    END, brand, model, serial_number")->fetchAll();
$stockSummary = $pdo->query("SELECT category, COUNT(*) AS unit_count FROM items WHERE category IN ($categorySql) AND quantity > 0 GROUP BY category ORDER BY category")->fetchAll(PDO::FETCH_KEY_PAIR);
$categoryLabels = ['sfa' => 'SFA Device', 'laptop' => 'Laptop', 'system_unit' => 'System Unit', 'monitor' => 'Monitor', 'ups' => 'UPS', 'printer' => 'Printer', 'scanner' => 'Scanner'];

$categoryRepresentatives = [];
foreach ($devices as $deviceRow) {
    $cat = strtolower((string)($deviceRow['category'] ?? ''));
    if ($cat !== '' && !isset($categoryRepresentatives[$cat])) {
        $categoryRepresentatives[$cat] = (int)$deviceRow['id'];
    }
}

$availableCategories = [];
foreach ($assetCategories as $assetType) {
    if ((int)($stockSummary[$assetType] ?? 0) > 0) {
        $availableCategories[] = $assetType;
    }
}

$postedItemId = (int)($_POST['item_id'] ?? 0);
$postedItemIds = array_map('intval', $_POST['device_ids'] ?? []);
$postedCategory = trim((string)($_POST['asset_category'] ?? ''));
$postedQuantity = max(1, (int)($_POST['request_qty'] ?? 1));
$postedRequestedBy = trim($_POST['requested_by'] ?? (($role === 'user') ? ($user['full_name'] ?? ($user['username'] ?? '')) : ''));
$defaultDispatchSite = in_array($activeSite, $sites, true)
    ? $activeSite
    : (!empty($userSites) ? (string)$userSites[0] : '');
$postedSite = trim((string)($_POST['site'] ?? ($_POST['site_hidden'] ?? $defaultDispatchSite)));
$postedAllowSiteOverride = false;
$postedReason = trim($_POST['request_reason'] ?? '');
$postedRemarks = trim($_POST['remarks'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['dispatch_device'])) {
    $requestedBy = $postedRequestedBy;
    $site = $postedSite;
    $requestReason = $postedReason;
    $remarks = $postedRemarks;

    if ($role === 'user') {
        $requestedCategory = strtolower($postedCategory);
        $requestedQty = $postedQuantity;

        if (!in_array($requestedCategory, $assetCategories, true) || !isset($categoryRepresentatives[$requestedCategory])) {
            $error = 'Please choose a valid device type.';
        } elseif ($requestedBy === '' || $site === '' || $requestReason === '') {
            $error = 'Please complete all required asset request details.';
        } elseif ($requestedQty < 1) {
            $error = 'Requested quantity must be at least 1.';
        } elseif ($requestedQty > (int)($stockSummary[$requestedCategory] ?? 0)) {
            $error = 'Requested quantity is more than the currently available stock for this device type.';
        } else {
            $representativeItemId = (int)$categoryRepresentatives[$requestedCategory];
            $pdo->beginTransaction();
            try {
                $insert = $pdo->prepare("INSERT INTO stock_transactions (
                    item_id, transaction_type, quantity, requested_by, processed_by, transaction_date, remarks,
                    brand, model, serial_number, site, receive_status, request_reason
                ) VALUES (?, 'out', 1, ?, ?, GETDATE(), ?, NULL, NULL, NULL, ?, 'pending', ?)");

                for ($i = 0; $i < $requestedQty; $i++) {
                    $insert->execute([
                        $representativeItemId,
                        $requestedBy,
                        $user['id'],
                        $remarks,
                        $site,
                        $requestReason,
                    ]);
                }

                $pdo->commit();
                header('Location: device_dispatch.php?status=sent&count=' . $requestedQty);
                exit;
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error = 'Request failed: ' . $e->getMessage();
            }
        }
    } else {
        $selectedItemIds = array_values(array_filter($postedItemIds));

        if (empty($selectedItemIds) || $requestedBy === '' || $site === '' || $requestReason === '') {
            $error = 'Please complete all required asset dispatch details and select at least one device.';
        } else {
            $placeholders = implode(',', array_fill(0, count($selectedItemIds), '?'));
            $stmt = $pdo->prepare("SELECT * FROM items WHERE id IN ($placeholders) AND category IN ($categorySql) ORDER BY id ASC");
            $stmt->execute($selectedItemIds);
            $selectedItems = $stmt->fetchAll();

            if (count($selectedItems) !== count($selectedItemIds)) {
                $error = 'One or more selected devices are invalid.';
            } else {
                foreach ($selectedItems as $selectedItem) {
                    if ((int)$selectedItem['quantity'] <= 0) {
                        $error = 'One or more selected devices are no longer available for dispatch.';
                        break;
                    }
                }
            }

            if ($error === '') {
                $pdo->beginTransaction();
                try {
                    $up = $pdo->prepare('UPDATE items SET quantity = quantity - 1 WHERE id = ? AND quantity > 0');
                    $log = $pdo->prepare("INSERT INTO stock_transactions (
                        item_id, transaction_type, quantity, requested_by, processed_by, transaction_date, remarks,
                        brand, model, serial_number, site, receive_status, request_reason
                    ) VALUES (?, 'out', 1, ?, ?, GETDATE(), ?, ?, ?, ?, ?, 'pending', ?)");

                    foreach ($selectedItems as $item) {
                        $up->execute([(int)$item['id']]);
                        if ($up->rowCount() < 1) {
                            throw new Exception('A selected device became unavailable during dispatch.');
                        }
                        $log->execute([
                            (int)$item['id'],
                            $requestedBy,
                            $user['id'],
                            $remarks,
                            $item['brand'],
                            $item['model'],
                            $item['serial_number'],
                            $site,
                            $requestReason,
                        ]);
                    }

                    $pdo->commit();
                    header('Location: device_dispatch.php?status=sent&count=' . count($selectedItems));
                    exit;
                } catch (Exception $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $error = 'Dispatch failed: ' . $e->getMessage();
                }
            }
        }
    }
}

$status = $_GET['status'] ?? '';
$highlightCount = ($status === 'sent') ? max(1, (int)($_GET['count'] ?? 1)) : 0;
if ($role === 'user') {
    $stmt = $pdo->prepare("SELECT TOP 20 t.transaction_date, i.item_name, i.category, t.quantity, t.site, t.requested_by, t.receive_status, t.brand, t.model, t.serial_number, t.request_reason
        FROM stock_transactions t
        JOIN items i ON t.item_id = i.id
        WHERE t.transaction_type = 'out' AND i.category IN ($categorySql) AND (t.requested_by = ? OR t.site = ?)
        ORDER BY t.transaction_date DESC");
    $stmt->execute([$user['full_name'] ?? '', $activeSite]);
    $recentDispatches = $stmt->fetchAll();
} else {
    $recentDispatches = $pdo->query("SELECT TOP 20 t.transaction_date, i.item_name, i.category, t.quantity, t.site, t.requested_by, t.receive_status, t.brand, t.model, t.serial_number, t.request_reason
        FROM stock_transactions t
        JOIN items i ON t.item_id = i.id
        WHERE t.transaction_type = 'out' AND i.category IN ($categorySql)
        ORDER BY t.transaction_date DESC")->fetchAll();
}

include 'includes/header.php';
?>
<style>
.site-sync-wrap{display:flex;flex-direction:column;gap:8px}
.site-override-toggle{justify-content:space-between;font-size:12px;color:#64748b}
.site-override-toggle input{margin-right:8px}
.site-locked{background:#f8fafc;color:#334155;cursor:not-allowed}
.asset-dispatch-layout{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:18px;align-items:start}
.asset-dispatch-panel,.available-serial-card{min-width:0}
.available-serial-card .serial-devices-scroll{border-radius:14px;overflow:auto}
.available-serial-card .serial-devices-scroll table thead th{position:sticky;top:0;background:#f3f7ff;z-index:2}
.available-serial-card table{margin:0}
.available-serial-card tbody tr:last-child td{border-bottom:0}
.request-qty-hint{margin-top:8px;color:#64748b;font-size:13px}
.request-qty-inline{display:grid;grid-template-columns:minmax(0,1fr) 150px;gap:14px}
.request-type-card{border:1px solid #d7e1f4;border-radius:16px;background:#f8fbff;padding:12px 14px;margin-bottom:14px}
.request-type-summary{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap}
.device-picker-item.hidden{display:none!important}
.device-picker-launch{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:14px 16px;border:1px solid #d7e1f4;border-radius:16px;background:#f8fbff;margin-bottom:12px}
.device-picker-launch .small{margin:0;color:#64748b}
.device-picker-summary{display:flex;gap:8px;flex-wrap:wrap}
.device-picker-chip{display:inline-flex;align-items:center;padding:6px 10px;border-radius:999px;background:#e8f0ff;color:#1e3a8a;font-size:12px;font-weight:600}
.modal-backdrop-lite{position:fixed;inset:0;background:rgba(15,23,42,.55);display:none;align-items:center;justify-content:center;padding:24px;z-index:2000}
.modal-backdrop-lite.show{display:flex}
.modal-card-lite{width:min(1100px,96vw);max-height:88vh;background:#fff;border-radius:18px;box-shadow:0 20px 60px rgba(2,8,23,.25);display:flex;flex-direction:column;overflow:hidden}
.modal-card-lite .modal-head{display:flex;align-items:center;justify-content:space-between;gap:16px;padding:18px 22px;border-bottom:1px solid #e5e7eb}
.modal-card-lite .modal-body{padding:18px 22px;overflow:auto}
.modal-card-lite .modal-foot{display:flex;justify-content:flex-end;gap:10px;padding:16px 22px;border-top:1px solid #e5e7eb;background:#f8fafc}
.modal-close-btn{border:0;background:#e2e8f0;color:#0f172a;border-radius:10px;padding:8px 12px;cursor:pointer}
@media (max-width:1100px){.asset-dispatch-layout{grid-template-columns:1fr}}
@media (max-width:700px){.request-qty-inline{grid-template-columns:1fr}.modal-backdrop-lite{padding:10px}.modal-card-lite .modal-head,.modal-card-lite .modal-body,.modal-card-lite .modal-foot{padding-left:14px;padding-right:14px}}
.recent-row-highlight{animation:dispatchRowGlow 3.2s ease 1;background:#fff9db!important}.recent-row-highlight td{background:#fff9db!important}#dispatchSuccessBanner{scroll-margin-top:20px}@keyframes dispatchRowGlow{0%{background:#dbeafe}40%{background:#fff7cc}100%{background:#fff9db}}
</style>

<section class="page-hero">
    <div class="page-hero-grid">
        <div>
            <span class="hero-kicker"><?= $role === 'user' ? 'Asset Request' : 'Asset Dispatch' ?></span>
            <h1><?= $role === 'user' ? 'Request site devices in one submit' : 'Dispatch serialized devices with control' ?></h1>

        </div>
        <div class="page-hero-side">
            <div class="hero-stat"><span>Requestable types</span><strong><?= count($assetCategories) ?></strong><small>SFA, laptop, system unit, monitor, UPS, printer, and scanner.</small></div>
            <div class="hero-stat"><span>Available serial stock</span><strong><?= array_sum(array_map('intval', $stockSummary)) ?></strong><small>Current serialized devices available across listed categories.</small></div>
        </div>
    </div>
</section>
<div class="info-banner"><div class="icon">i</div><div><?= $role === 'user'
        ? 'Choose only the device type you need, set the quantity, and submit once. Finance will assign the exact serial later.'
        : 'Dispatch exact serial devices to a destination site, then monitor the delivery status until the site marks them as received.' ?></div></div>
<?php if ($status === 'sent'): ?><div class="alert alert-success" id="dispatchSuccessBanner"><?= $role === 'user' ? (((int)($_GET['count'] ?? 1) > 1) ? ((int)($_GET['count'] ?? 1) . ' asset request line(s) saved successfully.') : 'Asset request saved successfully.') : (((int)($_GET['count'] ?? 1) > 1) ? ((int)($_GET['count'] ?? 1) . ' assets dispatched successfully.') : 'Asset dispatched successfully.') ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<div class="kpi-strip mini-grid-assets">
    <?php foreach (['sfa','laptop','system_unit','monitor','ups','printer','scanner'] as $assetType): ?>
        <div class="metric-box"><span class="site-pill"><?= htmlspecialchars($categoryLabels[$assetType]) ?> Stock Left</span><strong><?= (int)($stockSummary[$assetType] ?? 0) ?></strong>serial assets available</div>
    <?php endforeach; ?>
</div>

<div class="two-col asset-dispatch-layout">
    <section class="section-shell asset-dispatch-panel">
        <h3><?= $role === 'user' ? 'Request Device' : 'Dispatch Device' ?></h3>
        <form method="POST">
            <?php if ($role === 'user'): ?>
                <div class="request-type-card">
                    <div class="request-type-summary">
                        <div>
                            <strong>Device type only</strong>
                            <div class="small">Finance will assign the exact brand, model, and serial later.</div>
                        </div>
                        <span class="site-pill" id="deviceTypeStockHint">Select a type</span>
                    </div>
                </div>
                <div class="request-qty-inline">
                    <div>
                        <label>Select Device Type</label>
                        <select name="asset_category" id="assetCategorySelect" required>
                            <option value="">-- Choose Device Type --</option>
                            <?php foreach ($assetCategories as $assetType): ?>
                                <?php if ((int)($stockSummary[$assetType] ?? 0) < 1) continue; ?>
                                <option value="<?= htmlspecialchars($assetType) ?>" data-stock="<?= (int)($stockSummary[$assetType] ?? 0) ?>" <?= $postedCategory === $assetType ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($categoryLabels[$assetType] ?? strtoupper($assetType)) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label>Quantity</label>
                        <input type="number" name="request_qty" id="requestQtyInput" min="1" value="<?= (int)$postedQuantity ?>" required>
                    </div>
                </div>
                <div class="request-qty-hint" id="requestQtyHelp">You can request more than 1 item in one submit, based on available stock.</div>
            <?php else: ?>
                <label>Select Device(s)</label>
                <div class="device-picker-launch">
                    <div>
                        <strong>Choose serial devices in a modal</strong>
                        <div class="small">Selected: <span id="selectedDeviceCount">0</span> device(s)</div>
                    </div>
                    <button type="button" class="btn" id="openDevicePicker">Open Device Picker</button>
                </div>
                <div class="device-picker-summary" id="devicePickerSummary"></div>

                <div class="modal-backdrop-lite" id="devicePickerModal" aria-hidden="true">
                    <div class="modal-card-lite">
                        <div class="modal-head">
                            <div>
                                <h3 style="margin:0;">Select Device(s)</h3>
                                <div class="small">Search and check the exact serial devices to dispatch.</div>
                            </div>
                            <button type="button" class="modal-close-btn" id="closeDevicePicker">Close</button>
                        </div>
                        <div class="modal-body">
                            <div class="device-picker-card">
                                <div class="device-picker-toolbar">
                                    <div class="device-picker-search"><input type="text" id="deviceSearch" placeholder="Search type, brand, model, serial, or item" autocomplete="off"></div>
                                    <label class="select-inline"><input type="checkbox" id="selectAllDevices"> Select visible</label>
                                    <button type="button" class="btn btn-secondary" id="clearDevicePicker">Clear all</button>
                                </div>
                                <div class="device-picker-list" id="devicePickerList">
                                    <div class="device-picker-item device-picker-head"><span></span><span>Type</span><span>Brand</span><span>Model</span><span>Serial</span></div>
                                    <?php foreach ($devices as $device): ?>
                                        <?php $searchBlob = strtolower(trim(($device['item_name'] ?? '') . ' ' . ($device['brand'] ?? '') . ' ' . ($device['model'] ?? '') . ' ' . ($device['serial_number'] ?? '') . ' ' . ($categoryLabels[$device['category']] ?? $device['category']))); ?>
                                        <label class="device-picker-item" data-search="<?= htmlspecialchars($searchBlob) ?>">
                                            <input type="checkbox" class="device-check" name="device_ids[]" value="<?= (int)$device['id'] ?>" <?= in_array((int)$device['id'], $postedItemIds, true) ? 'checked' : '' ?>>
                                            <span data-col><?= htmlspecialchars($categoryLabels[$device['category']] ?? strtoupper($device['category'])) ?></span>
                                            <span data-col><?= htmlspecialchars($device['brand'] ?: '-') ?></span>
                                            <span data-col><?= htmlspecialchars($device['model'] ?: '-') ?></span>
                                            <span data-col><?= htmlspecialchars($device['serial_number'] ?: '-') ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                    <div class="device-picker-empty" id="devicePickerEmpty" style="display:none;">No matching devices found.</div>
                                    <?php if (!$devices): ?><div class="device-picker-empty">No serialized devices are available right now.</div><?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <div class="modal-foot">
                            <button type="button" class="btn btn-secondary" id="applyDevicePicker">Done</button>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($role === 'user'): ?>
                <label>Requested By</label>
                <input type="text" name="requested_by" value="<?= htmlspecialchars($postedRequestedBy) ?>" readonly>

                <label>Site</label>
                <input type="text" name="site" value="<?= htmlspecialchars($activeSite) ?>" readonly>
            <?php else: ?>
                <label>Requested By</label>
                <select name="requested_by" id="requestedBySelect" required>
                    <option value="">-- Select User --</option>
                    <?php foreach ($requesters as $requester): ?>
                        <?php $requesterDisplayName = trim((string)($requester['full_name'] ?? '')) !== '' ? trim((string)$requester['full_name']) : trim((string)($requester['username'] ?? '')); ?>
                        <option value="<?= htmlspecialchars($requesterDisplayName) ?>" <?= $postedRequestedBy === $requesterDisplayName ? 'selected' : '' ?>><?= htmlspecialchars($requesterDisplayName) ?></option>
                    <?php endforeach; ?>
                </select>

                <label>Site</label>
                <div class="site-sync-wrap">
                    <input type="hidden" name="site_hidden" id="destinationSiteHidden" value="<?= htmlspecialchars($postedSite) ?>">
                    <select name="site" id="destinationSiteSelect" required>
                        <option value="">-- Select Site --</option>
                        <?php foreach ($sites as $site): ?>
                            <option value="<?= $site ?>" <?= $postedSite === $site ? 'selected' : '' ?>><?= $site ?></option>
                        <?php endforeach; ?>
                    </select>

                </div>
            <?php endif; ?>

            <label>Reason for Request</label>
            <select name="request_reason" required>
                <option value="">-- Select Reason --</option>
                <?php foreach (['New hire / new assignment','Defective device replacement','Old phone for replacement','Lost / damaged device','Additional site need','Other'] as $reason): ?>
                    <option value="<?= htmlspecialchars($reason) ?>" <?= $postedReason === $reason ? 'selected' : '' ?>><?= htmlspecialchars($reason) ?></option>
                <?php endforeach; ?>
            </select>

            <label>Remarks / Asa gamiton</label>
            <textarea name="remarks" placeholder="Example: for new agent onboarding, replacement for defective phone, site operations use"><?= htmlspecialchars($postedRemarks) ?></textarea>

            <button type="submit" name="dispatch_device" class="btn"><?= $role === 'user' ? 'Submit Asset Request' : 'Dispatch Selected Asset(s)' ?></button>
        </form>
    </section>

    <?php if ($role !== 'user'): ?>
    <section class="section-shell available-serial-card">
        <h3>Available Serial Devices</h3>
        <div class="table-wrap serial-devices-scroll" style="box-shadow:none;padding:0;">
            <table>
                <thead><tr><th>Type</th><th>Brand</th><th>Model</th><th>Serial</th></tr></thead>
                <tbody>
                    <?php if (!$devices): ?>
                        <tr><td colspan="4" class="empty-state">No available serialized asset stock.</td></tr>
                    <?php else: foreach ($devices as $device): ?>
                        <tr>
                            <td><?= htmlspecialchars($categoryLabels[$device['category']] ?? strtoupper($device['category'])) ?></td>
                            <td><?= htmlspecialchars($device['brand'] ?: '-') ?></td>
                            <td><?= htmlspecialchars($device['model'] ?: '-') ?></td>
                            <td><?= htmlspecialchars($device['serial_number'] ?: '-') ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </section>
    <?php endif; ?>
</div>

<section class="modern-table-shell">
    <div class="section-shell-head"><div><h3><?= $role === 'user' ? 'My Asset Requests' : 'Recent Asset Dispatch' ?></h3><p><?= $role === 'user' ? 'Track submitted requests and watch the delivery status updated by Finance.' : 'Latest dispatched rows with status updates and destination visibility.' ?></p></div></div>
<div class="table-wrap asset-request-table-wrap">
<table>
    <thead>
        <tr>
            <th>Date</th>
            <th>Type</th>
            <?php if ($role !== 'user'): ?><th>Brand</th><th>Model</th><th>Serial</th><?php else: ?><th>Qty</th><?php endif; ?>
            <th>Site</th>
            <th>Requested By</th>
            <th>Reason</th>
            <th>Delivery Status</th>
        </tr>
    </thead>
    <tbody>
        <?php if (!$recentDispatches): ?>
            <tr><td colspan="<?= $role === 'user' ? '7' : '9' ?>" class="empty-state">No device request records yet.</td></tr>
        <?php else: foreach ($recentDispatches as $rowIndex => $row): ?>
            <?php $statusClass = $row['receive_status'] === 'received' ? 'status-received' : ($row['receive_status'] === 'to_deliver' ? 'status-to-deliver' : 'status-pending'); ?>
            <tr class="<?= ($highlightCount > 0 && $rowIndex < $highlightCount) ? 'recent-row-highlight' : '' ?>">
                <td><?= htmlspecialchars($row['transaction_date']) ?></td>
                <td><?= htmlspecialchars($categoryLabels[$row['category']] ?? strtoupper($row['category'])) ?></td>
                <?php if ($role !== 'user'): ?>
                    <td><?= htmlspecialchars($row['brand'] ?: '-') ?></td>
                    <td><?= htmlspecialchars($row['model'] ?: '-') ?></td>
                    <td><?= htmlspecialchars($row['serial_number'] ?: '-') ?></td>
                <?php else: ?>
                    <td><?= (int)$row['quantity'] ?></td>
                <?php endif; ?>
                <td><?= htmlspecialchars($row['site'] ?: '-') ?></td>
                <td><?= htmlspecialchars($row['requested_by'] ?: '-') ?></td>
                <td><?= htmlspecialchars($row['request_reason'] ?: '-') ?></td>
                <td><span class="status-badge <?= $statusClass ?>"><?= htmlspecialchars($row['receive_status'] === 'to_deliver' ? 'To Deliver' : ucfirst($row['receive_status'])) ?></span></td>
            </tr>
        <?php endforeach; endif; ?>
    </tbody>
</table>
</div>
</section>

<script>
(function(){
  const searchInput=document.getElementById('deviceSearch');
  const picker=document.getElementById('devicePickerList');
  const selectAll=document.getElementById('selectAllDevices');
  const countNode=document.getElementById('selectedDeviceCount');
  const summaryNode=document.getElementById('devicePickerSummary');
  const openModalBtn=document.getElementById('openDevicePicker');
  const closeModalBtn=document.getElementById('closeDevicePicker');
  const applyModalBtn=document.getElementById('applyDevicePicker');
  const clearPickerBtn=document.getElementById('clearDevicePicker');
  const modal=document.getElementById('devicePickerModal');
  const emptyNode=document.getElementById('devicePickerEmpty');
  const requestedBySelect=document.getElementById('requestedBySelect');
  const siteSelect=document.getElementById('destinationSiteSelect');
  const siteHidden=document.getElementById('destinationSiteHidden');
  const categorySelect=document.getElementById('assetCategorySelect');
  const qtyInput=document.getElementById('requestQtyInput');
  const qtyHelp=document.getElementById('requestQtyHelp');
  const stockHint=document.getElementById('deviceTypeStockHint');
  const pageForm=document.querySelector('.asset-dispatch-panel form');
  const pageStorageKey='deviceDispatchScrollState';

  function savePageScrollState(){
    try {
      const state = {
        x: window.scrollX || 0,
        y: window.scrollY || 0,
        ts: Date.now()
      };
      sessionStorage.setItem(pageStorageKey, JSON.stringify(state));
    } catch (e) {}
  }

  function restorePageScrollState(){
    try {
      const raw = sessionStorage.getItem(pageStorageKey);
      if(!raw) return false;
      const state = JSON.parse(raw);
      if(!state || typeof state.y !== 'number') return false;
      sessionStorage.removeItem(pageStorageKey);
      requestAnimationFrame(()=>{
        window.scrollTo(state.x || 0, state.y || 0);
        setTimeout(()=>window.scrollTo(state.x || 0, state.y || 0), 120);
      });
      return true;
    } catch (e) { return false; }
  }

  const restoredFromSubmit = restorePageScrollState();
  if(!restoredFromSubmit){
    const successBanner = document.getElementById('dispatchSuccessBanner');
    if(successBanner){
      requestAnimationFrame(()=>{
        successBanner.scrollIntoView({behavior:'smooth', block:'center'});
      });
    }
  }

  if(pageForm){
    pageForm.addEventListener('submit', ()=>{
      syncHiddenSite();
      if(siteSelect && siteSelect.disabled){
        siteSelect.disabled = false;
      }
      savePageScrollState();
      if(modal && modal.classList.contains('show')){
        closeModal();
      }
    });
  }

  function syncHiddenSite(){
    if(siteHidden && siteSelect){
      siteHidden.value = siteSelect.value || '';
    }
  }
  if(siteSelect){
    siteSelect.addEventListener('change', syncHiddenSite);
    syncHiddenSite();
  }

  if(categorySelect && qtyInput){
    const syncQtyLimit = () => {
      const selected = categorySelect.options[categorySelect.selectedIndex];
      const stock = selected ? parseInt(selected.getAttribute('data-stock') || '0', 10) : 0;
      qtyInput.max = stock > 0 ? String(stock) : '1';
      if(parseInt(qtyInput.value || '0', 10) < 1){ qtyInput.value = '1'; }
      if(stock > 0 && parseInt(qtyInput.value || '1', 10) > stock){ qtyInput.value = String(stock); }
      stockHint.textContent = stock > 0 ? ('Available now: ' + stock) : 'Select a type';
      qtyHelp.textContent = stock > 0
        ? ('You can request up to ' + stock + ' ' + (selected.textContent || 'item(s)') + ' in one submit.')
        : 'You can request more than 1 item in one submit, based on available stock.';
    };
    categorySelect.addEventListener('change', syncQtyLimit);
    qtyInput.addEventListener('input', syncQtyLimit);
    syncQtyLimit();
  }

  if(!picker) return;
  const items=Array.from(picker.querySelectorAll('.device-picker-item:not(.device-picker-head)'));
  const checks=()=>items.map(i=>i.querySelector('.device-check')).filter(Boolean);
  function getCheckedItems(){
    return items.filter(i=>{
      const cb=i.querySelector('.device-check');
      return cb && cb.checked;
    });
  }
  function updateSummary(){
    if(!summaryNode) return;
    const selected = getCheckedItems();
    if(openModalBtn){
      openModalBtn.textContent = selected.length ? ('Open Device Picker (' + selected.length + ')') : 'Open Device Picker';
    }
    if(!selected.length){
      summaryNode.innerHTML = '<span class="small">No device selected yet.</span>';
      return;
    }
    const counts = {};
    selected.forEach(item=>{
      const cols = Array.from(item.querySelectorAll('[data-col]')).map(n=>n.textContent.trim());
      const type = cols[0] || 'Device';
      counts[type] = (counts[type] || 0) + 1;
    });
    const countChips = Object.keys(counts).map(type => '<span class="device-picker-chip">' + type + ': ' + counts[type] + '</span>').join('');
    const detailChips = selected.slice(0,4).map(item=>{
      const cols = Array.from(item.querySelectorAll('[data-col]')).map(n=>n.textContent.trim());
      return '<span class="device-picker-chip">' + cols.join(' | ') + '</span>';
    }).join('');
    summaryNode.innerHTML = countChips + detailChips + (selected.length > 4 ? '<span class="device-picker-chip">+' + (selected.length - 4) + ' more</span>' : '');
  }
  function updateCount(){
    if(countNode) countNode.textContent=checks().filter(c=>c.checked).length;
    updateSummary();
  }
  function updateSelectAll(){
    const visibleChecks=items.filter(i=>!i.classList.contains('hidden')).map(i=>i.querySelector('.device-check')).filter(Boolean);
    if(selectAll){ selectAll.checked=visibleChecks.length>0 && visibleChecks.every(c=>c.checked); }
  }
  function applyFilter(){
    const raw=(searchInput && searchInput.value ? searchInput.value : '').trim().toLowerCase();
    const tokens = raw.split(/\s+/).filter(Boolean);
    let visibleCount = 0;
    items.forEach(item=>{
      const hay=((item.getAttribute('data-search')||'') + ' ' + item.textContent).toLowerCase();
      const matched = !tokens.length || tokens.every(token => hay.indexOf(token) !== -1);
      item.classList.toggle('hidden', !matched);
      item.style.display = matched ? 'grid' : 'none';
      if(matched) visibleCount++;
    });
    if(emptyNode){ emptyNode.style.display = visibleCount ? 'none' : 'block'; }
    updateSelectAll();
  }
  function openModal(){
    if(!modal) return;
    modal.classList.add('show');
    modal.setAttribute('aria-hidden','false');
    document.body.style.overflow='hidden';
    if(searchInput){ setTimeout(()=>searchInput.focus(), 50); }
    applyFilter();
  }
  function closeModal(){
    if(!modal) return;
    modal.classList.remove('show');
    modal.setAttribute('aria-hidden','true');
    document.body.style.overflow='';
  }
  if(searchInput){ searchInput.addEventListener('input', applyFilter); }
  if(openModalBtn){ openModalBtn.addEventListener('click', openModal); }
  if(closeModalBtn){ closeModalBtn.addEventListener('click', closeModal); }
  if(applyModalBtn){ applyModalBtn.addEventListener('click', closeModal); }
  if(modal){
    modal.addEventListener('click', (e)=>{ if(e.target === modal) closeModal(); });
    document.addEventListener('keydown', (e)=>{ if(e.key === 'Escape' && modal.classList.contains('show')) closeModal(); });
  }
  if(selectAll){
    selectAll.addEventListener('change', ()=>{
      items.filter(i=>!i.classList.contains('hidden') && i.style.display !== 'none').forEach(i=>{
        const cb=i.querySelector('.device-check');
        if(cb) cb.checked=selectAll.checked;
      });
      updateCount();
    });
  }
  if(clearPickerBtn){
    clearPickerBtn.addEventListener('click', ()=>{
      checks().forEach(cb=>cb.checked=false);
      if(searchInput){ searchInput.value=''; }
      if(selectAll){ selectAll.checked=false; }
      applyFilter();
      updateCount();
    });
  }
  checks().forEach(cb=>cb.addEventListener('change', ()=>{updateCount();updateSelectAll();}));
  applyFilter();
  updateCount();
  updateSelectAll();
})();
</script>

<style>
.asset-request-mobile-list{display:none}
.asset-request-mobile-card{background:#fff;border:1px solid #e2e8f0;border-radius:18px;padding:14px;box-shadow:0 8px 24px rgba(15,23,42,.05);margin-bottom:12px}
.asset-request-mobile-head{display:flex;justify-content:space-between;gap:10px;align-items:flex-start;margin-bottom:12px}
.asset-request-mobile-title{font-size:18px;font-weight:800;line-height:1.25}
.asset-request-mobile-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px 12px}
.asset-request-mobile-grid strong{display:block;font-size:12px;letter-spacing:.04em;text-transform:uppercase;color:#64748b;margin-bottom:4px}
.asset-request-mobile-grid span{display:block;color:#0f172a;word-break:break-word}
@media (max-width: 980px){
  body.phone-view .asset-request-table-wrap{display:none !important}
  body.phone-view .asset-request-mobile-list{display:block !important}
}
@media (max-width: 640px){
  .asset-request-mobile-grid{grid-template-columns:1fr}
}
</style>

<?php include 'includes/footer.php'; ?>