<?php
require_once 'config/db.php';
require_once 'includes/auth.php';
require_login();
require_finance_or_admin();

$from = trim((string)($_GET['from'] ?? ''));
$to = trim((string)($_GET['to'] ?? ''));
$siteFilter = strtoupper(trim((string)($_GET['site'] ?? '')));
$categoryFilter = strtolower(trim((string)($_GET['category'] ?? '')));
$invoiceFilter = trim((string)($_GET['invoice'] ?? ''));
$export = strtolower(trim((string)($_GET['export'] ?? '')));

$availableSites = current_user_sites();
$siteOptions = $availableSites ?: all_site_codes();

$categoryStmt = $pdo->query("
    SELECT DISTINCT LOWER(COALESCE(category, 'general')) AS category_name
    FROM items
    WHERE COALESCE(LTRIM(RTRIM(po_transaction)), '') <> ''
    ORDER BY category_name ASC
");
$categoryOptions = array_values(array_filter(array_map(static function ($row) {
    return trim((string)($row['category_name'] ?? ''));
}, $categoryStmt->fetchAll())));
if (!$categoryOptions) {
    $categoryOptions = ['general'];
}

$params = [];
$sql = "SELECT
            t.transaction_date,
            i.item_name,
            i.description,
            COALESCE(NULLIF(i.category, ''), 'general') AS category,
            t.transaction_type,
            t.quantity,
            COALESCE(NULLIF(i.po_transaction, ''), '-') AS invoice_transaction,
            COALESCE(NULLIF(t.brand, ''), NULLIF(i.brand, ''), '-') AS brand,
            COALESCE(NULLIF(t.model, ''), NULLIF(i.model, ''), '-') AS model,
            COALESCE(NULLIF(t.serial_number, ''), NULLIF(i.serial_number, ''), '-') AS serial_number,
            COALESCE(NULLIF(t.site, ''), '-') AS site,
            COALESCE(NULLIF(t.requested_by, ''), '-') AS requested_by,
            COALESCE(NULLIF(u.full_name, ''), '-') AS processed_by,
            COALESCE(CONVERT(VARCHAR(10), i.item_date_added, 23), CONVERT(VARCHAR(10), t.transaction_date, 23)) AS item_date_added,
            CASE
                WHEN COALESCE(NULLIF(t.remarks, ''), '') LIKE 'Initial stock entry%' THEN COALESCE(NULLIF(i.item_remarks, ''), '-')
                ELSE COALESCE(NULLIF(t.remarks, ''), NULLIF(i.item_remarks, ''), '-')
            END AS remarks,
            COALESCE(NULLIF(t.receive_status, ''), '-') AS receive_status,
            COALESCE(CONVERT(VARCHAR(19), t.received_at, 120), '-') AS received_at
        FROM stock_transactions t
        JOIN items i ON t.item_id = i.id
        LEFT JOIN users u ON t.processed_by = u.id
        WHERE t.transaction_type = 'in'
          AND COALESCE(LTRIM(RTRIM(i.po_transaction)), '') <> ''";

if ($from !== '') {
    $sql .= ' AND CAST(t.transaction_date AS DATE) >= ?';
    $params[] = $from;
}
if ($to !== '') {
    $sql .= ' AND CAST(t.transaction_date AS DATE) <= ?';
    $params[] = $to;
}
if ($siteFilter !== '' && in_array($siteFilter, all_site_codes(), true)) {
    $sql .= " AND UPPER(COALESCE(t.site, '')) = ?";
    $params[] = $siteFilter;
}
if ($categoryFilter !== '') {
    $sql .= " AND LOWER(COALESCE(i.category, 'general')) = ?";
    $params[] = $categoryFilter;
}
if ($invoiceFilter !== '') {
    $sql .= " AND COALESCE(i.po_transaction, '') LIKE ?";
    $params[] = '%' . $invoiceFilter . '%';
}
if ($availableSites) {
    $sitePlaceholders = implode(',', array_fill(0, count($availableSites), '?'));
    $sql .= " AND UPPER(COALESCE(t.site, '')) IN ($sitePlaceholders)";
    foreach ($availableSites as $allowedSite) {
        $params[] = strtoupper($allowedSite);
    }
}

$sql .= ' ORDER BY t.transaction_date DESC, i.item_name ASC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$reports = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalRows = count($reports);
$totalQty = 0;
$uniqueInvoices = [];
foreach ($reports as $reportRow) {
    $totalQty += (int)($reportRow['quantity'] ?? 0);
    $invoiceValue = trim((string)($reportRow['invoice_transaction'] ?? ''));
    if ($invoiceValue !== '' && $invoiceValue !== '-') {
        $uniqueInvoices[$invoiceValue] = true;
    }
}

function po_report_query(array $overrides = []): string {
    $query = array_merge($_GET, $overrides);
    foreach ($query as $key => $value) {
        if ($value === '' || $value === null) {
            unset($query[$key]);
        }
    }
    return http_build_query($query);
}

function po_report_export_value($value): string {
    $value = (string)$value;
    return trim(preg_replace('/\s+/', ' ', $value));
}

if ($export === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="invoice_items_report.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Date', 'Item', 'Description', 'Category', 'Type', 'Qty', 'Invoice Transaction', 'Brand', 'Model', 'Serial', 'Site', 'Requested By', 'Processed By', 'Item Date Added', 'Receive Status', 'Received At', 'Remarks']);
    foreach ($reports as $row) {
        fputcsv($out, [
            po_report_export_value($row['transaction_date'] ?? '-'),
            po_report_export_value($row['item_name'] ?? '-'),
            po_report_export_value($row['description'] ?? '-'),
            strtoupper(po_report_export_value($row['category'] ?? 'general')),
            strtoupper(po_report_export_value($row['transaction_type'] ?? 'in')),
            (int)($row['quantity'] ?? 0),
            po_report_export_value($row['invoice_transaction'] ?? '-'),
            po_report_export_value($row['brand'] ?? '-'),
            po_report_export_value($row['model'] ?? '-'),
            po_report_export_value($row['serial_number'] ?? '-'),
            po_report_export_value($row['site'] ?? '-'),
            po_report_export_value($row['requested_by'] ?? '-'),
            po_report_export_value($row['processed_by'] ?? '-'),
            po_report_export_value($row['item_date_added'] ?? '-'),
            po_report_export_value($row['receive_status'] ?? '-'),
            po_report_export_value($row['received_at'] ?? '-'),
            po_report_export_value($row['remarks'] ?? '-')
        ]);
    }
    fclose($out);
    exit;
}

if ($export === 'excel') {
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="invoice_items_report.xls"');
    echo "<table border='1'>";
    echo '<tr><th>Date</th><th>Item</th><th>Description</th><th>Category</th><th>Type</th><th>Qty</th><th>Invoice Transaction</th><th>Brand</th><th>Model</th><th>Serial</th><th>Site</th><th>Requested By</th><th>Processed By</th><th>Item Date Added</th><th>Receive Status</th><th>Received At</th><th>Remarks</th></tr>';
    foreach ($reports as $row) {
        echo '<tr>';
        foreach ([
            $row['transaction_date'] ?? '-',
            $row['item_name'] ?? '-',
            $row['description'] ?? '-',
            strtoupper((string)($row['category'] ?? 'general')),
            strtoupper((string)($row['transaction_type'] ?? 'in')),
            (int)($row['quantity'] ?? 0),
            $row['invoice_transaction'] ?? '-',
            $row['brand'] ?? '-',
            $row['model'] ?? '-',
            $row['serial_number'] ?? '-',
            $row['site'] ?? '-',
            $row['requested_by'] ?? '-',
            $row['processed_by'] ?? '-',
            $row['item_date_added'] ?? '-',
            $row['receive_status'] ?? '-',
            $row['received_at'] ?? '-',
            $row['remarks'] ?? '-'
        ] as $cell) {
            echo '<td>' . htmlspecialchars((string)$cell) . '</td>';
        }
        echo '</tr>';
    }
    echo '</table>';
    exit;
}

$printMode = ($export === 'print');
if (!$printMode) {
    include 'includes/header.php';
}
?>
<?php if ($printMode): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Invoice Items Report</title>
    <style>
        body{font-family:Arial,sans-serif;margin:20px;color:#0f172a}
        h1{margin:0 0 8px;font-size:24px}
        p{margin:0 0 12px;color:#475569}
        .print-meta{margin:0 0 16px;font-size:12px;color:#64748b}
        table{width:100%;border-collapse:collapse;font-size:12px}
        th,td{border:1px solid #cbd5e1;padding:6px 8px;vertical-align:top;text-align:left}
        th{background:#e2e8f0}
        @media print {.no-print{display:none}}
    </style>
</head>
<body>
    <div class="no-print" style="margin-bottom:12px;"><button onclick="window.print()">Print Report</button></div>
    <h1>Invoice Items Report</h1>
    <p>All inbound items with invoice transaction.</p>
    <div class="print-meta">Rows: <?= (int)$totalRows ?> | Total Qty: <?= (int)$totalQty ?> | Unique Invoice Transactions: <?= (int)count($uniqueInvoices) ?></div>
<?php else: ?>
<section class="page-hero">
    <div class="page-hero-grid">
        <div>
            <span class="hero-kicker">Reports Hub</span>
            <h1>Invoice Items Report</h1>
            <p>View all inbound items with invoice transaction, then print or export the report.</p>
        </div>
        <div class="page-hero-side">
            <div class="hero-stat"><span>Rows Loaded</span><strong><?= (int)$totalRows ?></strong><small>Inbound item rows with invoice transaction after filtering.</small></div>
            <div class="hero-stat"><span>Total Qty</span><strong><?= (int)$totalQty ?></strong><small>Unique Invoice Transactions: <?= (int)count($uniqueInvoices) ?></small></div>
        </div>
    </div>
</section>

<div class="report-links" style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:16px;">
    <a class="btn btn-secondary" href="reports.php">Back to All Reports</a>
    <a class="btn btn-secondary" href="po_items_report.php?<?= htmlspecialchars(po_report_query(['export' => 'print'])) ?>" target="_blank">Print</a>
    <a class="btn btn-secondary" href="po_items_report.php?<?= htmlspecialchars(po_report_query(['export' => 'csv'])) ?>">Export CSV</a>
    <a class="btn btn-secondary" href="po_items_report.php?<?= htmlspecialchars(po_report_query(['export' => 'excel'])) ?>">Export Excel</a>
</div>

<section class="form-card report-filter-card">
    <div class="report-filter-head">
        <div>
            <h3>Invoice Items Filter</h3>
            <p>Filter all inbound items that have an invoice transaction.</p>
        </div>
    </div>
    <form method="GET" class="report-filter-form">
        <div><label>From Date</label><input type="date" name="from" value="<?= htmlspecialchars($from) ?>"></div>
        <div><label>To Date</label><input type="date" name="to" value="<?= htmlspecialchars($to) ?>"></div>
        <div>
            <label>Site</label>
            <select name="site">
                <option value="">All Sites</option>
                <?php foreach ($siteOptions as $siteOption): ?>
                    <option value="<?= htmlspecialchars($siteOption) ?>" <?= $siteFilter === $siteOption ? 'selected' : '' ?>><?= htmlspecialchars($siteOption) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label>Category</label>
            <select name="category">
                <option value="">All Categories</option>
                <?php foreach ($categoryOptions as $categoryOption): ?>
                    <option value="<?= htmlspecialchars($categoryOption) ?>" <?= $categoryFilter === $categoryOption ? 'selected' : '' ?>><?= htmlspecialchars(strtoupper($categoryOption)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label>Invoice Transaction</label>
            <input type="text" name="invoice" value="<?= htmlspecialchars($invoiceFilter) ?>" placeholder="Search invoice transaction">
        </div>
        <div class="report-filter-action"><button class="btn" type="submit">Filter Report</button></div>
    </form>
</section>
<?php endif; ?>

<div class="report-shell"><div class="report-scroll-box"><table class="report-table">
<thead>
<tr>
<th>Date</th><th>Item</th><th>Description</th><th>Category</th><th>Type</th><th>Qty</th><th>Invoice Transaction</th><th>Brand</th><th>Model</th><th>Serial</th><th>Site</th><th>Requested By</th><th>Processed By</th><th>Item Date Added</th><th>Receive Status</th><th>Received At</th><th>Remarks</th>
</tr>
</thead>
<tbody>
<?php if (!$reports): ?>
<tr><td colspan="17" class="empty-state">No invoice item records found for the selected filters.</td></tr>
<?php else: foreach ($reports as $row): ?>
<tr>
<td><?= htmlspecialchars((string)($row['transaction_date'] ?? '-')) ?></td>
<td class="item-cell"><strong><?= htmlspecialchars((string)($row['item_name'] ?? '-')) ?></strong><span><?= htmlspecialchars(strtoupper((string)($row['transaction_type'] ?? 'in'))) ?> • <?= htmlspecialchars((string)($row['site'] ?? '-')) ?></span></td>
<td class="wrap-cell"><?= htmlspecialchars((string)($row['description'] ?? '-')) ?></td>
<td><?= htmlspecialchars(strtoupper((string)($row['category'] ?? 'general'))) ?></td>
<td><?= htmlspecialchars(strtoupper((string)($row['transaction_type'] ?? 'in'))) ?></td>
<td><?= (int)($row['quantity'] ?? 0) ?></td>
<td><?= htmlspecialchars((string)($row['invoice_transaction'] ?? '-')) ?></td>
<td><?= htmlspecialchars((string)($row['brand'] ?? '-')) ?></td>
<td><?= htmlspecialchars((string)($row['model'] ?? '-')) ?></td>
<td><?= htmlspecialchars((string)($row['serial_number'] ?? '-')) ?></td>
<td><?= htmlspecialchars((string)($row['site'] ?? '-')) ?></td>
<td><?= htmlspecialchars((string)($row['requested_by'] ?? '-')) ?></td>
<td><?= htmlspecialchars((string)($row['processed_by'] ?? '-')) ?></td>
<td><?= htmlspecialchars((string)($row['item_date_added'] ?? '-')) ?></td>
<?php $statusClass = ($row['receive_status'] ?? '') === 'received' ? 'status-received' : ((($row['receive_status'] ?? '') === 'to_deliver') ? 'status-to-deliver' : ((($row['receive_status'] ?? '') === 'pending') ? 'status-pending' : 'status-neutral')); ?>
<td><span class="status-badge <?= $statusClass ?>"><?= htmlspecialchars((($row['receive_status'] ?? '') === 'to_deliver') ? 'To Deliver' : ucfirst((string)($row['receive_status'] ?? '-'))) ?></span></td>
<td><?= htmlspecialchars((string)($row['received_at'] ?? '-')) ?></td>
<td class="wrap-cell"><?= htmlspecialchars((string)($row['remarks'] ?? '-')) ?></td>
</tr>
<?php endforeach; endif; ?>
</tbody>
</table></div></div>

<?php if ($printMode): ?>
</body>
</html>
<?php else: ?>
<?php include 'includes/footer.php'; ?>
<?php endif; ?>