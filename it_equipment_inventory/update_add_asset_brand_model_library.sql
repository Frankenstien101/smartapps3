CREATE TABLE IF NOT EXISTS asset_brand_models (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
