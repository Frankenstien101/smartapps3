CREATE DATABASE IF NOT EXISTS it_inventory;
USE it_inventory;

CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(120) NOT NULL,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin','finance','user') NOT NULL DEFAULT 'user',
    site VARCHAR(255) DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    item_name VARCHAR(150) NOT NULL,
    description TEXT,
    quantity INT NOT NULL DEFAULT 0,
    category VARCHAR(30) DEFAULT 'general',
    brand VARCHAR(120) DEFAULT NULL,
    model VARCHAR(120) DEFAULT NULL,
    serial_number VARCHAR(120) DEFAULT NULL,
    item_remarks TEXT DEFAULT NULL,
    item_date_added DATE DEFAULT NULL,
    po_transaction VARCHAR(150) DEFAULT NULL,
    created_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_items_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE stock_transactions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    item_id INT NOT NULL,
    transaction_type ENUM('in','out') NOT NULL,
    quantity INT NOT NULL,
    requested_by VARCHAR(120) DEFAULT NULL,
    processed_by INT NOT NULL,
    transaction_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    remarks TEXT,
    seller_name VARCHAR(120) DEFAULT NULL,
    brand VARCHAR(120) DEFAULT NULL,
    model VARCHAR(120) DEFAULT NULL,
    serial_number VARCHAR(120) DEFAULT NULL,
    date_deployed DATE DEFAULT NULL,
    site VARCHAR(255) DEFAULT NULL,
    receive_status ENUM('pending','received') NOT NULL DEFAULT 'pending',
    received_at DATETIME DEFAULT NULL,
    request_reason VARCHAR(150) DEFAULT NULL,
    old_device_info TEXT DEFAULT NULL,
    CONSTRAINT fk_trans_item FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE,
    CONSTRAINT fk_trans_user FOREIGN KEY (processed_by) REFERENCES users(id) ON DELETE CASCADE
);

INSERT INTO users (full_name, username, password, role, site) VALUES
('System Administrator', 'admin', '$2y$12$y9aGxlZZc6D91Y9sK78YVOzZCt0GGwVRShotE28BicoCRKU7rtalu', 'admin', NULL),
('Finance Team', 'finance', '$2y$12$y9aGxlZZc6D91Y9sK78YVOzZCt0GGwVRShotE28BicoCRKU7rtalu', 'finance', 'DVO'),
('Sample DVO User', 'dvo.user', '$2y$12$y9aGxlZZc6D91Y9sK78YVOzZCt0GGwVRShotE28BicoCRKU7rtalu', 'user', 'DVO');

INSERT INTO items (item_name, description, quantity, category, created_by, item_date_added) VALUES
('Laptop Charger', 'Dell 65W charger', 10, 'general', 1, CURDATE()),
('LAN Cable', 'Cat6 LAN cable 3 meters', 25, 'general', 1, CURDATE()),
('Wireless Mouse', 'Logitech wireless mouse', 7, 'general', 1, CURDATE()),
('Keyboard', 'USB mechanical keyboard', 5, 'general', 1, CURDATE()),
('LCD A05', 'Samsung LCD A05 original LCD', 5, 'lcd', 1, CURDATE());

INSERT INTO stock_transactions (item_id, transaction_type, quantity, requested_by, processed_by, remarks, site, receive_status) VALUES
(1, 'in', 10, 'System Administrator', 1, 'Initial stock', 'DVO', 'received'),
(2, 'in', 25, 'System Administrator', 1, 'Initial stock', 'DVO', 'received'),
(3, 'in', 7, 'System Administrator', 1, 'Initial stock', 'DVO', 'received'),
(4, 'in', 5, 'System Administrator', 1, 'Initial stock', 'DVO', 'received'),
(5, 'in', 5, 'System Administrator', 1, 'Initial stock', 'DVO', 'received');


CREATE TABLE asset_brand_models (
    id INT AUTO_INCREMENT PRIMARY KEY,
    device_type VARCHAR(30) NOT NULL,
    brand_name VARCHAR(120) NOT NULL,
    model_name VARCHAR(120) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_asset_brand_model (device_type, brand_name, model_name),
    KEY idx_asset_device_brand (device_type, brand_name),
    CONSTRAINT fk_asset_brand_models_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
);

INSERT INTO asset_brand_models (device_type, brand_name, model_name, created_by) VALUES
('sfa', 'Samsung', 'A03S', 1),
('sfa', 'Samsung', 'A05', 1),
('sfa', 'Xiaomi', 'Redmi Note 9S', 1);
