<?php
require_once 'config/db.php';
require_once 'includes/auth.php';
require_login();
require_finance_or_admin();

$from = $_GET['from'] ?? '';
$to = $_GET['to'] ?? '';
$site = $_GET['site'] ?? '';
$status = $_GET['status'] ?? '';
$params = [];

$sql = "SELECT t.transaction_date, i.category, i.item_name, t.site, t.receive_status, t.received_at, t.requested_by,
               t.brand, t.model, t.serial_number, t.remarks, t.request_reason, u.full_name AS processed_by
        FROM stock_transactions t
        JOIN items i ON t.item_id = i.id
        JOIN users u ON t.processed_by = u.id
        WHERE t.transaction_type = 'out' AND i.category IN ('sfa','laptop','system_unit','monitor','ups','printer','scanner')";
if ($from !== '') { $sql .= ' AND DATE(t.transaction_date) >= ?'; $params[] = $from; }
if ($to !== '') { $sql .= ' AND DATE(t.transaction_date) <= ?'; $params[] = $to; }
if ($site !== '') { $sql .= ' AND t.site = ?'; $params[] = $site; }
if ($status !== '') { $sql .= ' AND t.receive_status = ?'; $params[] = $status; }
$sql .= ' ORDER BY t.transaction_date DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

include 'includes/header.php';
?>
<h2>Device Dispatch Report</h2>
<p class="text-muted">Showing OUT / dispatched serialized items only.</p>
<div class="report-links">
    <a class="btn btn-secondary" href="device_dispatch.php">Open Device Dispatch</a>
    <a class="btn btn-secondary" href="finance_requests.php">Open Finance Requests</a>
</div>
<div class="form-card">
    <form method="GET" class="flex">
        <div style="flex:1;min-width:180px;"><label>From Date</label><input type="date" name="from" value="<?= htmlspecialchars($from) ?>"></div>
        <div style="flex:1;min-width:180px;"><label>To Date</label><input type="date" name="to" value="<?= htmlspecialchars($to) ?>"></div>
        <div style="flex:1;min-width:180px;">
            <label>Site</label>
            <select name="site">
                <option value="">All Sites</option>
                <?php foreach (['DVO','KOR','BXU','CDO','OZA','ZAM'] as $s): ?>
                    <option value="<?= $s ?>" <?= $site === $s ? 'selected' : '' ?>><?= $s ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div style="flex:1;min-width:180px;">
            <label>Status</label>
            <select name="status">
                <option value="">All Status</option>
                <option value="pending" <?= $status === 'pending' ? 'selected' : '' ?>>Pending</option>
                <option value="to_deliver" <?= $status === 'to_deliver' ? 'selected' : '' ?>>To Deliver</option>
                <option value="received" <?= $status === 'received' ? 'selected' : '' ?>>Received</option>
            </select>
        </div>
        <div style="align-self:end;"><button class="btn" type="submit">Filter</button></div>
    </form>
</div>

<div class="report-shell"><div class="report-scroll-box"><table class="report-table">
    <thead>
        <tr>
            <th>Date</th><th>Type</th><th>Item</th><th>Brand</th><th>Model</th><th>Serial</th><th>Destination Site</th><th>Requested By</th><th>Reason</th><th>Receive Status</th><th>Received At</th><th>Processed By</th><th>Remarks</th>
        </tr>
    </thead>
    <tbody>
        <?php if (!$rows): ?>
            <tr><td colspan="13" class="empty-state">No OUT device dispatch records found.</td></tr>
        <?php else: foreach ($rows as $row): ?>
            <tr>
                <td><?= htmlspecialchars($row['transaction_date']) ?></td>
                <td><?= htmlspecialchars(strtoupper($row['category'])) ?></td>
                <td class="item-cell"><strong><?= htmlspecialchars($row['item_name']) ?></strong><span><?= htmlspecialchars($row['site'] ?: 'N/A') ?></span></td>
                <td><?= htmlspecialchars($row['brand'] ?: '-') ?></td>
                <td><?= htmlspecialchars($row['model'] ?: '-') ?></td>
                <td><?= htmlspecialchars($row['serial_number'] ?: '-') ?></td>
                <td><?= htmlspecialchars($row['site'] ?: '-') ?></td>
                <td><?= htmlspecialchars($row['requested_by'] ?: '-') ?></td>
                <td class="wrap-cell"><?= htmlspecialchars($row['request_reason'] ?: '-') ?></td>
                                <?php $statusClass = $row['receive_status'] === 'received' ? 'status-received' : ($row['receive_status'] === 'to_deliver' ? 'status-to-deliver' : 'status-pending'); ?>
<td><span class="status-badge <?= $statusClass ?>"><?= htmlspecialchars($row['receive_status'] === 'to_deliver' ? 'To Deliver' : ucfirst($row['receive_status'])) ?></span></td>
                <td><?= htmlspecialchars($row['received_at'] ?: '-') ?></td>
                <td><?= htmlspecialchars($row['processed_by']) ?></td>
                <td class="wrap-cell"><?= htmlspecialchars($row['remarks'] ?: '-') ?></td>
            </tr>
        <?php endforeach; endif; ?>
    </tbody>
</table></div></div>
<?php include 'includes/footer.php'; ?>
