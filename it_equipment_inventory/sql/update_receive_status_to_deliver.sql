ALTER TABLE stock_transactions
MODIFY receive_status ENUM('pending','to_deliver','received') NOT NULL DEFAULT 'pending';
