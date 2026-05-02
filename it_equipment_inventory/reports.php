<?php
require_once 'config/db.php';
require_once 'includes/auth.php';
require_login();
require_finance_or_admin();

$from = $_GET['from'] ?? '';
$to = $_GET['to'] ?? '';
$params = [];
$sql = "SELECT t.transaction_date, i.item_name, i.description, t.transaction_type, t.quantity, t.requested_by,
               u.full_name AS processed_by, t.remarks, t.brand, t.model, t.serial_number,
               t.site, t.receive_status, t.received_at
        FROM stock_transactions t
        JOIN items i ON t.item_id = i.id
        JOIN users u ON t.processed_by = u.id
        WHERE 1=1";
if ($from !== '') { $sql .= ' AND DATE(t.transaction_date) >= ?'; $params[] = $from; }
if ($to !== '') { $sql .= ' AND DATE(t.transaction_date) <= ?'; $params[] = $to; }
$sql .= ' ORDER BY t.transaction_date DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$reports = $stmt->fetchAll();
$totalRows = count($reports);
$pendingRows = 0;
$receivedRows = 0;
$toDeliverRows = 0;
foreach ($reports as $reportRow) {
    $statusNow = strtolower((string)($reportRow['receive_status'] ?? ''));
    if ($statusNow === 'received') { $receivedRows++; }
    elseif ($statusNow === 'to_deliver') { $toDeliverRows++; }
    elseif ($statusNow === 'pending') { $pendingRows++; }
}
include 'includes/header.php';
?>

<section class="page-hero">
    <div class="page-hero-grid">
        <div>
            <span class="hero-kicker">Reports Hub</span>
            <h1>One place for all operational reports</h1>
            
        </div>
        <div class="page-hero-side">
            <div class="hero-stat"><span>Records loaded</span><strong><?= (int)$totalRows ?></strong><small>Main inventory activity rows based on the selected date filter.</small></div>
            <div class="hero-stat"><span>Delivery mix</span><strong><?= (int)$receivedRows ?></strong><small>Received rows. Pending: <?= (int)$pendingRows ?> · To Deliver: <?= (int)$toDeliverRows ?></small></div>
        </div>
    </div>
</section>


<section class="report-card-grid">
    <a class="report-nav-card" href="reports.php">
        <span class="report-nav-icon">📊</span>
        <div>
            <h3>Inventory Activity Report</h3>
            <p>Main report for stock movement, release history, receive status, and processing details.</p>
        </div>
        <span class="report-nav-arrow">→</span>
    </a>

    <a class="report-nav-card" href="general_inventory_report.php">
        <span class="report-nav-icon">📦</span>
        <div>
            <h3>General Inventory Report</h3>
            <p>View regular non-serialized OUT or released items only, separate from device dispatch, LCD, and PO inbound records.</p>
        </div>
        <span class="report-nav-arrow">→</span>
    </a>

    <a class="report-nav-card" href="device_dispatch_report.php">
        <span class="report-nav-icon">🚚</span>
        <div>
            <h3>Device Dispatch Report</h3>
            <p>Track serialized OUT or dispatched items only, including delivery status, site destination, and device assignment.</p>
        </div>
        <span class="report-nav-arrow">→</span>
    </a>

    <a class="report-nav-card" href="sfa_lcd_report.php">
        <span class="report-nav-icon">🖥️</span>
        <div>
            <h3>SFA LCD Report</h3>
            <p>Separate LCD replacement report with seller or user name for quick replacement reporting.</p>
        </div>
        <span class="report-nav-arrow">→</span>
    </a>

    <a class="report-nav-card" href="po_items_report.php">
        <span class="report-nav-icon">🧾</span>
        <div>
            <h3>Invoice Items Report</h3>
            <p>View all inbound items with invoice transaction, then print or export them to CSV or Excel.</p>
        </div>
        <span class="report-nav-arrow">→</span>
    </a>
</section>

<section class="form-card report-filter-card">
    <div class="report-filter-head">
        <div>
            <h3>Inventory Activity Filter</h3>
            <p>Filter the main inventory report below by date range.</p>
        </div>
    </div>
    <form method="GET" class="report-filter-form">
        <div><label>From Date</label><input type="date" name="from" value="<?= htmlspecialchars($from) ?>"></div>
        <div><label>To Date</label><input type="date" name="to" value="<?= htmlspecialchars($to) ?>"></div>
        <div class="report-filter-action"><button class="btn" type="submit">Filter Report</button></div>
    </form>
</section>

<div class="report-shell"><div class="report-scroll-box"><table class="report-table">
<thead>
<tr>
<th>Date</th><th>Item</th><th>Description</th><th>Type</th><th>Qty</th><th>Site</th><th>Receive Status</th><th>Requested By</th><th>Brand</th><th>Model</th><th>Serial</th><th>Received At</th><th>Processed By</th><th>Remarks</th>
</tr>
</thead>
<tbody>
<?php if (!$reports): ?>
<tr><td colspan="16" class="empty-state">No records found for the selected date range.</td></tr>
<?php else: foreach ($reports as $row): ?>
<tr>
<td><?= htmlspecialchars($row['transaction_date']) ?></td>
<td class="item-cell"><strong><?= htmlspecialchars($row['item_name']) ?></strong><span><?= htmlspecialchars(strtoupper($row['transaction_type'])) ?> • <?= htmlspecialchars($row['site'] ?: 'N/A') ?></span></td>
<td class="wrap-cell"><?= htmlspecialchars($row['description']) ?></td>
<td><?= htmlspecialchars(strtoupper($row['transaction_type'])) ?></td>
<td><?= (int)$row['quantity'] ?></td>
<td><?= htmlspecialchars($row['site'] ?: '-') ?></td>
<?php $statusClass = ($row['receive_status'] ?? '') === 'received' ? 'status-received' : ((($row['receive_status'] ?? '') === 'to_deliver') ? 'status-to-deliver' : ((($row['receive_status'] ?? '') === 'pending') ? 'status-pending' : 'status-neutral')); ?>
<td><span class="status-badge <?= $statusClass ?>"><?= htmlspecialchars((($row['receive_status'] ?? '') === 'to_deliver') ? 'To Deliver' : ucfirst($row['receive_status'] ?: '-')) ?></span></td>
<td><?= htmlspecialchars($row['requested_by'] ?: '-') ?></td>
<td><?= htmlspecialchars($row['brand'] ?: '-') ?></td>
<td><?= htmlspecialchars($row['model'] ?: '-') ?></td>
<td><?= htmlspecialchars($row['serial_number'] ?: '-') ?></td>
<td><?= htmlspecialchars($row['received_at'] ?: '-') ?></td>
<td><?= htmlspecialchars($row['processed_by']) ?></td>
<td class="wrap-cell"><?= htmlspecialchars($row['remarks'] ?: '-') ?></td>
</tr>
<?php endforeach; endif; ?>
</tbody>
</table></div></div>
<?php include 'includes/footer.php'; ?>
