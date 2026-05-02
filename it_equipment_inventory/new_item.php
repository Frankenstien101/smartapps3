<?php
require_once 'config/db.php';
require_once 'includes/auth.php';
require_login();

$message = '';
$error = '';
$user = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_item'])) {
    $item_name = trim($_POST['item_name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $quantity = (int)($_POST['quantity'] ?? 0);
    $remarks = trim($_POST['remarks'] ?? '');

    if ($item_name === '' || $quantity < 0) {
        $error = 'Please provide valid item details.';
    } else {
        $check = $pdo->prepare('SELECT id FROM items WHERE item_name = ? LIMIT 1');
        $check->execute([$item_name]);
        if ($check->fetch()) {
            $error = 'Item already exists. Use Stock In page to add more stock.';
        } else {
            $stmt = $pdo->prepare('INSERT INTO items (item_name, description, quantity, created_by, created_at) VALUES (?, ?, ?, ?, NOW())');
            $stmt->execute([$item_name, $description, $quantity, $user['id']]);

            $itemId = $pdo->lastInsertId();
            $stmt2 = $pdo->prepare('INSERT INTO stock_transactions (item_id, transaction_type, quantity, requested_by, processed_by, transaction_date, remarks) VALUES (?, "in", ?, ?, ?, NOW(), ?)');
            $stmt2->execute([$itemId, $quantity, $user['full_name'], $user['id'], $remarks !== '' ? $remarks : 'Initial stock entry']);

            $message = 'New item created successfully.';
        }
    }
}

include 'includes/header.php';
?>
<h2>Create New Item</h2>
<?php if ($message): ?><div class="alert alert-success"><?= htmlspecialchars($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<div class="form-card">
    <h3>Add Brand New Item</h3>
    <form method="POST">
        <label>Item Name</label>
        <input type="text" name="item_name" required>
        <label>Description</label>
        <textarea name="description" placeholder="Example: Dell keyboard, 8GB RAM, LAN cable"></textarea>
        <label>Initial Quantity</label>
        <input type="number" name="quantity" min="0" required>
        <label>Remarks</label>
        <textarea name="remarks" placeholder="Example: Newly purchased item, first inventory entry"></textarea>
        <button type="submit" name="add_item" class="btn">Create Item</button>
    </form>
</div>
<?php include 'includes/footer.php'; ?>
