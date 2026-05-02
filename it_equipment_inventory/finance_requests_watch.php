<?php
require_once 'config/db.php';
require_once 'includes/auth.php';
require_finance_or_admin();

$site = trim((string)($_GET['site'] ?? ''));
$status = trim((string)($_GET['status'] ?? ''));

$sql = "SELECT t.id, COALESCE(t.site,''), COALESCE(t.receive_status,''), COALESCE(DATE_FORMAT(t.received_at, '%Y-%m-%d %H:%i:%s'),''), COALESCE(t.serial_number,''), COALESCE(t.brand,''), COALESCE(t.model,''), COALESCE(i.item_name,''), COALESCE(i.category,'')
        FROM stock_transactions t
        JOIN items i ON t.item_id = i.id
        WHERE t.transaction_type='out'";
$params = [];

if ($site !== '') {
    $sql .= " AND t.site = ?";
    $params[] = $site;
}
if ($status !== '') {
    $sql .= " AND t.receive_status = ?";
    $params[] = $status;
}

$sql .= " ORDER BY t.id DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_NUM);

$signature = hash('sha256', json_encode($rows));
header('Content-Type: application/json');
echo json_encode([
    'ok' => true,
    'signature' => $signature,
    'count' => count($rows),
    'generated_at' => date('c'),
]);
