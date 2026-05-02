<?php
require_once 'config/db.php';
require_once 'includes/auth.php';
require_admin();
refresh_session_user($pdo);

$message = '';
$error = '';
$sites = all_site_codes();
$currentAdminId = (int)(current_user()['id'] ?? 0);
$assetDeviceTypes = [
    'sfa' => 'SFA Device',
    'laptop' => 'Laptop',
    'system_unit' => 'System Unit',
    'monitor' => 'Monitor',
    'ups' => 'UPS',
    'printer' => 'Printer',
    'scanner' => 'Scanner',
];

function set_users_flash(string $type, string $text): void {
    $_SESSION['users_flash'] = ['type' => $type, 'text' => $text];
}

function redirect_users_page(string $anchor = ''): void {
    $target = 'users.php' . ($anchor !== '' ? '#' . ltrim($anchor, '#') : '');
    header('Location: ' . $target);
    exit;
}

$brandModelFormState = $_SESSION['users_brand_model_form'] ?? [
    'device_type' => 'sfa',
    'brand_name' => '',
    'model_name' => '',
];
unset($_SESSION['users_brand_model_form']);
$selectedAssetDeviceType = (string)($brandModelFormState['device_type'] ?? 'sfa');
$selectedAssetBrandName = (string)($brandModelFormState['brand_name'] ?? '');
$selectedAssetModelName = (string)($brandModelFormState['model_name'] ?? '');

$itemLibraryFormState = $_SESSION['users_item_library_form'] ?? [
    'item_name' => '',
];
unset($_SESSION['users_item_library_form']);
$selectedLibraryItemName = (string)($itemLibraryFormState['item_name'] ?? '');

$flash = $_SESSION['users_flash'] ?? null;
unset($_SESSION['users_flash']);
if (is_array($flash) && isset($flash['type'], $flash['text'])) {
    if ($flash['type'] === 'success') {
        $message = (string)$flash['text'];
    } elseif ($flash['type'] === 'error') {
        $error = (string)$flash['text'];
    }
}

function posted_site_value(array $source, string $sitesKey, string $allKey): ?string {
    if (isset($source[$allKey])) {
        return 'ALL';
    }
    $selectedSites = normalize_site_codes($source[$sitesKey] ?? []);
    return $selectedSites ? implode(',', $selectedSites) : null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_user'])) {
    $full_name = trim($_POST['full_name'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $role = $_POST['role'] ?? 'user';
    $siteValue = posted_site_value($_POST, 'sites', 'all_sites');

    if ($full_name === '' || $username === '' || $password === '' || !in_array($role, ['admin', 'finance', 'user'], true)) {
        $error = 'Please provide complete user details.';
    } elseif ($siteValue === null) {
        $error = 'Please select at least one site or choose all sites access.';
    } else {
        $check = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
        $check->execute([$username]);
        if ($check->fetch()) {
            $error = 'Username already exists.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare('INSERT INTO users (full_name, username, password, role, site, created_at) VALUES (?, ?, ?, ?, ?, NOW())');
            $stmt->execute([$full_name, $username, $hash, $role, $siteValue]);
            $message = 'User account created successfully.';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_user'])) {
    $editId = (int)($_POST['user_id'] ?? 0);
    $full_name = trim($_POST['edit_full_name'] ?? '');
    $username = trim($_POST['edit_username'] ?? '');
    $role = $_POST['edit_role'] ?? 'user';
    $siteValue = posted_site_value($_POST, 'edit_sites', 'edit_all_sites');

    if ($editId <= 0 || $full_name === '' || $username === '' || !in_array($role, ['admin', 'finance', 'user'], true)) {
        $error = 'Please complete the edit form properly.';
    } elseif ($siteValue === null) {
        $error = 'Please select at least one site or choose all sites access.';
    } else {
        $check = $pdo->prepare('SELECT id FROM users WHERE username = ? AND id <> ? LIMIT 1');
        $check->execute([$username, $editId]);
        if ($check->fetch()) {
            $error = 'Username already exists.';
        } else {
            $stmt = $pdo->prepare('UPDATE users SET full_name = ?, username = ?, role = ?, site = ? WHERE id = ?');
            $stmt->execute([$full_name, $username, $role, $siteValue, $editId]);
            refresh_session_user($pdo);
            $message = 'User account updated successfully.';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reset_user_password'])) {
    $resetId = (int)($_POST['reset_user_id'] ?? 0);
    $newPassword = trim($_POST['reset_password'] ?? '');

    if ($resetId <= 0 || $newPassword === '') {
        $error = 'Please enter a new password.';
    } else {
        $stmt = $pdo->prepare('UPDATE users SET password = ? WHERE id = ?');
        $stmt->execute([password_hash($newPassword, PASSWORD_DEFAULT), $resetId]);
        if ($resetId === $currentAdminId) {
            refresh_session_user($pdo);
        }
        $message = 'Password reset successfully.';
    }
}



if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_brand_model'])) {
    $deviceType = trim($_POST['asset_device_type'] ?? 'sfa');
    $brandName = trim($_POST['asset_brand_name'] ?? '');
    $modelName = trim($_POST['asset_model_name'] ?? '');

    $_SESSION['users_brand_model_form'] = [
        'device_type' => $deviceType,
        'brand_name' => $brandName,
        'model_name' => $modelName,
    ];

    if (!array_key_exists($deviceType, $assetDeviceTypes) || $brandName === '' || $modelName === '') {
        set_users_flash('error', 'Please complete device type, brand, and model.');
    } else {
        $stmt = $pdo->prepare('INSERT INTO asset_brand_models (device_type, brand_name, model_name, created_by) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE is_active = 1, brand_name = VALUES(brand_name), model_name = VALUES(model_name)');
        $stmt->execute([$deviceType, $brandName, $modelName, $currentAdminId ?: null]);
        $_SESSION['users_brand_model_form'] = [
            'device_type' => $deviceType,
            'brand_name' => '',
            'model_name' => '',
        ];
        set_users_flash('success', 'Brand and model saved successfully.');
    }
    redirect_users_page('brand-model-library');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_item_library'])) {
    $itemName = trim($_POST['library_item_name'] ?? '');
    $_SESSION['users_item_library_form'] = [
        'item_name' => $itemName,
    ];

    if ($itemName === '') {
        set_users_flash('error', 'Please enter an item name.');
    } else {
        $itemCategory = stripos($itemName, 'LCD ') === 0 ? 'lcd' : 'general';
        $stmt = $pdo->prepare('INSERT INTO admin_item_library (item_name, item_category, created_by) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE is_active = 1, item_name = VALUES(item_name)');
        $stmt->execute([$itemName, $itemCategory, $currentAdminId ?: null]);
        $_SESSION['users_item_library_form'] = ['item_name' => ''];
        set_users_flash('success', 'Item library entry saved successfully.');
    }
    redirect_users_page('item-library');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_item_library'])) {
    $itemLibraryId = (int)($_POST['item_library_id'] ?? 0);
    if ($itemLibraryId <= 0) {
        set_users_flash('error', 'Invalid item selected.');
    } else {
        $stmt = $pdo->prepare('DELETE FROM admin_item_library WHERE id = ? LIMIT 1');
        $stmt->execute([$itemLibraryId]);
        set_users_flash('success', 'Item library entry deleted successfully.');
    }
    redirect_users_page('item-library');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_brand_model'])) {
    $brandModelId = (int)($_POST['brand_model_id'] ?? 0);
    if ($brandModelId <= 0) {
        set_users_flash('error', 'Invalid brand/model selected.');
    } else {
        $stmt = $pdo->prepare('DELETE FROM asset_brand_models WHERE id = ? LIMIT 1');
        $stmt->execute([$brandModelId]);
        set_users_flash('success', 'Brand/model deleted successfully.');
    }
    redirect_users_page('brand-model-library');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_user'])) {
    $deleteId = (int)($_POST['delete_user_id'] ?? 0);
    if ($deleteId <= 0) {
        $error = 'Invalid user selected.';
    } elseif ($deleteId === $currentAdminId) {
        $error = 'You cannot delete your own admin account.';
    } else {
        $stmt = $pdo->prepare('DELETE FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$deleteId]);
        $message = 'User deleted successfully.';
    }
}

$users = $pdo->query('SELECT id, full_name, username, role, site, created_at FROM users ORDER BY created_at DESC')->fetchAll();
function category_display_name(string $value): string {
    $map = [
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
    $key = strtolower(trim($value));
    return $map[$key] ?? ucwords(str_replace('_', ' ', $value));
}

$brandModelRows = $pdo->query('SELECT abm.id, abm.device_type, abm.brand_name, abm.model_name, abm.created_at, u.full_name AS created_by_name FROM asset_brand_models abm LEFT JOIN users u ON u.id = abm.created_by ORDER BY abm.device_type ASC, abm.brand_name ASC, abm.model_name ASC')->fetchAll();
$itemLibraryRows = $pdo->query('SELECT ail.id, ail.item_name, ail.item_category, ail.created_at, u.full_name AS created_by_name FROM admin_item_library ail LEFT JOIN users u ON u.id = ail.created_by WHERE ail.is_active = 1 ORDER BY ail.item_category ASC, ail.item_name ASC')->fetchAll();
include 'includes/header.php';
?>
<h2>User Accounts</h2>
<?php if ($message): ?><div class="alert alert-success"><?= htmlspecialchars($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<div class="form-card">
    <h3>Create User / Admin / Finance</h3>
    <form method="POST" id="createUserForm">
        <label>Full Name</label>
        <input type="text" name="full_name" required>
        <label>Username</label>
        <input type="text" name="username" required>
        <label>Password</label>
        <input type="password" name="password" required>
        <label>Role</label>
        <select name="role" id="roleField" required>
            <option value="user">User</option>
            <option value="finance">Finance</option>
            <option value="admin">Admin</option>
        </select>
        <div id="siteFieldWrap">
            <label>Site Access</label>
            <label class="site-check-option site-check-master"><input type="checkbox" name="all_sites" id="allSitesToggle" value="1"> <span>All Sites Access</span></label>
            <div class="site-check-grid" id="siteCheckboxGrid">
                <?php foreach ($sites as $site): ?>
                    <label class="site-check-option"><input type="checkbox" name="sites[]" value="<?= $site ?>"> <span><?= $site ?></span></label>
                <?php endforeach; ?>
            </div>
            <small class="muted">Pwede 1, 2, 3, or all sites access.</small>
        </div>
        <button type="submit" name="create_user" class="btn">Create Account</button>
    </form>
</div>

<div class="table-wrap">
<table>
    <thead><tr><th>Full Name</th><th>Username</th><th>Role</th><th>Site Access</th><th>Date Created</th><th>Action</th></tr></thead>
    <tbody>
        <?php foreach ($users as $u): $userSites = normalize_site_codes($u['site'] ?? ''); $hasAllSites = has_all_site_access($u['site'] ?? ''); ?>
        <tr>
            <td><?= htmlspecialchars($u['full_name']) ?></td>
            <td><?= htmlspecialchars($u['username']) ?></td>
            <td><?= htmlspecialchars(strtoupper($u['role'])) ?></td>
            <td><?= htmlspecialchars($hasAllSites ? 'ALL SITES' : ($userSites ? implode(', ', $userSites) : '-')) ?></td>
            <td><?= htmlspecialchars($u['created_at']) ?></td>
            <td class="action-stack">
                <button type="button" class="btn btn-secondary btn-sm js-open-edit-user"
                    data-user-id="<?= (int)$u['id'] ?>"
                    data-full-name="<?= htmlspecialchars($u['full_name'], ENT_QUOTES) ?>"
                    data-username="<?= htmlspecialchars($u['username'], ENT_QUOTES) ?>"
                    data-role="<?= htmlspecialchars($u['role'], ENT_QUOTES) ?>"
                    data-all-sites="<?= $hasAllSites ? '1' : '0' ?>"
                    data-sites="<?= htmlspecialchars(implode(',', $userSites), ENT_QUOTES) ?>">Edit</button>
                <button type="button" class="btn btn-sm js-open-reset-user"
                    data-user-id="<?= (int)$u['id'] ?>"
                    data-full-name="<?= htmlspecialchars($u['full_name'], ENT_QUOTES) ?>">Reset Password</button>
                <?php if ((int)$u['id'] !== $currentAdminId): ?>
                    <form method="POST" class="inline-form" onsubmit="return confirm('Delete this user account?');">
                        <input type="hidden" name="delete_user_id" value="<?= (int)$u['id'] ?>">
                        <button type="submit" name="delete_user" class="btn btn-danger btn-sm">Delete</button>
                    </form>
                <?php else: ?>
                    <span class="muted">Current Admin</span>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>

</div>

<div class="form-card" id="brand-model-library">
    <h3>Brand / Model Library</h3>
    <p class="muted">Admin can maintain the master list here. Anything you add will appear in Finance &gt; Add Serialized Asset.</p>
    <form method="POST" class="brand-model-form">
        <div class="three-col">
            <div>
                <label>Device Type</label>
                <select name="asset_device_type" required>
                    <?php foreach ($assetDeviceTypes as $deviceKey => $deviceLabel): ?>
                        <option value="<?= htmlspecialchars($deviceKey) ?>" <?= $selectedAssetDeviceType === $deviceKey ? 'selected' : '' ?>><?= htmlspecialchars($deviceLabel) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Brand</label>
                <input type="text" name="asset_brand_name" placeholder="Example: Samsung" value="<?= htmlspecialchars($selectedAssetBrandName) ?>" required>
            </div>
            <div>
                <label>Model</label>
                <input type="text" name="asset_model_name" placeholder="Example: A05" value="<?= htmlspecialchars($selectedAssetModelName) ?>" required>
            </div>
        </div>
        <button type="submit" name="add_brand_model" class="btn">Save Brand / Model</button>
    </form>
</div>
<div class="table-wrap">
<table>
    <thead><tr><th>Device Type</th><th>Brand</th><th>Model</th><th>Added By</th><th>Date Added</th><th>Action</th></tr></thead>
    <tbody>
        <?php if (!$brandModelRows): ?>
            <tr><td colspan="6" class="muted">No brand/model library records yet.</td></tr>
        <?php else: ?>
            <?php foreach ($brandModelRows as $row): ?>
            <tr>
                <td><?= htmlspecialchars($assetDeviceTypes[$row['device_type']] ?? strtoupper($row['device_type'])) ?></td>
                <td><?= htmlspecialchars($row['brand_name']) ?></td>
                <td><?= htmlspecialchars($row['model_name']) ?></td>
                <td><?= htmlspecialchars($row['created_by_name'] ?: 'Admin') ?></td>
                <td><?= htmlspecialchars($row['created_at']) ?></td>
                <td>
                    <form method="POST" class="inline-form" onsubmit="return confirm('Delete this brand/model entry?');">
                        <input type="hidden" name="brand_model_id" value="<?= (int)$row['id'] ?>">
                        <button type="submit" name="delete_brand_model" class="btn btn-danger btn-sm">Delete</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
        <?php endif; ?>
    </tbody>
</table>
</div>

<div class="form-card" id="item-library">
    <h3>Item Library</h3>
    <p class="muted">Admin can add new selectable items here. Anything you add will appear in Asset Registry &gt; Add New Item.</p>
    <form method="POST" class="brand-model-form">
        <div>
            <label>Item Name</label>
            <input type="text" name="library_item_name" placeholder="Example: Gomo Sim, Keyboard Mouse, Bond Paper" value="<?= htmlspecialchars($selectedLibraryItemName) ?>" required>
        </div>
        <button type="submit" name="add_item_library" class="btn">Save Item</button>
    </form>
</div>
<div class="table-wrap">
<table>
    <thead><tr><th>Item Name</th><th>Category</th><th>Added By</th><th>Date Added</th><th>Action</th></tr></thead>
    <tbody>
        <?php if (!$itemLibraryRows): ?>
            <tr><td colspan="5" class="muted">No item library records yet.</td></tr>
        <?php else: ?>
            <?php foreach ($itemLibraryRows as $row): ?>
            <tr>
                <td><?= htmlspecialchars($row['item_name']) ?></td>
                <td><?= htmlspecialchars(category_display_name($row['item_category'] ?? 'general')) ?></td>
                <td><?= htmlspecialchars($row['created_by_name'] ?: 'Admin') ?></td>
                <td><?= htmlspecialchars($row['created_at']) ?></td>
                <td>
                    <form method="POST" class="inline-form" onsubmit="return confirm('Delete this item library entry?');">
                        <input type="hidden" name="item_library_id" value="<?= (int)$row['id'] ?>">
                        <button type="submit" name="delete_item_library" class="btn btn-danger btn-sm">Delete</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
        <?php endif; ?>
    </tbody>
</table>
</div>

<div class="modal-overlay" id="editUserModal" style="display:none;">
    <div class="modal-dialog" style="max-width:720px;">
        <div class="modal-head"><h3>Edit User Access</h3><button type="button" class="btn btn-secondary btn-sm" id="closeEditUserModal">Close</button></div>
        <form method="POST" class="modal-body" id="editUserForm">
            <input type="hidden" name="user_id" id="editUserId">
            <label>Full Name</label>
            <input type="text" name="edit_full_name" id="editFullName" required>
            <label>Username</label>
            <input type="text" name="edit_username" id="editUsername" required>
            <label>Role</label>
            <select name="edit_role" id="editRoleField" required>
                <option value="user">User</option>
                <option value="finance">Finance</option>
                <option value="admin">Admin</option>
            </select>
            <div id="editSiteFieldWrap">
                <label>Site Access</label>
                <label class="site-check-option site-check-master"><input type="checkbox" name="edit_all_sites" id="editAllSitesToggle" value="1"> <span>All Sites Access</span></label>
                <div class="site-check-grid">
                    <?php foreach ($sites as $site): ?>
                        <label class="site-check-option"><input type="checkbox" name="edit_sites[]" value="<?= $site ?>"> <span><?= $site ?></span></label>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="modal-foot">
                <button type="submit" name="update_user" class="btn">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<div class="form-card" id="item-library">
    <h3>Item Library</h3>
    <p class="muted">Admin can add new selectable items here. Anything you add will appear in Asset Registry &gt; Add New Item.</p>
    <form method="POST" class="brand-model-form">
        <div>
            <label>Item Name</label>
            <input type="text" name="library_item_name" placeholder="Example: Gomo Sim, Keyboard Mouse, Bond Paper" value="<?= htmlspecialchars($selectedLibraryItemName) ?>" required>
        </div>
        <button type="submit" name="add_item_library" class="btn">Save Item</button>
    </form>
</div>
<div class="table-wrap">
<table>
    <thead><tr><th>Item Name</th><th>Category</th><th>Added By</th><th>Date Added</th><th>Action</th></tr></thead>
    <tbody>
        <?php if (!$itemLibraryRows): ?>
            <tr><td colspan="5" class="muted">No item library records yet.</td></tr>
        <?php else: ?>
            <?php foreach ($itemLibraryRows as $row): ?>
            <tr>
                <td><?= htmlspecialchars($row['item_name']) ?></td>
                <td><?= htmlspecialchars(category_display_name($row['item_category'] ?? 'general')) ?></td>
                <td><?= htmlspecialchars($row['created_by_name'] ?: 'Admin') ?></td>
                <td><?= htmlspecialchars($row['created_at']) ?></td>
                <td>
                    <form method="POST" class="inline-form" onsubmit="return confirm('Delete this item library entry?');">
                        <input type="hidden" name="item_library_id" value="<?= (int)$row['id'] ?>">
                        <button type="submit" name="delete_item_library" class="btn btn-danger btn-sm">Delete</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
        <?php endif; ?>
    </tbody>
</table>
</div>

<div class="modal-overlay" id="resetPasswordModal" style="display:none;">
    <div class="modal-dialog" style="max-width:520px;">
        <div class="modal-head"><h3>Reset Password</h3><button type="button" class="btn btn-secondary btn-sm" id="closeResetPasswordModal">Close</button></div>
        <form method="POST" class="modal-body">
            <input type="hidden" name="reset_user_id" id="resetUserId">
            <label>User</label>
            <input type="text" id="resetUserName" disabled>
            <label>New Password</label>
            <input type="text" name="reset_password" id="resetPasswordField" required placeholder="Enter new password">
            <div class="modal-foot">
                <button type="submit" name="reset_user_password" class="btn">Save New Password</button>
            </div>
        </form>
    </div>
</div>

<style>
.site-check-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(120px,1fr));gap:10px;margin-bottom:8px}
.site-check-option{display:flex;align-items:center;gap:8px;padding:10px 12px;border:1px solid #d8e2f0;border-radius:12px;background:#fff}
.site-check-master{margin-bottom:10px;max-width:240px}
.action-stack{display:flex;gap:8px;flex-wrap:wrap;align-items:center}
.inline-form{display:inline}
</style>
<script>
(function(){
    const roleField = document.getElementById('roleField');
    const siteWrap = document.getElementById('siteFieldWrap');
    const allSitesToggle = document.getElementById('allSitesToggle');
    const createSiteCheckboxes = siteWrap.querySelectorAll('input[name="sites[]"]');

    const editRoleField = document.getElementById('editRoleField');
    const editSiteWrap = document.getElementById('editSiteFieldWrap');
    const editAllSitesToggle = document.getElementById('editAllSitesToggle');
    const editSiteCheckboxes = editSiteWrap.querySelectorAll('input[name="edit_sites[]"]');

    const editModal = document.getElementById('editUserModal');
    const resetModal = document.getElementById('resetPasswordModal');

    function toggleSiteWrap(selectEl, wrapEl){
        wrapEl.classList.remove('hidden');
    }

    function syncAllSitesToggle(toggleEl, checkboxes){
        const disableChecks = !!toggleEl.checked;
        checkboxes.forEach(cb => {
            cb.disabled = disableChecks;
            if (disableChecks) cb.checked = false;
        });
    }

    roleField.addEventListener('change', function(){ toggleSiteWrap(roleField, siteWrap); });
    editRoleField.addEventListener('change', function(){ toggleSiteWrap(editRoleField, editSiteWrap); });
    allSitesToggle.addEventListener('change', function(){ syncAllSitesToggle(allSitesToggle, createSiteCheckboxes); });
    editAllSitesToggle.addEventListener('change', function(){ syncAllSitesToggle(editAllSitesToggle, editSiteCheckboxes); });
    toggleSiteWrap(roleField, siteWrap);
    toggleSiteWrap(editRoleField, editSiteWrap);
    syncAllSitesToggle(allSitesToggle, createSiteCheckboxes);
    syncAllSitesToggle(editAllSitesToggle, editSiteCheckboxes);

    function setEditSites(sitesCsv, hasAllSites){
        const selected = sitesCsv ? sitesCsv.split(',').map(v => v.trim()).filter(Boolean) : [];
        editAllSitesToggle.checked = hasAllSites;
        editSiteCheckboxes.forEach(cb => {
            cb.checked = selected.includes(cb.value);
        });
        syncAllSitesToggle(editAllSitesToggle, editSiteCheckboxes);
    }

    document.querySelectorAll('.js-open-edit-user').forEach(btn => {
        btn.addEventListener('click', function(){
            document.getElementById('editUserId').value = this.dataset.userId || '';
            document.getElementById('editFullName').value = this.dataset.fullName || '';
            document.getElementById('editUsername').value = this.dataset.username || '';
            editRoleField.value = this.dataset.role || 'user';
            setEditSites(this.dataset.sites || '', this.dataset.allSites === '1');
            toggleSiteWrap(editRoleField, editSiteWrap);
            editModal.style.display = 'flex';
        });
    });

    document.querySelectorAll('.js-open-reset-user').forEach(btn => {
        btn.addEventListener('click', function(){
            document.getElementById('resetUserId').value = this.dataset.userId || '';
            document.getElementById('resetUserName').value = this.dataset.fullName || '';
            document.getElementById('resetPasswordField').value = '';
            resetModal.style.display = 'flex';
        });
    });

    document.getElementById('closeEditUserModal').addEventListener('click', function(){ editModal.style.display='none'; });
    document.getElementById('closeResetPasswordModal').addEventListener('click', function(){ resetModal.style.display='none'; });
    editModal.addEventListener('click', function(e){ if(e.target === editModal){ editModal.style.display='none'; } });
    resetModal.addEventListener('click', function(e){ if(e.target === resetModal){ resetModal.style.display='none'; } });

    const scrollableHashes = ['#brand-model-library', '#item-library'];
    if (scrollableHashes.includes(window.location.hash)) {
        const targetSection = document.querySelector(window.location.hash);
        if (targetSection) {
            requestAnimationFrame(function(){
                targetSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
            });
        }
    }
})();
</script>
<?php include 'includes/footer.php'; ?>
