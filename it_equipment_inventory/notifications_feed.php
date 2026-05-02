<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

require_login();
header('Content-Type: application/json');

$user = current_user();
$role = $user['role'] ?? '';
$items = [];

try {
    if (in_array($role, ['finance', 'admin'], true)) {
        $pendingCount = (int)($pdo->query("
            SELECT COUNT(*)
            FROM stock_transactions
            WHERE transaction_type = 'out'
              AND receive_status = 'pending'
        ")->fetchColumn() ?: 0);

        if ($pendingCount > 0) {
            $items[] = [
                'id' => 'pending-requests',
                'title' => 'New requests need review',
                'meta' => $pendingCount . ' pending request(s)',
                'link' => 'finance_requests.php?status=pending',
                'kind' => 'requests'
            ];
        }

        $deliverCount = (int)($pdo->query("
            SELECT COUNT(*)
            FROM stock_transactions
            WHERE transaction_type = 'out'
              AND receive_status = 'to_deliver'
        ")->fetchColumn() ?: 0);

        if ($deliverCount > 0) {
            $items[] = [
                'id' => 'to-deliver',
                'title' => 'Prepared items ready to deliver',
                'meta' => $deliverCount . ' item(s) marked To Deliver',
                'link' => 'finance_requests.php?status=to_deliver',
                'kind' => 'delivery'
            ];
        }

        $deviceLabels = [
            'sfa' => 'SFA Device',
            'laptop' => 'Laptop',
            'system_unit' => 'System Unit',
            'monitor' => 'Monitor',
            'ups' => 'UPS',
            'printer' => 'Printer',
            'scanner' => 'Scanner',
        ];

        $deviceStmt = $pdo->query("
            SELECT category, COALESCE(SUM(quantity), 0) AS total_qty
            FROM items
            WHERE category IN ('sfa','laptop','system_unit','monitor','ups','printer','scanner')
            GROUP BY category
            ORDER BY CASE category
                WHEN 'sfa' THEN 1
                WHEN 'laptop' THEN 2
                WHEN 'system_unit' THEN 3
                WHEN 'monitor' THEN 4
                WHEN 'ups' THEN 5
                WHEN 'printer' THEN 6
                WHEN 'scanner' THEN 7
                ELSE 99
            END
        ");

        foreach (($deviceStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
            $category = strtolower((string)($row['category'] ?? ''));
            $label = $deviceLabels[$category] ?? strtoupper($category);
            $qty = (int)($row['total_qty'] ?? 0);

            if ($qty <= 0) {
                $items[] = [
                    'id' => 'device-' . $category . '-out',
                    'title' => $label,
                    'meta' => 'Out of stock',
                    'link' => 'items.php',
                    'kind' => 'devices'
                ];
            } elseif ($qty <= 3) {
                $items[] = [
                    'id' => 'device-' . $category . '-low',
                    'title' => $label,
                    'meta' => 'Low stock: ' . $qty . ' left',
                    'link' => 'items.php',
                    'kind' => 'devices'
                ];
            }
        }

        $generalStockStmt = $pdo->query("
            SELECT id, item_name, COALESCE(quantity, 0) AS quantity
            FROM items
            WHERE COALESCE(category, 'general') NOT IN ('sfa','laptop','system_unit','monitor','ups','printer','scanner')
            ORDER BY item_name ASC
        ");

        foreach (($generalStockStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
            $itemId = (int)($row['id'] ?? 0);
            $label = trim((string)($row['item_name'] ?? ''));
            $qty = (int)($row['quantity'] ?? 0);

            if ($label === '') {
                continue;
            }

            if ($qty <= 0) {
                $items[] = [
                    'id' => 'stock-' . $itemId . '-out',
                    'title' => $label,
                    'meta' => 'General stock: Out of stock',
                    'link' => 'items.php?stock_status=out',
                    'kind' => 'stock'
                ];
            } elseif ($qty <= 5) {
                $items[] = [
                    'id' => 'stock-' . $itemId . '-low',
                    'title' => $label,
                    'meta' => 'General stock: Low stock (' . $qty . ' left)',
                    'link' => 'items.php?stock_status=low',
                    'kind' => 'stock'
                ];
            }
        }
    } else {
        $site = current_user_site();

        if ($site !== '') {
            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM stock_transactions
                WHERE transaction_type = 'out'
                  AND site = ?
                  AND receive_status IN ('pending', 'to_deliver')
            ");
            $stmt->execute([$site]);
            $siteCount = (int)($stmt->fetchColumn() ?: 0);

            if ($siteCount > 0) {
                $items[] = [
                    'id' => 'site-' . strtolower($site),
                    'title' => 'Items waiting for your site',
                    'meta' => $siteCount . ' request(s) for ' . $site,
                    'link' => 'site_receive.php',
                    'kind' => 'delivery'
                ];
            }
        }
    }

    echo json_encode([
        'items' => $items,
        'count' => count($items)
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'items' => [],
        'count' => 0,
        'error' => $e->getMessage()
    ]);
}