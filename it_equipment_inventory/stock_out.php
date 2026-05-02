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
$siteOptions = (($user['role'] ?? '') === 'user' && $userSites) ? $userSites : $sites;
$resolveSiteValue = static function ($siteValue, array $allowedSites, string $fallback = ''): string {
    $normalized = normalize_site_codes($siteValue);
    if ($normalized) {
        return $normalized[0];
    }

    $candidate = strtoupper(trim((string)$siteValue));
    if ($candidate !== '' && in_array($candidate, $allowedSites, true)) {
        return $candidate;
    }

    $fallbackSites = normalize_site_codes($fallback);
    if ($fallbackSites) {
        return $fallbackSites[0];
    }

    $fallbackCandidate = strtoupper(trim($fallback));
    if ($fallbackCandidate !== '' && in_array($fallbackCandidate, $allowedSites, true)) {
        return $fallbackCandidate;
    }

    return '';
};

$usersStmt = $pdo->query("SELECT id, full_name, username, site FROM users ORDER BY full_name ASC, username ASC");
$requesters = [];
foreach ($usersStmt->fetchAll() as $requesterRow) {
    $displayName = trim((string)($requesterRow['full_name'] ?? ''));
    if ($displayName === '') {
        $displayName = trim((string)($requesterRow['username'] ?? ''));
    }
    if ($displayName === '') {
        continue;
    }

    $requesterSites = normalize_site_codes($requesterRow['site'] ?? '');
    $requesters[] = [
        'id' => (int)($requesterRow['id'] ?? 0),
        'value' => $displayName,
        'display_name' => $displayName,
        'sites' => $requesterSites,
        'primary_site' => $requesterSites[0] ?? '',
        'raw_site' => trim((string)($requesterRow['site'] ?? '')),
    ];
}

$postedSelectionsRaw = trim($_POST['selected_items'] ?? '');
$postedRequestedBy = trim($_POST['requested_by'] ?? '');
if ($postedRequestedBy === '') {
    $postedRequestedBy = trim((string)($user['full_name'] ?? ''));
    if ($postedRequestedBy === '') {
        $postedRequestedBy = trim((string)($user['username'] ?? ''));
    }
}
$postedRemarks = trim($_POST['remarks'] ?? '');
$postedChargeAmount = trim($_POST['charge_amount'] ?? '');
$postedSellerName = trim($_POST['seller_name'] ?? '');
$postedBrand = trim($_POST['brand'] ?? '');
$postedModel = trim($_POST['model'] ?? '');
$postedSerialNumber = trim($_POST['serial_number'] ?? '');
$postedDateDeployed = trim($_POST['date_deployed'] ?? '');
$postedSite = $resolveSiteValue($_POST['site'] ?? $activeSite, $siteOptions, $activeSite);

$serializedCategories = ['sfa', 'laptop', 'system_unit', 'monitor', 'ups', 'printer', 'scanner'];
$serializedPlaceholders = implode(',', array_fill(0, count($serializedCategories), '?'));
$itemsStmt = $pdo->prepare("SELECT id, item_name, quantity, category FROM items WHERE COALESCE(category, 'general') NOT IN ($serializedPlaceholders) ORDER BY item_name ASC");
$itemsStmt->execute($serializedCategories);
$items = $itemsStmt->fetchAll();
$itemsById = [];
foreach ($items as $it) {
    $itemsById[(int)$it['id']] = $it;
}

$selectedItems = [];
$reopenItemPickerAfterSuccess = false;
if ($postedSelectionsRaw !== '') {
    $decoded = json_decode($postedSelectionsRaw, true);
    if (is_array($decoded)) {
        foreach ($decoded as $row) {
            $itemId = (int)($row['item_id'] ?? 0);
            $qty = (int)($row['qty'] ?? 0);
            if ($itemId > 0 && $qty > 0 && isset($itemsById[$itemId])) {
                $selectedItems[] = ['item_id' => $itemId, 'qty' => $qty];
            }
        }
    }
}

$stockOutFormSubmitted = $_SERVER['REQUEST_METHOD'] === 'POST'
    && (((string)($_POST['form_action'] ?? '')) === 'stock_out' || isset($_POST['stock_out']));

if ($stockOutFormSubmitted) {
    $requested_by = $postedRequestedBy;
    $remarks = $postedRemarks;
    $charge_amount = $postedChargeAmount;
    $seller_name = $postedSellerName;
    $brand = $postedBrand;
    $model = $postedModel;
    $serial_number = $postedSerialNumber;
    $date_deployed = $postedDateDeployed;
    $site = $postedSite;

    if (!$selectedItems || $requested_by === '' || $site === '') {
        $error = 'Please complete all required fields.';
    } else {
        $selectedRows = [];
        $hasLcd = false;
        $hasNonLcd = false;
        $releasedLcdInThisRequest = false;

        foreach ($selectedItems as $sel) {
            $item = $itemsById[$sel['item_id']] ?? null;
            if (!$item) {
                $error = 'One or more selected items are invalid.';
                break;
            }
            $isLcd = (($item['category'] ?? '') === 'lcd' || stripos((string)$item['item_name'], 'lcd') !== false);
            $requestedQty = (int)$sel['qty'];
            if ($isLcd) {
                $hasLcd = true;
                $requestedQty = 1;
            } else {
                $hasNonLcd = true;
            }
            if ((int)$item['quantity'] < $requestedQty) {
                $error = 'Not enough stock available for ' . $item['item_name'] . '.';
                break;
            }
            $selectedRows[] = ['item' => $item, 'qty' => $requestedQty, 'is_lcd' => $isLcd];
        }

        if ($error === '' && $hasLcd && $hasNonLcd) {
            $error = 'LCD item cannot be combined with other items in one release.';
        } elseif ($error === '' && $hasLcd && count($selectedRows) !== 1) {
            $error = 'Only one LCD item can be released at a time.';
        } elseif ($error === '' && $hasLcd && (int)($selectedRows[0]['qty'] ?? 0) !== 1) {
            $error = 'LCD quantity is fixed to 1 per release.';
        } elseif ($error === '' && $hasLcd && ($seller_name === '' || $brand === '' || $model === '' || $serial_number === '' || $date_deployed === '')) {
            $error = 'Please complete all LCD repair details.';
        } elseif ($error === '' && $hasLcd && ($charge_amount === '' || !is_numeric($charge_amount) || (float)$charge_amount < 0)) {
            $error = 'Please enter a valid LCD service charge amount.';
        } elseif ($error === '' && !$hasLcd && $remarks === '') {
            $error = 'Please enter remarks.';
        }

        if ($error === '') {
            $pdo->beginTransaction();
            try {
                foreach ($selectedRows as $row) {
                    $item = $row['item'];
                    $qty = $row['qty'];
                    $isLcd = $row['is_lcd'];

                    $newQty = (int)$item['quantity'] - $qty;
                    $up = $pdo->prepare('UPDATE items SET quantity = ? WHERE id = ?');
                    $up->execute([$newQty, $item['id']]);

                    $log = $pdo->prepare("INSERT INTO stock_transactions (
                        item_id, transaction_type, quantity, requested_by, processed_by, transaction_date, remarks,
                        seller_name, brand, model, serial_number, date_deployed, site, receive_status
                    ) VALUES (?, 'out', ?, ?, ?, GETDATE(), ?, ?, ?, ?, ?, ?, ?, 'pending')");
                    $log->execute([
                        $item['id'],
                        $qty,
                        $requested_by,
                        $user['id'],
                        $isLcd ? number_format((float)$charge_amount, 2, '.', '') : $remarks,
                        $isLcd ? $seller_name : null,
                        $isLcd ? $brand : null,
                        $isLcd ? $model : null,
                        $isLcd ? $serial_number : null,
                        $isLcd ? $date_deployed : null,
                        $site,
                    ]);
                }

                $pdo->commit();
                $releasedLcdInThisRequest = $hasLcd;
                $message = 'Stock out request saved successfully.';
                $postedSelectionsRaw = '';
                $selectedItems = [];
                if ($releasedLcdInThisRequest) {
                    $reopenItemPickerAfterSuccess = true;
                    $postedRemarks = '';
                    $postedChargeAmount = '';
                    $postedSellerName = '';
                    $postedBrand = '';
                    $postedModel = '';
                    $postedSerialNumber = '';
                    $postedDateDeployed = '';
                    if ($postedSite === '') {
                        $postedSite = $resolveSiteValue($activeSite, $siteOptions, $activeSite);
                    }
                } else {
                    $postedRequestedBy = '';
                    $postedRemarks = '';
                    $postedChargeAmount = '';
                    $postedSellerName = '';
                    $postedBrand = '';
                    $postedModel = '';
                    $postedSerialNumber = '';
                    $postedDateDeployed = '';
                    $postedSite = $activeSite;
                }

                $itemsStmt->execute($serializedCategories);
                $items = $itemsStmt->fetchAll();
                $itemsById = [];
                foreach ($items as $it) {
                    $itemsById[(int)$it['id']] = $it;
                }
            } catch (Exception $e) {
                $pdo->rollBack();
                $error = 'Transaction failed: ' . $e->getMessage();
            }
        }
    }
}

include 'includes/header.php';
$lcdStockCount = 0;
$totalRegularStock = 0;
foreach ($items as $stockItem) {
    $qtyNow = (int)($stockItem['quantity'] ?? 0);
    $totalRegularStock += $qtyNow;
    if ((($stockItem['category'] ?? '') === 'lcd') || stripos((string)($stockItem['item_name'] ?? ''), 'lcd') !== false) {
        $lcdStockCount += $qtyNow;
    }
}
?>
<section class="page-hero">
    <div class="page-hero-grid">
        <div>
            <span class="hero-kicker">Inventory Release</span>
            <h1>Release items faster</h1>
        </div>
        <div class="page-hero-side">
            <div class="hero-stat"><span>Available items</span><strong><?= (int)$totalRegularStock ?></strong><small>Total releasable quantity across non-serialized inventory.</small></div>
            <div class="hero-stat"><span>LCD stock</span><strong><?= (int)$lcdStockCount ?></strong><small>LCD quantity ready for replacement requests and reporting.</small></div>
        </div>
    </div>
</section>
<div class="info-banner"><div class="icon">i</div><div>Use this page for regular inventory releases and LCD replacement stock only. If the item has a serial number, release it through <strong><a href="device_dispatch.php">Asset Dispatch</a></strong> instead.</div></div>
<?php if ($message): ?><div class="alert alert-success"><?= htmlspecialchars($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<section class="section-shell">
    <div class="section-shell-head">
        <div>
            <h3>Release Item</h3>
            <p>Release general inventory only. Open the item picker to select one or more items with per-item quantity. Serialized devices are excluded here.</p>
        </div>
    </div>
    <form method="POST" id="stockOutForm" autocomplete="off">
        <label>Select Item</label>
        <div class="picker-shell">
            <button type="button" class="btn btn-secondary" id="openItemPicker">Select Item(s)</button>
            <input type="hidden" name="selected_items" id="selected_items" value='<?= htmlspecialchars($postedSelectionsRaw, ENT_QUOTES) ?>'>
            <input type="hidden" name="form_action" id="stockOutFormAction" value="stock_out">
            <div id="selectedItemsSummary" class="selected-items-summary muted">No item selected.</div>
        </div>

        <label>Requested By</label>
        <select name="requested_by" id="requestedBySelect" required>
            <option value="">-- Select User --</option>
            <?php foreach ($requesters as $requester): ?>
                <?php $requesterValue = (string)($requester['value'] ?? ''); ?>
                <option value="<?= htmlspecialchars($requesterValue) ?>"
                        data-site="<?= htmlspecialchars((string)($requester['primary_site'] ?? '')) ?>"
                        data-sites="<?= htmlspecialchars(implode(',', $requester['sites'] ?? []), ENT_QUOTES) ?>"
                        data-raw-site="<?= htmlspecialchars((string)($requester['raw_site'] ?? ''), ENT_QUOTES) ?>"
                        <?= $postedRequestedBy === $requesterValue ? 'selected' : '' ?>>
                    <?= htmlspecialchars((string)($requester['display_name'] ?? $requesterValue)) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <label>Site</label>
        <?php if (($user['role'] ?? '') === 'user' && $userSites): ?>
            <?php if (count($userSites) === 1): ?>
                <input type="text" value="<?= htmlspecialchars($activeSite) ?>" disabled>
                <input type="hidden" name="site" id="siteSelect" value="<?= htmlspecialchars($activeSite) ?>">
            <?php else: ?>
                <select name="site" id="siteSelect" required data-default-site="<?= htmlspecialchars($postedSite !== "" ? $postedSite : $activeSite, ENT_QUOTES) ?>">
                    <?php foreach ($userSites as $site): ?>
                        <option value="<?= $site ?>" <?= $postedSite === $site ? 'selected' : '' ?>><?= $site ?></option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>
        <?php else: ?>
            <select name="site" id="siteSelect" required data-default-site="<?= htmlspecialchars($postedSite !== "" ? $postedSite : $activeSite, ENT_QUOTES) ?>">
                <option value="">-- Select Site --</option>
                <?php foreach ($sites as $site): ?>
                    <option value="<?= $site ?>" <?= $postedSite === $site ? 'selected' : '' ?>><?= $site ?></option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>

        <input type="hidden" name="seller_name" id="seller_name" value="<?= htmlspecialchars($postedSellerName) ?>">
        <input type="hidden" name="brand" id="brand" value="<?= htmlspecialchars($postedBrand) ?>">
        <input type="hidden" name="model" id="model" value="<?= htmlspecialchars($postedModel) ?>">
        <input type="hidden" name="serial_number" id="serial_number" value="<?= htmlspecialchars($postedSerialNumber) ?>">
        <input type="hidden" name="date_deployed" id="date_deployed" value="<?= htmlspecialchars($postedDateDeployed) ?>">
        <input type="hidden" name="charge_amount" id="charge_amount" value="<?= htmlspecialchars($postedChargeAmount) ?>">

        <div id="lcdDetailsSummaryWrap" class="conditional-section hidden">
            <div class="lcd-summary-card">
                <div class="lcd-summary-head">
                    <div>
                        <h3 class="section-title">LCD Repair Details</h3>
                        <p class="small">Details for the selected LCD release.</p>
                    </div>
                    <button type="button" class="btn btn-secondary btn-sm" id="editLcdDetailsBtn">Edit Details</button>
                </div>
                <div id="lcdDetailsSummary" class="lcd-summary-grid"></div>
            </div>
        </div>

        <div id="generalRemarksWrap">
            <label>Remarks</label>
            <textarea name="remarks" id="remarks" placeholder="Example: Repair request, replacement, office setup"><?= htmlspecialchars($postedRemarks) ?></textarea>
        </div>

        <button type="submit" name="stock_out" class="btn">Confirm Release</button>
    </form>
</section>

<div class="modal-backdrop hidden" id="itemPickerModal" aria-hidden="true">
    <div class="modal-card modal-lg modal-item-picker" role="dialog" aria-modal="true" aria-labelledby="itemPickerTitle">
        <div class="modal-head">
            <div>
                <h3 id="itemPickerTitle">Select item(s)</h3>
            </div>
            <button type="button" class="icon-btn" id="closeItemPicker">&times;</button>
        </div>
        <div class="modal-body">
            <div class="item-picker-grid">
                <?php foreach ($items as $item): ?>
                    <?php $isLcd = (($item['category'] ?? '') === 'lcd' || stripos((string)$item['item_name'], 'lcd') !== false); ?>
                    <label class="item-picker-card <?= (int)$item['quantity'] <= 0 ? 'is-disabled' : '' ?> <?= $isLcd ? 'is-lcd-item' : '' ?>" data-item-card data-item-id="<?= (int)$item['id'] ?>" data-is-lcd="<?= $isLcd ? '1' : '0' ?>">
                        <div class="item-picker-top">
                            <span class="item-picker-check">
                                <input type="checkbox" class="pick-item" data-item-id="<?= (int)$item['id'] ?>" data-is-lcd="<?= $isLcd ? '1' : '0' ?>" data-base-disabled="<?= (int)$item['quantity'] <= 0 ? '1' : '0' ?>" <?= (int)$item['quantity'] <= 0 ? 'disabled' : '' ?>>
                            </span>
                            <div class="item-picker-title-wrap">
                                <span class="item-picker-title"><?= htmlspecialchars($item['item_name']) ?></span>
                                <span class="item-picker-meta"><?= htmlspecialchars(strtoupper((string)($item['category'] ?? 'general'))) ?></span>
                            </div>
                            <div class="item-picker-available">
                                <span>Total available</span>
                                <strong><?= (int)$item['quantity'] ?></strong>
                            </div>
                        </div>
                        <div class="item-picker-bottom">
                            <span class="item-picker-qty-label">Qty</span>
                            <input type="number" min="1" max="<?= $isLcd ? 1 : (int)$item['quantity'] ?>" value="1" class="pick-qty" data-item-id="<?= (int)$item['id'] ?>" data-is-lcd="<?= $isLcd ? '1' : '0' ?>" data-base-disabled="<?= ((int)$item['quantity'] <= 0 || $isLcd) ? '1' : '0' ?>" <?= ((int)$item['quantity'] <= 0 || $isLcd) ? 'disabled' : '' ?>>
                        </div>
                    </label>
                <?php endforeach; ?>
            </div>
            <p class="small">Note: LCD is always quantity 1 only. When you click an LCD item, a confirmation prompt will appear before the LCD repair details form opens.</p>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn btn-secondary" id="clearItemPicker">Cancel</button>
            <button type="button" class="btn" id="applyItemPicker">Apply Selection</button>
        </div>
    </div>
</div>

<div class="modal-backdrop hidden" id="lcdDetailsModal" aria-hidden="true">
    <div class="modal-card modal-md" role="dialog" aria-modal="true" aria-labelledby="lcdDetailsTitle">
        <div class="modal-head">
            <div>
                <h3 id="lcdDetailsTitle">LCD Repair Details</h3>
                <p class="small">Complete the details for the selected LCD, then confirm release here. After save, you can select another LCD again.</p>
            </div>
            <button type="button" class="icon-btn" id="closeLcdDetailsModal">&times;</button>
        </div>
        <div class="modal-body">
            <div class="lcd-modal-form">
                <div class="lcd-selected-pill" id="lcdModalSelectedItem">No LCD selected.</div>
                <div class="lcd-inline-grid">
                    <div>
                        <label for="lcd_modal_requested_by">Requested By</label>
                        <select id="lcd_modal_requested_by" required>
                            <option value="">-- Select User --</option>
                            <?php foreach ($requesters as $requester): ?>
                                <?php $requesterValue = (string)($requester['value'] ?? ''); ?>
                                <option value="<?= htmlspecialchars($requesterValue) ?>"
                                        data-site="<?= htmlspecialchars((string)($requester['primary_site'] ?? '')) ?>"
                                        data-sites="<?= htmlspecialchars(implode(',', $requester['sites'] ?? []), ENT_QUOTES) ?>"
                                        data-raw-site="<?= htmlspecialchars((string)($requester['raw_site'] ?? ''), ENT_QUOTES) ?>"
                                        <?= $postedRequestedBy === $requesterValue ? 'selected' : '' ?>>
                                    <?= htmlspecialchars((string)($requester['display_name'] ?? $requesterValue)) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="lcd_modal_site">Site</label>
                        <?php if (($user['role'] ?? '') === 'user' && $userSites): ?>
                            <?php if (count($userSites) === 1): ?>
                                <input type="text" id="lcd_modal_site_text" value="<?= htmlspecialchars($postedSite !== '' ? $postedSite : $activeSite) ?>" disabled>
                                <input type="hidden" id="lcd_modal_site" value="<?= htmlspecialchars($postedSite !== '' ? $postedSite : $activeSite) ?>">
                            <?php else: ?>
                                <select id="lcd_modal_site" required data-default-site="<?= htmlspecialchars($postedSite !== '' ? $postedSite : $activeSite, ENT_QUOTES) ?>">
                                    <?php foreach ($userSites as $site): ?>
                                        <option value="<?= $site ?>" <?= $postedSite === $site ? 'selected' : '' ?>><?= $site ?></option>
                                    <?php endforeach; ?>
                                </select>
                            <?php endif; ?>
                        <?php else: ?>
                            <select id="lcd_modal_site" required data-default-site="<?= htmlspecialchars($postedSite !== '' ? $postedSite : $activeSite, ENT_QUOTES) ?>">
                                <option value="">-- Select Site --</option>
                                <?php foreach ($sites as $site): ?>
                                    <option value="<?= $site ?>" <?= $postedSite === $site ? 'selected' : '' ?>><?= $site ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                    </div>
                </div>
                <label for="lcd_modal_seller_name">Name of Seller/User</label>
                <input type="text" id="lcd_modal_seller_name" autocomplete="off" value="<?= htmlspecialchars($postedSellerName) ?>" placeholder="Example: Juan Dela Cruz / Seller Name">
                <label for="lcd_modal_brand">Brand</label>
                <input type="text" id="lcd_modal_brand" autocomplete="off" value="<?= htmlspecialchars($postedBrand) ?>" placeholder="Example: Samsung, Dell, HP">
                <label for="lcd_modal_model">Model</label>
                <input type="text" id="lcd_modal_model" autocomplete="off" value="<?= htmlspecialchars($postedModel) ?>" placeholder="Example: A05, A03s">
                <label for="lcd_modal_serial_number">Serial Number</label>
                <input type="text" id="lcd_modal_serial_number" autocomplete="off" value="<?= htmlspecialchars($postedSerialNumber) ?>" placeholder="Example: SN-123456789">
                <label for="lcd_modal_date_deployed">Date Deployed</label>
                <input type="date" id="lcd_modal_date_deployed" value="<?= htmlspecialchars($postedDateDeployed) ?>">
                <label for="lcd_modal_charge_amount">LCD Service Charge (PHP)</label>
                <input type="number" id="lcd_modal_charge_amount" autocomplete="off" min="0" step="0.01" value="<?= htmlspecialchars($postedChargeAmount) ?>" placeholder="Example: 1500.00">
            </div>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn btn-secondary" id="cancelLcdDetailsBtn">Cancel</button>
            <button type="button" class="btn" id="confirmLcdReleaseBtn">Confirm Release</button>
        </div>
    </div>
</div>

<script>
(function () {
    var restoreKey = 'it_inventory_restore_scroll_stock_out';
    try {
        var savedY = sessionStorage.getItem(restoreKey);
        if (savedY !== null) {
            sessionStorage.removeItem(restoreKey);
            window.addEventListener('load', function () {
                window.scrollTo(0, parseInt(savedY, 10) || 0);
            });
        }
    } catch (e) {}

    document.addEventListener('DOMContentLoaded', function () {
        var form = document.getElementById('stockOutForm');
        if (!form) return;
        form.addEventListener('submit', function () {
            try {
                sessionStorage.setItem(restoreKey, String(window.scrollY || window.pageYOffset || 0));
            } catch (e) {}
        });
    });
})();
</script>

<section class="modern-table-shell">
    <div class="section-shell-head">
        <div><h3>Available Inventory Snapshot</h3><p>Quick view of releasable stock and low quantity items before you confirm a release.</p></div>
    </div>
<div class="table-wrap">
<table>
    <thead>
        <tr><th>Item</th><th>Available Qty</th><th>Status</th></tr>
    </thead>
    <tbody>
        <?php foreach ($items as $item):
            $statusClass = $item['quantity'] <= 0 ? 'status-out' : ($item['quantity'] <= 5 ? 'status-low' : 'status-ok');
            $statusText = $item['quantity'] <= 0 ? 'Out of Stock' : ($item['quantity'] <= 5 ? 'Low Stock' : 'Available');
        ?>
        <tr>
            <td><?= htmlspecialchars($item['item_name']) ?></td>
            <td><?= (int)$item['quantity'] ?></td>
            <td class="<?= $statusClass ?>"><?= $statusText ?></td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>
</div>
</section>
<script>
(function () {
    const items = <?= json_encode(array_values(array_map(function($item){
        return [
            'id' => (int)$item['id'],
            'item_name' => (string)$item['item_name'],
            'quantity' => (int)$item['quantity'],
            'category' => (string)($item['category'] ?? 'general')
        ];
    }, $items)), JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) ?>;

    const modal = document.getElementById('itemPickerModal');
    const openBtn = document.getElementById('openItemPicker');
    const closeBtn = document.getElementById('closeItemPicker');
    const clearBtn = document.getElementById('clearItemPicker');
    const applyBtn = document.getElementById('applyItemPicker');
    const hiddenInput = document.getElementById('selected_items');
    const formActionInput = document.getElementById('stockOutFormAction');
    const summary = document.getElementById('selectedItemsSummary');
    const lcdDetailsSummaryWrap = document.getElementById('lcdDetailsSummaryWrap');
    const lcdDetailsSummary = document.getElementById('lcdDetailsSummary');
    const editLcdDetailsBtn = document.getElementById('editLcdDetailsBtn');
    const generalRemarksWrap = document.getElementById('generalRemarksWrap');
    const remarksField = document.getElementById('remarks');
    const chargeAmount = document.getElementById('charge_amount');
    const lcdHiddenFields = {
        seller_name: document.getElementById('seller_name'),
        brand: document.getElementById('brand'),
        model: document.getElementById('model'),
        serial_number: document.getElementById('serial_number'),
        date_deployed: document.getElementById('date_deployed'),
        charge_amount: document.getElementById('charge_amount')
    };
    const lcdModal = document.getElementById('lcdDetailsModal');
    const closeLcdDetailsModalBtn = document.getElementById('closeLcdDetailsModal');
    const cancelLcdDetailsBtn = document.getElementById('cancelLcdDetailsBtn');
    const confirmLcdReleaseBtn = document.getElementById('confirmLcdReleaseBtn');
    const lcdModalSelectedItem = document.getElementById('lcdModalSelectedItem');
    const lcdModalFields = {
        seller_name: document.getElementById('lcd_modal_seller_name'),
        brand: document.getElementById('lcd_modal_brand'),
        model: document.getElementById('lcd_modal_model'),
        serial_number: document.getElementById('lcd_modal_serial_number'),
        date_deployed: document.getElementById('lcd_modal_date_deployed'),
        charge_amount: document.getElementById('lcd_modal_charge_amount')
    };
    const requestedBySelect = document.getElementById('requestedBySelect');
    const siteSelect = document.getElementById('siteSelect');
    const lcdModalRequestedBy = document.getElementById('lcd_modal_requested_by');
    const lcdModalSite = document.getElementById('lcd_modal_site');
    const reopenItemPickerAfterSuccess = <?= $reopenItemPickerAfterSuccess ? 'true' : 'false' ?>;

    const form = document.getElementById('stockOutForm');
    const submitBtn = form ? form.querySelector('button[type="submit"][name="stock_out"]') : null;

    function showClientError(message) {
        let box = document.getElementById('stockOutClientError');
        if (!box && form) {
            box = document.createElement('div');
            box.id = 'stockOutClientError';
            box.className = 'alert alert-danger';
            form.parentNode.insertBefore(box, form);
        }
        if (box) {
            box.textContent = message;
            box.style.display = '';
        }
    }

    function clearClientError() {
        const box = document.getElementById('stockOutClientError');
        if (box) box.style.display = 'none';
    }

    function parseSelected() {
        try {
            const parsed = JSON.parse(hiddenInput.value || '[]');
            return Array.isArray(parsed) ? parsed : [];
        } catch (e) {
            return [];
        }
    }

    function isLcd(item) {
        const cat = (item.category || '').toLowerCase();
        const name = (item.item_name || '').toLowerCase();
        return cat === 'lcd' || name.indexOf('lcd') !== -1;
    }

    function selectedState() {
        const parsed = parseSelected();
        return parsed.map(function (row) {
            const item = items.find(function (it) { return Number(it.id) === Number(row.item_id); });
            return item ? { item: item, qty: Number(row.qty || 0) } : null;
        }).filter(Boolean);
    }

    function updateSummary() {
        const rows = selectedState();
        if (!rows.length) {
            summary.textContent = 'No item selected.';
        } else {
            summary.innerHTML = rows.map(function (row) {
                return '<span class="summary-pill">' + row.item.item_name.replace(/</g, '&lt;') + ' x ' + row.qty + '</span>';
            }).join(' ');
        }

        const hasLcd = rows.some(function (row) { return isLcd(row.item); });
        const show = hasLcd && rows.length === 1;
        if (lcdDetailsSummaryWrap) lcdDetailsSummaryWrap.classList.toggle('hidden', !show);
        if (generalRemarksWrap) generalRemarksWrap.classList.toggle('hidden', show);
        if (remarksField) {
            remarksField.required = !show;
            if (show) remarksField.value = '';
        }

        Object.keys(lcdHiddenFields).forEach(function (key) {
            if (lcdHiddenFields[key]) {
                lcdHiddenFields[key].required = false;
            }
        });

        if (show) {
            renderLcdDetailsSummary(rows[0].item);
        } else {
            clearLcdDetails(false);
        }
    }

    function syncModalFromHidden() {
        const parsed = parseSelected();
        document.querySelectorAll('.pick-item').forEach(function (checkbox) {
            const id = Number(checkbox.getAttribute('data-item-id'));
            const found = parsed.find(function (row) { return Number(row.item_id) === id; });
            checkbox.checked = !!found;
            const qtyInput = document.querySelector('.pick-qty[data-item-id="' + id + '"]');
            if (qtyInput) {
                const isQtyLcd = qtyInput.getAttribute('data-is-lcd') === '1';
                qtyInput.value = isQtyLcd ? 1 : (found ? Number(found.qty || 1) : 1);
            }
            updateCardState(id);
        });
        refreshPickerLocks();
    }

    function updateCardState(id) {
        const card = document.querySelector('[data-item-card][data-item-id="' + id + '"]');
        const checkbox = document.querySelector('.pick-item[data-item-id="' + id + '"]');
        if (!card || !checkbox) return;
        card.classList.toggle('is-selected', !!checkbox.checked);
    }

    function refreshPickerLocks() {
        const checkedBoxes = Array.from(document.querySelectorAll('.pick-item:checked'));
        const selectedLcdCheckbox = checkedBoxes.find(function (checkbox) {
            return checkbox.getAttribute('data-is-lcd') === '1';
        }) || null;

        document.querySelectorAll('.pick-item').forEach(function (checkbox) {
            const id = Number(checkbox.getAttribute('data-item-id'));
            const card = document.querySelector('[data-item-card][data-item-id="' + id + '"]');
            const qtyInput = document.querySelector('.pick-qty[data-item-id="' + id + '"]');
            const itemIsLcd = checkbox.getAttribute('data-is-lcd') === '1';
            const baseDisabled = checkbox.getAttribute('data-base-disabled') === '1';
            let locked = false;

            if (selectedLcdCheckbox) {
                locked = Number(selectedLcdCheckbox.getAttribute('data-item-id')) !== id;
            }

            if (card) {
                card.classList.toggle('is-locked', locked);
            }

            if (!checkbox.checked && locked) {
                checkbox.disabled = true;
            } else if (!baseDisabled) {
                checkbox.disabled = false;
            }

            if (qtyInput) {
                qtyInput.value = itemIsLcd ? 1 : qtyInput.value;
                if (itemIsLcd) {
                    qtyInput.disabled = true;
                } else {
                    qtyInput.disabled = locked || !checkbox.checked;
                }
            }
        });
    }

    function applyPickerSelection(closeAfterApply) {
        clearClientError();
        const selected = [];
        let selectedLcd = null;
        document.querySelectorAll('.pick-item:checked').forEach(function (checkbox) {
            const id = Number(checkbox.getAttribute('data-item-id'));
            const item = getItemById(id);
            if (!item) {
                return;
            }
            const itemIsLcd = isLcd(item);
            if (itemIsLcd) {
                selected.length = 0;
                selectedLcd = id;
                selected.push({ item_id: id, qty: 1 });
                return;
            }
            if (selectedLcd !== null) {
                return;
            }
            const qtyInput = document.querySelector('.pick-qty[data-item-id="' + id + '"]');
            const max = Number(qtyInput ? qtyInput.getAttribute('max') || '1' : '1');
            const qty = Math.max(1, Math.min(max, Number(qtyInput ? qtyInput.value : 1)));
            selected.push({ item_id: id, qty: qty });
        });
        hiddenInput.value = JSON.stringify(selected);
        updateSummary();
        if (selectedLcd !== null) {
            closeModal();
            openLcdDetailsModal();
            return;
        }
        if (closeAfterApply) {
            closeModal();
        }
    }

    function selectedLcdRow() {
        const rows = selectedState();
        return rows.find(function (row) { return isLcd(row.item); }) || null;
    }

    function syncLcdHeaderFieldsFromMain() {
        if (lcdModalRequestedBy && requestedBySelect) {
            lcdModalRequestedBy.value = requestedBySelect.value || '';
        }
        if (lcdModalSite && siteSelect) {
            lcdModalSite.value = siteSelect.value || '';
        }
    }

    function syncMainFieldsFromLcdHeader() {
        if (requestedBySelect && lcdModalRequestedBy) {
            requestedBySelect.value = lcdModalRequestedBy.value || '';
        }
        if (siteSelect && lcdModalSite) {
            siteSelect.value = lcdModalSite.value || '';
        }
    }

    function syncLcdModalFromHidden() {
        syncLcdHeaderFieldsFromMain();
        Object.keys(lcdModalFields).forEach(function (key) {
            if (lcdModalFields[key] && lcdHiddenFields[key]) {
                lcdModalFields[key].value = lcdHiddenFields[key].value || '';
            }
        });
        const lcdRow = selectedLcdRow();
        lcdModalSelectedItem.textContent = lcdRow ? ('Selected LCD: ' + lcdRow.item.item_name) : 'No LCD selected.';
    }

    function renderLcdDetailsSummary(item) {
        if (!lcdDetailsSummary) return;
        const fields = [
            ['Selected LCD', item ? item.item_name : '-'],
            ['Requested By', requestedBySelect ? requestedBySelect.value : ''],
            ['Site', siteSelect ? siteSelect.value : ''],
            ['Seller/User', lcdHiddenFields.seller_name ? lcdHiddenFields.seller_name.value : ''],
            ['Brand', lcdHiddenFields.brand ? lcdHiddenFields.brand.value : ''],
            ['Model', lcdHiddenFields.model ? lcdHiddenFields.model.value : ''],
            ['Serial Number', lcdHiddenFields.serial_number ? lcdHiddenFields.serial_number.value : ''],
            ['Date Deployed', lcdHiddenFields.date_deployed ? lcdHiddenFields.date_deployed.value : ''],
            ['Service Charge', lcdHiddenFields.charge_amount && lcdHiddenFields.charge_amount.value ? ('PHP ' + lcdHiddenFields.charge_amount.value) : '']
        ];
        lcdDetailsSummary.innerHTML = fields.map(function (entry) {
            return '<div class="lcd-summary-item"><span>' + entry[0] + '</span><strong>' + ((entry[1] || '').toString().replace(/</g, '&lt;') || '-') + '</strong></div>';
        }).join('');
    }

    function clearLcdDetails(clearHiddenSelection) {
        Object.keys(lcdHiddenFields).forEach(function (key) {
            if (lcdHiddenFields[key]) lcdHiddenFields[key].value = '';
            if (lcdModalFields[key]) lcdModalFields[key].value = '';
        });
        if (lcdDetailsSummary) lcdDetailsSummary.innerHTML = '';
        if (clearHiddenSelection) {
            hiddenInput.value = '[]';
            syncModalFromHidden();
        }
    }

    function openLcdDetailsModal() {
        syncLcdModalFromHidden();
        lcdModal.classList.remove('hidden');
        lcdModal.setAttribute('aria-hidden', 'false');
    }

    function closeLcdDetailsModal() {
        lcdModal.classList.add('hidden');
        lcdModal.setAttribute('aria-hidden', 'true');
    }

    function validateAndStoreLcdDetails() {
        clearClientError();
        syncMainFieldsFromLcdHeader();
        if (!requestedBySelect || !String(requestedBySelect.value || '').trim()) {
            showClientError('Please select Requested By before confirming release.');
            if (lcdModalRequestedBy) lcdModalRequestedBy.focus();
            return false;
        }
        if (!siteSelect || !String(siteSelect.value || '').trim()) {
            showClientError('Please select Site before confirming release.');
            if (lcdModalSite) lcdModalSite.focus();
            return false;
        }
        const requiredKeys = ['seller_name', 'brand', 'model', 'serial_number', 'date_deployed', 'charge_amount'];
        for (const key of requiredKeys) {
            const field = lcdModalFields[key];
            const value = String(field && field.value ? field.value : '').trim();
            if (!value) {
                showClientError('Please complete all LCD repair details.');
                if (field) field.focus();
                return false;
            }
        }
        const chargeValue = Number(lcdModalFields.charge_amount.value || 0);
        if (!Number.isFinite(chargeValue) || chargeValue < 0) {
            showClientError('Please enter a valid LCD service charge amount.');
            lcdModalFields.charge_amount.focus();
            return false;
        }
        Object.keys(lcdModalFields).forEach(function (key) {
            if (lcdHiddenFields[key]) {
                lcdHiddenFields[key].value = lcdModalFields[key].value || '';
            }
        });
        const lcdRow = selectedLcdRow();
        if (lcdRow) renderLcdDetailsSummary(lcdRow.item);
        return true;
    }

    function openModal() {
        syncModalFromHidden();
        modal.classList.remove('hidden');
        modal.setAttribute('aria-hidden', 'false');
    }
    function closeModal() {
        modal.classList.add('hidden');
        modal.setAttribute('aria-hidden', 'true');
    }

    openBtn.addEventListener('click', openModal);
    closeBtn.addEventListener('click', closeModal);
    if (editLcdDetailsBtn) {
        editLcdDetailsBtn.addEventListener('click', openLcdDetailsModal);
    }
    if (closeLcdDetailsModalBtn) {
        closeLcdDetailsModalBtn.addEventListener('click', function () {
            closeLcdDetailsModal();
        });
    }
    if (lcdModalRequestedBy) {
        lcdModalRequestedBy.addEventListener('change', function () {
            if (requestedBySelect) {
                requestedBySelect.value = lcdModalRequestedBy.value || '';
                syncRequesterSite();
            }
            syncLcdHeaderFieldsFromMain();
        });
    }
    if (lcdModalSite) {
        lcdModalSite.addEventListener('change', function () {
            syncMainFieldsFromLcdHeader();
        });
    }
    if (cancelLcdDetailsBtn) {
        cancelLcdDetailsBtn.addEventListener('click', function () {
            if (!lcdHiddenFields.seller_name.value && !lcdHiddenFields.brand.value && !lcdHiddenFields.model.value && !lcdHiddenFields.serial_number.value && !lcdHiddenFields.date_deployed.value && !lcdHiddenFields.charge_amount.value) {
                clearLcdDetails(true);
                updateSummary();
            }
            closeLcdDetailsModal();
        });
    }
    if (confirmLcdReleaseBtn) {
        confirmLcdReleaseBtn.addEventListener('click', function () {
            if (!validateAndStoreLcdDetails()) return;
            if (formActionInput) {
                formActionInput.value = 'stock_out';
            }
            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit(submitBtn || undefined);
            } else {
                form.submit();
            }
        });
    }
    modal.addEventListener('click', function (e) {
        if (e.target === modal) closeModal();
    });
    if (lcdModal) {
        lcdModal.addEventListener('click', function (e) {
            if (e.target === lcdModal) closeLcdDetailsModal();
        });
    }
    clearBtn.addEventListener('click', function () {
        syncModalFromHidden();
        clearClientError();
        closeModal();
    });
    function getItemById(id) {
        return items.find(function (it) { return Number(it.id) === Number(id); }) || null;
    }

    function enforcePickerRules(checkbox) {
        if (!checkbox) {
            refreshPickerLocks();
            return;
        }
        const id = Number(checkbox.getAttribute('data-item-id'));
        const activeItem = getItemById(id);
        if (!activeItem) {
            refreshPickerLocks();
            return;
        }

        const activeIsLcd = isLcd(activeItem);
        let removed = false;

        if (checkbox.checked && activeIsLcd) {
            const confirmOpenLcd = window.confirm('Proceed to LCD Release?\n\nThis will clear your current item selection and open the LCD repair details form.');
            if (!confirmOpenLcd) {
                checkbox.checked = false;
                updateCardState(id);
                refreshPickerLocks();
                clearClientError();
                return;
            }
            document.querySelectorAll('.pick-item').forEach(function (otherCheckbox) {
                const otherId = Number(otherCheckbox.getAttribute('data-item-id'));
                if (otherId !== id && otherCheckbox.checked) {
                    otherCheckbox.checked = false;
                    updateCardState(otherId);
                    removed = true;
                }
            });
            const ownQtyInput = document.querySelector('.pick-qty[data-item-id="' + id + '"]');
            if (ownQtyInput) ownQtyInput.value = 1;
        } else if (checkbox.checked) {
            document.querySelectorAll('.pick-item[data-is-lcd="1"]').forEach(function (lcdCheckbox) {
                if (lcdCheckbox.checked) {
                    lcdCheckbox.checked = false;
                    updateCardState(Number(lcdCheckbox.getAttribute('data-item-id')));
                    removed = true;
                }
            });
        }

        updateCardState(id);
        refreshPickerLocks();

        if (removed) {
            showClientError(activeIsLcd
                ? 'LCD is one item only per release. Previous selections were cleared automatically.'
                : 'Regular items cannot be combined with LCD items. The LCD selection was cleared.');
        }

        if (checkbox.checked && activeIsLcd) {
            applyPickerSelection(true);
        }
    }

    document.querySelectorAll('.pick-item').forEach(function (checkbox) {
        checkbox.addEventListener('change', function () {
            const id = Number(checkbox.getAttribute('data-item-id'));
            clearClientError();
            enforcePickerRules(checkbox);
            updateCardState(id);
        });
    });

    document.querySelectorAll('.pick-qty').forEach(function (qtyInput) {
        qtyInput.addEventListener('click', function (event) {
            event.stopPropagation();
        });
        qtyInput.addEventListener('input', function () {
            if (qtyInput.getAttribute('data-is-lcd') === '1') {
                qtyInput.value = 1;
                return;
            }
            const max = Number(qtyInput.getAttribute('max') || '1');
            const min = Number(qtyInput.getAttribute('min') || '1');
            let value = Number(qtyInput.value || min);
            if (value < min) value = min;
            if (max > 0 && value > max) value = max;
            qtyInput.value = value;
        });
    });

    applyBtn.addEventListener('click', function () {
        applyPickerSelection(true);
    });

    function normalizeSiteList(rawValue) {
        return String(rawValue || '')
            .split(/[|,]/)
            .map(function (site) { return site.trim().toUpperCase(); })
            .filter(Boolean);
    }

    function availableSiteValues() {
        if (!siteSelect || siteSelect.tagName !== 'SELECT') {
            return [];
        }
        return Array.from(siteSelect.options)
            .map(function (option) { return String(option.value || '').trim().toUpperCase(); })
            .filter(Boolean);
    }

    function resolveSiteValue(candidates) {
        const candidateList = Array.isArray(candidates) ? candidates : normalizeSiteList(candidates);
        const available = availableSiteValues();
        return candidateList.find(function (candidate) {
            return available.indexOf(candidate) !== -1;
        }) || '';
    }

    function syncRequesterSite() {
        if (!requestedBySelect || !siteSelect || siteSelect.tagName !== 'SELECT') return;
        const selectedOption = requestedBySelect.options[requestedBySelect.selectedIndex];
        const currentValue = String(siteSelect.value || '').trim().toUpperCase();
        const requesterSites = normalizeSiteList(
            (selectedOption && selectedOption.getAttribute('data-sites'))
            || (selectedOption && selectedOption.getAttribute('data-site'))
            || ''
        );

        if (currentValue && requesterSites.indexOf(currentValue) !== -1 && resolveSiteValue([currentValue])) {
            return;
        }

        const preferredSite = resolveSiteValue(requesterSites);
        if (preferredSite) {
            siteSelect.value = preferredSite;
            if (lcdModalSite) lcdModalSite.value = preferredSite;
            return;
        }

        if (resolveSiteValue([currentValue])) {
            return;
        }

        const defaultSite = resolveSiteValue(siteSelect.getAttribute('data-default-site') || '');
        if (defaultSite) {
            siteSelect.value = defaultSite;
            if (lcdModalSite) lcdModalSite.value = defaultSite;
            return;
        }

        const firstAvailable = availableSiteValues()[0] || '';
        if (firstAvailable) {
            siteSelect.value = firstAvailable;
            if (lcdModalSite) lcdModalSite.value = firstAvailable;
        }
    }

    if (form) {
        form.addEventListener('submit', function (event) {
            clearClientError();
            const rows = selectedState();
            const hasLcd = rows.some(function (row) { return isLcd(row.item); });
            const showLcd = hasLcd && rows.length === 1;
            hiddenInput.setCustomValidity(rows.length ? '' : 'Please select at least one item.');
            if (!rows.length) {
                event.preventDefault();
                showClientError('Please select at least one item before confirming release.');
                return;
            }
            if (showLcd) {
                const requiredKeys = ['seller_name', 'brand', 'model', 'serial_number', 'date_deployed', 'charge_amount'];
                const missingKey = requiredKeys.find(function (key) {
                    return !String(lcdHiddenFields[key] && lcdHiddenFields[key].value ? lcdHiddenFields[key].value : '').trim();
                });
                if (missingKey) {
                    event.preventDefault();
                    showClientError('Please complete the LCD Repair Details modal before confirming release.');
                    openLcdDetailsModal();
                    return;
                }
            }
            if (!form.reportValidity()) {
                event.preventDefault();
                return;
            }
            if (formActionInput) {
                formActionInput.value = 'stock_out';
            }
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.textContent = 'Saving...';
            }
        });
    }

    if (requestedBySelect) {
        requestedBySelect.addEventListener('change', function () {
            syncRequesterSite();
            syncLcdHeaderFieldsFromMain();
        });
        if (requestedBySelect.value) syncRequesterSite();
    }
    if (siteSelect) {
        siteSelect.addEventListener('change', syncLcdHeaderFieldsFromMain);
    }

    updateSummary();
    syncLcdHeaderFieldsFromMain();
    if (reopenItemPickerAfterSuccess) {
        openModal();
    }
})();
</script>
<style>
.lcd-summary-card{border:1px solid #cfe0ff;background:#f8fbff;border-radius:16px;padding:16px 18px;margin-top:4px}
.lcd-summary-head{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:14px}
.lcd-summary-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
.lcd-summary-item{border:1px solid #dbeafe;background:#fff;border-radius:12px;padding:12px}
.lcd-summary-item span{display:block;font-size:12px;font-weight:700;color:#64748b;margin-bottom:4px}
.lcd-summary-item strong{display:block;color:#0f172a;word-break:break-word}
.lcd-modal-form{display:grid;gap:12px}
.lcd-inline-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
.lcd-selected-pill{display:inline-flex;align-items:center;padding:8px 12px;border-radius:999px;background:#eef2ff;color:#1e3a8a;font-size:13px;font-weight:700;margin-bottom:4px}
.btn-sm{padding:8px 12px;font-size:13px}
.picker-shell{display:flex;flex-direction:column;gap:10px}
.selected-items-summary{min-height:24px}
.summary-pill{display:inline-flex;align-items:center;padding:6px 10px;border-radius:999px;background:#eef2ff;color:#1e3a8a;font-size:13px;font-weight:600;margin:0 8px 8px 0}
.modal-backdrop{position:fixed;inset:0;background:rgba(15,23,42,.45);display:flex;align-items:center;justify-content:center;z-index:9999;padding:20px}
.modal-backdrop.hidden{display:none}
.modal-card{background:#fff;border-radius:18px;box-shadow:0 20px 50px rgba(15,23,42,.2);width:min(960px,100%);max-height:90vh;overflow:hidden;display:flex;flex-direction:column}
.modal-lg{width:min(980px,100%)}
.modal-md{width:min(620px,100%)}
.modal-item-picker{max-width:760px}
.modal-head,.modal-foot{padding:16px 20px;border-bottom:1px solid #e5e7eb;display:flex;align-items:center;justify-content:space-between;gap:12px}
.modal-foot{border-bottom:0;border-top:1px solid #e5e7eb}
.modal-body{padding:16px 20px;overflow:auto}
.icon-btn{border:0;background:#f1f5f9;color:#0f172a;border-radius:10px;width:36px;height:36px;font-size:24px;line-height:1;cursor:pointer}
.btn-secondary{background:#475569;color:#fff}
.muted{color:#64748b}
.item-picker-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.item-picker-card{border:1px solid #cfe0ff;border-radius:14px;padding:14px 16px;display:flex;flex-direction:column;gap:16px;cursor:pointer;background:#fff;transition:.18s ease box-shadow,.18s ease border-color,.18s ease transform}
.item-picker-card:hover{border-color:#8fb5ff;box-shadow:0 8px 24px rgba(37,99,235,.08);transform:translateY(-1px)}
.item-picker-card.is-selected{border-color:#2563eb;background:#f8fbff;box-shadow:0 10px 26px rgba(37,99,235,.12)}
.item-picker-card.is-disabled{opacity:.6;cursor:not-allowed;background:#f8fafc}
.item-picker-card.is-locked{opacity:.45;cursor:not-allowed;background:#f8fafc;box-shadow:none;transform:none}
.item-picker-card.is-locked:hover{border-color:#cfe0ff;box-shadow:none;transform:none}
.item-picker-top{display:grid;grid-template-columns:auto minmax(0,1fr) auto;gap:12px;align-items:start}
.item-picker-check{padding-top:2px}
.item-picker-check input{width:16px;height:16px}
.item-picker-title-wrap{display:flex;flex-direction:column;gap:4px;min-width:0}
.item-picker-title{font-weight:700;color:#0f172a;line-height:1.25;word-break:break-word}
.item-picker-meta{font-size:11px;font-weight:700;color:#64748b;letter-spacing:.04em}
.item-picker-available{display:flex;flex-direction:column;align-items:flex-end;text-align:right;min-width:96px}
.item-picker-available span{font-size:11px;color:#64748b}
.item-picker-available strong{font-size:16px;color:#0f172a}
.item-picker-bottom{display:flex;align-items:center;gap:10px;padding-left:24px}
.item-picker-qty-label{font-size:12px;font-weight:700;color:#334155}
.pick-qty{width:72px;padding:7px 10px;border:1px solid #cbd5e1;border-radius:10px}
@media (max-width: 720px){.item-picker-grid{grid-template-columns:1fr}.modal-item-picker{max-width:95vw}.item-picker-bottom{padding-left:0}.lcd-summary-grid{grid-template-columns:1fr}.lcd-inline-grid{grid-template-columns:1fr}}
</style>
<?php include 'includes/footer.php'; ?>