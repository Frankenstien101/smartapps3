<?php
require_once 'config/db.php';
require_once 'includes/auth.php';
require_once 'includes/item_display.php';
require_finance_or_admin();
$currentUser = current_user();
$currentUserName = trim((string)($currentUser['full_name'] ?? $currentUser['username'] ?? 'Finance Team'));

$site = $_GET['site'] ?? '';
$status = $_GET['status'] ?? '';
$message = '';
$error = '';
$serialCategories = ['sfa','laptop','system_unit','monitor','ups','printer','scanner'];
$serialCategoryLookup = array_fill_keys($serialCategories, true);

$queryParams = array_filter([
    'site' => $site !== '' ? $site : null,
    'status' => $status !== '' ? $status : null,
], static fn($value) => $value !== null && $value !== '');
$formAction = 'finance_requests.php' . ($queryParams ? ('?' . http_build_query($queryParams)) : '');
$categoryLabels = [
    'sfa' => 'SFA',
    'laptop' => 'Laptop',
    'system_unit' => 'System Unit',
    'monitor' => 'Monitor',
    'ups' => 'UPS',
    'printer' => 'Printer',
    'scanner' => 'Scanner',
];
finance_ensure_transmittal_schema($pdo);

function finance_column_exists(PDO $pdo, string $table, string $column): bool
{
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME = ? AND COLUMN_NAME = ?");
        $stmt->execute([$table, $column]);
        return (int)$stmt->fetchColumn() > 0;
    } catch (Throwable $e) {
        return false;
    }
}

function finance_exec_ignore_duplicate(PDO $pdo, string $sql): void
{
    try {
        $pdo->exec($sql);
    } catch (PDOException $e) {
        $msg = strtolower((string)$e->getMessage());
        if (
            str_contains($msg, 'already exists') ||
            str_contains($msg, 'duplicate') ||
            str_contains($msg, '2714') ||
            str_contains($msg, '2705')
        ) {
            return;
        }
        throw $e;
    }
}

function finance_ensure_transmittal_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }

    $pdo->exec("
        IF NOT EXISTS (
            SELECT 1
            FROM sys.objects
            WHERE object_id = OBJECT_ID(N'transmittals')
              AND type = 'U'
        )
        BEGIN
            CREATE TABLE transmittals (
                id INT IDENTITY(1,1) PRIMARY KEY,
                transmittal_no VARCHAR(100) NOT NULL UNIQUE,
                site VARCHAR(100) NOT NULL,
                prepared_by VARCHAR(100) NULL,
                received_by VARCHAR(150) NULL,
                from_site VARCHAR(100) NULL,
                transmittal_date DATETIME NOT NULL DEFAULT GETDATE(),
                printed_at DATETIME NULL,
                created_at DATETIME NOT NULL DEFAULT GETDATE()
            );
        END
    ");

    $pdo->exec("
        IF NOT EXISTS (
            SELECT 1
            FROM sys.objects
            WHERE object_id = OBJECT_ID(N'transmittal_items')
              AND type = 'U'
        )
        BEGIN
            CREATE TABLE transmittal_items (
                id INT IDENTITY(1,1) PRIMARY KEY,
                transmittal_id INT NOT NULL,
                stock_transaction_id INT NOT NULL,
                item_name VARCHAR(255) NOT NULL,
                item_type VARCHAR(100) NULL,
                serial_number VARCHAR(120) NULL,
                qty INT NOT NULL DEFAULT 1,
                requested_by VARCHAR(100) NULL,
                remarks VARCHAR(MAX) NULL,
                created_at DATETIME NOT NULL DEFAULT GETDATE()
            );
        END
    ");

    $pdo->exec("
        IF NOT EXISTS (
            SELECT 1
            FROM sys.indexes
            WHERE name = 'idx_transmittal_items_transmittal_id'
              AND object_id = OBJECT_ID(N'transmittal_items')
        )
        BEGIN
            CREATE INDEX idx_transmittal_items_transmittal_id
            ON transmittal_items (transmittal_id);
        END
    ");

    $pdo->exec("
        IF NOT EXISTS (
            SELECT 1
            FROM sys.indexes
            WHERE name = 'idx_transmittal_items_stock_transaction_id'
              AND object_id = OBJECT_ID(N'transmittal_items')
        )
        BEGIN
            CREATE INDEX idx_transmittal_items_stock_transaction_id
            ON transmittal_items (stock_transaction_id);
        END
    ");

    if (!finance_column_exists($pdo, 'stock_transactions', 'transmittal_no')) {
        finance_exec_ignore_duplicate($pdo, "ALTER TABLE stock_transactions ADD transmittal_no VARCHAR(100) NULL");
    }
    if (!finance_column_exists($pdo, 'stock_transactions', 'transmittal_printed')) {
        finance_exec_ignore_duplicate($pdo, "ALTER TABLE stock_transactions ADD transmittal_printed BIT NOT NULL DEFAULT 0");
    }
    if (!finance_column_exists($pdo, 'stock_transactions', 'transmittal_created_at')) {
        finance_exec_ignore_duplicate($pdo, "ALTER TABLE stock_transactions ADD transmittal_created_at DATETIME NULL");
    }
    if (!finance_column_exists($pdo, 'transmittals', 'received_by')) {
        finance_exec_ignore_duplicate($pdo, "ALTER TABLE transmittals ADD received_by VARCHAR(150) NULL");
    }
    if (!finance_column_exists($pdo, 'transmittals', 'from_site')) {
        finance_exec_ignore_duplicate($pdo, "ALTER TABLE transmittals ADD from_site VARCHAR(100) NULL");
    }
    if (!finance_column_exists($pdo, 'transmittal_items', 'serial_number')) {
        finance_exec_ignore_duplicate($pdo, "ALTER TABLE transmittal_items ADD serial_number VARCHAR(120) NULL");
    }

    $done = true;
}

function finance_resolve_request_serial(array $row): string
{
    $serialCandidates = [
        trim((string)($row['serial_number'] ?? '')),
        trim((string)($row['item_serial'] ?? '')),
        trim((string)($row['bound_serial_number'] ?? '')),
    ];

    foreach ($serialCandidates as $serialCandidate) {
        if ($serialCandidate !== '') {
            return $serialCandidate;
        }
    }

    return '';
}

function finance_resolve_request_item_label(array $row, array $categoryLabels = [], bool $withSerial = false): string
{
    $normalized = [
        'brand' => trim((string)($row['brand'] ?? '')),
        'model' => trim((string)($row['model'] ?? '')),
        'item_name' => trim((string)($row['item_name'] ?? '')),
        'category' => strtolower(trim((string)($row['category'] ?? 'general'))),
        'serial_number' => finance_resolve_request_serial($row),
    ];

    $label = trim(inventory_compose_item_label_readable($normalized, $categoryLabels, ['with_serial' => $withSerial]));
    return $label !== '' ? $label : 'General Request';
}

function finance_generate_transmittal_no(PDO $pdo, string $site, ?string $forcedNo = null): string
{
    $site = strtoupper(trim($site));
    $site = $site !== '' ? preg_replace('/[^A-Z0-9]/', '', $site) : 'SITE';
    if ($forcedNo !== null && trim($forcedNo) !== '') {
        $candidate = trim($forcedNo);
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM transmittals WHERE transmittal_no = ?');
        $stmt->execute([$candidate]);
        if ((int)$stmt->fetchColumn() > 0) {
            throw new Exception('Transmittal number already exists. Please enter a different number.');
        }
        return $candidate;
    }
    do {
        $candidate = sprintf('TR-%s-%s-%04d', $site, date('YmdHis'), random_int(0, 9999));
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM transmittals WHERE transmittal_no = ?');
        $stmt->execute([$candidate]);
        $exists = (int)$stmt->fetchColumn() > 0;
    } while ($exists);
    return $candidate;
}

function finance_create_transmittal(PDO $pdo, array $rows, string $releasedBy, int $processedBy = 0, ?string $forcedNo = null, string $receivedBy = '', string $fromSite = 'DVO'): string
{
    if (!$rows) {
        throw new Exception('No rows selected for transmittal.');
    }

    finance_ensure_transmittal_schema($pdo);

    $site = trim((string)($rows[0]['site'] ?? ''));
    if ($site === '') {
        throw new Exception('Selected rows must have a site before creating a transmittal.');
    }

    foreach ($rows as $row) {
        if (trim((string)($row['site'] ?? '')) !== $site) {
            throw new Exception('Selected rows must belong to one site only.');
        }
    }

    $transmittalNo = finance_generate_transmittal_no($pdo, $site, $forcedNo);
    $stmtHeader = $pdo->prepare('INSERT INTO transmittals (transmittal_no, site, prepared_by, received_by, from_site, transmittal_date, created_at) VALUES (?, ?, ?, ?, ?, GETDATE(), GETDATE())');
    $stmtHeader->execute([$transmittalNo, $site, $releasedBy !== '' ? $releasedBy : null, trim($receivedBy) !== '' ? trim($receivedBy) : null, trim($fromSite) !== '' ? trim($fromSite) : 'DVO']);
    $transmittalId = (int)$pdo->lastInsertId();

    $stmtItem = $pdo->prepare('INSERT INTO transmittal_items (transmittal_id, stock_transaction_id, item_name, item_type, serial_number, qty, requested_by, remarks, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, GETDATE())');
    $stmtUpdateTx = $pdo->prepare('UPDATE stock_transactions SET transmittal_no = ?, transmittal_created_at = GETDATE() WHERE id = ?');

    foreach ($rows as $row) {
        $itemName = trim((string)($row['display_item_name'] ?? ''));
        if ($itemName === '') {
            $itemName = finance_resolve_request_item_label($row, $GLOBALS['categoryLabels'] ?? [], false);
        }
        $itemType = (string)($row['type_label'] ?? strtoupper((string)($row['category'] ?? 'GENERAL')));
        $itemSerial = finance_resolve_request_serial($row);
        $stmtItem->execute([
            $transmittalId,
            (int)($row['id'] ?? 0),
            $itemName,
            $itemType,
            $itemSerial !== '' ? $itemSerial : null,
            max(1, (int)($row['quantity'] ?? 1)),
            (string)($row['requested_by'] ?? ''),
            (string)($row['remarks'] ?? ''),
        ]);
        $stmtUpdateTx->execute([$transmittalNo, (int)($row['id'] ?? 0)]);
    }

    return $transmittalNo;
}

function finance_detect_bound_item_id(array $transactionRow, array $serialCategoryLookup): int
{
    $category = strtolower((string)($transactionRow['category'] ?? ''));
    $quantity = (int)($transactionRow['quantity'] ?? 0);
    $isSerialCategory = isset($serialCategoryLookup[$category]);
    $looksLikeBoundStock = $isSerialCategory
        && $quantity === 1
        && (int)($transactionRow['item_id'] ?? 0) > 0
        && strcasecmp((string)($transactionRow['item_brand'] ?? ''), (string)($transactionRow['brand'] ?? '')) === 0
        && strcasecmp((string)($transactionRow['item_model'] ?? ''), (string)($transactionRow['model'] ?? '')) === 0
        && strcasecmp((string)($transactionRow['item_serial'] ?? ''), (string)($transactionRow['serial_number'] ?? '')) === 0;

    return $looksLikeBoundStock ? (int)$transactionRow['item_id'] : 0;
}

function finance_receive_proof_public_url(?string $path): string
{
    $path = trim((string)$path);
    if ($path === '') {
        return '';
    }
    $path = str_replace('\\', '/', $path);
    $path = ltrim($path, './');
    return htmlspecialchars($path, ENT_QUOTES);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['finance_update_serial'])) {
    $transactionId = (int)($_POST['transaction_id'] ?? 0);
    $inventoryItemId = (int)($_POST['finance_inventory_item_id'] ?? 0);
    $serialNumber = trim($_POST['finance_serial'] ?? '');
    $brand = trim($_POST['finance_brand'] ?? '');
    $model = trim($_POST['finance_model'] ?? '');

    if ($transactionId <= 0) {
        $error = 'Invalid serial update request.';
    } elseif (mb_strlen($serialNumber) > 120 || mb_strlen($brand) > 120 || mb_strlen($model) > 120) {
        $error = 'Brand, model, or serial is too long. Maximum is 120 characters each.';
    } else {
        $stmtTransaction = $pdo->prepare("SELECT TOP 1 t.id, t.item_id, t.quantity, t.transaction_type, t.receive_status, t.brand, t.model, t.serial_number,
                i.item_name, i.category, i.brand AS item_brand, i.model AS item_model, i.serial_number AS item_serial
            FROM stock_transactions t
            JOIN items i ON t.item_id = i.id
            WHERE t.id = ?");
        $stmtTransaction->execute([$transactionId]);
        $transactionRow = $stmtTransaction->fetch();

        if (!$transactionRow || $transactionRow['transaction_type'] !== 'out') {
            $error = 'Transaction not found for serial update.';
        } elseif (!in_array($transactionRow['receive_status'], ['pending', 'to_deliver'], true)) {
            $error = 'Received items are locked from serial editing.';
        } else {
            $category = strtolower((string)($transactionRow['category'] ?? ''));
            $quantity = (int)($transactionRow['quantity'] ?? 0);
            $currentlyBoundItemId = finance_detect_bound_item_id($transactionRow, $serialCategoryLookup);

            if ($inventoryItemId > 0 && $quantity !== 1) {
                $error = 'Automatic stock binding only supports requests with quantity 1. Split the request first or assign the serial manually.';
            } else {
                $pdo->beginTransaction();
                try {
                    $newItemId = (int)$transactionRow['item_id'];
                    $successMessage = 'Assigned brand, model, and serial updated successfully.';

                    if ($inventoryItemId > 0) {
                        $stmtSelectedItem = $pdo->prepare("SELECT TOP 1 id, item_name, category, brand, model, serial_number, quantity
                            FROM items
                            WHERE id = ?");
                        $stmtSelectedItem->execute([$inventoryItemId]);
                        $selectedItem = $stmtSelectedItem->fetch();

                        if (!$selectedItem) {
                            throw new Exception('Selected inventory item was not found.');
                        }
                        if (strtolower((string)($selectedItem['category'] ?? '')) !== $category) {
                            throw new Exception('Selected inventory item does not match the request type.');
                        }
                        if ($currentlyBoundItemId !== $inventoryItemId) {
                            if ($currentlyBoundItemId > 0) {
                                $restoreStmt = $pdo->prepare('UPDATE items SET quantity = quantity + 1 WHERE id = ?');
                                $restoreStmt->execute([$currentlyBoundItemId]);
                            }

                            $reserveStmt = $pdo->prepare('UPDATE items SET quantity = quantity - 1 WHERE id = ? AND quantity > 0');
                            $reserveStmt->execute([$inventoryItemId]);
                            if ($reserveStmt->rowCount() < 1) {
                                throw new Exception('Selected inventory item is no longer available.');
                            }
                        }

                        $brand = trim((string)($selectedItem['brand'] ?? ''));
                        $model = trim((string)($selectedItem['model'] ?? ''));
                        $serialNumber = trim((string)($selectedItem['serial_number'] ?? ''));
                        $newItemId = (int)$selectedItem['id'];
                        $successMessage = 'Serial assigned and inventory stock was bound successfully.';
                    }

                    $stmtUpdateSerial = $pdo->prepare("UPDATE stock_transactions
                        SET item_id = ?, brand = ?, model = ?, serial_number = ?
                        WHERE id = ? AND transaction_type = 'out' AND receive_status IN ('pending', 'to_deliver')");
                    $stmtUpdateSerial->execute([
                        $newItemId,
                        $brand !== '' ? $brand : null,
                        $model !== '' ? $model : null,
                        $serialNumber !== '' ? $serialNumber : null,
                        $transactionId,
                    ]);

                    if ($stmtUpdateSerial->rowCount() < 1) {
                        throw new Exception('Serial details could not be updated.');
                    }

                    $pdo->commit();
                    $message = $successMessage;
                } catch (Exception $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $error = $e->getMessage();
                }
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['finance_batch_assign_serial'])) {
    $transactionIds = array_values(array_unique(array_filter(array_map('intval', $_POST['transaction_ids'] ?? []))));
    $inventoryItemIds = array_values(array_unique(array_filter(array_map('intval', $_POST['inventory_item_ids'] ?? []))));

    if (!$transactionIds) {
        $error = 'Select at least one finance request row for batch assign.';
    } elseif (!$inventoryItemIds) {
        $error = 'Select at least one available serial from inventory for batch assign.';
    } elseif (count($transactionIds) !== count($inventoryItemIds)) {
        $error = 'The number of selected requests must match the number of selected serials.';
    } else {
        $placeTx = implode(',', array_fill(0, count($transactionIds), '?'));
        $stmtBatchRows = $pdo->prepare("SELECT t.id, t.item_id, t.quantity, t.transaction_type, t.receive_status, t.brand, t.model, t.serial_number,
                i.category, i.brand AS item_brand, i.model AS item_model, i.serial_number AS item_serial
            FROM stock_transactions t
            JOIN items i ON t.item_id = i.id
            WHERE t.id IN ($placeTx)
            ORDER BY t.id ASC");
        $stmtBatchRows->execute($transactionIds);
        $batchRows = $stmtBatchRows->fetchAll();

        if (count($batchRows) !== count($transactionIds)) {
            $error = 'One or more selected finance requests were not found.';
        } else {
            $batchCategory = null;
            foreach ($batchRows as $row) {
                $rowCategory = strtolower((string)($row['category'] ?? ''));
                if ($row['transaction_type'] !== 'out') {
                    $error = 'Batch assign only supports outbound finance requests.';
                    break;
                }
                if (!in_array($row['receive_status'], ['pending', 'to_deliver'], true)) {
                    $error = 'Received rows cannot be batch-assigned.';
                    break;
                }
                if ((int)($row['quantity'] ?? 0) !== 1) {
                    $error = 'Batch assign only supports rows with quantity 1.';
                    break;
                }
                if (!isset($serialCategoryLookup[$rowCategory])) {
                    $error = 'Selected rows must all be serial-tracked device types.';
                    break;
                }
                if ($batchCategory === null) {
                    $batchCategory = $rowCategory;
                } elseif ($batchCategory !== $rowCategory) {
                    $error = 'Batch assign only works when all selected rows are the same device type.';
                    break;
                }
            }

            if ($error === '') {
                $placeItems = implode(',', array_fill(0, count($inventoryItemIds), '?'));
                $stmtInventory = $pdo->prepare("SELECT id, category, brand, model, serial_number, quantity
                    FROM items
                    WHERE id IN ($placeItems)
                    ORDER BY id ASC");
                $stmtInventory->execute($inventoryItemIds);
                $inventoryRows = $stmtInventory->fetchAll();

                if (count($inventoryRows) !== count($inventoryItemIds)) {
                    $error = 'One or more selected inventory serials were not found.';
                } else {
                    $inventoryById = [];
                    foreach ($inventoryRows as $inventoryRow) {
                        $inventoryCategory = strtolower((string)($inventoryRow['category'] ?? ''));
                        if ($inventoryCategory !== $batchCategory) {
                            $error = 'Selected inventory serials must match the request device type.';
                            break;
                        }
                        $inventoryById[(int)$inventoryRow['id']] = $inventoryRow;
                    }

                    if ($error === '') {
                        $orderedInventoryRows = [];
                        foreach ($inventoryItemIds as $inventoryId) {
                            if (!isset($inventoryById[$inventoryId])) {
                                $error = 'An inventory serial selection is invalid.';
                                break;
                            }
                            $orderedInventoryRows[] = $inventoryById[$inventoryId];
                        }
                    }
                }
            }

            if ($error === '') {
                $batchRowsById = [];
                foreach ($batchRows as $row) {
                    $batchRowsById[(int)$row['id']] = $row;
                }
                $orderedBatchRows = [];
                foreach ($transactionIds as $transactionId) {
                    $orderedBatchRows[] = $batchRowsById[$transactionId];
                }

                $pdo->beginTransaction();
                try {
                    $restoreStmt = $pdo->prepare('UPDATE items SET quantity = quantity + 1 WHERE id = ?');
                    $reserveStmt = $pdo->prepare('UPDATE items SET quantity = quantity - 1 WHERE id = ? AND quantity > 0');
                    $updateStmt = $pdo->prepare("UPDATE stock_transactions
                        SET item_id = ?, brand = ?, model = ?, serial_number = ?
                        WHERE id = ? AND transaction_type = 'out' AND receive_status IN ('pending', 'to_deliver')");

                    foreach ($orderedBatchRows as $index => $row) {
                        $selectedItem = $orderedInventoryRows[$index];
                        $selectedItemId = (int)$selectedItem['id'];
                        $currentBoundItemId = finance_detect_bound_item_id($row, $serialCategoryLookup);

                        if ($currentBoundItemId > 0 && $currentBoundItemId !== $selectedItemId) {
                            $restoreStmt->execute([$currentBoundItemId]);
                        }

                        if ($currentBoundItemId !== $selectedItemId) {
                            $reserveStmt->execute([$selectedItemId]);
                            if ($reserveStmt->rowCount() < 1) {
                                throw new Exception('One of the selected serials is no longer available.');
                            }
                        }

                        $updateStmt->execute([
                            $selectedItemId,
                            trim((string)($selectedItem['brand'] ?? '')) !== '' ? trim((string)($selectedItem['brand'] ?? '')) : null,
                            trim((string)($selectedItem['model'] ?? '')) !== '' ? trim((string)($selectedItem['model'] ?? '')) : null,
                            trim((string)($selectedItem['serial_number'] ?? '')) !== '' ? trim((string)($selectedItem['serial_number'] ?? '')) : null,
                            (int)$row['id'],
                        ]);

                        if ($updateStmt->rowCount() < 1) {
                            throw new Exception('A selected finance request could not be updated.');
                        }
                    }

                    $pdo->commit();
                    $message = 'Batch serial assign completed successfully.';
                } catch (Exception $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $error = $e->getMessage();
                }
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['finance_update_status'])) {
    $transactionId = (int)($_POST['transaction_id'] ?? 0);
    $newStatus = $_POST['finance_status'] ?? 'pending';
    $transmittalNoFromPost = trim((string)($_POST['transmittal_no'] ?? ''));
    $receivedByFromPost = trim((string)($_POST['received_by'] ?? ''));
    if ($transactionId <= 0 || !in_array($newStatus, ['pending', 'to_deliver', 'received'], true)) {
        $error = 'Invalid delivery status update.';
    } else {
        $stmtStatusRow = $pdo->prepare("SELECT TOP 1 t.id, t.item_id, t.quantity, t.serial_number, i.serial_number AS item_serial, t.site, t.requested_by, t.remarks, t.request_reason, t.receive_status, t.brand, t.model, i.category, i.item_name
            FROM stock_transactions t
            JOIN items i ON t.item_id = i.id
            WHERE t.id = ? AND t.transaction_type = 'out'");
        $stmtStatusRow->execute([$transactionId]);
        $statusRow = $stmtStatusRow->fetch();

        if (!$statusRow) {
            $error = 'Transaction not found for delivery status update.';
        } elseif (($statusRow['receive_status'] ?? '') === 'received') {
            $error = 'Received rows are locked from delivery status update.';
        } elseif ($newStatus === 'to_deliver'
            && isset($serialCategoryLookup[strtolower((string)($statusRow['category'] ?? ''))])
            && finance_resolve_request_serial($statusRow) === '') {
            $error = 'Assign a serial first before marking this request as To Deliver.';
        } else {
            try {
                $pdo->beginTransaction();
                if ($newStatus === 'to_deliver') {
                    if ($transmittalNoFromPost === '') {
                        throw new Exception('Enter the transmittal number first.');
                    }
                    $statusRow['display_item_name'] = finance_resolve_request_item_label($statusRow, $categoryLabels, false);
                    $statusRow['type_label'] = $categoryLabels[strtolower((string)($statusRow['category'] ?? ''))] ?? strtoupper((string)($statusRow['category'] ?? 'GENERAL'));
                    finance_create_transmittal($pdo, [$statusRow], 'Tiolo, Rosie', (int)($currentUser['id'] ?? 0), $transmittalNoFromPost, $receivedByFromPost, 'DVO');
                }
                $stmtUpdate = $pdo->prepare("UPDATE stock_transactions
                    SET receive_status = ?,
                        received_at = CASE
                            WHEN ? = 'received' THEN COALESCE(received_at, GETDATE())
                            WHEN ? IN ('pending', 'to_deliver') THEN NULL
                            ELSE received_at
                        END
                    WHERE id = ? AND transaction_type = 'out'");
                $stmtUpdate->execute([$newStatus, $newStatus, $newStatus, $transactionId]);
                $pdo->commit();
                $message = 'Delivery status updated successfully.';
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error = $e->getMessage();
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['finance_batch_update_status'])) {
    $transactionIds = array_values(array_unique(array_filter(array_map('intval', $_POST['transaction_ids'] ?? []))));
    $newStatus = $_POST['finance_batch_status'] ?? 'pending';
    $transmittalNoFromPost = trim((string)($_POST['transmittal_no'] ?? ''));
    $receivedByFromPost = trim((string)($_POST['received_by'] ?? ''));

    if (!$transactionIds || !in_array($newStatus, ['pending', 'to_deliver', 'received'], true)) {
        $error = 'Invalid batch delivery status update.';
    } else {
        $placeholders = implode(',', array_fill(0, count($transactionIds), '?'));
        $stmtBatchStatusRows = $pdo->prepare("SELECT t.id, t.item_id, t.quantity, t.receive_status, t.serial_number, i.serial_number AS item_serial, t.site, t.requested_by, t.remarks, t.request_reason, t.brand, t.model, i.category, i.item_name
            FROM stock_transactions t
            JOIN items i ON t.item_id = i.id
            WHERE t.id IN ($placeholders)
              AND t.transaction_type = 'out'");
        $stmtBatchStatusRows->execute($transactionIds);
        $statusRows = $stmtBatchStatusRows->fetchAll();

        if (count($statusRows) !== count($transactionIds)) {
            $error = 'One or more selected rows were not found for batch delivery status update.';
        } else {
            foreach ($statusRows as &$statusRow) {
                if (($statusRow['receive_status'] ?? '') === 'received') {
                    $error = 'Received rows are locked from batch delivery status update.';
                    break;
                }
                if ($newStatus === 'to_deliver'
                    && isset($serialCategoryLookup[strtolower((string)($statusRow['category'] ?? ''))])
                    && finance_resolve_request_serial($statusRow) === '') {
                    $error = 'Assign a serial first before marking serial-tracked requests as To Deliver.';
                    break;
                }
                $statusRow['display_item_name'] = finance_resolve_request_item_label($statusRow, $categoryLabels, false);
                $statusRow['type_label'] = $categoryLabels[strtolower((string)($statusRow['category'] ?? ''))] ?? strtoupper((string)($statusRow['category'] ?? 'GENERAL'));
            }
            unset($statusRow);

            if ($error === '') {
                try {
                    $pdo->beginTransaction();
                    if ($newStatus === 'to_deliver') {
                        if ($transmittalNoFromPost === '') {
                            throw new Exception('Enter the transmittal number first.');
                        }
                        finance_create_transmittal($pdo, $statusRows, 'Tiolo, Rosie', (int)($currentUser['id'] ?? 0), $transmittalNoFromPost, $receivedByFromPost, 'DVO');
                    }
                    $stmtUpdate = $pdo->prepare("UPDATE stock_transactions
                        SET receive_status = ?,
                            received_at = CASE
                                WHEN ? = 'received' THEN COALESCE(received_at, GETDATE())
                                WHEN ? IN ('pending', 'to_deliver') THEN NULL
                                ELSE received_at
                            END
                        WHERE id = ? AND transaction_type = 'out'");
                    foreach ($transactionIds as $transactionId) {
                        $stmtUpdate->execute([$newStatus, $newStatus, $newStatus, $transactionId]);
                    }
                    $pdo->commit();
                    $message = 'Batch delivery status updated successfully.';
                } catch (Exception $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $error = $e->getMessage();
                }
            }
        }
    }
}

$params = [];
$sql = "SELECT t.id, t.item_id, t.transaction_date, i.item_name, i.category, t.quantity, t.requested_by, t.site, t.receive_status, t.received_at,
               t.remarks, t.brand, t.model, t.serial_number, i.serial_number AS item_serial, COALESCE(NULLIF(t.serial_number, ''), NULLIF(i.serial_number, '')) AS display_serial_number,
               t.request_reason, t.receive_proof_path, t.receive_proof_note, u.full_name AS processed_by
        FROM stock_transactions t
        JOIN items i ON t.item_id = i.id
        JOIN users u ON t.processed_by = u.id
        WHERE t.transaction_type='out'";
if ($site !== '') { $sql .= ' AND t.site=?'; $params[] = $site; }
if ($status !== '') { $sql .= ' AND t.receive_status=?'; $params[] = $status; }
$sql .= ' ORDER BY t.transaction_date DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$counts = $pdo->query("SELECT site,
        SUM(CASE WHEN receive_status = 'pending' THEN 1 ELSE 0 END) AS pending_cnt,
        SUM(CASE WHEN receive_status = 'to_deliver' THEN 1 ELSE 0 END) AS to_deliver_cnt,
        SUM(CASE WHEN receive_status = 'received' THEN 1 ELSE 0 END) AS received_cnt
    FROM stock_transactions
    WHERE transaction_type='out'
    GROUP BY site
    ORDER BY site")->fetchAll();

$availableInventory = $pdo->query("SELECT id, item_name, category, brand, model, serial_number, quantity
    FROM items
    WHERE category IN ('sfa','laptop','system_unit','monitor','ups','printer','scanner')
      AND quantity > 0
    ORDER BY CASE category
        WHEN 'sfa' THEN 1
        WHEN 'laptop' THEN 2
        WHEN 'system_unit' THEN 3
        WHEN 'monitor' THEN 4
        WHEN 'ups' THEN 5
        WHEN 'printer' THEN 6
        WHEN 'scanner' THEN 7
        ELSE 99
    END, brand, model, serial_number, item_name")->fetchAll();

$availableInventoryJson = array_map(static function (array $item) use ($categoryLabels): array {
    return [
        'id' => (int)$item['id'],
        'item_name' => $item['item_name'] ?? '',
        'category' => $item['category'] ?? '',
        'category_label' => $categoryLabels[$item['category']] ?? strtoupper((string)($item['category'] ?? '')),
        'brand' => $item['brand'] ?? '',
        'model' => $item['model'] ?? '',
        'serial_number' => $item['serial_number'] ?? '',
        'quantity' => (int)($item['quantity'] ?? 0),
    ];
}, $availableInventory);

$transmittalHistory = $pdo->query("SELECT TOP 30 t.id, t.transmittal_no, t.site, t.prepared_by, t.received_by, COALESCE(NULLIF(t.from_site, ''), 'DVO') AS from_site, COALESCE(t.transmittal_date, t.created_at) AS transmittal_date, t.created_at, COUNT(i.id) AS item_lines
    FROM transmittals t
    LEFT JOIN transmittal_items i ON i.transmittal_id = t.id
    GROUP BY t.id, t.transmittal_no, t.site, t.prepared_by, t.received_by, COALESCE(NULLIF(t.from_site, ''), 'DVO'), COALESCE(t.transmittal_date, t.created_at), t.created_at
    ORDER BY COALESCE(t.transmittal_date, t.created_at) DESC")->fetchAll();

$transmittalHistoryIds = array_map(static fn(array $row): int => (int)($row['id'] ?? 0), $transmittalHistory);
$transmittalHistoryMap = [];
if ($transmittalHistoryIds) {
    $placeholders = implode(',', array_fill(0, count($transmittalHistoryIds), '?'));
    $stmtHistoryItems = $pdo->prepare("SELECT ti.transmittal_id, ti.item_name, ti.item_type, ti.qty, ti.requested_by, ti.remarks,
               COALESCE(NULLIF(ti.serial_number, ''), NULLIF(st.serial_number, ''), '') AS serial_number
        FROM transmittal_items ti
        LEFT JOIN stock_transactions st ON st.id = ti.stock_transaction_id
        WHERE ti.transmittal_id IN ($placeholders)
        ORDER BY ti.id ASC");
    $stmtHistoryItems->execute($transmittalHistoryIds);
    foreach ($stmtHistoryItems->fetchAll() as $itemRow) {
        $tid = (int)($itemRow['transmittal_id'] ?? 0);
        if (!isset($transmittalHistoryMap[$tid])) {
            $transmittalHistoryMap[$tid] = [];
        }
        $transmittalHistoryMap[$tid][] = [
            'label' => (string)($itemRow['item_name'] ?? ''),
            'serial' => (string)($itemRow['serial_number'] ?? ''),
            'typeLabel' => (string)($itemRow['item_type'] ?? ''),
            'qty' => (int)($itemRow['qty'] ?? 0),
            'requestedBy' => (string)($itemRow['requested_by'] ?? ''),
            'remarks' => (string)($itemRow['remarks'] ?? ''),
        ];
    }
}
$transmittalHistoryJson = [];
foreach ($transmittalHistory as $row) {
    $tid = (int)($row['id'] ?? 0);
    $transmittalHistoryJson[$tid] = [
        'id' => $tid,
        'transmittalNo' => (string)($row['transmittal_no'] ?? ''),
        'site' => (string)($row['site'] ?? ''),
        'releasedBy' => (string)($row['prepared_by'] ?? 'Tiolo, Rosie'),
        'fromSite' => (string)($row['from_site'] ?? 'DVO'),
        'receivedBy' => (string)($row['received_by'] ?? ''),
        'date' => (string)($row['transmittal_date'] ?? $row['created_at'] ?? ''),
        'itemLines' => (int)($row['item_lines'] ?? 0),
        'items' => $transmittalHistoryMap[$tid] ?? [],
    ];
}

include 'includes/header.php';
?>

<style>
.finance-page{display:grid;gap:18px}
.finance-hero{position:relative;overflow:hidden;border:1px solid #dbe7ff;border-radius:28px;padding:24px 24px 20px;background:linear-gradient(135deg,#f8fbff 0%,#eef4ff 52%,#ffffff 100%);box-shadow:0 18px 42px rgba(37,99,235,.10)}
.finance-hero:before{content:"";position:absolute;right:-70px;top:-70px;width:220px;height:220px;border-radius:999px;background:radial-gradient(circle at center,rgba(37,99,235,.16),rgba(37,99,235,0) 70%)}
.finance-hero-copy{position:relative;z-index:1;display:flex;justify-content:space-between;gap:16px;align-items:flex-start;flex-wrap:wrap}
.finance-title{margin:0;font-size:34px;line-height:1.05;color:#0f172a;letter-spacing:-.03em}
.finance-subtitle{margin:10px 0 0;color:#475569;max-width:860px;line-height:1.6}
.finance-hero-actions{display:flex;gap:10px;align-items:center;flex-wrap:wrap}
.finance-alert{border-radius:18px;padding:14px 16px;font-size:14px;box-shadow:0 10px 24px rgba(15,23,42,.04)}
.finance-alert.alert-success{background:#ecfdf5;border:1px solid #bbf7d0;color:#166534}
.finance-alert.alert-danger{background:#fef2f2;border:1px solid #fecaca;color:#b91c1c}
.finance-note{display:flex;gap:12px;align-items:flex-start;background:rgba(255,255,255,.78);border:1px solid #dbeafe;border-radius:18px;padding:14px 16px;color:#1e3a8a}
.finance-note strong{color:#1d4ed8}
.finance-note-icon{width:32px;height:32px;border-radius:12px;background:#dbeafe;display:flex;align-items:center;justify-content:center;font-weight:800;flex:0 0 auto}
.finance-filters-card,.finance-table-card{background:#fff;border:1px solid #e5ecf6;border-radius:24px;box-shadow:0 14px 34px rgba(15,23,42,.06)}
.finance-toolbar-card{padding:18px}
.finance-selection-hint{color:#64748b;font-size:13px;line-height:1.6;max-width:560px}
.selection-col{width:44px;text-align:center}
.row-select-input,.select-all-input,.batch-pick-input{width:16px;height:16px;cursor:pointer}
.batch-toolbar{display:flex;align-items:center;gap:10px;flex-wrap:wrap;justify-content:flex-end}
.request-list-toolbar{margin-left:auto;position:static;z-index:1;display:flex;align-items:center;justify-content:flex-end;gap:8px;flex-wrap:wrap;max-width:100%;background:transparent!important;border:none!important;box-shadow:none!important;padding:0!important}
.batch-summary{font-size:13px;color:#334155;background:transparent;border:none;padding:0 4px 0 0;border-radius:0;font-weight:700;white-space:nowrap}
.batch-helper-btns{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.batch-status-form{display:flex;align-items:center;gap:8px;flex-wrap:nowrap;margin:0;padding:0!important;background:transparent!important;border:none!important;box-shadow:none!important}
.batch-status-select{min-width:118px;max-width:118px}
.finance-stats-grid{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:14px}
.finance-stat-card{background:linear-gradient(180deg,#ffffff 0%,#f8fbff 100%);border:1px solid #dce7f7;border-radius:22px;padding:16px 16px 14px;box-shadow:0 10px 24px rgba(15,23,42,.04)}
.finance-stat-card .site-pill{margin-bottom:10px}
.finance-stat-total{font-size:38px;line-height:1;font-weight:800;color:#0f172a;letter-spacing:-.04em}
.finance-stat-breakdown{margin-top:10px;color:#475569;font-size:13px;line-height:1.7}
.finance-break-row{display:flex;justify-content:space-between;gap:12px}
.finance-filters-card{padding:18px}
.finance-filter-form{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr) auto;gap:14px;align-items:end}
.finance-filter-form label{font-weight:700;color:#0f172a}
.finance-table-card{padding:14px}
.finance-table-head{display:flex;justify-content:space-between;gap:14px;align-items:flex-start;padding:6px 8px 14px}
.finance-table-head-main{min-width:0;flex:1 1 auto}
.finance-table-head h3{margin:0;color:#0f172a;font-size:22px}
.finance-table-head p{margin:4px 0 0;color:#64748b;font-size:13px}
.request-list-toolbar .btn,.request-list-toolbar .batch-status-select{height:38px}
.request-list-toolbar .btn{border-radius:10px}
.request-list-toolbar .batch-status-select{border-radius:10px;background:#fff}
.request-list-toolbar .toolbar-btn{padding:0 12px}
.request-list-toolbar .toolbar-icon{font-size:13px}
.finance-table-shell .report-scroll-box{border-radius:18px;border:1px solid #e6eef8;background:#fff}
.finance-table-shell .report-table{min-width:1450px}
.finance-table-shell .report-table th{background:#f8fbff;font-size:13px;text-transform:uppercase;letter-spacing:.03em;color:#475569}
.finance-table-shell .report-table td{font-size:14px}
.finance-table-shell .report-table tbody tr{transition:transform .14s ease, box-shadow .14s ease}
.finance-table-shell .report-table tbody tr:hover td{background:#f8fbff}
.finance-table-shell .report-table tbody tr:hover{transform:translateY(-1px)}
.finance-item-cell strong{font-size:15px;color:#0f172a}
.finance-warning-text{display:inline-flex;margin-top:8px;padding:5px 9px;border-radius:999px;background:#fff1f2;color:#be123c;font-size:12px;font-weight:700}
.finance-assign-cell{display:flex;flex-direction:column;gap:8px;min-width:150px}
.finance-assign-meta{font-size:12px;color:#64748b;line-height:1.45}
.status-inline-form{display:flex;flex-direction:column;gap:8px;min-width:150px}
.confirm-list{max-height:260px;overflow:auto;border:1px solid #dbe5f4;border-radius:12px;padding:10px;background:#fff;margin-top:12px}
.confirm-list-item{padding:9px 10px;border:1px solid #e2e8f0;border-radius:10px;background:#f8fbff;margin-bottom:8px}
.confirm-list-item:last-child{margin-bottom:0}
.confirm-target-chip{display:inline-flex;align-items:center;padding:8px 12px;border-radius:999px;background:#eff6ff;color:#1d4ed8;font-weight:700;font-size:12px}
.batch-modal-grid{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:18px}
.batch-picked-list,.batch-row-list{max-height:320px;overflow:auto;border:1px solid #dbe5f4;border-radius:12px;padding:10px;background:#fff}
.batch-picked-item,.batch-row-item{display:flex;align-items:flex-start;gap:10px;padding:10px;border:1px solid #e2e8f0;border-radius:10px;background:#f8fbff;margin-bottom:8px}
.batch-picked-item:last-child,.batch-row-item:last-child{margin-bottom:0}
.batch-picked-item strong,.batch-row-item strong{display:block}
.batch-modal-note{margin:6px 0 12px;color:#64748b;font-size:13px}
.finance-row-flash{outline:2px solid #2563eb;outline-offset:-2px;background:#eff6ff !important;transition:background .6s ease}
.toolbar-btn{display:inline-flex;align-items:center;gap:8px;white-space:nowrap}.toolbar-icon{display:inline-flex;align-items:center;justify-content:center;width:18px;height:18px;font-size:14px;line-height:1}.request-list-toolbar .btn,.request-list-toolbar select{height:40px}.request-list-toolbar .btn{border-radius:12px}.request-list-toolbar .batch-status-form{background:transparent}.request-list-toolbar .batch-status-select{border-radius:12px}.request-list-toolbar .batch-status-select option:first-child{font-weight:600}@media (max-width: 1100px){.finance-table-head{flex-direction:column;align-items:stretch}.request-list-toolbar{width:100%;justify-content:flex-end}.request-list-toolbar .batch-status-form{flex-wrap:wrap}}
@media (max-width: 1200px){.finance-stats-grid{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media (max-width: 900px){.batch-modal-grid,.finance-filter-form,.finance-stats-grid{grid-template-columns:1fr}.finance-title{font-size:28px}.batch-toolbar{justify-content:flex-start}.finance-table-head{flex-direction:column;align-items:flex-start}}
</style>
<div class="finance-page">
    <section class="finance-hero">
        <div class="finance-hero-copy">
            <div>
                <h2 class="finance-title">Finance Requests</h2>
                
            </div>
            <div class="finance-hero-actions">
                <a class="btn btn-secondary" href="device_dispatch_report.php">Open Device Dispatch Report</a>
            </div>
        </div>
    </section>

    <?php if ($message): ?><div class="finance-alert alert-success"><?= htmlspecialchars($message) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="finance-alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>



    <section class="finance-stats-grid">
        <?php foreach ($counts as $c): $pending=(int)$c['pending_cnt']; $toDeliver=(int)($c['to_deliver_cnt'] ?? 0); $received=(int)$c['received_cnt']; $total=$pending+$toDeliver+$received; ?>
            <div class="finance-stat-card">
                <span class="site-pill"><?= htmlspecialchars($c['site'] ?: 'N/A') ?></span>
                <div class="finance-stat-total"><?= $total ?></div>
                <div class="finance-stat-breakdown">
                    <div class="finance-break-row"><span>Pending</span><strong><?= $pending ?></strong></div>
                    <div class="finance-break-row"><span>To Deliver</span><strong><?= $toDeliver ?></strong></div>
                    <div class="finance-break-row"><span>Received</span><strong><?= $received ?></strong></div>
                </div>
            </div>
        <?php endforeach; ?>
    </section>

    <section class="finance-filters-card">
        <form method="GET" class="finance-filter-form">
            <div>
                <label>Site</label>
                <select name="site"><option value="">All Sites</option><?php foreach (['DVO','KOR','BXU','CDO','OZA','ZAM'] as $s): ?><option value="<?= $s ?>" <?= $site === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select>
            </div>
            <div>
                <label>Delivery Status</label>
                <select name="status"><option value="">All Status</option><option value="pending" <?= $status==='pending'?'selected':'' ?>>Pending</option><option value="to_deliver" <?= $status==='to_deliver'?'selected':'' ?>>To Deliver</option><option value="received" <?= $status==='received'?'selected':'' ?>>Received</option></select>
            </div>
            <div><button class="btn" type="submit">Filter</button></div>
        </form>
    </section>

    <section class="finance-table-card finance-table-shell">
        <div class="finance-table-head">
            <div class="finance-table-head-main">
                <h3>Request List</h3>
                <p>Assign serials, review site requests, and update delivery status from one table.</p>
                <div class="finance-selection-hint">Select multiple rows, then use the batch tools to assign serials or change delivery status in one action.</div>
            </div>
            <div class="batch-toolbar request-list-toolbar">
                <span class="batch-summary" id="batchAssignSummary">0 selected</span>
                <div class="batch-helper-btns">
                    <button type="button" class="btn btn-secondary btn-sm toolbar-btn" id="selectVisibleRowsBtn"><span class="toolbar-icon">☑</span><span>Select Visible</span></button>
                    <button type="button" class="btn btn-secondary btn-sm toolbar-btn" id="openTransmittalHistoryBtn"><span class="toolbar-icon">🧾</span><span>Transmittal History</span></button>
                    <button type="button" class="btn btn-secondary btn-sm toolbar-btn" id="clearSelectedRowsBtn" disabled><span class="toolbar-icon">✕</span><span>Clear</span></button>
                </div>
                <form method="POST" id="batchStatusForm" class="batch-status-form" action="<?= htmlspecialchars($formAction) ?>">
                    <input type="hidden" name="finance_batch_update_status" value="1">
                    <select name="finance_batch_status" id="batchStatusSelect" class="batch-status-select" disabled aria-label="Batch delivery status">
                        <option value="" selected hidden>Status</option>
                        <option value="pending">Pending</option>
                        <option value="to_deliver">To Deliver</option>
                        <option value="received">Received</option>
                    </select>
                    <button type="submit" class="btn btn-secondary btn-sm toolbar-btn" id="applyBatchStatusBtn" disabled><span class="toolbar-icon">⇄</span><span>Apply Status</span></button>
                </form>
                <button type="button" class="btn btn-secondary btn-sm toolbar-btn" id="openBatchAssignBtn" disabled><span class="toolbar-icon">#</span><span>Batch Assign</span></button>
            </div>
        </div>
        <div class="report-shell" style="padding:0;border:none;box-shadow:none;background:transparent;"><div class="report-scroll-box"><table class="report-table finance-report-table">
<thead><tr><th class="selection-col"><input type="checkbox" class="select-all-input" id="selectAllFinanceRows"></th><th>Date</th><th>Site</th><th>Type</th><th>Item</th><th>Brand</th><th>Model</th><th>Serial</th><th>Reason</th><th>Qty</th><th>Requested By</th><th>Remarks</th><th>Processed By</th><th>Assign Serial</th><th>Picture Proof</th><th>Delivery Status</th></tr></thead>
<tbody>
<?php if (!$rows): ?>
<tr><td colspan="16" class="empty-state">No finance requests found.</td></tr>
<?php else: foreach ($rows as $row): ?>
<?php
    $category = strtolower((string)($row['category'] ?? ''));
    $serialLocked = $row['receive_status'] === 'received';
    $needsSerialAttention = isset($serialCategoryLookup[$category]) && $row['receive_status'] === 'to_deliver' && trim((string)($row['serial_number'] ?? '')) === '';
    $statusClass = $row['receive_status'] === 'received' ? 'status-received' : ($row['receive_status'] === 'to_deliver' ? 'status-to-deliver' : 'status-pending');
    $displayItemName = finance_resolve_request_item_label($row, $categoryLabels, false);
?>
<tr id="finance-row-<?= (int)$row['id'] ?>" data-transaction-id="<?= (int)$row['id'] ?>" class="<?= $needsSerialAttention ? 'needs-serial-row' : '' ?>">
<td class="selection-col">
    <?php if (!$serialLocked): ?>
        <input type="checkbox" class="row-select-input js-batch-row"
            data-transaction-id="<?= (int)$row['id'] ?>"
            data-category="<?= htmlspecialchars($category, ENT_QUOTES) ?>"
            data-label="<?= htmlspecialchars($displayItemName, ENT_QUOTES) ?>"
            data-site="<?= htmlspecialchars((string)($row['site'] ?? ''), ENT_QUOTES) ?>"
            data-requested-by="<?= htmlspecialchars((string)($row['requested_by'] ?? ''), ENT_QUOTES) ?>"
            data-brand="<?= htmlspecialchars((string)($row['brand'] ?? ''), ENT_QUOTES) ?>"
            data-model="<?= htmlspecialchars((string)($row['model'] ?? ''), ENT_QUOTES) ?>"
            data-serial="<?= htmlspecialchars((string)($row['display_serial_number'] ?? $row['serial_number'] ?? ''), ENT_QUOTES) ?>"
            data-remarks="<?= htmlspecialchars((string)($row['remarks'] ?? ''), ENT_QUOTES) ?>"
            data-reason="<?= htmlspecialchars((string)($row['request_reason'] ?? ''), ENT_QUOTES) ?>"
            data-date="<?= htmlspecialchars((string)($row['transaction_date'] ?? ''), ENT_QUOTES) ?>"
            data-type-label="<?= htmlspecialchars($categoryLabels[$category] ?? strtoupper($row['category'] ?: 'general'), ENT_QUOTES) ?>"
            data-qty="<?= (int)$row['quantity'] ?>"
            data-serial-track="<?= isset($serialCategoryLookup[$category]) ? '1' : '0' ?>">
    <?php endif; ?>
</td>
<td><?= htmlspecialchars($row['transaction_date']) ?></td>
<td><?= htmlspecialchars($row['site'] ?: '-') ?></td>
<td><?= htmlspecialchars($categoryLabels[$category] ?? strtoupper($row['category'] ?: 'general')) ?></td>
<td>
    <div class="finance-item-cell">
        <strong><?= htmlspecialchars($displayItemName) ?></strong>
        <?php if ($needsSerialAttention): ?><span class="finance-warning-text">To Deliver but serial is still missing.</span><?php endif; ?>
    </div>
</td>
<td><?= htmlspecialchars($row['brand'] ?: '-') ?></td>
<td><?= htmlspecialchars($row['model'] ?: '-') ?></td>
<td>
    <?= htmlspecialchars(($row['display_serial_number'] ?? '') !== '' ? (string)$row['display_serial_number'] : '-') ?>
    <?php if ($needsSerialAttention): ?><div style="margin-top:6px;"><span class="status-badge status-missing-serial">Missing Serial</span></div><?php endif; ?>
</td>
<td class="wrap-cell"><?= htmlspecialchars($row['request_reason'] ?: '-') ?></td>
<td><?= (int)$row['quantity'] ?></td>
<td><?= htmlspecialchars($row['requested_by'] ?: '-') ?></td>
<td class="wrap-cell"><?= htmlspecialchars($row['remarks'] ?: '-') ?></td>
<td><?= htmlspecialchars($row['processed_by']) ?></td>
<td>
    <?php if (!isset($serialCategoryLookup[$category])): ?>
        <span class="status-badge status-neutral">Manual Type</span>
    <?php else: ?>
        <div class="finance-assign-cell">
            <button
                type="button"
                class="btn btn-secondary btn-sm js-open-assign-modal"
                data-transaction-id="<?= (int)$row['id'] ?>"
                data-item-id="<?= (int)$row['item_id'] ?>"
                data-item-name="<?= htmlspecialchars($displayItemName, ENT_QUOTES) ?>"
                data-category="<?= htmlspecialchars($category, ENT_QUOTES) ?>"
                data-brand="<?= htmlspecialchars((string)($row['brand'] ?? ''), ENT_QUOTES) ?>"
                data-model="<?= htmlspecialchars((string)($row['model'] ?? ''), ENT_QUOTES) ?>"
                data-serial="<?= htmlspecialchars((string)($row['display_serial_number'] ?? $row['serial_number'] ?? ''), ENT_QUOTES) ?>"
                data-qty="<?= (int)$row['quantity'] ?>"
                data-locked="<?= $serialLocked ? '1' : '0' ?>"
            ><?= $serialLocked ? 'View Serial' : 'Assign Serial' ?></button>
            <div class="finance-assign-meta"><?= $serialLocked ? 'Locked after receive' : 'Select available stock or type manually' ?></div>
        </div>
    <?php endif; ?>
</td>
<td>
    <?php $proofUrl = finance_receive_proof_public_url($row['receive_proof_path'] ?? ''); ?>
    <?php if ($proofUrl !== ''): ?>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
            <button type="button" class="js-open-receive-proof" style="padding:0;border:none;background:transparent;cursor:pointer;"
                data-image="<?= $proofUrl ?>"
                data-note="<?= htmlspecialchars((string)($row['receive_proof_note'] ?? ''), ENT_QUOTES) ?>"
                data-item-name="<?= htmlspecialchars($displayItemName, ENT_QUOTES) ?>"
                data-site="<?= htmlspecialchars((string)($row['site'] ?? ''), ENT_QUOTES) ?>"
                data-requested-by="<?= htmlspecialchars((string)($row['requested_by'] ?? ''), ENT_QUOTES) ?>"
                data-received-at="<?= htmlspecialchars((string)($row['received_at'] ?? ''), ENT_QUOTES) ?>"
                aria-label="View picture proof">
                <img src="<?= $proofUrl ?>" alt="Proof thumb" style="width:42px;height:42px;object-fit:cover;border-radius:10px;border:1px solid #dbe5f1;background:#fff;box-shadow:0 4px 12px rgba(15,23,42,.08);">
            </button>
            <button type="button" class="btn btn-secondary btn-sm js-open-receive-proof"
                data-image="<?= $proofUrl ?>"
                data-note="<?= htmlspecialchars((string)($row['receive_proof_note'] ?? ''), ENT_QUOTES) ?>"
                data-item-name="<?= htmlspecialchars($displayItemName, ENT_QUOTES) ?>"
                data-site="<?= htmlspecialchars((string)($row['site'] ?? ''), ENT_QUOTES) ?>"
                data-requested-by="<?= htmlspecialchars((string)($row['requested_by'] ?? ''), ENT_QUOTES) ?>"
                data-received-at="<?= htmlspecialchars((string)($row['received_at'] ?? ''), ENT_QUOTES) ?>">View Picture</button>
        </div>
    <?php else: ?>
        <span class="muted">No proof</span>
    <?php endif; ?>
</td>
<td>
    <form method="POST" action="<?= htmlspecialchars($formAction) ?>" class="status-inline-form js-row-status-form" data-transaction-id="<?= (int)$row['id'] ?>" data-site="<?= htmlspecialchars((string)($row['site'] ?? ''), ENT_QUOTES) ?>" data-requested-by="<?= htmlspecialchars((string)($row['requested_by'] ?? ''), ENT_QUOTES) ?>" data-label="<?= htmlspecialchars($displayItemName, ENT_QUOTES) ?>" data-type-label="<?= htmlspecialchars($categoryLabels[$category] ?? strtoupper($row['category'] ?: 'general'), ENT_QUOTES) ?>" data-qty="<?= (int)$row['quantity'] ?>" data-serial="<?= htmlspecialchars((string)($row['display_serial_number'] ?? $row['serial_number'] ?? ''), ENT_QUOTES) ?>" data-remarks="<?= htmlspecialchars((string)($row['remarks'] ?? ''), ENT_QUOTES) ?>" data-reason="<?= htmlspecialchars((string)($row['request_reason'] ?? ''), ENT_QUOTES) ?>">
        <input type="hidden" name="transaction_id" value="<?= (int)$row['id'] ?>">
        <select name="finance_status" class="status-select-inline js-status-auto-submit" data-prev-status="<?= htmlspecialchars((string)($row['receive_status'] ?? 'pending'), ENT_QUOTES) ?>">
            <option value="pending" <?= $row['receive_status']==='pending'?'selected':'' ?>>Pending</option>
            <option value="to_deliver" <?= $row['receive_status']==='to_deliver'?'selected':'' ?>>To Deliver</option>
            <option value="received" <?= $row['receive_status']==='received'?'selected':'' ?>>Received</option>
        </select>
        <input type="hidden" name="finance_update_status" value="1">
        <div style="margin-top:6px;"><span class="status-badge <?= $statusClass ?>"><?= htmlspecialchars($row['receive_status'] === 'to_deliver' ? 'To Deliver' : ucfirst($row['receive_status'])) ?></span></div>
    </form>
</td>
</tr>
<?php endforeach; endif; ?>
</tbody>
</table></div></div>
    </section>

<div id="assignSerialModal" class="modal-overlay hidden" aria-hidden="true">
    <div class="modal-dialog finance-serial-modal">
        <div class="modal-head">
            <div>
                <h3 style="margin:0 0 4px;">Assign Serial</h3>
                <p class="muted" style="margin:0;">Choose from available serialized inventory to auto-bind stock, or type the details manually for special cases.</p>
            </div>
            <button type="button" class="icon-btn js-close-assign-modal">&times;</button>
        </div>

        <div class="finance-serial-modal-grid">
            <div class="finance-serial-form-panel">
                <div class="finance-modal-chip-row">
                    <span class="site-pill" id="assignModalType">-</span>
                    <span class="info-chip" id="assignModalQty">Qty: 0</span>
                </div>
                <p class="muted" style="margin-top:0;" id="assignModalTitle">Request item</p>
                <form method="POST" action="<?= htmlspecialchars($formAction) ?>" id="assignSerialForm">
                    <input type="hidden" name="transaction_id" id="assignTransactionId">
                    <input type="hidden" name="finance_inventory_item_id" id="assignInventoryItemId" value="">
                    <input type="hidden" name="finance_update_serial" value="1">

                    <label for="assignInventorySelect">Suggested Available Inventory</label>
                    <select id="assignInventorySelect">
                        <option value="">-- Select available stock suggestion --</option>
                    </select>
                    <div class="small" id="assignSuggestionHint" style="margin-top:-6px;margin-bottom:12px;">Matching suggestions will appear here based on type.</div>

                    <label for="assignBrand">Brand</label>
                    <input type="text" name="finance_brand" id="assignBrand" maxlength="120" placeholder="Brand">

                    <label for="assignModel">Model</label>
                    <input type="text" name="finance_model" id="assignModel" maxlength="120" placeholder="Model">

                    <label for="assignSerial">Serial Number</label>
                    <input type="text" name="finance_serial" id="assignSerial" maxlength="120" placeholder="Enter serial number">

                    <div class="action-group" style="justify-content:flex-end; margin-top:10px;">
                        <button type="button" class="btn btn-secondary js-close-assign-modal">Cancel</button>
                        <button type="submit" class="btn" id="assignSaveBtn">Save Serial</button>
                    </div>
                </form>
            </div>
            <div class="finance-serial-suggestion-panel">
                <div class="finance-suggestion-head">
                    <h4 style="margin:0;">Available Inventory</h4>
                    <input type="text" id="assignInventorySearch" placeholder="Search brand, model, serial">
                </div>
                <div class="finance-suggestion-list" id="assignInventoryList"></div>
            </div>
        </div>
    </div>
</div>

<div id="batchAssignModal" class="modal-overlay hidden" aria-hidden="true">
    <div class="modal-dialog finance-serial-modal" style="max-width:1100px;">
        <div class="modal-head">
            <div>
                <h3 style="margin:0 0 4px;">Batch Assign Serial</h3>
                <p class="muted" style="margin:0;">Assign multiple serials in one save. All selected rows must be the same device type and quantity 1.</p>
            </div>
            <button type="button" class="icon-btn js-close-batch-modal">&times;</button>
        </div>
        <form method="POST" action="<?= htmlspecialchars($formAction) ?>" id="batchAssignForm">
            <input type="hidden" name="finance_batch_assign_serial" value="1">
            <div class="finance-modal-chip-row" style="margin-bottom:12px;">
                <span class="site-pill" id="batchAssignType">-</span>
                <span class="info-chip" id="batchAssignCount">0 request(s)</span>
            </div>
            <p class="batch-modal-note" id="batchAssignHelp">Pick the same number of serials as the selected finance rows.</p>
            <div class="batch-modal-grid">
                <div>
                    <label for="batchInventorySearch">Available Inventory</label>
                    <input type="text" id="batchInventorySearch" placeholder="Search brand, model, serial">
                    <div class="batch-picked-list" id="batchInventoryChoices" style="margin-top:10px;"></div>
                </div>
                <div>
                    <label>Selected Finance Rows</label>
                    <div class="batch-row-list" id="batchSelectedRows"></div>
                    <label style="margin-top:14px;">Picked Serials</label>
                    <div class="batch-picked-list" id="batchPickedInventory"></div>
                </div>
            </div>
            <div class="action-group" style="justify-content:flex-end; margin-top:16px;">
                <button type="button" class="btn btn-secondary js-close-batch-modal">Cancel</button>
                <button type="submit" class="btn" id="batchAssignSaveBtn">Save Batch Assign</button>
            </div>
        </form>
    </div>
</div>


<div id="batchStatusConfirmModal" class="modal-overlay hidden" aria-hidden="true">
    <div class="modal-dialog" style="max-width:720px;">
        <div class="modal-head">
            <div>
                <h3 style="margin:0 0 4px;">Confirm Batch Delivery Status</h3>
                <p class="muted" style="margin:0;">Review the selected rows before applying one delivery status to all of them.</p>
            </div>
            <button type="button" class="icon-btn js-close-batch-status-modal">&times;</button>
        </div>
        <div>
            <div class="small">New status</div>
            <div class="confirm-target-chip" id="batchStatusConfirmTarget">Pending</div>
            <div class="confirm-list" id="batchStatusConfirmList"></div>
        </div>
        <div class="action-group" style="justify-content:flex-end; margin-top:16px;">
            <button type="button" class="btn btn-secondary js-close-batch-status-modal">Cancel</button>
            <button type="button" class="btn" id="confirmBatchStatusBtn">Apply Now</button>
        </div>
    </div>
</div>

<div id="transmittalModal" class="modal-overlay hidden" aria-hidden="true">
    <div class="modal-dialog" style="max-width:900px;">
        <div class="modal-head">
            <div>
                <h3 style="margin:0 0 4px;">Transmittal</h3>
                <p class="muted" style="margin:0;">Review the selected items for delivery, then print the transmittal before marking them as To Deliver.</p>
            </div>
            <button type="button" class="icon-btn js-close-transmittal-modal">&times;</button>
        </div>
        <div id="transmittalPrintArea" class="transmittal-sheet">
            <div class="transmittal-head-row">
                <div>
                    <div class="transmittal-title">BSMS STOCK MANAGEMENT SYSTEM</div>
                    <div class="transmittal-subtitle">Delivery Transmittal</div>
                </div>
                <div class="transmittal-meta">
                    <div class="transmittal-meta-label">Transmittal No:</div><div class="transmittal-meta-value" id="transmittalNumber">-</div>
                    <div class="transmittal-meta-label">Date:</div><div class="transmittal-meta-value" id="transmittalDate">-</div>
                    <div class="transmittal-meta-label">From:</div><div class="transmittal-meta-value" id="transmittalFrom">-</div>
                    <div class="transmittal-meta-label">To:</div><div class="transmittal-meta-value" id="transmittalTo">-</div>
                </div>
            </div>
            <div class="transmittal-info-grid"></div>
            <table class="transmittal-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Item</th>
                        <th>Type</th>
                        <th>Qty</th>
                        <th>Requested By</th>
                        <th>Remarks</th>
                    </tr>
                </thead>
                <tbody id="transmittalBody"></tbody>
            </table>
            <div class="transmittal-signatures">
                <div class="transmittal-sign-box"><strong id="transmittalReleasedBySignature">Tiolo, Rosie</strong><span>Released by</span></div>
                <div class="transmittal-sign-box"><strong id="transmittalReceivedBySignature">&nbsp;</strong><span>Received by</span></div>
            </div>
        </div>
        <div class="action-group transmittal-action-row" style="justify-content:space-between; margin-top:16px; gap:10px; flex-wrap:wrap;">
            <div class="transmittal-input-controls">
                <div class="transmittal-received-control"><strong>Received By:</strong> <input type="text" id="transmittalReceivedByInput" placeholder="Type receiver name" style="max-width:220px;"></div>
                <div class="transmittal-number-control"><strong>Transmittal No:</strong> <input type="text" id="transmittalManualNumberInput" placeholder="Enter transmittal no." style="max-width:220px;"></div>
            </div>
            <div class="action-group" style="justify-content:flex-end; gap:10px; flex-wrap:wrap;">
                <button type="button" class="btn btn-secondary js-close-transmittal-modal">Cancel</button>
                <button type="button" class="btn btn-secondary" id="printTransmittalBtn">Print Transmittal</button>
                <button type="button" class="btn" id="confirmTransmittalStatusBtn">Mark To Deliver</button>
            </div>
        </div>
    </div>
</div>



<div id="transmittalHistoryModal" class="modal-overlay hidden" aria-hidden="true">
    <div class="modal-dialog" style="max-width:880px;">
        <div class="modal-head">
            <div>
                <h3 style="margin:0 0 4px;">Transmittal History</h3>
                <p class="muted" style="margin:0;">Recently created transmittals for delivered requests.</p>
            </div>
            <button type="button" class="icon-btn js-close-transmittal-history">&times;</button>
        </div>
        <div class="report-shell" style="padding:0;border:none;box-shadow:none;background:transparent;">
            <div class="report-scroll-box" style="max-height:420px;">
                <table class="report-table">
                    <thead><tr><th>Transmittal No</th><th>Site</th><th>Released By</th><th>Date</th><th>Lines</th></tr></thead>
                    <tbody>
                    <?php if (!$transmittalHistory): ?>
                        <tr><td colspan="5" class="empty-state">No transmittal history yet.</td></tr>
                    <?php else: foreach ($transmittalHistory as $history): ?>
                        <tr>
                            <td><button type="button" class="transmittal-history-link" data-transmittal-id="<?= (int)$history['id'] ?>"><?= htmlspecialchars($history['transmittal_no']) ?></button></td>
                            <td><?= htmlspecialchars($history['site'] ?: '-') ?></td>
                            <td><?= htmlspecialchars($history['prepared_by'] ?: 'Tiolo, Rosie') ?></td>
                            <td><?= htmlspecialchars($history['transmittal_date']) ?></td>
                            <td><?= (int)$history['item_lines'] ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="action-group" style="justify-content:flex-end; margin-top:16px;">
            <button type="button" class="btn btn-secondary js-close-transmittal-history">Close</button>
        </div>
    </div>
</div>

<div id="receiveProofFinanceModal" class="modal-overlay hidden" aria-hidden="true">
    <div class="modal-dialog" style="max-width:760px;">
        <div class="modal-head">
            <h3 style="margin:0;">Received Picture Proof</h3>
            <button type="button" class="icon-btn js-close-receive-proof-modal">&times;</button>
        </div>
        <p style="margin:0 0 14px; color:#475569;">Proof for <strong id="receiveProofFinanceItem">this item</strong>.</p>
        <div style="border:1px solid #dbe5f1;border-radius:18px;padding:12px;background:#f8fbff;">
            <img id="receiveProofFinanceImage" src="" alt="Receive proof" style="width:100%;max-height:430px;object-fit:contain;border-radius:12px;background:#fff;">
        </div>
        <div class="note-box" style="margin-top:14px;">
            <strong id="receiveProofFinanceMeta">-</strong>
        </div>
        <div style="margin-top:14px;">
            <label>Proof Note</label>
            <div id="receiveProofFinanceNote" class="note-box" style="margin-top:8px; white-space:pre-line;">-</div>
        </div>
    </div>
</div>

<style>
.transmittal-sheet{border:1px solid #dbe5f1;border-radius:18px;padding:18px 18px 16px;background:#fff;overflow:hidden}
.transmittal-head-row{display:grid;grid-template-columns:minmax(0,1.08fr) minmax(360px,1.12fr);gap:18px;align-items:start;margin-bottom:14px}
.transmittal-title{font-size:20px;font-weight:800;line-height:1.15;color:#0f172a;letter-spacing:.2px}
.transmittal-subtitle{font-size:13px;color:#64748b;margin-top:6px}
.transmittal-meta{display:grid;grid-template-columns:128px minmax(0,1fr);column-gap:10px;row-gap:8px;align-items:start;justify-items:start;font-size:16px;color:#334155;max-width:100%}
.transmittal-meta .transmittal-meta-label{font-weight:700;color:#0f172a;text-align:left;white-space:nowrap}
.transmittal-meta .transmittal-meta-value{text-align:left;word-break:break-word;min-width:0}
.transmittal-info-grid{min-height:6px;margin:0 0 12px}
.transmittal-action-row{align-items:flex-end}
.transmittal-input-controls{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:14px;flex:1;min-width:0}
.transmittal-number-control,.transmittal-received-control{display:flex;align-items:center;gap:10px;font-size:14px;color:#334155;min-width:0}
.transmittal-number-control strong,.transmittal-received-control strong{white-space:nowrap}
.transmittal-number-control input,.transmittal-received-control input{width:100%;max-width:none;min-width:0}
.transmittal-table{width:100%;border-collapse:collapse;table-layout:auto}
.transmittal-table th,.transmittal-table td{border:1px solid #dbe5f1;padding:9px 10px;font-size:13px;vertical-align:top;text-align:left;word-break:break-word}
.transmittal-table th:nth-child(1),.transmittal-table td:nth-child(1){width:46px}
.transmittal-table th:nth-child(3),.transmittal-table td:nth-child(3){width:82px}
.transmittal-table th:nth-child(4),.transmittal-table td:nth-child(4){width:58px}
.transmittal-table th{background:#eff6ff;color:#0f172a}
.transmittal-item-line{display:flex;align-items:baseline;gap:8px;flex-wrap:wrap}.transmittal-item-line strong{font-weight:700}.transmittal-item-serial{font-size:11px;color:#64748b;white-space:nowrap}
.transmittal-signatures{display:grid;grid-template-columns:1fr 1fr;gap:38px;margin-top:22px}
.transmittal-sign-box{border-top:1px solid #0f172a;padding-top:10px;text-align:center;font-size:12px;color:#475569;min-height:48px}.transmittal-sign-box strong,.transmittal-sign-box span{display:block}.transmittal-sign-box strong{margin:0 0 6px;font-size:14px;line-height:1.2;color:#0f172a}.transmittal-sign-box span{font-size:12px;color:#475569}
.transmittal-history-link{background:none;border:none;padding:0;color:#1d4ed8;font-weight:700;cursor:pointer;text-decoration:underline;font:inherit}
.transmittal-history-link:hover{color:#1e40af}
@media (max-width: 900px){.transmittal-head-row{grid-template-columns:1fr}.transmittal-meta{grid-template-columns:128px minmax(0,1fr)}}
@media (max-width: 720px){.transmittal-action-row{flex-direction:column;align-items:stretch}.transmittal-input-controls{width:100%;grid-template-columns:1fr;gap:10px}.transmittal-number-control,.transmittal-received-control{width:100%;flex-direction:column;align-items:stretch}.transmittal-signatures{grid-template-columns:1fr}}
</style>
<script>
(function () {
    const inventory = <?= json_encode($availableInventoryJson, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    const modal = document.getElementById('assignSerialModal');
    const batchModal = document.getElementById('batchAssignModal');
    const batchOpenBtn = document.getElementById('openBatchAssignBtn');
    const batchSummary = document.getElementById('batchAssignSummary');
    const batchStatusForm = document.getElementById('batchStatusForm');
    const batchStatusSelect = document.getElementById('batchStatusSelect');
    const applyBatchStatusBtn = document.getElementById('applyBatchStatusBtn');
    const selectVisibleRowsBtn = document.getElementById('selectVisibleRowsBtn');
    const clearSelectedRowsBtn = document.getElementById('clearSelectedRowsBtn');
    const selectAllRows = document.getElementById('selectAllFinanceRows');
    const batchRowCheckboxes = Array.from(document.querySelectorAll('.js-batch-row'));
    const openButtons = document.querySelectorAll('.js-open-assign-modal');
    const closeButtons = document.querySelectorAll('.js-close-assign-modal');
    const transactionInput = document.getElementById('assignTransactionId');
    const typeBadge = document.getElementById('assignModalType');
    const qtyBadge = document.getElementById('assignModalQty');
    const titleText = document.getElementById('assignModalTitle');
    const inventorySelect = document.getElementById('assignInventorySelect');
    const inventoryList = document.getElementById('assignInventoryList');
    const inventoryItemInput = document.getElementById('assignInventoryItemId');
    const inventorySearch = document.getElementById('assignInventorySearch');
    const suggestionHint = document.getElementById('assignSuggestionHint');
    const brandInput = document.getElementById('assignBrand');
    const modelInput = document.getElementById('assignModel');
    const serialInput = document.getElementById('assignSerial');
    const saveBtn = document.getElementById('assignSaveBtn');
    const batchTypeBadge = document.getElementById('batchAssignType');
    const batchCountBadge = document.getElementById('batchAssignCount');
    const batchHelp = document.getElementById('batchAssignHelp');
    const batchSearch = document.getElementById('batchInventorySearch');
    const batchInventoryChoices = document.getElementById('batchInventoryChoices');
    const batchSelectedRows = document.getElementById('batchSelectedRows');
    const batchPickedInventory = document.getElementById('batchPickedInventory');
    const batchAssignForm = document.getElementById('batchAssignForm');
    const batchAssignSaveBtn = document.getElementById('batchAssignSaveBtn');
    const batchCloseButtons = document.querySelectorAll('.js-close-batch-modal');
    const batchStatusConfirmModal = document.getElementById('batchStatusConfirmModal');
    const batchStatusConfirmList = document.getElementById('batchStatusConfirmList');
    const receiveProofFinanceModal = document.getElementById('receiveProofFinanceModal');
    const receiveProofFinanceItem = document.getElementById('receiveProofFinanceItem');
    const receiveProofFinanceImage = document.getElementById('receiveProofFinanceImage');
    const receiveProofFinanceNote = document.getElementById('receiveProofFinanceNote');
    const receiveProofFinanceMeta = document.getElementById('receiveProofFinanceMeta');
    const batchStatusConfirmTarget = document.getElementById('batchStatusConfirmTarget');
    const confirmBatchStatusBtn = document.getElementById('confirmBatchStatusBtn');
    const batchStatusCloseButtons = document.querySelectorAll('.js-close-batch-status-modal');
    const transmittalModal = document.getElementById('transmittalModal');
    const transmittalCloseButtons = document.querySelectorAll('.js-close-transmittal-modal');
    const transmittalNumber = document.getElementById('transmittalNumber');
    const transmittalDate = document.getElementById('transmittalDate');
    const transmittalFrom = document.getElementById('transmittalFrom');
    const transmittalTo = document.getElementById('transmittalTo');
    const transmittalBody = document.getElementById('transmittalBody');
    const transmittalReceivedByInput = document.getElementById('transmittalReceivedByInput');
    const transmittalManualNumberInput = document.getElementById('transmittalManualNumberInput');
    const transmittalReleasedBySignature = document.getElementById('transmittalReleasedBySignature');
    const transmittalReceivedBySignature = document.getElementById('transmittalReceivedBySignature');
    const transmittalPrintArea = document.getElementById('transmittalPrintArea');
    const printTransmittalBtn = document.getElementById('printTransmittalBtn');
    const confirmTransmittalStatusBtn = document.getElementById('confirmTransmittalStatusBtn');
    const openTransmittalHistoryBtn = document.getElementById('openTransmittalHistoryBtn');
    const transmittalHistoryModal = document.getElementById('transmittalHistoryModal');
    const transmittalHistoryCloseButtons = document.querySelectorAll('.js-close-transmittal-history');
    const transmittalHistoryMap = <?= json_encode($transmittalHistoryJson, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    const defaultReleasedByName = 'Tiolo, Rosie';
    let pendingSingleStatusForm = null;
    const reportScrollBox = document.querySelector('.report-scroll-box');
    const scrollMemoryKey = 'financeRequestsScrollState';

    document.querySelectorAll('.js-open-receive-proof').forEach(function (btn) {
        btn.addEventListener('click', function () {
            receiveProofFinanceItem.textContent = btn.dataset.itemName || 'this item';
            receiveProofFinanceImage.src = btn.dataset.image || '';
            receiveProofFinanceNote.textContent = btn.dataset.note || '-';
            receiveProofFinanceMeta.textContent = 'Site: ' + (btn.dataset.site || '-') + ' | Requested By: ' + (btn.dataset.requestedBy || '-') + ' | Received At: ' + (btn.dataset.receivedAt || '-');
            receiveProofFinanceModal.classList.remove('hidden');
            receiveProofFinanceModal.setAttribute('aria-hidden', 'false');
        });
    });
    document.querySelectorAll('.js-close-receive-proof-modal').forEach(function (btn) {
        btn.addEventListener('click', function () {
            receiveProofFinanceModal.classList.add('hidden');
            receiveProofFinanceModal.setAttribute('aria-hidden', 'true');
        });
    });
    receiveProofFinanceModal && receiveProofFinanceModal.addEventListener('click', function (event) {
        if (event.target === receiveProofFinanceModal) {
            receiveProofFinanceModal.classList.add('hidden');
            receiveProofFinanceModal.setAttribute('aria-hidden', 'true');
        }
    });
    const rowFlashClass = 'finance-row-flash';

    let activeRow = null;
    let batchSelectedInventoryIds = [];
    let batchStatusConfirmedSubmit = false;

    function escapeHtml(value) {
        return String(value || '').replace(/[&<>\"']/g, function (char) {
            return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[char];
        });
    }

    function rememberScrollPosition(targetTransactionId) {
        const state = {
            windowY: window.scrollY || window.pageYOffset || 0,
            reportScrollTop: reportScrollBox ? reportScrollBox.scrollTop : 0,
            targetTransactionId: targetTransactionId ? String(targetTransactionId) : ''
        };
        try {
            sessionStorage.setItem(scrollMemoryKey, JSON.stringify(state));
        } catch (error) {
            // ignore storage errors
        }
    }

    function focusTransactionRow(targetTransactionId) {
        if (!targetTransactionId) {
            return;
        }
        const row = document.getElementById('finance-row-' + String(targetTransactionId));
        if (!row) {
            return;
        }
        row.classList.add(rowFlashClass);
        row.scrollIntoView({block: 'center', behavior: 'smooth'});
        setTimeout(function () {
            row.classList.remove(rowFlashClass);
        }, 2200);
    }

    function restoreScrollPosition() {
        let raw = null;
        try {
            raw = sessionStorage.getItem(scrollMemoryKey);
        } catch (error) {
            raw = null;
        }
        if (!raw) {
            return;
        }

        try {
            const state = JSON.parse(raw);
            const windowY = Number(state.windowY || 0);
            const reportScrollTop = Number(state.reportScrollTop || 0);
            const targetTransactionId = String(state.targetTransactionId || '');
            requestAnimationFrame(function () {
                window.scrollTo(0, windowY);
                if (reportScrollBox) {
                    reportScrollBox.scrollTop = reportScrollTop;
                }
                if (targetTransactionId) {
                    setTimeout(function () {
                        focusTransactionRow(targetTransactionId);
                    }, 60);
                }
            });
            setTimeout(function () {
                window.scrollTo(0, windowY);
                if (reportScrollBox) {
                    reportScrollBox.scrollTop = reportScrollTop;
                }
                if (targetTransactionId) {
                    focusTransactionRow(targetTransactionId);
                }
                try {
                    sessionStorage.removeItem(scrollMemoryKey);
                } catch (error) {
                    // ignore storage errors
                }
            }, 180);
        } catch (error) {
            try {
                sessionStorage.removeItem(scrollMemoryKey);
            } catch (storageError) {
                // ignore storage errors
            }
        }
    }

    function openModal() {
        modal.classList.remove('hidden');
        modal.setAttribute('aria-hidden', 'false');
    }

    function closeModal() {
        modal.classList.add('hidden');
        modal.setAttribute('aria-hidden', 'true');
        activeRow = null;
        inventorySearch.value = '';
        inventoryItemInput.value = '';
    }

    function getFilteredInventory() {
        const search = inventorySearch.value.trim().toLowerCase();
        return inventory.filter(function (item) {
            const sameCategory = !activeRow || item.category === activeRow.category;
            const haystack = [item.category_label, item.item_name, item.brand, item.model, item.serial_number].join(' ').toLowerCase();
            return sameCategory && (!search || haystack.includes(search));
        });
    }

    function exactScore(item) {
        if (!activeRow) return 0;
        let score = 0;
        if (item.category === activeRow.category) score += 3;
        if ((item.brand || '').toLowerCase() === (activeRow.brand || '').toLowerCase() && activeRow.brand) score += 4;
        if ((item.model || '').toLowerCase() === (activeRow.model || '').toLowerCase() && activeRow.model) score += 5;
        if ((item.item_name || '').toLowerCase() === (activeRow.itemName || '').toLowerCase()) score += 1;
        return score;
    }

    function sortInventory(items) {
        return items.slice().sort(function (a, b) {
            const diff = exactScore(b) - exactScore(a);
            if (diff !== 0) return diff;
            return [a.brand, a.model, a.serial_number].join(' ').localeCompare([b.brand, b.model, b.serial_number].join(' '));
        });
    }

    function applyInventoryItem(item) {
        brandInput.value = item.brand || '';
        modelInput.value = item.model || '';
        serialInput.value = item.serial_number || '';
        inventorySelect.value = String(item.id);
        inventoryItemInput.value = String(item.id);
    }

    function renderInventory() {
        const items = sortInventory(getFilteredInventory());
        inventorySelect.innerHTML = '<option value="">-- Select available stock suggestion --</option>';
        if (!items.length) {
            suggestionHint.textContent = 'No available stock suggestion matched this request. You can still type the details manually.';
            inventoryList.innerHTML = '<div class="finance-suggestion-empty">No available inventory matched this type/search.</div>';
            return;
        }

        suggestionHint.textContent = items.length + ' available serial suggestion(s) found for this request.';
        inventoryList.innerHTML = items.map(function (item) {
            const strongMatch = exactScore(item) >= 8 ? '<span class="count-badge">Best Match</span>' : '';
            return '<button type="button" class="finance-suggestion-item js-pick-inventory" data-id="' + item.id + '">' +
                '<div class="finance-suggestion-main">' +
                    '<div><strong>' + escapeHtml(item.brand || '-') + ' ' + escapeHtml(item.model || '') + '</strong>' + strongMatch + '</div>' +
                    '<div class="muted">' + escapeHtml(item.category_label || '-') + ' • Serial: ' + escapeHtml(item.serial_number || '-') + '</div>' +
                    '<div class="small">' + escapeHtml(item.item_name || '-') + ' • Qty left: ' + escapeHtml(item.quantity || 0) + '</div>' +
                '</div>' +
            '</button>';
        }).join('');

        items.forEach(function (item) {
            const option = document.createElement('option');
            option.value = String(item.id);
            option.textContent = (item.brand || '-') + ' ' + (item.model || '') + ' | ' + (item.serial_number || '-') + ' | Qty left: ' + item.quantity;
            inventorySelect.appendChild(option);
        });
    }

    function findInventoryById(id) {
        return inventory.find(function (item) { return String(item.id) === String(id); }) || null;
    }

    function getSelectedBatchRows() {
        return batchRowCheckboxes.filter(function (checkbox) { return checkbox.checked; }).map(function (checkbox) {
            return {
                transactionId: checkbox.dataset.transactionId || '',
                category: checkbox.dataset.category || '',
                label: checkbox.dataset.label || 'Request item',
                site: checkbox.dataset.site || '-',
                requestedBy: checkbox.dataset.requestedBy || '-',
                brand: checkbox.dataset.brand || '',
                model: checkbox.dataset.model || '',
                serial: checkbox.dataset.serial || '',
                remarks: checkbox.dataset.remarks || '',
                reason: checkbox.dataset.reason || '',
                date: checkbox.dataset.date || '',
                typeLabel: checkbox.dataset.typeLabel || '',
                qty: Number(checkbox.dataset.qty || '0'),
                serialTrack: checkbox.dataset.serialTrack === '1',
            };
        });
    }

    function formatStatusLabel(status) {
        if (status === 'to_deliver') return 'To Deliver';
        if (status === 'received') return 'Received';
        return 'Pending';
    }

    function isElementVisible(element) {
        if (!element) return false;
        const row = element.closest('tr');
        if (!row) return false;
        return row.offsetParent !== null;
    }

    function selectVisibleRows() {
        let changed = 0;
        batchRowCheckboxes.forEach(function (checkbox) {
            if (!checkbox.disabled && isElementVisible(checkbox)) {
                if (!checkbox.checked) changed += 1;
                checkbox.checked = true;
            }
        });
        syncBatchToolbar();
        return changed;
    }

    function clearSelectedRows() {
        batchRowCheckboxes.forEach(function (checkbox) {
            checkbox.checked = false;
        });
        syncBatchToolbar();
    }

    function syncBatchToolbar() {
        const selectedRows = getSelectedBatchRows();
        batchSummary.textContent = selectedRows.length + ' row(s) selected';
        batchOpenBtn.disabled = selectedRows.length === 0;
        if (batchStatusSelect) batchStatusSelect.disabled = selectedRows.length === 0;
        if (applyBatchStatusBtn) applyBatchStatusBtn.disabled = selectedRows.length === 0 || !batchStatusSelect || !batchStatusSelect.value;
        if (clearSelectedRowsBtn) clearSelectedRowsBtn.disabled = selectedRows.length === 0;
        const selectableRows = batchRowCheckboxes.filter(function (checkbox) { return !checkbox.disabled; });
        const checkedCount = selectedRows.length;
        selectAllRows.checked = selectableRows.length > 0 && checkedCount === selectableRows.length;
        selectAllRows.indeterminate = checkedCount > 0 && checkedCount < selectableRows.length;
    }

    function openBatchStatusConfirmModal() {
        batchStatusConfirmModal.classList.remove('hidden');
        batchStatusConfirmModal.setAttribute('aria-hidden', 'false');
    }

    function closeBatchStatusConfirmModal() {
        batchStatusConfirmModal.classList.add('hidden');
        batchStatusConfirmModal.setAttribute('aria-hidden', 'true');
    }

    function renderBatchStatusConfirm(selectedRows, statusValue) {
        batchStatusConfirmTarget.textContent = formatStatusLabel(statusValue);
        if (!selectedRows.length) {
            batchStatusConfirmList.innerHTML = '<div class="finance-suggestion-empty">No finance rows selected.</div>';
            return;
        }
        batchStatusConfirmList.innerHTML = selectedRows.map(function (row, index) {
            return '<div class="confirm-list-item"><strong>#' + (index + 1) + ' ' + escapeHtml(row.label) + '</strong><div class="small">Site: ' + escapeHtml(row.site) + ' • Requested by: ' + escapeHtml(row.requestedBy) + '</div></div>';
        }).join('');
    }

    function openTransmittalModal() {
        transmittalModal.classList.remove('hidden');
        transmittalModal.setAttribute('aria-hidden', 'false');
    }

    function closeTransmittalModal() {
        if (pendingSingleStatusForm) {
            const select = pendingSingleStatusForm.querySelector('.js-status-auto-submit');
            if (select) {
                select.value = select.dataset.prevStatus || 'pending';
            }
        }
        transmittalModal.classList.add('hidden');
        transmittalModal.setAttribute('aria-hidden', 'true');
        pendingSingleStatusForm = null;
    }

    function openTransmittalHistoryModal() {
        if (!transmittalHistoryModal) return;
        transmittalHistoryModal.classList.remove('hidden');
        transmittalHistoryModal.setAttribute('aria-hidden', 'false');
    }

    function closeTransmittalHistoryModal() {
        if (!transmittalHistoryModal) return;
        transmittalHistoryModal.classList.add('hidden');
        transmittalHistoryModal.setAttribute('aria-hidden', 'true');
    }

    function ensureSingleSite(rows) {
        if (!rows.length) return '';
        const firstSite = rows[0].site || '';
        return rows.every(function (row) { return (row.site || '') === firstSite; }) ? firstSite : '';
    }

    function getTransmittalItemLabel(label) {
        const cleanLabel = String(label || '').trim();
        return cleanLabel || '-';
    }

    function getTransmittalSerial(serial) {
        const cleanSerial = String(serial || '').trim();
        return cleanSerial || '';
    }

    function getTransmittalDisplayLabel(label, serial) {
        const baseLabel = getTransmittalItemLabel(label);
        const cleanSerial = getTransmittalSerial(serial);
        if (!cleanSerial) {
            return baseLabel;
        }
        return baseLabel + ' - ' + cleanSerial;
    }

    function renderTransmittal(rows) {
        const siteValue = ensureSingleSite(rows);
        if (!siteValue) {
            return false;
        }
        const now = new Date();
        transmittalNumber.textContent = '-';
        transmittalDate.textContent = now.toLocaleString();
        const fromSite = <?= json_encode(strtoupper((string)($user['site'] ?? 'DVO')), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?> || 'DVO';
        transmittalFrom.textContent = fromSite;
        transmittalTo.textContent = siteValue;
        if (transmittalReleasedBySignature) transmittalReleasedBySignature.textContent = 'Tiolo, Rosie';
        if (transmittalManualNumberInput) {
            transmittalManualNumberInput.value = '';
        }
        if (transmittalReceivedByInput) transmittalReceivedByInput.value = '';
        if (transmittalReceivedBySignature) transmittalReceivedBySignature.innerHTML = '&nbsp;';
        transmittalBody.innerHTML = rows.map(function (row, index) {
            const remarks = row.remarks || row.reason || '-';
            return '<tr>' +
                '<td>' + (index + 1) + '</td>' +
                '<td><strong>' + escapeHtml(getTransmittalDisplayLabel(row.label, row.serial)) + '</strong></td>' +
                '<td>' + escapeHtml(row.typeLabel || '-') + '</td>' +
                '<td>' + escapeHtml(row.qty || 0) + '</td>' +
                '<td>' + escapeHtml(row.requestedBy || '-') + '</td>' +
                '<td>' + escapeHtml(remarks) + '</td>' +
            '</tr>';
        }).join('');
        if (confirmTransmittalStatusBtn) confirmTransmittalStatusBtn.style.display = '';
        if (printTransmittalBtn) printTransmittalBtn.textContent = 'Print Transmittal';
        return true;
    }

    function syncTransmittalReceiverName() {
        if (transmittalReceivedBySignature) {
            const value = transmittalReceivedByInput ? transmittalReceivedByInput.value.trim() : '';
            transmittalReceivedBySignature.textContent = value || ' ';
        }
    }

    function syncTransmittalManualNumber() {
        if (transmittalNumber) {
            const value = transmittalManualNumberInput ? transmittalManualNumberInput.value.trim() : '';
            transmittalNumber.textContent = value || '-';
        }
    }

    function renderSavedTransmittal(record) {
        if (!record) return false;
        transmittalNumber.textContent = record.transmittalNo || '-';
        if (transmittalManualNumberInput) transmittalManualNumberInput.value = record.transmittalNo || '';
        transmittalDate.textContent = record.date || '-';
        transmittalFrom.textContent = record.fromSite || 'DVO';
        transmittalTo.textContent = record.site || '-';
        if (transmittalReleasedBySignature) transmittalReleasedBySignature.textContent = record.releasedBy || 'Tiolo, Rosie';
        if (transmittalReceivedByInput) transmittalReceivedByInput.value = record.receivedBy || '';
        if (transmittalReceivedBySignature) transmittalReceivedBySignature.textContent = record.receivedBy || ' ';
        const items = Array.isArray(record.items) ? record.items : [];
        transmittalBody.innerHTML = items.map(function (row, index) {
            const remarks = row.remarks || '-';
            return '<tr>' +
                '<td>' + (index + 1) + '</td>' +
                '<td><strong>' + escapeHtml(getTransmittalDisplayLabel(row.label || '-', row.serial || '')) + '</strong></td>' +
                '<td>' + escapeHtml(row.typeLabel || '-') + '</td>' +
                '<td>' + escapeHtml(row.qty || 0) + '</td>' +
                '<td>' + escapeHtml(row.requestedBy || '-') + '</td>' +
                '<td>' + escapeHtml(remarks) + '</td>' +
            '</tr>';
        }).join('') || '<tr><td colspan="6" class="empty-state">No item lines found for this transmittal.</td></tr>';
        if (confirmTransmittalStatusBtn) confirmTransmittalStatusBtn.style.display = 'none';
        if (printTransmittalBtn) printTransmittalBtn.textContent = 'Print Copy';
        return true;
    }

    function printTransmittal() {
        if (!transmittalPrintArea) return;
        const printWindow = window.open('', '_blank', 'width=900,height=700');
        if (!printWindow) {
            alert('Please allow pop-ups to print the transmittal.');
            return;
        }
        printWindow.document.write('<html><head><title>Transmittal</title><style>' +
            '@page{size:auto;margin:0.12in 0.12in 0.15in 0.12in;}html,body{width:100%;height:auto;background:#fff;}body{font-family:Arial,sans-serif;color:#0f172a;margin:0;padding:0.06in 0.04in 0.08in;box-sizing:border-box;}'+
            '.transmittal-sheet{width:100%;max-width:none;overflow:visible;box-sizing:border-box;padding:0;}'+
            '.transmittal-title{font-size:22px;font-weight:800;line-height:1.08;letter-spacing:.2px;}'+
            '.transmittal-subtitle{font-size:14px;color:#475569;margin-top:5px;}'+
            '.transmittal-head-row{display:grid;grid-template-columns:minmax(0,1.08fr) minmax(360px,1.12fr);gap:18px;align-items:start;margin-bottom:12px;}'+
            '.transmittal-meta{display:grid;grid-template-columns:128px minmax(0,1fr);column-gap:10px;row-gap:7px;font-size:16px;align-items:start;}'+
            '.transmittal-meta-label{font-weight:700;white-space:nowrap;}'+
            '.transmittal-meta-value{text-align:left;word-break:break-word;min-width:0;}'+
            '.transmittal-info-grid{min-height:2px;margin:0 0 10px;}'+
            '.transmittal-table{width:100%;border-collapse:collapse;font-size:13px;table-layout:fixed;}'+
            '.transmittal-table th,.transmittal-table td{border:1px solid #cbd5e1;padding:8px 8px;text-align:left;vertical-align:top;word-break:break-word;}'+
            '.transmittal-table th:nth-child(1),.transmittal-table td:nth-child(1){width:34px;}'+
            '.transmittal-table th:nth-child(2),.transmittal-table td:nth-child(2){width:38%;}'+
            '.transmittal-table th:nth-child(3),.transmittal-table td:nth-child(3){width:12%;}'+
            '.transmittal-table th:nth-child(4),.transmittal-table td:nth-child(4){width:7%;}'+
            '.transmittal-table th:nth-child(5),.transmittal-table td:nth-child(5){width:16%;}'+
            '.transmittal-table th:nth-child(6),.transmittal-table td:nth-child(6){width:20%;}'+
            '.transmittal-table th{background:#eff6ff;font-weight:700;}'+
            '.transmittal-signatures{display:grid;grid-template-columns:1fr 1fr;gap:40px;margin-top:16px;}'+
            '.transmittal-sign-box{padding-top:10px;border-top:1px solid #0f172a;text-align:center;font-size:12px;min-height:50px;}'+
            '.transmittal-sign-box strong,.transmittal-sign-box span{display:block;}'+
            '.transmittal-sign-box strong{margin-bottom:6px;font-size:15px;line-height:1.2;}'+
            '.transmittal-sign-box span{font-size:12px;color:#475569;}'+
            '</style></head><body>' + transmittalPrintArea.outerHTML + '</body></html>');
        printWindow.document.close();
        printWindow.focus();
        setTimeout(function () { printWindow.print(); }, 250);
    }

    function closeBatchModal() {
        batchModal.classList.add('hidden');
        batchModal.setAttribute('aria-hidden', 'true');
        batchSearch.value = '';
        batchSelectedInventoryIds = [];
    }

    function openBatchModal() {
        batchModal.classList.remove('hidden');
        batchModal.setAttribute('aria-hidden', 'false');
    }

    function getBatchCategory(selectedRows) {
        if (!selectedRows.length) return '';
        const firstCategory = selectedRows[0].category || '';
        return selectedRows.every(function (row) { return row.category === firstCategory; }) ? firstCategory : '';
    }

    function categoryLabel(category) {
        return String(category || '-').replace(/_/g, ' ').toUpperCase();
    }

    function renderBatchRows() {
        const selectedRows = getSelectedBatchRows();
        if (!selectedRows.length) {
            batchSelectedRows.innerHTML = '<div class="finance-suggestion-empty">No finance rows selected.</div>';
            return selectedRows;
        }
        batchSelectedRows.innerHTML = selectedRows.map(function (row, index) {
            return '<div class="batch-row-item"><div><strong>#' + (index + 1) + ' ' + escapeHtml(row.label) + '</strong><div class="small">Site: ' + escapeHtml(row.site) + ' • Requested by: ' + escapeHtml(row.requestedBy) + '</div></div></div>';
        }).join('');
        return selectedRows;
    }

    function getBatchFilteredInventory(selectedRows) {
        const category = getBatchCategory(selectedRows);
        const search = batchSearch.value.trim().toLowerCase();
        return inventory.filter(function (item) {
            const sameCategory = !category || item.category === category;
            const haystack = [item.category_label, item.item_name, item.brand, item.model, item.serial_number].join(' ').toLowerCase();
            return sameCategory && (!search || haystack.includes(search));
        });
    }

    function renderBatchPickedInventory() {
        if (!batchSelectedInventoryIds.length) {
            batchPickedInventory.innerHTML = '<div class="finance-suggestion-empty">No serials picked yet.</div>';
            return;
        }
        batchPickedInventory.innerHTML = batchSelectedInventoryIds.map(function (id, index) {
            const item = findInventoryById(id);
            if (!item) return '';
            return '<div class="batch-picked-item"><div><strong>#' + (index + 1) + ' ' + escapeHtml(item.brand || '-') + ' ' + escapeHtml(item.model || '') + '</strong><div class="small">Serial: ' + escapeHtml(item.serial_number || '-') + ' • ' + escapeHtml(item.category_label || '-') + '</div></div></div>';
        }).join('');
    }

    function renderBatchInventory() {
        const selectedRows = renderBatchRows();
        const category = getBatchCategory(selectedRows);
        const neededCount = selectedRows.length;
        batchTypeBadge.textContent = category ? categoryLabel(category) : 'Mixed Type';
        batchCountBadge.textContent = neededCount + ' request(s)';

        if (!selectedRows.length) {
            batchHelp.textContent = 'Select finance rows first.';
            batchInventoryChoices.innerHTML = '<div class="finance-suggestion-empty">Select finance rows before batch assigning.</div>';
            batchAssignSaveBtn.disabled = true;
            renderBatchPickedInventory();
            return;
        }
        if (!category) {
            batchHelp.textContent = 'Batch assign only works when all selected rows are the same device type.';
            batchInventoryChoices.innerHTML = '<div class="finance-suggestion-empty">Your current selection mixes different device types.</div>';
            batchAssignSaveBtn.disabled = true;
            renderBatchPickedInventory();
            return;
        }

        const items = sortInventory(getBatchFilteredInventory(selectedRows)).filter(function (item) {
            return item.quantity > 0 || batchSelectedInventoryIds.includes(item.id);
        });
        const selectedSet = new Set(batchSelectedInventoryIds.map(String));
        batchHelp.textContent = 'Pick ' + neededCount + ' serial(s) for ' + categoryLabel(category) + '. Selected: ' + batchSelectedInventoryIds.length + '.';
        if (!items.length) {
            batchInventoryChoices.innerHTML = '<div class="finance-suggestion-empty">No available inventory matched this type/search.</div>';
            batchAssignSaveBtn.disabled = true;
            renderBatchPickedInventory();
            return;
        }
        batchInventoryChoices.innerHTML = items.map(function (item) {
            const checked = selectedSet.has(String(item.id)) ? ' checked' : '';
            return '<label class="batch-picked-item"><input type="checkbox" class="batch-pick-input" value="' + item.id + '"' + checked + '><div><strong>' + escapeHtml(item.brand || '-') + ' ' + escapeHtml(item.model || '') + '</strong><div class="small">Serial: ' + escapeHtml(item.serial_number || '-') + ' • Qty left: ' + escapeHtml(item.quantity || 0) + '</div></div></label>';
        }).join('');
        batchAssignSaveBtn.disabled = batchSelectedInventoryIds.length !== neededCount;
        renderBatchPickedInventory();
    }


    openButtons.forEach(function (btn) {
        btn.addEventListener('click', function () {
            activeRow = {
                transactionId: btn.dataset.transactionId || '',
                itemId: btn.dataset.itemId || '',
                itemName: btn.dataset.itemName || 'Request item',
                category: btn.dataset.category || '',
                brand: btn.dataset.brand || '',
                model: btn.dataset.model || '',
                serial: btn.dataset.serial || '',
                qty: btn.dataset.qty || '0',
                locked: btn.dataset.locked === '1'
            };

            transactionInput.value = activeRow.transactionId;
            typeBadge.textContent = (activeRow.category || '-').replace(/_/g, ' ').toUpperCase();
            qtyBadge.textContent = 'Qty: ' + activeRow.qty;
            titleText.textContent = activeRow.itemName;
            brandInput.value = activeRow.brand;
            modelInput.value = activeRow.model;
            serialInput.value = activeRow.serial;
            inventoryItemInput.value = '';
            brandInput.disabled = activeRow.locked;
            modelInput.disabled = activeRow.locked;
            serialInput.disabled = activeRow.locked;
            inventorySelect.disabled = activeRow.locked;
            inventorySearch.disabled = activeRow.locked;
            saveBtn.disabled = activeRow.locked;
            saveBtn.textContent = activeRow.locked ? 'Locked after receive' : 'Save Serial';
            renderInventory();
            openModal();
        });
    });

    closeButtons.forEach(function (btn) {
        btn.addEventListener('click', closeModal);
    });

    modal.addEventListener('click', function (event) {
        if (event.target === modal) {
            closeModal();
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && !modal.classList.contains('hidden')) {
            closeModal();
        }
    });

    inventorySearch.addEventListener('input', renderInventory);

    [brandInput, modelInput, serialInput].forEach(function (input) {
        input.addEventListener('input', function () {
            inventoryItemInput.value = '';
            inventorySelect.value = '';
        });
    });

    inventorySelect.addEventListener('change', function () {
        inventoryItemInput.value = this.value || '';
        const item = findInventoryById(this.value);
        if (item) {
            applyInventoryItem(item);
        }
    });

    inventoryList.addEventListener('click', function (event) {
        const button = event.target.closest('.js-pick-inventory');
        if (!button) return;
        const item = findInventoryById(button.dataset.id);
        if (item) {
            applyInventoryItem(item);
        }
    });

    batchRowCheckboxes.forEach(function (checkbox) {
        checkbox.addEventListener('change', syncBatchToolbar);
    });

    if (selectAllRows) {
        selectAllRows.addEventListener('change', function () {
            batchRowCheckboxes.forEach(function (checkbox) {
                if (!checkbox.disabled) {
                    checkbox.checked = selectAllRows.checked;
                }
            });
            syncBatchToolbar();
        });
    }

    if (selectVisibleRowsBtn) {
        selectVisibleRowsBtn.addEventListener('click', function () {
            selectVisibleRows();
        });
    }

    if (clearSelectedRowsBtn) {
        clearSelectedRowsBtn.addEventListener('click', function () {
            clearSelectedRows();
        });
    }
    if (batchStatusSelect) {
        batchStatusSelect.addEventListener('change', function () {
            const hasRows = getSelectedBatchRows().length > 0;
            if (applyBatchStatusBtn) {
                applyBatchStatusBtn.disabled = !hasRows || !batchStatusSelect.value;
            }
        });
    }


    batchOpenBtn.addEventListener('click', function () {
        const selectedRows = getSelectedBatchRows();
        if (!selectedRows.length) {
            return;
        }
        batchSelectedInventoryIds = [];
        renderBatchInventory();
        openBatchModal();
    });

    batchCloseButtons.forEach(function (btn) {
        btn.addEventListener('click', closeBatchModal);
    });

    batchModal.addEventListener('click', function (event) {
        if (event.target === batchModal) {
            closeBatchModal();
        }
    });

    batchStatusCloseButtons.forEach(function (btn) {
        btn.addEventListener('click', closeBatchStatusConfirmModal);
    });

    transmittalCloseButtons.forEach(function (btn) {
        btn.addEventListener('click', closeTransmittalModal);
    });

    transmittalHistoryCloseButtons.forEach(function (btn) {
        btn.addEventListener('click', closeTransmittalHistoryModal);
    });

    if (openTransmittalHistoryBtn) {
        openTransmittalHistoryBtn.addEventListener('click', openTransmittalHistoryModal);
    }

    document.querySelectorAll('.transmittal-history-link').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const record = transmittalHistoryMap[String(this.dataset.transmittalId || '')] || null;
            if (!record) {
                alert('Unable to load this transmittal.');
                return;
            }
            pendingSingleStatusForm = null;
            renderSavedTransmittal(record);
            closeTransmittalHistoryModal();
            openTransmittalModal();
        });
    });

    batchStatusConfirmModal.addEventListener('click', function (event) {
        if (event.target === batchStatusConfirmModal) {
            closeBatchStatusConfirmModal();
        }
    });

    transmittalModal.addEventListener('click', function (event) {
        if (event.target === transmittalModal) {
            closeTransmittalModal();
        }
    });

    if (transmittalHistoryModal) {
        transmittalHistoryModal.addEventListener('click', function (event) {
            if (event.target === transmittalHistoryModal) {
                closeTransmittalHistoryModal();
            }
        });
    }

    batchSearch.addEventListener('input', renderBatchInventory);

    batchInventoryChoices.addEventListener('change', function (event) {
        const input = event.target.closest('.batch-pick-input');
        if (!input) return;
        const value = String(input.value || '');
        if (input.checked) {
            if (!batchSelectedInventoryIds.includes(Number(value))) {
                batchSelectedInventoryIds.push(Number(value));
            }
        } else {
            batchSelectedInventoryIds = batchSelectedInventoryIds.filter(function (id) { return String(id) !== value; });
        }
        renderBatchInventory();
    });

    const assignSerialForm = document.getElementById('assignSerialForm');
    if (assignSerialForm) {
        assignSerialForm.addEventListener('submit', function () {
            rememberScrollPosition(activeRow && activeRow.transactionId ? activeRow.transactionId : transactionInput.value);
        });
    }

    batchAssignForm.addEventListener('submit', function (event) {
        const selectedRows = getSelectedBatchRows();
        if (batchSelectedInventoryIds.length !== selectedRows.length || !selectedRows.length) {
            event.preventDefault();
            alert('Select the same number of serials as the selected finance rows.');
            return;
        }
        rememberScrollPosition(selectedRows[0] ? selectedRows[0].transactionId : '');
        batchAssignForm.querySelectorAll('input[name="transaction_ids[]"], input[name="inventory_item_ids[]"]').forEach(function (node) {
            node.remove();
        });
        selectedRows.forEach(function (row) {
            const hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = 'transaction_ids[]';
            hidden.value = row.transactionId;
            batchAssignForm.appendChild(hidden);
        });
        batchSelectedInventoryIds.forEach(function (id) {
            const hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = 'inventory_item_ids[]';
            hidden.value = id;
            batchAssignForm.appendChild(hidden);
        });
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && !batchModal.classList.contains('hidden')) {
            closeBatchModal();
        }
        if (event.key === 'Escape' && !batchStatusConfirmModal.classList.contains('hidden')) {
            closeBatchStatusConfirmModal();
        }
        if (event.key === 'Escape' && transmittalModal && !transmittalModal.classList.contains('hidden')) {
            closeTransmittalModal();
        }
        if (event.key === 'Escape' && transmittalHistoryModal && !transmittalHistoryModal.classList.contains('hidden')) {
            closeTransmittalHistoryModal();
        }
        if (receiveProofFinanceModal && event.key === 'Escape' && !receiveProofFinanceModal.classList.contains('hidden')) {
            receiveProofFinanceModal.classList.add('hidden');
            receiveProofFinanceModal.setAttribute('aria-hidden', 'true');
        }
    });

    if (batchStatusForm) {
        batchStatusForm.addEventListener('submit', function (event) {
            if (batchStatusConfirmedSubmit) {
                batchStatusConfirmedSubmit = false;
                return;
            }
            event.preventDefault();
            const selectedRows = getSelectedBatchRows();
            if (!selectedRows.length) {
                alert('Select at least one row first.');
                return;
            }
            const chosenStatus = batchStatusSelect ? String(batchStatusSelect.value || '') : '';
            if (!chosenStatus) {
                alert('Select a delivery status first.');
                return;
            }
            if (chosenStatus === 'to_deliver') {
                const siteValue = ensureSingleSite(selectedRows);
                if (!siteValue) {
                    alert('Select rows from one site only before creating a transmittal.');
                    return;
                }
                if (!renderTransmittal(selectedRows)) {
                    alert('Unable to build the transmittal for the selected rows.');
                    return;
                }
                openTransmittalModal();
                return;
            }
            renderBatchStatusConfirm(selectedRows, chosenStatus);
            openBatchStatusConfirmModal();
        });
    }

    if (transmittalReceivedByInput) {
        transmittalReceivedByInput.addEventListener('input', syncTransmittalReceiverName);
    }

    if (transmittalManualNumberInput) {
        transmittalManualNumberInput.addEventListener('input', syncTransmittalManualNumber);
    }

    if (printTransmittalBtn) {
        printTransmittalBtn.addEventListener('click', function () {
            printTransmittal();
        });
    }

    if (confirmTransmittalStatusBtn) {
        confirmTransmittalStatusBtn.addEventListener('click', function () {
            if (pendingSingleStatusForm) {
                const txInput = pendingSingleStatusForm.querySelector('input[name="transaction_id"]');
                const submitForm = pendingSingleStatusForm;
                const submitSelect = submitForm.querySelector('.js-status-auto-submit');
                if (submitSelect) {
                    submitSelect.dataset.prevStatus = submitSelect.value;
                }
                const transmittalNo = transmittalManualNumberInput ? String(transmittalManualNumberInput.value || '').trim() : '';
                if (!transmittalNo) {
                    alert('Enter the transmittal number first.');
                    return;
                }
                let transmittalInput = submitForm.querySelector('input[name="transmittal_no"]');
                if (!transmittalInput) {
                    transmittalInput = document.createElement('input');
                    transmittalInput.type = 'hidden';
                    transmittalInput.name = 'transmittal_no';
                    submitForm.appendChild(transmittalInput);
                }
                transmittalInput.value = transmittalNo;
                let receivedByInput = submitForm.querySelector('input[name="received_by"]');
                if (!receivedByInput) {
                    receivedByInput = document.createElement('input');
                    receivedByInput.type = 'hidden';
                    receivedByInput.name = 'received_by';
                    submitForm.appendChild(receivedByInput);
                }
                receivedByInput.value = transmittalReceivedByInput ? String(transmittalReceivedByInput.value || '').trim() : '';
                pendingSingleStatusForm = null;
                transmittalModal.classList.add('hidden');
                transmittalModal.setAttribute('aria-hidden', 'true');
                rememberScrollPosition(txInput ? txInput.value : '');
                if (typeof submitForm.requestSubmit === 'function') {
                    submitForm.requestSubmit();
                } else {
                    submitForm.submit();
                }
                return;
            }
            const selectedRows = getSelectedBatchRows();
            if (!selectedRows.length) {
                closeTransmittalModal();
                alert('Select at least one row first.');
                return;
            }
            const transmittalNo = transmittalManualNumberInput ? String(transmittalManualNumberInput.value || '').trim() : '';
            if (!transmittalNo) {
                alert('Enter the transmittal number first.');
                return;
            }
            batchStatusForm.querySelectorAll('input[name="transaction_ids[]"]').forEach(function (node) {
                node.remove();
            });
            let transmittalInput = batchStatusForm.querySelector('input[name="transmittal_no"]');
            if (!transmittalInput) {
                transmittalInput = document.createElement('input');
                transmittalInput.type = 'hidden';
                transmittalInput.name = 'transmittal_no';
                batchStatusForm.appendChild(transmittalInput);
            }
            transmittalInput.value = transmittalNo;
            let receivedByInput = batchStatusForm.querySelector('input[name="received_by"]');
            if (!receivedByInput) {
                receivedByInput = document.createElement('input');
                receivedByInput.type = 'hidden';
                receivedByInput.name = 'received_by';
                batchStatusForm.appendChild(receivedByInput);
            }
            receivedByInput.value = transmittalReceivedByInput ? String(transmittalReceivedByInput.value || '').trim() : '';
            selectedRows.forEach(function (row) {
                const hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = 'transaction_ids[]';
                hidden.value = row.transactionId;
                batchStatusForm.appendChild(hidden);
            });
            rememberScrollPosition(selectedRows[0] ? selectedRows[0].transactionId : '');
            closeTransmittalModal();
            batchStatusConfirmedSubmit = true;
            if (typeof batchStatusForm.requestSubmit === 'function') {
                batchStatusForm.requestSubmit();
            } else {
                batchStatusForm.submit();
            }
        });
    }

    if (confirmBatchStatusBtn) {
        confirmBatchStatusBtn.addEventListener('click', function () {
            const selectedRows = getSelectedBatchRows();
            if (!selectedRows.length) {
                closeBatchStatusConfirmModal();
                alert('Select at least one row first.');
                return;
            }
            batchStatusForm.querySelectorAll('input[name="transaction_ids[]"]').forEach(function (node) {
                node.remove();
            });
            selectedRows.forEach(function (row) {
                const hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = 'transaction_ids[]';
                hidden.value = row.transactionId;
                batchStatusForm.appendChild(hidden);
            });
            rememberScrollPosition(selectedRows[0] ? selectedRows[0].transactionId : '');
            closeBatchStatusConfirmModal();
            batchStatusConfirmedSubmit = true;
            if (typeof batchStatusForm.requestSubmit === 'function') {
                batchStatusForm.requestSubmit();
            } else {
                batchStatusForm.submit();
            }
        });
    }

    document.querySelectorAll('form').forEach(function (form) {
        form.addEventListener('submit', function () {
            const txInput = form.querySelector('input[name="transaction_id"]');
            rememberScrollPosition(txInput ? txInput.value : '');
        });
    });

    document.querySelectorAll('.js-status-auto-submit').forEach(function (select) {
        select.addEventListener('change', function () {
            const form = this.form;
            const txInput = form ? form.querySelector('input[name="transaction_id"]') : null;
            if (!form) return;
            if (this.value === 'to_deliver') {
                const row = {
                    transactionId: txInput ? txInput.value : '',
                    site: form.dataset.site || '',
                    requestedBy: form.dataset.requestedBy || '',
                    label: form.dataset.label || '',
                    typeLabel: form.dataset.typeLabel || '',
                    qty: form.dataset.qty || '0',
                    serial: form.dataset.serial || '',
                    remarks: form.dataset.remarks || '',
                    reason: form.dataset.reason || ''
                };
                if (!renderTransmittal([row])) {
                    alert('Unable to build the transmittal for this row.');
                    this.value = this.dataset.prevStatus || 'pending';
                    return;
                }
                pendingSingleStatusForm = form;
                openTransmittalModal();
                return;
            }
            rememberScrollPosition(txInput ? txInput.value : '');
            this.dataset.prevStatus = this.value;
            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit();
            } else {
                form.submit();
            }
        });
    });

    restoreScrollPosition();
    syncBatchToolbar();

    (function setupRealtimeFinanceRefresh() {
        const params = new URLSearchParams(window.location.search);
        const watchUrl = 'finance_requests_watch.php?' + params.toString();
        let lastSignature = null;
        let isReloading = false;

        function hasActiveOverlay() {
            return Array.from(document.querySelectorAll('.modal-overlay')).some(function (modal) {
                return !modal.classList.contains('hidden');
            });
        }

        function hasUnsavedInteraction() {
            const active = document.activeElement;
            if (active && ['INPUT', 'TEXTAREA', 'SELECT'].includes(active.tagName)) {
                return true;
            }
            if (hasActiveOverlay()) {
                return true;
            }
            return !!document.querySelector('.row-select-input:checked');
        }

        function softReloadIfChanged(nextSignature) {
            if (!lastSignature) {
                lastSignature = nextSignature;
                return;
            }
            if (nextSignature === lastSignature || isReloading) {
                return;
            }
            lastSignature = nextSignature;
            if (hasUnsavedInteraction()) {
                return;
            }
            isReloading = true;
            sessionStorage.setItem('financeAutoSyncScrollY', String(window.scrollY || 0));
            window.location.reload();
        }

        function pollWatch() {
            if (document.hidden) {
                return;
            }
            fetch(watchUrl, { credentials: 'same-origin', cache: 'no-store' })
                .then(function (res) { return res.json(); })
                .then(function (data) {
                    if (data && data.signature) {
                        softReloadIfChanged(String(data.signature));
                    }
                })
                .catch(function () {});
        }

        const savedY = sessionStorage.getItem('financeAutoSyncScrollY');
        if (savedY !== null) {
            sessionStorage.removeItem('financeAutoSyncScrollY');
            requestAnimationFrame(function () {
                window.scrollTo(0, Number(savedY) || 0);
            });
        }

        window.addEventListener('storage', function (event) {
            if (event.key === 'finance_request_sync' && !hasUnsavedInteraction() && !isReloading) {
                sessionStorage.setItem('financeAutoSyncScrollY', String(window.scrollY || 0));
                window.location.reload();
            }
        });

        pollWatch();
        setInterval(pollWatch, 10000);
    })();
})();
</script>
</div>
<?php include 'includes/footer.php'; ?>
