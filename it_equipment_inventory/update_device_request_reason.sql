ALTER TABLE stock_transactions ADD COLUMN request_reason VARCHAR(150) DEFAULT NULL AFTER received_at;
ALTER TABLE stock_transactions ADD COLUMN old_device_info TEXT DEFAULT NULL AFTER request_reason;
