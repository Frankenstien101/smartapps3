ALTER TABLE users MODIFY role ENUM('admin','finance','user') NOT NULL DEFAULT 'user';
ALTER TABLE users ADD COLUMN site VARCHAR(10) DEFAULT NULL AFTER role;

ALTER TABLE items ADD COLUMN category VARCHAR(30) DEFAULT 'general' AFTER quantity;
ALTER TABLE items ADD COLUMN brand VARCHAR(120) DEFAULT NULL AFTER category;
ALTER TABLE items ADD COLUMN model VARCHAR(120) DEFAULT NULL AFTER brand;
ALTER TABLE items ADD COLUMN serial_number VARCHAR(120) DEFAULT NULL AFTER model;
ALTER TABLE items ADD COLUMN item_remarks TEXT DEFAULT NULL AFTER serial_number;
ALTER TABLE items ADD COLUMN item_date_added DATE DEFAULT NULL AFTER item_remarks;

ALTER TABLE stock_transactions ADD COLUMN site VARCHAR(10) DEFAULT NULL AFTER date_deployed;
ALTER TABLE stock_transactions ADD COLUMN receive_status ENUM('pending','received') NOT NULL DEFAULT 'pending' AFTER site;
ALTER TABLE stock_transactions ADD COLUMN received_at DATETIME DEFAULT NULL AFTER receive_status;

INSERT INTO users (full_name, username, password, role, site)
SELECT 'Finance Team', 'finance', '$2y$12$y9aGxlZZc6D91Y9sK78YVOzZCt0GGwVRShotE28BicoCRKU7rtalu', 'finance', 'DVO'
WHERE NOT EXISTS (SELECT 1 FROM users WHERE username='finance');

ALTER TABLE stock_transactions ADD COLUMN request_reason VARCHAR(150) DEFAULT NULL AFTER received_at;
ALTER TABLE stock_transactions ADD COLUMN old_device_info TEXT DEFAULT NULL AFTER request_reason;
