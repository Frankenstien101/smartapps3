<?php
require_once 'config/db.php';
require_once 'includes/auth.php';
require_login();
require_finance_or_admin();

$user = current_user();
$error = '';
$message = $_GET['status'] ?? '';
$importedCount = isset($_GET['imported']) ? (int)$_GET['imported'] : 0;
$skippedCount = isset($_GET['skipped']) ? (int)$_GET['skipped'] : 0;

function normalize_device_category(string $value): string {
    $value = strtolower(trim($value));
    $map = [
        'sfa' => 'sfa',
        'sfa device' => 'sfa',
        'laptop' => 'laptop',
        'notebook' => 'laptop',
        'system unit' => 'system_unit',
        'desktop' => 'system_unit',
        'monitor' => 'monitor',
        'ups' => 'ups',
        'printer' => 'printer',
        'scanner' => 'scanner',
    ];
    return $map[$value] ?? 'sfa';
}


function category_display_name(string $value): string {
    $map = [
        'general' => 'General',
        'sfa' => 'SFA Device',
        'laptop' => 'Laptop',
        'system_unit' => 'System Unit',
        'monitor' => 'Monitor',
        'ups' => 'UPS',
        'printer' => 'Printer',
        'scanner' => 'Scanner',
        'lcd' => 'LCD',
    ];
    $key = strtolower(trim($value));
    return $map[$key] ?? ucwords(str_replace('_', ' ', $value));
}


$generalItemRows = $pdo->query("SELECT item_name FROM admin_item_library WHERE is_active = 1 ORDER BY item_category ASC, item_name ASC")->fetchAll();
$generalItemOptions = array_values(array_filter(array_map(static function ($row) {
    return trim((string)($row['item_name'] ?? ''));
}, $generalItemRows)));
if (!$generalItemOptions) {
    $generalItemOptions = [
        '3ply- Presell',
        '2ply- Presell',
        'Keyboard',
        'Mouse',
        'Ribbon Cartridge',
        'Printer Head - LQ-310',
        'Printer Head - LQ-590II',
        'LCD SAMSUNG A03S',
        'LCD SAMSUNG A04',
        'LCD SAMSUNG A05',
        'LCD SAMSUNG A13 5G',
        'LCD SAMSUNG A15 5G',
        'LCD SAMSUNG A24',
        'LCD REDMI NOTE 9S',
        'HDMI CABLE',
        'FLEX CABLE - LQ-310',
        'FLEX CABLE - LQ-590II',
        'VIDEO BALUN',
        'DC CONNECTOR',
    ];
}

$serializedDeviceTypeLabels = [
    'sfa' => 'SFA Device',
    'laptop' => 'Laptop',
    'system_unit' => 'System Unit',
    'monitor' => 'Monitor',
    'ups' => 'UPS',
    'printer' => 'Printer',
    'scanner' => 'Scanner',
];

$generalCategoryOptions = [
    'general' => 'General',
    'lcd' => 'LCD',
    'sfa' => 'SFA Device',
    'laptop' => 'Laptop',
    'system_unit' => 'System Unit',
    'monitor' => 'Monitor',
    'ups' => 'UPS',
    'printer' => 'Printer',
    'scanner' => 'Scanner',
];

$assetBrandModelRows = $pdo->query("SELECT device_type, brand_name, model_name FROM asset_brand_models WHERE is_active = 1 ORDER BY device_type ASC, brand_name ASC, model_name ASC")->fetchAll();
$assetBrandModelMap = [];
foreach ($assetBrandModelRows as $libraryRow) {
    $deviceKey = strtolower(trim((string)($libraryRow['device_type'] ?? '')));
    $brandKey = trim((string)($libraryRow['brand_name'] ?? ''));
    $modelValue = trim((string)($libraryRow['model_name'] ?? ''));
    if ($deviceKey === '' || $brandKey === '' || $modelValue === '') {
        continue;
    }
    if (!isset($assetBrandModelMap[$deviceKey])) {
        $assetBrandModelMap[$deviceKey] = [];
    }
    if (!isset($assetBrandModelMap[$deviceKey][$brandKey])) {
        $assetBrandModelMap[$deviceKey][$brandKey] = [];
    }
    if (!in_array($modelValue, $assetBrandModelMap[$deviceKey][$brandKey], true)) {
        $assetBrandModelMap[$deviceKey][$brandKey][] = $modelValue;
    }
}

if (isset($_GET['export']) && $_GET['export'] === 'sfa_template') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=sfa_laptop_import_template.csv');

    $out = fopen('php://output', 'w');
    fputcsv($out, ['device_type', 'brand', 'model', 'serial_number', 'description', 'remarks', 'invoice_transaction']);
    fclose($out);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import_sfa_csv'])) {
    if (!isset($_FILES['sfa_csv']) || ($_FILES['sfa_csv']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $error = 'Please choose a CSV file to import.';
    } else {
        $tmpName = $_FILES['sfa_csv']['tmp_name'];
        $originalName = $_FILES['sfa_csv']['name'] ?? 'import.csv';
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        if ($ext !== 'csv') {
            $error = 'Please upload a CSV file. Save your Excel sheet as CSV first.';
        } else {
            $handle = fopen($tmpName, 'r');
            if ($handle === false) {
                $error = 'Unable to read the uploaded CSV file.';
            } else {
                $header = fgetcsv($handle);
                $expected = ['device_type', 'brand', 'model', 'serial_number', 'description', 'remarks', 'invoice_transaction'];
                $normalizedHeader = array_map(function ($value) {
                    return strtolower(trim((string)$value));
                }, $header ?: []);

                if ($normalizedHeader !== $expected) {
                    $error = 'Invalid CSV format. Download the template first and follow the same column order.';
                } else {
                    $imported = 0;
                    $skipped = 0;

                    $pdo->beginTransaction();
                    try {
                        while (($row = fgetcsv($handle)) !== false) {
                            if (count(array_filter($row, function ($v) { return trim((string)$v) !== ''; })) === 0) {
                                continue;
                            }

                            $deviceType = normalize_device_category($row[0] ?? 'sfa');
                            $brand = trim($row[1] ?? '');
                            $model = trim($row[2] ?? '');
                            $serial = trim($row[3] ?? '');
                            $dateAdded = date('Y-m-d');
                            $description = trim($row[4] ?? '');
                            $remarks = trim($row[5] ?? '');
                            $poTransaction = trim($row[6] ?? '');

                            if ($brand === '' || $model === '' || $serial === '') {
                                $skipped++;
                                continue;
                            }

                            $dup = $pdo->prepare('SELECT TOP 1 id FROM items WHERE serial_number = ?');
                            $dup->execute([$serial]);
                            if ($dup->fetch()) {
                                $skipped++;
                                continue;
                            }

                            $prefixMap = ['laptop' => 'Laptop', 'sfa' => 'SFA Device', 'system_unit' => 'System Unit', 'monitor' => 'Monitor', 'ups' => 'UPS', 'printer' => 'Printer', 'scanner' => 'Scanner'];
                            $prefix = $prefixMap[$deviceType] ?? 'Asset';
                            $itemName = $prefix . ' - ' . $brand . ' ' . $model;
                            $finalDescription = $description !== '' ? $description : ($remarks !== '' ? $remarks : ($prefix . ' stock entry'));

                            $stmt = $pdo->prepare('INSERT INTO items (item_name, description, quantity, created_by, created_at, category, brand, model, serial_number, item_remarks, item_date_added, po_transaction) VALUES (?, ?, 1, ?, GETDATE(), ?, ?, ?, ?, ?, ?, ?)');
                            $stmt->execute([$itemName, $finalDescription, $user['id'], $deviceType, $brand, $model, $serial, $remarks ?: null, $dateAdded, $poTransaction ?: null]);
                            $itemId = $pdo->lastInsertId();

                            $stmt2 = $pdo->prepare("INSERT INTO stock_transactions (item_id, transaction_type, quantity, requested_by, processed_by, transaction_date, remarks, brand, model, serial_number, site, receive_status) VALUES (?, 'in', 1, ?, ?, GETDATE(), ?, ?, ?, ?, ?, 'received')");
                            $stmt2->execute([$itemId, $user['full_name'], $user['id'], $remarks ?: ($description !== '' ? $description : 'Bulk CSV import'), $brand, $model, $serial, $user['site'] ?: 'DVO']);

                            $imported++;
                        }

                        $pdo->commit();
                        fclose($handle);
                        header('Location: items.php?status=import_done&imported=' . $imported . '&skipped=' . $skipped);
                        exit;
                    } catch (Exception $e) {
                        $pdo->rollBack();
                        $error = 'Import failed: ' . $e->getMessage();
                    }
                }

                fclose($handle);
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_item'])) {
    $selectedItems = $_POST['item_name_select'] ?? [];
    if (!is_array($selectedItems)) {
        $selectedItems = [$selectedItems];
    }
    $selectedItems = array_values(array_unique(array_filter(array_map(static function ($value) {
        return trim((string)$value);
    }, $selectedItems))));
    $itemQuantities = $_POST['item_qty'] ?? [];
    $description = trim($_POST['description'] ?? '');
    $poTransaction = trim($_POST['invoice_transaction'] ?? $_POST['po_transaction'] ?? '');

    $preparedItems = [];
    foreach ($selectedItems as $item_name) {
        $qty = (int)($itemQuantities[$item_name] ?? 0);
        if ($qty > 0) {
            $preparedItems[] = ['name' => $item_name, 'qty' => $qty];
        }
    }

    if (!$preparedItems) {
        $error = 'Please select at least one item and enter a valid quantity.';
    } else {
        $check = $pdo->prepare('SELECT TOP 1 id FROM items WHERE item_name = ? AND category = ?');
        $insertStmt = $pdo->prepare('INSERT INTO items (item_name, description, quantity, created_by, created_at, category, item_date_added, po_transaction) VALUES (?, ?, ?, ?, GETDATE(), ?, GETDATE(), ?)');
        $updateStmt = $pdo->prepare("UPDATE items SET quantity = quantity + ?, description = CASE WHEN ? <> '' THEN ? ELSE description END, po_transaction = CASE WHEN ? <> '' THEN ? ELSE po_transaction END WHERE id = ?");
        $transactionStmt = $pdo->prepare("INSERT INTO stock_transactions (item_id, transaction_type, quantity, requested_by, processed_by, transaction_date, remarks, site, receive_status) VALUES (?, 'in', ?, ?, ?, GETDATE(), ?, ?, 'received')");

        foreach ($preparedItems as $entry) {
            $item_name = $entry['name'];
            $quantity = (int)$entry['qty'];
            $category = stripos($item_name, 'LCD ') === 0 ? 'lcd' : 'general';
            $check->execute([$item_name, $category]);
            $existing = $check->fetch();

            if ($existing) {
                $updateStmt->execute([$quantity, $description, $description, $poTransaction, $poTransaction, $existing['id']]);
                $itemId = (int)$existing['id'];
            } else {
                $insertStmt->execute([$item_name, $description, $quantity, $user['id'], $category, $poTransaction !== '' ? $poTransaction : null]);
                $itemId = (int)$pdo->lastInsertId();
            }

            $stockRemark = $description !== '' ? $description : ($poTransaction !== '' ? ('Invoice transaction: ' . $poTransaction) : 'Initial stock entry');
            $transactionStmt->execute([$itemId, $quantity, $user['full_name'], $user['id'], $stockRemark, $user['site'] ?: 'DVO']);
        }

        header('Location: items.php?status=added');
        exit;
    }
}


if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_sfa_item'])) {
    $category = trim($_POST['category'] ?? 'sfa');
    if (!in_array($category, ['sfa', 'laptop', 'system_unit', 'monitor', 'ups', 'printer', 'scanner'], true)) {
        $category = 'sfa';
    }
    $brand = trim($_POST['brand'] ?? '');
    $model = trim($_POST['model'] ?? '');
    if (isset($assetBrandModelMap[$category]) && $assetBrandModelMap[$category]) {
        $allowedBrands = array_keys($assetBrandModelMap[$category]);
        if (!in_array($brand, $allowedBrands, true)) {
            $brand = '';
        } elseif (!in_array($model, $assetBrandModelMap[$category][$brand] ?? [], true)) {
            $model = '';
        }
    }
    $serial = trim($_POST['serial_number'] ?? '');
    $remarks = trim($_POST['remarks'] ?? '');
    $dateAdded = trim($_POST['item_date_added'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $poTransaction = trim($_POST['invoice_transaction'] ?? $_POST['po_transaction'] ?? '');

    if ($brand === '' || $model === '' || $serial === '' || $dateAdded === '') {
        $error = 'Please complete all asset details.';
    } else {
        $check = $pdo->prepare('SELECT TOP 1 id FROM items WHERE serial_number = ?');
        $check->execute([$serial]);
        if ($check->fetch()) {
            $error = 'This serial number already exists.';
        } else {
            $prefixMap = ['laptop' => 'Laptop', 'sfa' => 'SFA Device', 'system_unit' => 'System Unit', 'monitor' => 'Monitor', 'ups' => 'UPS', 'printer' => 'Printer', 'scanner' => 'Scanner'];
            $prefix = $prefixMap[$category] ?? 'Asset';
            $item_name = $prefix . ' - ' . $brand . ' ' . $model;
            $finalDescription = $description !== '' ? $description : ($remarks !== '' ? $remarks : ($prefix . ' stock entry'));

            $stmt = $pdo->prepare('INSERT INTO items (item_name, description, quantity, created_by, created_at, category, brand, model, serial_number, item_remarks, item_date_added, po_transaction) VALUES (?, ?, 1, ?, GETDATE(), ?, ?, ?, ?, ?, ?, ?)');
            $stmt->execute([$item_name, $finalDescription, $user['id'], $category, $brand, $model, $serial, $remarks ?: null, $dateAdded, $poTransaction ?: null]);
            $itemId = $pdo->lastInsertId();

            $stmt2 = $pdo->prepare("INSERT INTO stock_transactions (item_id, transaction_type, quantity, requested_by, processed_by, transaction_date, remarks, brand, model, serial_number, site, receive_status) VALUES (?, 'in', 1, ?, ?, GETDATE(), ?, ?, ?, ?, ?, 'received')");
            $stmt2->execute([$itemId, $user['full_name'], $user['id'], $remarks ?: ($description !== '' ? $description : 'Serialized asset stock entry'), $brand, $model, $serial, $user['site'] ?: 'DVO']);
            header('Location: items.php?status=sfa_added');
            exit;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_item'])) {
    $item_id = (int)($_POST['item_id'] ?? 0);
    $item_name = trim($_POST['item_name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $poTransaction = trim($_POST['invoice_transaction'] ?? $_POST['po_transaction'] ?? '');
    $quantity = (int)($_POST['quantity'] ?? 0);
    $category = trim($_POST['category'] ?? 'general');
    $brand = trim($_POST['brand'] ?? '');
    $model = trim($_POST['model'] ?? '');
    $serial = trim($_POST['serial_number'] ?? '');
    $remarks = trim($_POST['item_remarks'] ?? '');
    $itemDateAdded = trim($_POST['item_date_added'] ?? '');
    $poTransaction = trim($_POST['invoice_transaction'] ?? $_POST['po_transaction'] ?? '');

    if ($item_id <= 0 || $item_name === '' || $quantity < 0) {
        $error = 'Please provide valid item details for update.';
    } else {
        if (in_array($category, ['sfa', 'laptop', 'system_unit', 'monitor', 'ups', 'printer', 'scanner'], true) && $serial !== '') {
            $check = $pdo->prepare('SELECT TOP 1 id FROM items WHERE serial_number = ? AND id != ?');
            $check->execute([$serial, $item_id]);
        } else {
            $check = $pdo->prepare('SELECT TOP 1 id FROM items WHERE item_name = ? AND category = ? AND id != ?');
            $check->execute([$item_name, $category, $item_id]);
        }
        if ($check->fetch()) {
            $error = 'Another item already uses that item name or serial number.';
        } else {
            $stmt = $pdo->prepare('UPDATE items SET item_name=?, description=?, quantity=?, category=?, brand=?, model=?, serial_number=?, item_remarks=?, item_date_added=?, po_transaction=? WHERE id=?');
            $stmt->execute([$item_name, $description, $quantity, $category, $brand ?: null, $model ?: null, $serial ?: null, $remarks ?: null, $itemDateAdded ?: null, $poTransaction ?: null, $item_id]);
            header('Location: items.php?status=updated');
            exit;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_item'])) {
    $item_id = (int)($_POST['item_id'] ?? 0);
    if ($item_id <= 0) {
        $error = 'Invalid item selected for deletion.';
    } else {
        $del = $pdo->prepare('DELETE FROM items WHERE id = ?');
        $del->execute([$item_id]);
        header('Location: items.php?status=deleted');
        exit;
    }
}

$items = $pdo->query('SELECT i.*, u.full_name FROM items i LEFT JOIN users u ON i.created_by = u.id ORDER BY i.created_at DESC')->fetchAll();

$serializedCategories = ['sfa', 'laptop', 'system_unit', 'monitor', 'ups', 'printer', 'scanner'];
$serializedSummary = array_fill_keys($serializedCategories, ['count' => 0, 'available' => 0]);
$totalItemsCount = count($items);
$availableStockCount = 0;
$lowStockCount = 0;
$outOfStockCount = 0;
$generalCount = 0;
$lcdCount = 0;

foreach ($items as $assetRow) {
    $qty = (int)($assetRow['quantity'] ?? 0);
    if ($qty > 0) {
        $availableStockCount += $qty;
    }
    if ($qty <= 0) {
        $outOfStockCount++;
    } elseif ($qty <= 5) {
        $lowStockCount++;
    }

    $assetCategory = strtolower((string)($assetRow['category'] ?? 'general'));
    if ($assetCategory === 'general') {
        $generalCount++;
    }
    if ($assetCategory === 'lcd') {
        $lcdCount++;
    }
    if (isset($serializedSummary[$assetCategory])) {
        $serializedSummary[$assetCategory]['count']++;
        if ($qty > 0) {
            $serializedSummary[$assetCategory]['available'] += $qty;
        }
    }
}

include 'includes/header.php';
$statusMap = [
    'added' => 'New item added successfully.',
    'sfa_added' => 'Asset item added successfully. One serial number = one asset item.',
    'updated' => 'Item updated successfully.',
    'deleted' => 'Item deleted successfully.',
    'import_done' => 'CSV import finished successfully.'
];
?>
<style>
.asset-registry-hero{background:linear-gradient(135deg,#0f1f53 0%,#2563eb 55%,#60a5fa 100%);border-radius:28px;padding:28px;color:#fff;box-shadow:0 20px 45px rgba(37,99,235,.18);margin-bottom:18px;display:flex;justify-content:space-between;gap:20px;align-items:flex-start;flex-wrap:wrap}
.asset-registry-hero h2{margin:10px 0 8px;font-size:clamp(34px,4vw,52px);line-height:1.05;color:#fff}
.asset-registry-hero p{margin:0;color:rgba(255,255,255,.88);max-width:720px}
.asset-hero-pill{display:inline-flex;align-items:center;padding:8px 12px;border-radius:999px;background:rgba(255,255,255,.14);font-size:12px;font-weight:700;letter-spacing:.08em;text-transform:uppercase}
.asset-hero-stats{display:grid;grid-template-columns:repeat(2,minmax(150px,1fr));gap:12px;min-width:280px}
.asset-hero-stat{background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.15);border-radius:22px;padding:18px}
.asset-hero-stat strong{display:block;font-size:38px;line-height:1;margin-bottom:6px}
.asset-hero-stat span{font-size:13px;color:rgba(255,255,255,.82)}
.asset-summary-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin:0 0 18px}
.asset-summary-card{background:#fff;border:1px solid #dbe7f8;border-radius:24px;padding:20px;box-shadow:0 12px 28px rgba(15,23,42,.05)}
.asset-summary-card h4{margin:0 0 10px;font-size:12px;letter-spacing:.12em;text-transform:uppercase;color:#64748b}.asset-summary-value{font-size:42px;line-height:1;font-weight:800;color:#0f172a}.asset-summary-text{margin-top:8px;color:#64748b;font-size:14px}
.asset-coverage-card{background:#fff;border:1px solid #dbe7f8;border-radius:24px;padding:20px;box-shadow:0 12px 28px rgba(15,23,42,.05);margin-bottom:18px}
.asset-coverage-head{display:flex;justify-content:space-between;gap:14px;align-items:flex-start;flex-wrap:wrap;margin-bottom:14px}.asset-coverage-head h3{margin:0;font-size:28px;color:#0f172a}.asset-coverage-head p{margin:6px 0 0;color:#64748b;max-width:760px}
.asset-coverage-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}
.asset-coverage-item{border:1px solid #e6eef8;border-radius:20px;padding:16px;background:linear-gradient(180deg,#fff 0%,#f8fbff 100%)}
.asset-coverage-item .chip{display:inline-flex;border-radius:999px;padding:5px 10px;background:#eaf2ff;color:#1d4ed8;font-size:11px;font-weight:700;margin-bottom:10px}
.asset-coverage-item strong{display:block;font-size:30px;line-height:1;color:#0f172a}.asset-coverage-item span{display:block;margin-top:8px;color:#64748b;font-size:13px}
.registry-tools-card{background:#fff;border:1px solid #dbe7f8;border-radius:24px;padding:18px 20px;box-shadow:0 12px 28px rgba(15,23,42,.05);margin-bottom:18px}
.registry-tools-head{display:flex;justify-content:space-between;gap:12px;align-items:flex-end;flex-wrap:wrap;margin-bottom:14px}.registry-tools-head h3{margin:0;color:#0f172a}.registry-tools-head p{margin:6px 0 0;color:#64748b}
.registry-tool-row{display:grid;grid-template-columns:minmax(0,1.6fr) minmax(220px,.8fr);gap:12px;align-items:end}.registry-search-input{width:100%}.registry-tabs{display:flex;flex-wrap:wrap;gap:8px;margin-top:14px}.registry-tab{border:none;border-radius:999px;padding:10px 14px;background:#eef4ff;color:#1e3a8a;font-weight:700;cursor:pointer}.registry-tab.active{background:#1d4ed8;color:#fff}.registry-count{display:inline-flex;align-items:center;justify-content:center;min-width:22px;height:22px;border-radius:999px;background:rgba(255,255,255,.22);padding:0 7px;font-size:12px;margin-left:8px}.registry-tab:not(.active) .registry-count{background:#dbe7ff;color:#1d4ed8}
.registry-empty{display:none;padding:24px;border:1px dashed #cbd5e1;border-radius:18px;text-align:center;color:#64748b;background:#f8fbff;margin-top:12px}
.simple-items-table tbody tr.is-hidden-row{display:none}
.item-picker-btn,.input-like-btn{width:100%;display:flex;align-items:center;justify-content:space-between;border:1px solid #cbd5e1;border-radius:14px;background:#fff;padding:13px 14px;font:inherit;color:#0f172a;cursor:pointer}.input-like-btn::after{content:"▾";color:#64748b;font-size:14px}.selected-items-preview{margin-top:8px;padding:10px 12px;border:1px dashed #cbd5e1;border-radius:14px;background:#f8fbff;color:#475569;font-size:14px}.item-picker-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;max-height:320px;overflow:auto;padding-right:4px}.item-picker-option{display:flex;align-items:flex-start;gap:10px;border:1px solid #dbe7f8;border-radius:14px;padding:10px 12px;background:#fff}.item-picker-label{display:flex;flex-direction:column;gap:6px;flex:1}.item-picker-title{font-weight:700;color:#1e293b}.item-picker-qty{display:flex;align-items:center;gap:8px}.item-picker-qty label{margin:0;font-size:12px;color:#64748b}.item-picker-qty input{width:88px;padding:8px 10px;border:1px solid #cbd5e1;border-radius:10px}.item-picker-qty input:disabled{background:#f8fafc;color:#94a3b8}.item-picker-actions{display:flex;justify-content:flex-end;gap:10px;margin-top:16px}.item-picker-option input[type=checkbox]{width:18px;height:18px;margin-top:4px}.modal-dialog.small-modal{max-width:640px}
@media (max-width:1200px){.asset-summary-grid,.asset-coverage-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media (max-width:900px){.asset-hero-stats,.registry-tool-row{grid-template-columns:1fr}.asset-summary-grid,.asset-coverage-grid{grid-template-columns:1fr}}
</style>

<section class="asset-registry-hero">
    <div>
        <span class="asset-hero-pill">Asset registry</span>
        <h2>Manage all stock in one place</h2>
        
    </div>
    <div class="asset-hero-stats">
        <div class="asset-hero-stat"><strong><?= $totalItemsCount ?></strong><span>Registered asset lines</span></div>
        <div class="asset-hero-stat"><strong><?= $availableStockCount ?></strong><span>Total units available</span></div>
    </div>
</section>

<?php if ($message && isset($statusMap[$message])): ?><div class="alert alert-success"><?= htmlspecialchars($statusMap[$message]) ?><?php if ($message === 'import_done'): ?> Imported: <strong><?= $importedCount ?></strong>, Skipped: <strong><?= $skippedCount ?></strong>.<?php endif; ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>


<div class="two-col">
    <div class="form-card">
        <h3>Add New Item</h3>
        <form method="POST" id="addItemForm">
            <label>Item Name</label>
            <div id="selectedItemInputs"></div>
            <button type="button" class="input-like-btn" id="openItemPickerBtn">Select item(s)</button>
            <div class="selected-items-preview" id="selectedItemsPreview">No items selected.</div>
            <label>Invoice Transaction</label>
            <input type="text" name="invoice_transaction" placeholder="Example: INV-2026-001">
            <label>Description</label>
            <textarea name="description" placeholder="Example: Dell keyboard, 8GB RAM, LAN cable"></textarea>
            <button type="submit" name="add_item" class="btn">Insert Item</button>
        </form>
    </div>
    <div class="form-card stock-panel modern-panel">
        <div class="panel-head">
            <div>
                <h3>Serialized Asset Stock</h3>
                <p class="muted">Import many serial-tracked assets from Excel CSV or add one asset manually.</p>
            </div>
            <button type="button" class="btn" id="openSfaModalBtn">Add Asset</button>
        </div>
        <div class="import-card">
            <div class="import-card-head">
                <span class="info-chip">Bulk Upload</span>
                <a href="items.php?export=sfa_template" class="btn btn-success btn-sm">Download Template</a>
            </div>
            <form method="POST" enctype="multipart/form-data">
                <label>Import CSV from Excel</label>
                <div class="file-upload-row">
                    <input type="file" name="sfa_csv" accept=".csv" required>
                    <button type="submit" name="import_sfa_csv" class="btn">Import CSV</button>
                </div>
                <p class="small">Required columns: <strong>device_type, brand, model, serial_number, description, remarks, invoice_transaction</strong>. <strong>Date Added is automatic</strong> during bulk upload. Supported types: SFA Device, Laptop, System Unit, Monitor, UPS, Printer, Scanner.</p>
            </form>
        </div>
    </div>
</div>

<section class="registry-tools-card">
    <div class="registry-tools-head">
        <div>
            <h3>All registered assets</h3>
            <p>Search by item, category, brand, model, serial, or input by. You can also filter quickly by asset type.</p>
        </div>
    </div>
    <div class="registry-tool-row">
        <div>
            <label>Search assets</label>
            <input type="text" id="assetRegistrySearch" class="registry-search-input" placeholder="Search item name, brand, model, serial, remarks, or input by">
        </div>
        <div>
            <label>Quick filter</label>
            <select id="assetRegistryQuickFilter">
                <option value="all">All categories</option>
                <option value="serialized">Serialized only</option>
                <option value="general">General only</option>
                <option value="lcd">LCD only</option>
                <option value="available">Available only</option>
                <option value="out">Out of stock only</option>
            </select>
        </div>
    </div>
    <div class="registry-tabs" id="assetRegistryTabs">
        <button type="button" class="registry-tab active" data-filter="all">All <span class="registry-count"><?= $totalItemsCount ?></span></button>
        <button type="button" class="registry-tab" data-filter="general">General <span class="registry-count"><?= $generalCount ?></span></button>
        <button type="button" class="registry-tab" data-filter="lcd">LCD <span class="registry-count"><?= $lcdCount ?></span></button>
        <button type="button" class="registry-tab" data-filter="serialized">Serialized <span class="registry-count"><?= array_sum(array_map(fn($x) => $x['count'], $serializedSummary)) ?></span></button>
        <?php foreach ($serializedCategories as $coverageCategory): ?>
            <button type="button" class="registry-tab" data-filter="<?= htmlspecialchars($coverageCategory) ?>"><?= htmlspecialchars(category_display_name($coverageCategory)) ?><span class="registry-count"><?= (int)$serializedSummary[$coverageCategory]['count'] ?></span></button>
        <?php endforeach; ?>
    </div>
    <div class="registry-empty" id="assetRegistryEmpty">No asset matched your current search and filter.</div>
</section>

<div class="table-wrap simple-items-wrap simple-items-scroll">
    <table class="simple-items-table" id="assetRegistryTable">
        <thead>
            <tr>
                <th>Item</th>
                <th>Category</th>
                <th>Description</th>
                <th>Brand</th>
                <th>Model</th>
                <th>Serial</th>
                <th>Qty</th>
                <th>Status</th>
                <th>Input By</th>
                <th>Date Added</th>
                <th>Invoice Transaction</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($items as $item):
                $statusText = $item['quantity'] <= 0 ? 'Out of Stock' : ($item['quantity'] <= 5 ? 'Low Stock' : 'Available');
                $statusBadgeClass = $item['quantity'] <= 0 ? 'status-chip status-chip-out' : ($item['quantity'] <= 5 ? 'status-chip status-chip-low' : 'status-chip status-chip-ok');
                $tableCategory = strtolower((string)($item['category'] ?? 'general'));
                $isSerializedRow = in_array($tableCategory, $serializedCategories, true);
                $searchBlob = strtolower(trim(implode(' ', [
                    (string)($item['item_name'] ?? ''),
                    (string)($item['category'] ?? ''),
                    (string)($item['description'] ?? ''),
                    (string)($item['brand'] ?? ''),
                    (string)($item['model'] ?? ''),
                    (string)($item['serial_number'] ?? ''),
                    (string)($item['item_remarks'] ?? ''),
                    (string)($item['full_name'] ?? ''),
                    (string)($item['po_transaction'] ?? '')
                ])));
            ?>
            <tr data-category="<?= htmlspecialchars($tableCategory, ENT_QUOTES) ?>" data-serialized="<?= $isSerializedRow ? '1' : '0' ?>" data-qty="<?= (int)$item['quantity'] ?>" data-search="<?= htmlspecialchars($searchBlob, ENT_QUOTES) ?>">
                <td class="item-name-cell">
                    <strong><?= htmlspecialchars($item['item_name']) ?></strong>
                    <?php if (!empty($item['item_remarks'])): ?>
                        <div class="item-subtext"><?= htmlspecialchars($item['item_remarks']) ?></div>
                    <?php endif; ?>
                </td>
                <td><?= htmlspecialchars(category_display_name((string)($item['category'] ?: 'general'))) ?></td>
                <td><?= nl2br(htmlspecialchars($item['description'] ?: '-')) ?></td>
                <td><?= htmlspecialchars($item['brand'] ?: '-') ?></td>
                <td><?= htmlspecialchars($item['model'] ?: '-') ?></td>
                <td><?= htmlspecialchars($item['serial_number'] ?: '-') ?></td>
                <td><?= (int)$item['quantity'] ?></td>
                <td><span class="<?= $statusBadgeClass ?>"><?= $statusText ?></span></td>
                <td><?= htmlspecialchars($item['full_name'] ?: '-') ?></td>
                <td><?= htmlspecialchars((!empty($item['item_date_added']) && $item['item_date_added'] !== '0000-00-00') ? $item['item_date_added'] : ((substr((string)($item['created_at'] ?? ''), 0, 10)) ?: '-')) ?></td>
                <td><?= htmlspecialchars($item['po_transaction'] ?: '-') ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div id="itemPickerModal" class="modal-overlay hidden">
    <div class="modal-dialog small-modal">
        <div class="modal-head"><h3>Select item(s)</h3><button type="button" class="icon-btn" data-close-item-picker>&times;</button></div>
        <div class="item-picker-grid">
            <?php foreach ($generalItemOptions as $itemOption): ?>
                <label class="item-picker-option">
                    <input type="checkbox" class="item-picker-checkbox" value="<?= htmlspecialchars($itemOption, ENT_QUOTES) ?>">
                    <span class="item-picker-label">
                        <span class="item-picker-title"><?= htmlspecialchars($itemOption) ?></span>
                        <span class="item-picker-qty">
                            <label>Qty</label>
                            <input type="number" class="item-picker-qty-input" data-item-value="<?= htmlspecialchars($itemOption, ENT_QUOTES) ?>" min="1" value="1" disabled>
                        </span>
                    </span>
                </label>
            <?php endforeach; ?>
        </div>
        <div class="item-picker-actions">
            <button type="button" class="btn btn-secondary" data-close-item-picker>Cancel</button>
            <button type="button" class="btn" id="applyItemSelectionBtn">Apply Selection</button>
        </div>
    </div>
</div>

<div id="editModal" class="modal-overlay hidden">
    <div class="modal-dialog">
        <div class="modal-head"><h3>Edit Item</h3><button type="button" class="icon-btn" data-close-modal>&times;</button></div>
        <form method="POST">
            <input type="hidden" name="item_id" id="edit_item_id">
            <label>Item Name</label>
            <input type="text" name="item_name" id="edit_item_name" required>
            <label>Invoice Transaction</label>
            <input type="text" name="invoice_transaction" id="edit_invoice_transaction">
            <label>Category</label>
            <select name="category" id="edit_category" required>
                <option value="general">General</option>
                <option value="sfa">SFA Device</option>
                <option value="laptop">Laptop</option>
                <option value="system_unit">System Unit</option>
                <option value="monitor">Monitor</option>
                <option value="ups">UPS</option>
                <option value="printer">Printer</option>
                <option value="scanner">Scanner</option>
                <option value="lcd">LCD</option>
            </select>
            <label>Description</label>
            <textarea name="description" id="edit_description_text"></textarea>
            <select id="edit_description_select" class="hidden" disabled>
                <option value="">Select description</option>
                <option value="Brand New Unit">Brand New Unit</option>
                <option value="Used Unit">Used Unit</option>
                <option value="Returned / Surrendered Unit">Returned / Surrendered Unit</option>
            </select>
            <div class="two-col">
                <div>
                    <label>Brand</label>
                    <input type="text" name="brand" id="edit_brand">
                </div>
                <div>
                    <label>Model</label>
                    <input type="text" name="model" id="edit_model">
                </div>
                <div>
                    <label>Serial Number</label>
                    <input type="text" name="serial_number" id="edit_serial_number">
                </div>
                <div>
                    <label>Item Date Added</label>
                    <input type="date" name="item_date_added" id="edit_item_date_added">
                </div>
            </div>
            <label>Item Remarks</label>
            <textarea name="item_remarks" id="edit_item_remarks"></textarea>
            <label>Quantity</label>
            <input type="number" name="quantity" min="0" id="edit_quantity" required>
            <div class="action-group">
                <button type="submit" name="update_item" class="btn">Update Item</button>
                <button type="button" class="btn btn-secondary" data-close-modal>Cancel</button>
            </div>
        </form>
    </div>
</div>

<div id="sfaModal" class="modal-overlay hidden">
    <div class="modal-dialog">
        <div class="modal-head"><h3>Add Serialized Asset</h3><button type="button" class="icon-btn" data-close-sfa>&times;</button></div>
        <form method="POST">
            <label>Device Type</label>
            <select name="category" required>
                <option value="sfa">SFA Device</option>
                <option value="laptop">Laptop</option>
                <option value="system_unit">System Unit</option>
                <option value="monitor">Monitor</option>
                <option value="ups">UPS</option>
                <option value="printer">Printer</option>
                <option value="scanner">Scanner</option>
            </select>
            <div class="two-col">
                <div><label>Date Added</label><input type="date" name="item_date_added" required value="<?= date('Y-m-d') ?>"></div>
                <div>
                    <label>Brand</label>
                    <select name="brand" id="sfa_brand" required disabled>
                        <option value="">Select device type first</option>
                    </select>
                </div>
                <div>
                    <label>Model</label>
                    <select name="model" id="sfa_model" required disabled>
                        <option value="">Select brand first</option>
                    </select>
                </div>
                <div><label>Serial Number</label><input type="text" name="serial_number" required></div>
            </div>
            <small class="muted">Brand and model options are managed by Admin &gt; Users &gt; Brand / Model Library.</small>
            <label>Description</label>
            <select name="description" required>
                <option value="">Select description</option>
                <option value="Brand New Unit">Brand New Unit</option>
                <option value="Used Unit">Used Unit</option>
                <option value="Returned / Surrendered Unit">Returned / Surrendered Unit</option>
            </select>
            <label>Invoice Transaction</label>
            <input type="text" name="invoice_transaction" placeholder="Example: INV-2026-001">
            <label>Remarks</label>
            <textarea name="remarks" placeholder="Remarks for this device"></textarea>
            <div class="alert alert-warning">Each asset entry saves only one serial-numbered device.</div>
            <div class="action-group">
                <button type="submit" name="add_sfa_item" class="btn">Save Asset</button>
                <button type="button" class="btn btn-secondary" data-close-sfa>Cancel</button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    const editModal = document.getElementById('editModal');
    const sfaModal = document.getElementById('sfaModal');
    const openSfa = document.getElementById('openSfaModalBtn');
    const editButtons = document.querySelectorAll('.edit-btn');
    const dropdowns = document.querySelectorAll('.actions-dropdown');
    const editCategory = document.getElementById('edit_category');
    const editDescriptionText = document.getElementById('edit_description_text');
    const editDescriptionSelect = document.getElementById('edit_description_select');
    const itemPickerModal = document.getElementById('itemPickerModal');
    const openItemPickerBtn = document.getElementById('openItemPickerBtn');
    const applyItemSelectionBtn = document.getElementById('applyItemSelectionBtn');
    const selectedItemsPreview = document.getElementById('selectedItemsPreview');
    const addItemForm = document.getElementById('addItemForm');
    const selectedItemInputs = document.getElementById('selectedItemInputs');
    const itemPickerCheckboxes = Array.from(document.querySelectorAll('.item-picker-checkbox'));
    const itemPickerQtyInputs = Array.from(document.querySelectorAll('.item-picker-qty-input'));
    const pageForms = document.querySelectorAll('form[method="POST"], form[method="post"]');
    const scrollStorageKey = 'itemsPageScrollY';
    const sfaCategory = document.querySelector('#sfaModal select[name="category"]');
    const sfaBrand = document.getElementById('sfa_brand');
    const sfaModel = document.getElementById('sfa_model');
    const assetBrandModelMap = <?= json_encode($assetBrandModelMap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?> || {};

    function openModal(modal){ modal.classList.remove('hidden'); }
    function closeModal(modal){ modal.classList.add('hidden'); }
    function closeDropdowns(){
        dropdowns.forEach(function(dropdown){
            dropdown.classList.remove('open');
            const toggle = dropdown.querySelector('.dropdown-toggle');
            if (toggle) toggle.setAttribute('aria-expanded', 'false');
        });
    }



    function resetSelectOptions(selectEl, placeholder) {
        if (!selectEl) return;
        selectEl.innerHTML = '';
        const option = document.createElement('option');
        option.value = '';
        option.textContent = placeholder;
        selectEl.appendChild(option);
    }

    function syncSfaBrandModelOptions() {
        if (!sfaCategory || !sfaBrand || !sfaModel) return;
        const deviceType = sfaCategory.value || 'sfa';
        const brandsMap = assetBrandModelMap[deviceType] || {};
        const brandKeys = Object.keys(brandsMap);
        const previousBrand = sfaBrand.value;
        const previousModel = sfaModel.value;

        resetSelectOptions(sfaBrand, brandKeys.length ? 'Select brand' : 'No brand available');
        sfaBrand.disabled = brandKeys.length === 0;
        brandKeys.forEach(function(brandName){
            const option = document.createElement('option');
            option.value = brandName;
            option.textContent = brandName;
            sfaBrand.appendChild(option);
        });
        if (brandKeys.includes(previousBrand)) {
            sfaBrand.value = previousBrand;
        }

        const selectedBrand = sfaBrand.value;
        const models = selectedBrand && Array.isArray(brandsMap[selectedBrand]) ? brandsMap[selectedBrand] : [];
        resetSelectOptions(sfaModel, models.length ? 'Select model' : 'No model available');
        sfaModel.disabled = models.length === 0;
        models.forEach(function(modelName){
            const option = document.createElement('option');
            option.value = modelName;
            option.textContent = modelName;
            sfaModel.appendChild(option);
        });
        if (models.includes(previousModel)) {
            sfaModel.value = previousModel;
        }
    }

    function saveScrollPosition() {
        try {
            sessionStorage.setItem(scrollStorageKey, String(window.scrollY || window.pageYOffset || 0));
        } catch (err) {
            // Ignore storage errors.
        }
    }

    function restoreScrollPosition() {
        try {
            const savedValue = sessionStorage.getItem(scrollStorageKey);
            if (savedValue === null) return;
            const scrollTarget = parseInt(savedValue, 10);
            sessionStorage.removeItem(scrollStorageKey);
            if (Number.isNaN(scrollTarget)) return;
            if ('scrollRestoration' in history) {
                history.scrollRestoration = 'manual';
            }
            window.requestAnimationFrame(function(){
                window.scrollTo(0, scrollTarget);
                window.setTimeout(function(){
                    window.scrollTo(0, scrollTarget);
                }, 120);
            });
        } catch (err) {
            // Ignore storage errors.
        }
    }

    function syncSelectedItems() {
        if (!addItemForm || !selectedItemsPreview || !openItemPickerBtn || !selectedItemInputs) return;
        selectedItemInputs.innerHTML = '';
        const selectedPairs = [];
        itemPickerCheckboxes.forEach(function(checkbox){
            const qtyInput = itemPickerModal.querySelector('.item-picker-qty-input[data-item-value="' + CSS.escape(checkbox.value) + '"]');
            if (qtyInput) {
                qtyInput.disabled = !checkbox.checked;
                if (checkbox.checked && (!qtyInput.value || Number(qtyInput.value) < 1)) {
                    qtyInput.value = '1';
                }
            }
            if (checkbox.checked) {
                const qty = qtyInput ? Math.max(1, Number(qtyInput.value || 1)) : 1;
                selectedPairs.push({ value: checkbox.value, qty: qty });

                const hiddenName = document.createElement('input');
                hiddenName.type = 'hidden';
                hiddenName.name = 'item_name_select[]';
                hiddenName.value = checkbox.value;
                selectedItemInputs.appendChild(hiddenName);

                const hiddenQty = document.createElement('input');
                hiddenQty.type = 'hidden';
                hiddenQty.name = 'item_qty[' + checkbox.value + ']';
                hiddenQty.value = String(qty);
                selectedItemInputs.appendChild(hiddenQty);
            }
        });
        selectedItemsPreview.textContent = selectedPairs.length ? selectedPairs.map(function(item){ return item.value + ' x' + item.qty; }).join(', ') : 'No items selected.';
        openItemPickerBtn.textContent = selectedPairs.length ? (selectedPairs.length + ' item(s) selected') : 'Select item(s)';
    }

    if (openItemPickerBtn && itemPickerModal) {
        openItemPickerBtn.addEventListener('click', function(){ openModal(itemPickerModal); });
    }
    document.querySelectorAll('[data-close-item-picker]').forEach(function(btn){
        btn.addEventListener('click', function(){ closeModal(itemPickerModal); });
    });
    if (applyItemSelectionBtn) {
        applyItemSelectionBtn.addEventListener('click', function(){
            syncSelectedItems();
            closeModal(itemPickerModal);
        });
    }
    itemPickerCheckboxes.forEach(function(checkbox){
        checkbox.addEventListener('change', syncSelectedItems);
    });
    itemPickerQtyInputs.forEach(function(input){
        input.addEventListener('input', syncSelectedItems);
    });
    syncSelectedItems();

    function syncEditDescriptionField(value) {
        const serializedCategories = ['sfa', 'laptop', 'system_unit', 'monitor', 'ups', 'printer', 'scanner'];
        const isSerialized = serializedCategories.includes(editCategory.value);

        Array.from(editDescriptionSelect.querySelectorAll('[data-dynamic-option="1"]')).forEach(function(option){
            option.remove();
        });

        if (isSerialized) {
            editDescriptionText.classList.add('hidden');
            editDescriptionText.disabled = true;
            editDescriptionText.removeAttribute('name');

            editDescriptionSelect.classList.remove('hidden');
            editDescriptionSelect.disabled = false;
            editDescriptionSelect.setAttribute('name', 'description');

            const knownValues = Array.from(editDescriptionSelect.options).map(function(option){ return option.value; });
            if (value && !knownValues.includes(value)) {
                const dynamicOption = document.createElement('option');
                dynamicOption.value = value;
                dynamicOption.textContent = value;
                dynamicOption.setAttribute('data-dynamic-option', '1');
                editDescriptionSelect.appendChild(dynamicOption);
            }
            editDescriptionSelect.value = value || '';
        } else {
            editDescriptionSelect.classList.add('hidden');
            editDescriptionSelect.disabled = true;
            editDescriptionSelect.removeAttribute('name');

            editDescriptionText.classList.remove('hidden');
            editDescriptionText.disabled = false;
            editDescriptionText.setAttribute('name', 'description');
            editDescriptionText.value = value || '';
        }
    }

    editButtons.forEach(function(btn){
        btn.addEventListener('click', function(){
            closeDropdowns();
            document.getElementById('edit_item_id').value = btn.dataset.id;
            document.getElementById('edit_item_name').value = btn.dataset.name;
            document.getElementById('edit_quantity').value = btn.dataset.quantity;
            document.getElementById('edit_category').value = btn.dataset.category;
            document.getElementById('edit_brand').value = btn.dataset.brand;
            document.getElementById('edit_model').value = btn.dataset.model;
            document.getElementById('edit_serial_number').value = btn.dataset.serial;
            document.getElementById('edit_item_remarks').value = btn.dataset.remarks;
            document.getElementById('edit_item_date_added').value = btn.dataset.dateadded;
            syncEditDescriptionField(btn.dataset.description);
            openModal(editModal);
        });
    });

    if (editCategory) {
        editCategory.addEventListener('change', function(){
            const currentValue = editDescriptionSelect.disabled ? editDescriptionText.value : editDescriptionSelect.value;
            syncEditDescriptionField(currentValue);
        });
    }

    dropdowns.forEach(function(dropdown){
        const toggle = dropdown.querySelector('.dropdown-toggle');
        if (!toggle) return;
        toggle.addEventListener('click', function(e){
            e.stopPropagation();
            saveScrollPosition();
            const isOpen = dropdown.classList.contains('open');
            closeDropdowns();
            if (!isOpen) {
                dropdown.classList.add('open');
                toggle.setAttribute('aria-expanded', 'true');
            }
        });
    });

    pageForms.forEach(function(form){
        form.addEventListener('submit', function(){
            saveScrollPosition();
        });
    });

    restoreScrollPosition();

    if (sfaCategory) {
        sfaCategory.addEventListener('change', syncSfaBrandModelOptions);
    }
    if (sfaBrand) {
        sfaBrand.addEventListener('change', syncSfaBrandModelOptions);
    }
    syncSfaBrandModelOptions();

    if (openSfa) {
        openSfa.addEventListener('click', function(){
            if (sfaCategory) { sfaCategory.value = sfaCategory.value || 'sfa'; }
            syncSfaBrandModelOptions();
            openModal(sfaModal);
        });
    }
    document.querySelectorAll('[data-close-modal]').forEach(function(el){ el.addEventListener('click', function(){ closeModal(editModal); }); });
    document.querySelectorAll('[data-close-sfa]').forEach(function(el){ el.addEventListener('click', function(){ closeModal(sfaModal); }); });
    [editModal, sfaModal].forEach(function(modal){
        modal.addEventListener('click', function(e){ if (e.target === modal) closeModal(modal); });
    });
    document.addEventListener('click', function(){ closeDropdowns(); });
    document.addEventListener('keydown', function(e){ if (e.key === 'Escape') { closeModal(editModal); closeModal(sfaModal); closeDropdowns(); } });


    const registrySearch = document.getElementById('assetRegistrySearch');
    const registryQuickFilter = document.getElementById('assetRegistryQuickFilter');
    const registryTabs = Array.from(document.querySelectorAll('.registry-tab'));
    const registryEmpty = document.getElementById('assetRegistryEmpty');
    const registryRows = Array.from(document.querySelectorAll('#assetRegistryTable tbody tr[data-category]'));
    let activeRegistryFilter = 'all';

    function registryMatchesQuickFilter(row, quickValue) {
        const qty = Number(row.dataset.qty || '0');
        const category = row.dataset.category || 'general';
        const isSerialized = row.dataset.serialized === '1';
        if (quickValue === 'serialized') return isSerialized;
        if (quickValue === 'general') return category === 'general';
        if (quickValue === 'lcd') return category === 'lcd';
        if (quickValue === 'available') return qty > 0;
        if (quickValue === 'out') return qty <= 0;
        return true;
    }

    function registryMatchesTab(row, tabValue) {
        const category = row.dataset.category || 'general';
        const isSerialized = row.dataset.serialized === '1';
        if (tabValue === 'all') return true;
        if (tabValue === 'serialized') return isSerialized;
        return category === tabValue;
    }

    function applyRegistryFilters() {
        const searchValue = (registrySearch ? registrySearch.value : '').trim().toLowerCase();
        const quickValue = registryQuickFilter ? registryQuickFilter.value : 'all';
        let visibleCount = 0;
        registryRows.forEach(function(row){
            const searchBlob = row.dataset.search || '';
            const searchMatch = !searchValue || searchBlob.includes(searchValue);
            const quickMatch = registryMatchesQuickFilter(row, quickValue);
            const tabMatch = registryMatchesTab(row, activeRegistryFilter);
            const show = searchMatch && quickMatch && tabMatch;
            row.classList.toggle('is-hidden-row', !show);
            if (show) visibleCount += 1;
        });
        if (registryEmpty) {
            registryEmpty.style.display = visibleCount === 0 ? 'block' : 'none';
        }
    }

    if (registrySearch) {
        registrySearch.addEventListener('input', applyRegistryFilters);
    }
    if (registryQuickFilter) {
        registryQuickFilter.addEventListener('change', applyRegistryFilters);
    }
    registryTabs.forEach(function(tab){
        tab.addEventListener('click', function(){
            activeRegistryFilter = tab.dataset.filter || 'all';
            registryTabs.forEach(function(node){ node.classList.toggle('active', node === tab); });
            applyRegistryFilters();
        });
    });
    applyRegistryFilters();

})();
</script>
<?php include 'includes/footer.php'; ?>
