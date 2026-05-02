<?php
require_once 'config/db.php';
require_once 'includes/auth.php';
require_login();
$user = current_user();
$activeSite = current_user_site();
$currentUserDisplayName = trim((string)($user['full_name'] ?? ''));
if ($currentUserDisplayName === '') {
    $currentUserDisplayName = trim((string)($user['username'] ?? 'User'));
}
if (($user['role'] ?? '') !== 'user') {
    header('Location: dashboard.php');
    exit;
}
$message = '';
$error = '';

function receive_save_optimized_image(string $tmpPath, string $targetPath, string $mime): bool
{
    if (!is_file($tmpPath)) {
        return false;
    }

    $canProcess = function_exists('imagecreatetruecolor')
        && function_exists('imagejpeg')
        && function_exists('getimagesize');

    if (!$canProcess) {
        return move_uploaded_file($tmpPath, $targetPath);
    }

    $source = null;
    if ($mime === 'image/jpeg' && function_exists('imagecreatefromjpeg')) {
        $source = @imagecreatefromjpeg($tmpPath);
    } elseif ($mime === 'image/png' && function_exists('imagecreatefrompng')) {
        $source = @imagecreatefrompng($tmpPath);
    } elseif ($mime === 'image/webp' && function_exists('imagecreatefromwebp')) {
        $source = @imagecreatefromwebp($tmpPath);
    }

    if (!$source) {
        return move_uploaded_file($tmpPath, $targetPath);
    }

    $size = @getimagesize($tmpPath);
    if (!$size || empty($size[0]) || empty($size[1])) {
        @imagedestroy($source);
        return move_uploaded_file($tmpPath, $targetPath);
    }

    $srcW = (int)$size[0];
    $srcH = (int)$size[1];
    $maxW = 1280;
    $maxH = 1280;
    $scale = min($maxW / max($srcW, 1), $maxH / max($srcH, 1), 1);
    $newW = max(1, (int)round($srcW * $scale));
    $newH = max(1, (int)round($srcH * $scale));

    $canvas = imagecreatetruecolor($newW, $newH);
    if (!$canvas) {
        @imagedestroy($source);
        return move_uploaded_file($tmpPath, $targetPath);
    }

    $white = imagecolorallocate($canvas, 255, 255, 255);
    imagefill($canvas, 0, 0, $white);
    imagecopyresampled($canvas, $source, 0, 0, 0, 0, $newW, $newH, $srcW, $srcH);

    $saved = @imagejpeg($canvas, $targetPath, 68);

    @imagedestroy($canvas);
    @imagedestroy($source);

    if (!$saved) {
        return move_uploaded_file($tmpPath, $targetPath);
    }

    return true;
}

function receive_proof_public_url(?string $path): string
{
    $path = trim((string)$path);
    if ($path === '') {
        return '';
    }
    $path = str_replace('\\', '/', $path);
    $path = ltrim($path, './');
    return htmlspecialchars($path, ENT_QUOTES);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $transaction_id = (int)($_POST['transaction_id'] ?? 0);
    $action = $_POST['action'] ?? '';

    if ($transaction_id <= 0) {
        $error = 'Invalid receive update.';
    } elseif ($action === 'mark_received') {
        $proofNote = trim($_POST['receive_proof_note'] ?? '');
        if (!isset($_FILES['receive_proof_image']) || (int)($_FILES['receive_proof_image']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            $error = 'Please take or upload a proof picture before marking as received.';
        } else {
            $file = $_FILES['receive_proof_image'];
            if ((int)$file['error'] !== UPLOAD_ERR_OK) {
                $error = 'Proof picture upload failed. Please try again.';
            } else {
                $allowed = [
                    'image/jpeg' => 'jpg',
                    'image/png' => 'jpg',
                    'image/webp' => 'jpg',
                ];
                $mime = function_exists('mime_content_type') ? @mime_content_type($file['tmp_name']) : ($file['type'] ?? '');
                if (!isset($allowed[$mime])) {
                    $error = 'Only JPG, PNG, or WEBP proof images are allowed.';
                } else {
                    $uploadDir = __DIR__ . '/uploads/receive_proofs';
                    if (!is_dir($uploadDir)) {
                        @mkdir($uploadDir, 0777, true);
                    }
                    if (!is_dir($uploadDir)) {
                        $error = 'Could not create proof upload folder.';
                    } else {
                        $filename = 'receive_' . $transaction_id . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
                        $targetPath = $uploadDir . '/' . $filename;
                        $relativePath = 'uploads/receive_proofs/' . $filename;
                        if (!receive_save_optimized_image($file['tmp_name'], $targetPath, $mime)) {
                            $error = 'Could not save the proof image.';
                        } else {
                            $autoMeta = 'Received by ' . ($user['full_name'] ?? $user['username'] ?? 'User')
                                . ' | Site: ' . ($activeSite ?: '-')
                                . ' | Timestamp: ' . date('Y-m-d H:i:s');
                            $finalProofNote = trim($proofNote);
                            if ($finalProofNote !== '') {
                                $finalProofNote .= "\n\n" . $autoMeta;
                            } else {
                                $finalProofNote = $autoMeta;
                            }

                            $stmt = $pdo->prepare("UPDATE stock_transactions
                                SET receive_status='received', received_at = GETDATE(), receive_proof_path = ?, receive_proof_note = ?
                                WHERE id=? AND site=? AND transaction_type='out' AND receive_status IN ('pending','to_deliver')");
                            $stmt->execute([$relativePath, $finalProofNote, $transaction_id, $activeSite]);
                            $message = 'Item marked as received successfully.';
                        }
                    }
                }
            }
        }
    } elseif ($action === 'save_edit') {
        $editRemarks = trim($_POST['edit_remarks'] ?? '');
        $editReason = trim($_POST['edit_reason'] ?? '');

        $stmt = $pdo->prepare("UPDATE stock_transactions
            SET remarks = ?, request_reason = ?
            WHERE id = ? AND site = ? AND transaction_type = 'out'");
        $stmt->execute([$editRemarks, $editReason, $transaction_id, $activeSite]);
        $message = 'Item details updated successfully.';
    } elseif ($action === 'delete_transaction') {
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("SELECT TOP 1 item_id, quantity, receive_status FROM stock_transactions WHERE id = ? AND site = ? AND transaction_type = 'out'");
            $stmt->execute([$transaction_id, $activeSite]);
            $tx = $stmt->fetch();

            if (!$tx) {
                throw new RuntimeException('Transaction not found.');
            }
            if (($tx['receive_status'] ?? '') === 'received') {
                throw new RuntimeException('Received items can no longer be deleted.');
            }

            $restore = $pdo->prepare("UPDATE items SET quantity = quantity + ? WHERE id = ?");
            $restore->execute([(int)$tx['quantity'], (int)$tx['item_id']]);

            $delete = $pdo->prepare("DELETE FROM stock_transactions WHERE id = ? AND site = ? AND transaction_type = 'out'");
            $delete->execute([$transaction_id, $activeSite]);

            $pdo->commit();
            $message = 'Duplicate/incorrect item entry deleted successfully.';
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = $e->getMessage();
        }
    } elseif ($action === 'update_status') {
        $new_status = $_POST['new_status'] ?? 'pending';
        if (!in_array($new_status, ['pending', 'received'], true)) {
            $error = 'Invalid status selected.';
        } else {
            if ($new_status === 'received') {
                $error = 'Use the receive proof form to mark an item as received.';
            } else {
                $stmt = $pdo->prepare("UPDATE stock_transactions SET receive_status='pending', received_at = NULL WHERE id=? AND site=? AND transaction_type='out'");
                $stmt->execute([$transaction_id, $activeSite]);
                $message = 'Delivery status changed back to pending.';
            }
        }
    }
}

$stmt = $pdo->prepare("SELECT t.id, t.transaction_date, i.item_name, i.category, t.quantity, t.requested_by, t.site, t.receive_status, t.received_at, t.remarks, t.brand, t.model, t.serial_number, t.request_reason, t.receive_proof_path, t.receive_proof_note FROM stock_transactions t JOIN items i ON t.item_id=i.id WHERE t.transaction_type='out' AND t.site=? ORDER BY t.transaction_date DESC");
$stmt->execute([$activeSite]);
$rows = $stmt->fetchAll();

include 'includes/header.php';
?>
<h2>Site Receive</h2>
<div class="note-box">You can see when finance already prepared your item by checking <strong>To Deliver</strong>. Once the item arrives at site <strong><?= htmlspecialchars($activeSite) ?></strong>, mark it as <strong>Received</strong>.</div>
<?php if ($message): ?><div class="alert alert-success"><?= htmlspecialchars($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<div class="table-wrap site-receive-table-wrap">
<table>
<thead><tr><th>Date</th><th>Type</th><th>Item</th><th>Qty</th><th>Brand</th><th>Model</th><th>Serial</th><th>Requested By</th><th>Reason</th><th>Delivery Status</th><th>Picture Proof</th><th>Received At</th><th>Remarks</th><th>Action</th></tr></thead>
<tbody>
<?php if (!$rows): ?>
<tr><td colspan="14" class="empty-state">No outgoing items found for your site.</td></tr>
<?php else: foreach ($rows as $row): ?>
<tr>
<td><?= htmlspecialchars($row['transaction_date']) ?></td>
<td><?= htmlspecialchars(strtoupper($row['category'] ?: 'general')) ?></td>
<td><?= htmlspecialchars($row['item_name']) ?></td>
<td><?= (int)$row['quantity'] ?></td>
<td><?= htmlspecialchars($row['brand'] ?: '-') ?></td>
<td><?= htmlspecialchars($row['model'] ?: '-') ?></td>
<td><?= htmlspecialchars($row['serial_number'] ?: '-') ?></td>
<td><?= htmlspecialchars($row['requested_by'] ?: '-') ?></td>
<td><?= htmlspecialchars($row['request_reason'] ?: '-') ?></td>
<?php $statusClass = $row['receive_status'] === 'received' ? 'status-received' : ($row['receive_status'] === 'to_deliver' ? 'status-to-deliver' : 'status-pending'); ?>
<td>
    <div><span class="status-badge <?= $statusClass ?>"><?= htmlspecialchars($row['receive_status'] === 'to_deliver' ? 'To Deliver' : ucfirst($row['receive_status'])) ?></span></div>
    <div class="action-group" style="margin-top:8px;">
        <?php if ($row['receive_status'] !== 'received'): ?>
            <button type="button" class="btn btn-success btn-sm js-open-receive-modal" style="min-width:160px;font-weight:700;"
                data-transaction-id="<?= (int)$row['id'] ?>"
                data-item-name="<?= htmlspecialchars($row['item_name'], ENT_QUOTES) ?>">Mark as Received</button>
        <?php else: ?>
            <button type="button" class="btn btn-secondary btn-sm js-open-edit-modal"
                data-transaction-id="<?= (int)$row['id'] ?>"
                data-item-name="<?= htmlspecialchars($row['item_name'], ENT_QUOTES) ?>"
                data-current-status="received">Edit</button>
        <?php endif; ?>
    </div>
</td>
<td>
    <?php $proofUrl = receive_proof_public_url($row['receive_proof_path'] ?? ''); ?>
    <?php if ($proofUrl !== ''): ?>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
            <button type="button" class="js-open-proof-modal" style="padding:0;border:none;background:transparent;cursor:pointer;"
                data-image="<?= $proofUrl ?>"
                data-note="<?= htmlspecialchars((string)($row['receive_proof_note'] ?? ''), ENT_QUOTES) ?>"
                data-item-name="<?= htmlspecialchars($row['item_name'], ENT_QUOTES) ?>"
                data-site="<?= htmlspecialchars((string)($row['site'] ?? ''), ENT_QUOTES) ?>"
                data-received-at="<?= htmlspecialchars((string)($row['received_at'] ?? ''), ENT_QUOTES) ?>"
                data-requested-by="<?= htmlspecialchars((string)($row['requested_by'] ?? ''), ENT_QUOTES) ?>"
                aria-label="View picture proof">
                <img src="<?= $proofUrl ?>" alt="Proof thumb" style="width:42px;height:42px;object-fit:cover;border-radius:10px;border:1px solid #dbe5f1;background:#fff;box-shadow:0 4px 12px rgba(15,23,42,.08);">
            </button>
            <button type="button" class="btn btn-secondary btn-sm js-open-proof-modal"
                data-image="<?= $proofUrl ?>"
                data-note="<?= htmlspecialchars((string)($row['receive_proof_note'] ?? ''), ENT_QUOTES) ?>"
                data-item-name="<?= htmlspecialchars($row['item_name'], ENT_QUOTES) ?>"
                data-site="<?= htmlspecialchars((string)($row['site'] ?? ''), ENT_QUOTES) ?>"
                data-received-at="<?= htmlspecialchars((string)($row['received_at'] ?? ''), ENT_QUOTES) ?>"
                data-requested-by="<?= htmlspecialchars((string)($row['requested_by'] ?? ''), ENT_QUOTES) ?>">View Picture</button>
        </div>
    <?php else: ?>
        <span class="muted">No proof</span>
    <?php endif; ?>
</td>
<td><?= htmlspecialchars($row['received_at'] ?: '-') ?></td>
<td><?= htmlspecialchars($row['remarks'] ?: '-') ?></td>
<td>
    <details class="action-menu">
        <summary class="action-menu-trigger">Action</summary>
        <div class="action-menu-panel">
            <button type="button" class="btn btn-secondary btn-sm js-open-edit-details-modal"
                data-transaction-id="<?= (int)$row['id'] ?>"
                data-item-name="<?= htmlspecialchars($row['item_name'], ENT_QUOTES) ?>"
                data-edit-reason="<?= htmlspecialchars((string)($row['request_reason'] ?? ''), ENT_QUOTES) ?>"
                data-edit-remarks="<?= htmlspecialchars((string)($row['remarks'] ?? ''), ENT_QUOTES) ?>">Edit</button>
            <?php if ($row['receive_status'] !== 'received'): ?>
                <button type="button" class="btn btn-danger btn-sm js-open-delete-modal"
                    data-transaction-id="<?= (int)$row['id'] ?>"
                    data-item-name="<?= htmlspecialchars($row['item_name'], ENT_QUOTES) ?>">Delete</button>
            <?php endif; ?>
        </div>
    </details>
</td>
</tr>
<?php endforeach; endif; ?>
</tbody>
</table>
</div>

<div class="site-receive-mobile-list">
<?php if (!$rows): ?>
    <div class="card"><div class="empty-state">No outgoing items found for your site.</div></div>
<?php else: foreach ($rows as $row): ?>
<?php
    $statusClass = $row['receive_status'] === 'received' ? 'status-received' : ($row['receive_status'] === 'to_deliver' ? 'status-to-deliver' : 'status-pending');
    $proofUrl = receive_proof_public_url($row['receive_proof_path'] ?? '');
?>
    <div class="site-receive-mobile-card">
        <div class="mobile-card-head">
            <div>
                <div class="mobile-card-title"><?= htmlspecialchars($row['item_name']) ?></div>
                <div class="small"><?= htmlspecialchars(strtoupper($row['category'] ?: 'general')) ?> • Qty <?= (int)$row['quantity'] ?></div>
            </div>
            <span class="status-badge <?= $statusClass ?>"><?= htmlspecialchars($row['receive_status'] === 'to_deliver' ? 'To Deliver' : ucfirst($row['receive_status'])) ?></span>
        </div>
        <div class="mobile-card-grid">
            <div><strong>Date</strong><span><?= htmlspecialchars($row['transaction_date']) ?></span></div>
            <div><strong>Brand</strong><span><?= htmlspecialchars($row['brand'] ?: '-') ?></span></div>
            <div><strong>Model</strong><span><?= htmlspecialchars($row['model'] ?: '-') ?></span></div>
            <div><strong>Serial</strong><span><?= htmlspecialchars($row['serial_number'] ?: '-') ?></span></div>
            <div><strong>Requested By</strong><span><?= htmlspecialchars($row['requested_by'] ?: '-') ?></span></div>
            <div><strong>Reason</strong><span><?= htmlspecialchars($row['request_reason'] ?: '-') ?></span></div>
            <div><strong>Received At</strong><span><?= htmlspecialchars($row['received_at'] ?: '-') ?></span></div>
            <div><strong>Remarks</strong><span><?= htmlspecialchars($row['remarks'] ?: '-') ?></span></div>
        </div>
        <div class="mobile-card-actions">
            <?php if ($proofUrl !== ''): ?>
                <button type="button" class="js-open-proof-modal mobile-proof-thumb" style="padding:0;border:none;background:transparent;"
                    data-image="<?= $proofUrl ?>"
                    data-note="<?= htmlspecialchars((string)($row['receive_proof_note'] ?? ''), ENT_QUOTES) ?>"
                    data-item-name="<?= htmlspecialchars($row['item_name'], ENT_QUOTES) ?>"
                    data-site="<?= htmlspecialchars((string)($row['site'] ?? ''), ENT_QUOTES) ?>"
                    data-received-at="<?= htmlspecialchars((string)($row['received_at'] ?? ''), ENT_QUOTES) ?>"
                    data-requested-by="<?= htmlspecialchars((string)($row['requested_by'] ?? ''), ENT_QUOTES) ?>">
                    <img src="<?= $proofUrl ?>" alt="Proof thumb">
                </button>
                <button type="button" class="btn btn-secondary btn-sm js-open-proof-modal"
                    data-image="<?= $proofUrl ?>"
                    data-note="<?= htmlspecialchars((string)($row['receive_proof_note'] ?? ''), ENT_QUOTES) ?>"
                    data-item-name="<?= htmlspecialchars($row['item_name'], ENT_QUOTES) ?>"
                    data-site="<?= htmlspecialchars((string)($row['site'] ?? ''), ENT_QUOTES) ?>"
                    data-received-at="<?= htmlspecialchars((string)($row['received_at'] ?? ''), ENT_QUOTES) ?>"
                    data-requested-by="<?= htmlspecialchars((string)($row['requested_by'] ?? ''), ENT_QUOTES) ?>">View Picture</button>
            <?php endif; ?>

            <?php if ($row['receive_status'] !== 'received'): ?>
                <button type="button" class="btn btn-success btn-sm js-open-receive-modal" style="min-width:160px;font-weight:700;"
                    data-transaction-id="<?= (int)$row['id'] ?>"
                    data-item-name="<?= htmlspecialchars($row['item_name'], ENT_QUOTES) ?>">Mark as Received</button>
            <?php endif; ?>

            <details class="action-menu action-menu-mobile">
                <summary class="action-menu-trigger">Action</summary>
                <div class="action-menu-panel">
                    <button type="button" class="btn btn-secondary btn-sm js-open-edit-details-modal"
                        data-transaction-id="<?= (int)$row['id'] ?>"
                        data-item-name="<?= htmlspecialchars($row['item_name'], ENT_QUOTES) ?>"
                        data-edit-reason="<?= htmlspecialchars((string)($row['request_reason'] ?? ''), ENT_QUOTES) ?>"
                        data-edit-remarks="<?= htmlspecialchars((string)($row['remarks'] ?? ''), ENT_QUOTES) ?>">Edit</button>
                    <?php if ($row['receive_status'] !== 'received'): ?>
                        <button type="button" class="btn btn-danger btn-sm js-open-delete-modal"
                            data-transaction-id="<?= (int)$row['id'] ?>"
                            data-item-name="<?= htmlspecialchars($row['item_name'], ENT_QUOTES) ?>">Delete</button>
                    <?php endif; ?>
                </div>
            </details>
        </div>
    </div>
<?php endforeach; endif; ?>
</div>

<div id="receiveConfirmModal" class="modal-overlay hidden" aria-hidden="true">
    <div class="modal-dialog" style="max-width:460px;">
        <div class="modal-head">
            <h3 style="margin:0;">Confirm Receive / Take Photo</h3>
            <button type="button" class="icon-btn js-close-modal">&times;</button>
        </div>
        <p style="margin:0 0 16px; color:#475569;">Take or upload a picture proof before marking <strong id="receiveModalItem">this item</strong> as received. This works for both phone and laptop access.</p>
        <form method="POST" enctype="multipart/form-data">
            <div style="margin-bottom:12px;">
                <label for="receiveProofImage">Picture Proof</label>
                <input type="file" name="receive_proof_image" id="receiveProofImage" accept="image/*" capture="environment" required>
                <div class="small muted" style="margin-top:6px;">Works on mobile and laptop. On phone, this can open the camera. On desktop, you can upload an image file.</div>
            </div>
            <div class="note-box" style="margin-bottom:12px;">
                Auto details will be added on save:
                <strong><?= htmlspecialchars($user['full_name'] ?? $user['username'] ?? 'User') ?></strong> •
                <strong><?= htmlspecialchars($activeSite ?: '-') ?></strong> •
                server timestamp
            </div>
            <div style="margin-bottom:12px;">
                <label for="receiveProofPreset">Proof Note Preset</label>
                <select id="receiveProofPreset">
                    <option value="">-- Select preset note --</option>
                    <option value="Delivered to seller desk">Delivered to seller desk</option>
                    <option value="Complete package received">Complete package received</option>
                    <option value="Delivered to seller desk, complete package received">Delivered to seller desk, complete package received</option>
                    <option value="Received by site staff and checked">Received by site staff and checked</option>
                    <option value="Item received in good condition">Item received in good condition</option>
                </select>
                <div class="small muted" style="margin-top:6px;">You can select a preset note, then edit it if needed.</div>
            </div>
            <div style="margin-bottom:12px;">
                <label>Picture Preview</label>
                <div style="border:1px dashed #cbd5e1;border-radius:14px;padding:10px;background:#f8fafc;">
                    <img id="receiveProofPreview" src="" alt="Picture preview" style="display:none;width:100%;max-height:260px;object-fit:contain;border-radius:10px;background:#fff;">
                    <div id="receiveProofPreviewEmpty" class="small muted">No picture selected yet.</div>
                </div>
            </div>
            <div style="margin-bottom:16px;">
                <label for="receiveProofNote">Proof Note (optional)</label>
                <textarea name="receive_proof_note" id="receiveProofNote" rows="3" placeholder="Example: Delivered to seller desk, complete package received."></textarea>
            </div>
            <input type="hidden" name="transaction_id" id="receiveModalTransactionId">
            <input type="hidden" name="action" value="mark_received">
            <div class="action-group" style="justify-content:flex-end;">
                <button type="button" class="btn btn-secondary js-close-modal">Cancel</button>
                <button type="submit" class="btn btn-success">Yes, mark as received</button>
            </div>
        </form>
    </div>
</div>

<div id="editStatusModal" class="modal-overlay hidden" aria-hidden="true">
    <div class="modal-dialog" style="max-width:500px;">
        <div class="modal-head">
            <h3 style="margin:0;">Edit Delivery Status</h3>
            <button type="button" class="icon-btn js-close-modal">&times;</button>
        </div>
        <p style="margin:0 0 14px; color:#475569;">Change the delivery status for <strong id="editModalItem">this item</strong>.</p>
        <form method="POST">
            <input type="hidden" name="transaction_id" id="editModalTransactionId">
            <input type="hidden" name="action" value="update_status">
            <label for="editModalStatus">Status</label>
            <select name="new_status" id="editModalStatus" required>
                <option value="pending">Pending</option>
                <option value="received">Received</option>
            </select>
            <div class="action-group" style="justify-content:flex-end;">
                <button type="button" class="btn btn-secondary js-close-modal">Cancel</button>
                <button type="submit" class="btn">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<div id="editDetailsModal" class="modal-overlay hidden" aria-hidden="true">
    <div class="modal-dialog" style="max-width:560px;">
        <div class="modal-head">
            <h3 style="margin:0;">Edit Item Details</h3>
            <button type="button" class="icon-btn js-close-modal">&times;</button>
        </div>
        <p style="margin:0 0 14px; color:#475569;">Update the reason or remarks for <strong id="editDetailsItem">this item</strong>.</p>
        <form method="POST">
            <input type="hidden" name="transaction_id" id="editDetailsTransactionId">
            <input type="hidden" name="action" value="save_edit">
            <label for="editReasonField">Reason</label>
            <input type="text" name="edit_reason" id="editReasonField" placeholder="Reason">
            <label for="editRemarksField" style="margin-top:12px;">Remarks</label>
            <textarea name="edit_remarks" id="editRemarksField" rows="4" placeholder="Remarks"></textarea>
            <div class="action-group" style="justify-content:flex-end; margin-top:16px;">
                <button type="button" class="btn btn-secondary js-close-modal">Cancel</button>
                <button type="submit" class="btn">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<div id="deleteTransactionModal" class="modal-overlay hidden" aria-hidden="true">
    <div class="modal-dialog" style="max-width:520px;">
        <div class="modal-head">
            <h3 style="margin:0;">Delete Item Entry</h3>
            <button type="button" class="icon-btn js-close-modal">&times;</button>
        </div>
        <p style="margin:0 0 14px; color:#475569;">Delete <strong id="deleteModalItem">this item</strong>? This will restore the quantity back to inventory.</p>
        <form method="POST">
            <input type="hidden" name="transaction_id" id="deleteModalTransactionId">
            <input type="hidden" name="action" value="delete_transaction">
            <div class="action-group" style="justify-content:flex-end;">
                <button type="button" class="btn btn-secondary js-close-modal">Cancel</button>
                <button type="submit" class="btn btn-danger">Delete Item</button>
            </div>
        </form>
    </div>
</div>

<div id="proofPreviewModal" class="modal-overlay hidden" aria-hidden="true">
    <div class="modal-dialog" style="max-width:720px;">
        <div class="modal-head">
            <h3 style="margin:0;">Received Picture Proof</h3>
            <button type="button" class="icon-btn js-close-proof-modal">&times;</button>
        </div>
        <p style="margin:0 0 14px; color:#475569;">Proof for <strong id="proofModalItem">this item</strong>.</p>
        <div style="border:1px solid #dbe5f1;border-radius:18px;padding:12px;background:#f8fbff;">
            <img id="proofModalImage" src="" alt="Receive proof" style="width:100%;max-height:420px;object-fit:contain;border-radius:12px;background:#fff;">
        </div>
        <div id="proofModalMetaWrap" class="note-box" style="margin-top:14px;">
            <strong id="proofModalMeta">-</strong>
        </div>
        <div id="proofModalNoteWrap" style="margin-top:14px;">
            <label>Proof Note</label>
            <div id="proofModalNote" class="note-box" style="margin-top:8px; white-space:pre-line;">-</div>
        </div>
    </div>
</div>

<script>
(function () {
    const receiveModal = document.getElementById('receiveConfirmModal');
    const editModal = document.getElementById('editStatusModal');
    const proofModal = document.getElementById('proofPreviewModal');
    const editDetailsModal = document.getElementById('editDetailsModal');
    const deleteTransactionModal = document.getElementById('deleteTransactionModal');
    const receiveItem = document.getElementById('receiveModalItem');
    const receiveId = document.getElementById('receiveModalTransactionId');
    const editItem = document.getElementById('editModalItem');
    const editId = document.getElementById('editModalTransactionId');
    const editStatus = document.getElementById('editModalStatus');
    const proofModalItem = document.getElementById('proofModalItem');
    const proofModalImage = document.getElementById('proofModalImage');
    const proofModalNote = document.getElementById('proofModalNote');
    const proofModalMeta = document.getElementById('proofModalMeta');
    const editDetailsItem = document.getElementById('editDetailsItem');
    const editDetailsTransactionId = document.getElementById('editDetailsTransactionId');
    const editReasonField = document.getElementById('editReasonField');
    const editRemarksField = document.getElementById('editRemarksField');
    const deleteModalItem = document.getElementById('deleteModalItem');
    const deleteModalTransactionId = document.getElementById('deleteModalTransactionId');
    const receiveProofImage = document.getElementById('receiveProofImage');
    const receiveProofPreview = document.getElementById('receiveProofPreview');
    const receiveProofPreviewEmpty = document.getElementById('receiveProofPreviewEmpty');
    const receiveProofPreset = document.getElementById('receiveProofPreset');
    const receiveProofNote = document.getElementById('receiveProofNote');

    function openModal(modal) {
        modal.classList.remove('hidden');
        modal.setAttribute('aria-hidden', 'false');
    }

    function closeModal(modal) {
        modal.classList.add('hidden');
        modal.setAttribute('aria-hidden', 'true');
    }

    document.querySelectorAll('.js-open-receive-modal').forEach(function (btn) {
        btn.addEventListener('click', function () {
            receiveItem.textContent = btn.dataset.itemName || 'this item';
            receiveId.value = btn.dataset.transactionId || '';
            if (receiveProofImage) receiveProofImage.value = '';
            if (receiveProofPreview) {
                receiveProofPreview.src = '';
                receiveProofPreview.style.display = 'none';
            }
            if (receiveProofPreviewEmpty) receiveProofPreviewEmpty.style.display = 'block';
            if (receiveProofPreset) receiveProofPreset.value = '';
            if (receiveProofNote) receiveProofNote.value = '';
            openModal(receiveModal);
        });
    });

    document.querySelectorAll('.js-open-proof-modal').forEach(function (btn) {
        btn.addEventListener('click', function () {
            proofModalItem.textContent = btn.dataset.itemName || 'this item';
            proofModalImage.src = btn.dataset.image || '';
            proofModalNote.textContent = btn.dataset.note || '-';
            proofModalMeta.textContent = 'Site: ' + (btn.dataset.site || '-') + ' | Requested By: ' + (btn.dataset.requestedBy || '-') + ' | Received At: ' + (btn.dataset.receivedAt || '-');
            openModal(proofModal);
        });
    });

    document.querySelectorAll('.js-open-edit-modal').forEach(function (btn) {
        btn.addEventListener('click', function () {
            editItem.textContent = btn.dataset.itemName || 'this item';
            editId.value = btn.dataset.transactionId || '';
            editStatus.value = btn.dataset.currentStatus || 'received';
            openModal(editModal);
        });
    });

    document.querySelectorAll('.js-open-edit-details-modal').forEach(function (btn) {
        btn.addEventListener('click', function () {
            editDetailsItem.textContent = btn.dataset.itemName || 'this item';
            editDetailsTransactionId.value = btn.dataset.transactionId || '';
            if (editReasonField) editReasonField.value = btn.dataset.editReason || '';
            if (editRemarksField) editRemarksField.value = btn.dataset.editRemarks || '';
            openModal(editDetailsModal);
        });
    });

    document.querySelectorAll('.js-open-delete-modal').forEach(function (btn) {
        btn.addEventListener('click', function () {
            deleteModalItem.textContent = btn.dataset.itemName || 'this item';
            deleteModalTransactionId.value = btn.dataset.transactionId || '';
            openModal(deleteTransactionModal);
        });
    });

    if (receiveProofPreset && receiveProofNote) {
        receiveProofPreset.addEventListener('change', function () {
            if (this.value) {
                receiveProofNote.value = this.value;
            }
        });
    }

    if (receiveProofImage && receiveProofPreview && receiveProofPreviewEmpty) {
        receiveProofImage.addEventListener('change', function () {
            const file = this.files && this.files[0] ? this.files[0] : null;
            if (!file) {
                receiveProofPreview.src = '';
                receiveProofPreview.style.display = 'none';
                receiveProofPreviewEmpty.style.display = 'block';
                return;
            }
            const reader = new FileReader();
            reader.onload = function (event) {
                receiveProofPreview.src = event.target.result;
                receiveProofPreview.style.display = 'block';
                receiveProofPreviewEmpty.style.display = 'none';
            };
            reader.readAsDataURL(file);
        });
    }

    document.querySelectorAll('.js-close-modal').forEach(function (btn) {
        btn.addEventListener('click', function () {
            closeModal(receiveModal);
            closeModal(editModal);
            closeModal(proofModal);
            closeModal(editDetailsModal);
            closeModal(deleteTransactionModal);
        });
    });

    document.querySelectorAll('.js-close-proof-modal').forEach(function (btn) {
        btn.addEventListener('click', function () {
            closeModal(proofModal);
        });
    });

    [receiveModal, editModal, editDetailsModal, deleteTransactionModal, proofModal].forEach(function (modal) {
        modal.addEventListener('click', function (event) {
            if (event.target === modal) {
                closeModal(modal);
            }
        });
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeModal(receiveModal);
            closeModal(editModal);
            closeModal(proofModal);
            closeModal(editDetailsModal);
            closeModal(deleteTransactionModal);
        }
    });
})();
</script>

<?php if ($message === 'Item marked as received successfully.'): ?>
<script>
try {
    localStorage.setItem('finance_request_sync', String(Date.now()));
} catch (e) {}
</script>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>