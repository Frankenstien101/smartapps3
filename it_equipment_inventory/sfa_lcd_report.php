<?php
require_once 'config/db.php';
require_once 'includes/auth.php';
require_login();
require_finance_or_admin();

$from = $_GET['from'] ?? '';
$to = $_GET['to'] ?? '';
$params = [];
$sql = "SELECT t.transaction_date, i.item_name, i.description, t.quantity, t.requested_by,
               t.seller_name, u.full_name AS processed_by, t.remarks, t.brand, t.model, t.serial_number,
               t.site, t.receive_status, t.received_at
        FROM stock_transactions t
        JOIN items i ON t.item_id = i.id
        JOIN users u ON t.processed_by = u.id
        WHERE t.transaction_type = 'out'
          AND (LOWER(COALESCE(i.category, '')) = 'lcd' OR LOWER(i.item_name) LIKE '%lcd%')";
if ($from !== '') { $sql .= ' AND DATE(t.transaction_date) >= ?'; $params[] = $from; }
if ($to !== '') { $sql .= ' AND DATE(t.transaction_date) <= ?'; $params[] = $to; }
$sql .= ' ORDER BY t.transaction_date DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$reports = $stmt->fetchAll();
include 'includes/header.php';
?>
<h2>SFA LCD Report</h2>
<div class="note-box">This report is dedicated to LCD repair and replacement tracking only. Only LCD transactions from Inventory Release appear here so non-LCD serialized device dispatch records stay excluded.</div>
<div class="report-links"><a class="btn btn-secondary" href="reports.php">Back to All Reports</a></div>
<div class="form-card">
    <form method="GET" class="flex">
        <div style="flex:1;min-width:220px;"><label>From Date</label><input type="date" name="from" value="<?= htmlspecialchars($from) ?>"></div>
        <div style="flex:1;min-width:220px;"><label>To Date</label><input type="date" name="to" value="<?= htmlspecialchars($to) ?>"></div>
        <div style="align-self:end;"><button class="btn" type="submit">Filter SFA LCD Report</button></div>
    </form>
</div>
<div class="report-shell"><div class="report-scroll-box"><table class="report-table">
<thead>
<tr><th>Date</th><th>Item</th><th>Description</th><th>Qty</th><th>Site</th><th>Receive Status</th><th>Requested By</th><th>Name of Seller/User</th><th>Brand</th><th>Model</th><th>Serial</th><th>Received At</th><th>Processed By</th><th>LCD Service Charge</th></tr>
</thead>
<tbody>
<?php if (!$reports): ?>
<tr><td colspan="14" class="empty-state">No LCD repair or replacement records found for the selected date range.</td></tr>
<?php else: foreach ($reports as $row): ?>
<tr>
<td><?= htmlspecialchars($row['transaction_date']) ?></td>
<td class="item-cell"><strong><?= htmlspecialchars($row['item_name']) ?></strong><span><?= htmlspecialchars($row['site'] ?: 'N/A') ?></span></td>
<td class="wrap-cell"><?= htmlspecialchars($row['description']) ?></td>
<td><?= (int)$row['quantity'] ?></td>
<td><?= htmlspecialchars($row['site'] ?: '-') ?></td>
<?php $statusClass = ($row['receive_status'] ?? '') === 'received' ? 'status-received' : ((($row['receive_status'] ?? '') === 'to_deliver') ? 'status-to-deliver' : ((($row['receive_status'] ?? '') === 'pending') ? 'status-pending' : 'status-neutral')); ?>
<td><span class="status-badge <?= $statusClass ?>"><?= htmlspecialchars((($row['receive_status'] ?? '') === 'to_deliver') ? 'To Deliver' : ucfirst($row['receive_status'] ?: '-')) ?></span></td>
<td><?= htmlspecialchars($row['requested_by'] ?: '-') ?></td>
<td><?= htmlspecialchars($row['seller_name'] ?: '-') ?></td>
<td><?= htmlspecialchars($row['brand'] ?: '-') ?></td>
<td><?= htmlspecialchars($row['model'] ?: '-') ?></td>
<td><?= htmlspecialchars($row['serial_number'] ?: '-') ?></td>
<td><?= htmlspecialchars($row['received_at'] ?: '-') ?></td>
<td><?= htmlspecialchars($row['processed_by']) ?></td>
<td><?= is_numeric((string)($row['remarks'] ?? '')) ? 'PHP ' . number_format((float)$row['remarks'], 2) : htmlspecialchars($row['remarks'] ?: '-') ?></td>
</tr>
<?php endforeach; endif; ?>
</tbody>
</table></div></div>
<?php include 'includes/footer.php'; ?>
