<?php
require_once 'config/db.php';
require_once 'includes/auth.php';
require_login();

$message = '';
$error = '';
$user = current_user();
$userSites = current_user_sites();
$activeSite = current_user_site();
$sites = ['DVO','KOR','BXU','CDO','OZA','ZAM'];

$usersStmt = $pdo->query("SELECT id, full_name, username, site FROM users ORDER BY full_name ASC");
$requesters = $usersStmt->fetchAll();

$postedItemId = (int)($_POST['item_id'] ?? 0);
$postedQty = max(1, (int)($_POST['qty'] ?? 1));
$postedRequestedBy = trim($_POST['requested_by'] ?? '');
$postedSellerName = trim($_POST['seller_name'] ?? '');
$postedBrand = trim($_POST['brand'] ?? '');
$postedModel = trim($_POST['model'] ?? '');
$postedSerialNumber = trim($_POST['serial_number'] ?? '');
$postedDateDeployed = trim($_POST['date_deployed'] ?? '');
$postedChargeAmount = trim($_POST['charge_amount'] ?? '');
$postedSite = trim($_POST['site'] ?? $activeSite);
$postedRemarks = trim($_POST['remarks'] ?? '');

$lcdStmt = $pdo->query("SELECT id, item_name, quantity, category, brand, model, serial_number FROM items WHERE (COALESCE(category, 'general') = 'lcd' OR LOWER(COALESCE(item_name, '')) LIKE '%lcd%') ORDER BY item_name ASC");
$lcdItems = $lcdStmt->fetchAll();
$lcdItemsById = [];
foreach ($lcdItems as $item) {
    $lcdItemsById[(int)$item['id']] = $item;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['lcd_release'])) {
    if ($postedItemId <= 0 || !isset($lcdItemsById[$postedItemId])) {
        $error = 'Please select an LCD item.';
    } elseif ($postedQty <= 0) {
        $error = 'Please enter a valid quantity.';
    } elseif ($postedRequestedBy === '' || $postedSite === '') {
        $error = 'Please complete the required requester and site fields.';
    } elseif ($postedSellerName === '' || $postedBrand === '' || $postedModel === '' || $postedSerialNumber === '' || $postedDateDeployed === '') {
        $error = 'Please complete all LCD repair details.';
    } elseif ($postedChargeAmount !== '' && (!is_numeric($postedChargeAmount) || (float)$postedChargeAmount < 0)) {
        $error = 'Please enter a valid LCD service charge amount.';
    } else {
        $item = $lcdItemsById[$postedItemId];
        if ((int)$item['quantity'] < $postedQty) {
            $error = 'Not enough LCD stock available for ' . $item['item_name'] . '.';
        } else {
            $chargeAmount = $postedChargeAmount === '' ? '0.00' : number_format((float)$postedChargeAmount, 2, '.', '');
            try {
                $pdo->beginTransaction();

                $newQty = (int)$item['quantity'] - $postedQty;
                $up = $pdo->prepare('UPDATE items SET quantity = ? WHERE id = ?');
                $up->execute([$newQty, $item['id']]);

                $remarks = $postedRemarks !== '' ? $postedRemarks : ('LCD Service Charge: ' . $chargeAmount);
                $log = $pdo->prepare('INSERT INTO stock_transactions (
                    item_id, transaction_type, quantity, requested_by, processed_by, transaction_date, remarks,
                    seller_name, brand, model, serial_number, date_deployed, site, receive_status
                ) VALUES (?, "out", ?, ?, ?, NOW(), ?, ?, ?, ?, ?, ?, ?, "pending")');
                $log->execute([
                    $item['id'],
                    $postedQty,
                    $postedRequestedBy,
                    $user['id'],
                    $remarks,
                    $postedSellerName,
                    $postedBrand,
                    $postedModel,
                    $postedSerialNumber,
                    $postedDateDeployed,
                    $postedSite,
                ]);

                $pdo->commit();
                $message = 'LCD release saved successfully.';
                $postedItemId = 0;
                $postedQty = 1;
                $postedRequestedBy = '';
                $postedSellerName = '';
                $postedBrand = '';
                $postedModel = '';
                $postedSerialNumber = '';
                $postedDateDeployed = '';
                $postedChargeAmount = '';
                $postedRemarks = '';
                $postedSite = $activeSite;

                $lcdStmt = $pdo->query("SELECT id, item_name, quantity, category, brand, model, serial_number FROM items WHERE (COALESCE(category, 'general') = 'lcd' OR LOWER(COALESCE(item_name, '')) LIKE '%lcd%') ORDER BY item_name ASC");
                $lcdItems = $lcdStmt->fetchAll();
                $lcdItemsById = [];
                foreach ($lcdItems as $row) {
                    $lcdItemsById[(int)$row['id']] = $row;
                }
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error = 'Transaction failed: ' . $e->getMessage();
            }
        }
    }
}

include 'includes/header.php';
$totalLcdStock = 0;
foreach ($lcdItems as $stockItem) {
    $totalLcdStock += (int)($stockItem['quantity'] ?? 0);
}
?>
<section class="page-hero">
    <div>
        <span class="eyebrow">Dedicated LCD Flow</span>
        <h1>LCD Release</h1>
        <p>Use this page only for LCD replacement and repair releases. General items should stay in Inventory Release.</p>
    </div>
    <div class="hero-stats">
        <div class="hero-stat"><span>LCD item types</span><strong><?= count($lcdItems) ?></strong><small>Available LCD lines from the registry.</small></div>
        <div class="hero-stat"><span>LCD stock</span><strong><?= (int)$totalLcdStock ?></strong><small>Total LCD quantity ready for release.</small></div>
    </div>
</section>

<?php if ($message): ?><div class="alert alert-success"><?= htmlspecialchars($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<div class="card" style="margin-bottom:16px;">
    <div class="alert alert-info" style="margin:0;">
        Use <strong>LCD Release</strong> for LCD replacement only. Keep <a href="stock_out.php">Inventory Release</a> for keyboard, mouse, 2ply, 3ply, and other general items.
    </div>
</div>

<form method="POST" id="lcdReleaseForm" class="card">
    <div class="card-header">
        <h3>Release LCD Item</h3>
        <p>Separated workflow for LCD repair and replacement to avoid conflicts with general inventory release.</p>
    </div>
    <div class="card-body form-grid">
        <div class="field field-full">
            <label for="lcd_item_id">Select LCD Item</label>
            <select name="item_id" id="lcd_item_id" required>
                <option value="">Choose LCD item</option>
                <?php foreach ($lcdItems as $item): ?>
                    <?php $itemId = (int)($item['id'] ?? 0); ?>
                    <option value="<?= $itemId ?>"
                        data-brand="<?= htmlspecialchars((string)($item['brand'] ?? ''), ENT_QUOTES) ?>"
                        data-model="<?= htmlspecialchars((string)($item['model'] ?? ''), ENT_QUOTES) ?>"
                        data-serial="<?= htmlspecialchars((string)($item['serial_number'] ?? ''), ENT_QUOTES) ?>"
                        <?= $postedItemId === $itemId ? 'selected' : '' ?>>
                        <?= htmlspecialchars((string)($item['item_name'] ?? 'LCD Item')) ?> (Available: <?= (int)($item['quantity'] ?? 0) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="field">
            <label for="lcd_qty">Quantity</label>
            <input type="number" name="qty" id="lcd_qty" min="1" value="<?= htmlspecialchars((string)$postedQty) ?>" required>
        </div>

        <div class="field">
            <label for="requestedBySelect">Requested By</label>
            <select name="requested_by" id="requestedBySelect" required>
                <option value="">Select requester</option>
                <?php foreach ($requesters as $requester): ?>
                    <?php $requesterName = trim((string)($requester['full_name'] ?: $requester['username'])); ?>
                    <option value="<?= htmlspecialchars($requesterName) ?>" data-site="<?= htmlspecialchars((string)($requester['site'] ?? '')) ?>" <?= $postedRequestedBy === $requesterName ? 'selected' : '' ?>><?= htmlspecialchars($requesterName) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="field">
            <label for="siteSelect">Site</label>
            <select name="site" id="siteSelect" required>
                <option value="">Select site</option>
                <?php foreach ($sites as $site): ?>
                    <?php if ($siteAccessList && !in_array($site, $siteAccessList, true)) continue; ?>
                    <option value="<?= htmlspecialchars($site) ?>" <?= $postedSite === $site ? 'selected' : '' ?>><?= htmlspecialchars($site) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="field">
            <label for="seller_name">Name of Seller/User</label>
            <input type="text" name="seller_name" id="seller_name" value="<?= htmlspecialchars($postedSellerName) ?>" required>
        </div>

        <div class="field">
            <label for="brand">Brand</label>
            <input type="text" name="brand" id="brand" value="<?= htmlspecialchars($postedBrand) ?>" required>
        </div>

        <div class="field">
            <label for="model">Model</label>
            <input type="text" name="model" id="model" value="<?= htmlspecialchars($postedModel) ?>" required>
        </div>

        <div class="field">
            <label for="serial_number">Serial Number</label>
            <input type="text" name="serial_number" id="serial_number" value="<?= htmlspecialchars($postedSerialNumber) ?>" required>
        </div>

        <div class="field">
            <label for="date_deployed">Date Deployed</label>
            <input type="date" name="date_deployed" id="date_deployed" value="<?= htmlspecialchars($postedDateDeployed) ?>" required>
        </div>

        <div class="field">
            <label for="charge_amount">LCD Service Charge (PHP)</label>
            <input type="number" name="charge_amount" id="charge_amount" min="0" step="0.01" value="<?= htmlspecialchars($postedChargeAmount) ?>" placeholder="Optional; default is 0.00">
        </div>

        <div class="field field-full">
            <label for="remarks">Remarks</label>
            <textarea name="remarks" id="remarks" rows="3" placeholder="Optional additional note"><?= htmlspecialchars($postedRemarks) ?></textarea>
        </div>
    </div>
    <div class="card-footer" style="display:flex;justify-content:flex-end;gap:10px;">
        <a href="stock_out.php" class="btn btn-secondary">Back to Inventory Release</a>
        <button type="submit" name="lcd_release" class="btn">Save LCD Release</button>
    </div>
</form>

<div class="card" style="margin-top:18px;">
    <div class="card-header">
        <h3>LCD Stock Snapshot</h3>
        <p>Current LCD items available for the separated release flow.</p>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Item</th>
                    <th>Brand</th>
                    <th>Model</th>
                    <th>Serial</th>
                    <th>Available Qty</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$lcdItems): ?>
                    <tr><td colspan="5" class="empty-state">No LCD stock found.</td></tr>
                <?php else: ?>
                    <?php foreach ($lcdItems as $item): ?>
                        <tr>
                            <td><?= htmlspecialchars((string)($item['item_name'] ?? 'LCD Item')) ?></td>
                            <td><?= htmlspecialchars((string)($item['brand'] ?? '-')) ?></td>
                            <td><?= htmlspecialchars((string)($item['model'] ?? '-')) ?></td>
                            <td><?= htmlspecialchars((string)($item['serial_number'] ?? '-')) ?></td>
                            <td><?= (int)($item['quantity'] ?? 0) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
(function(){
    const form = document.getElementById('lcdReleaseForm');
    const requester = document.getElementById('requestedBySelect');
    const siteSelect = document.getElementById('siteSelect');
    const itemSelect = document.getElementById('lcd_item_id');
    const brandInput = document.getElementById('brand');
    const modelInput = document.getElementById('model');
    const serialInput = document.getElementById('serial_number');
    const submitBtn = form ? form.querySelector('button[type="submit"]') : null;

    function syncRequesterSite() {
        if (!requester || !siteSelect) return;
        const opt = requester.options[requester.selectedIndex];
        if (!opt) return;
        const mapped = (opt.getAttribute('data-site') || '').trim();
        if (mapped) siteSelect.value = mapped;
    }

    function hydrateFromItem() {
        if (!itemSelect) return;
        const opt = itemSelect.options[itemSelect.selectedIndex];
        if (!opt) return;
        if (brandInput && !brandInput.value.trim()) brandInput.value = opt.getAttribute('data-brand') || '';
        if (modelInput && !modelInput.value.trim()) modelInput.value = opt.getAttribute('data-model') || '';
        if (serialInput && !serialInput.value.trim()) serialInput.value = opt.getAttribute('data-serial') || '';
    }

    if (requester) {
        requester.addEventListener('change', syncRequesterSite);
        if (requester.value) syncRequesterSite();
    }
    if (itemSelect) {
        itemSelect.addEventListener('change', hydrateFromItem);
        if (itemSelect.value) hydrateFromItem();
    }
    if (form) {
        form.addEventListener('submit', function () {
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.textContent = 'Saving...';
            }
        });
    }
})();
</script>
<?php include 'includes/footer.php'; ?>
