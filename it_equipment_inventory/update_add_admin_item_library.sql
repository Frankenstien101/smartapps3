CREATE TABLE IF NOT EXISTS admin_item_library (
    id INT AUTO_INCREMENT PRIMARY KEY,
    item_name VARCHAR(150) NOT NULL,
    item_category VARCHAR(30) NOT NULL DEFAULT 'general',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_admin_item_library (item_name),
    KEY idx_admin_item_library_category (item_category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO admin_item_library (item_name, item_category) VALUES
('3ply- Presell', 'general'),
('2ply- Presell', 'general'),
('Keyboard', 'general'),
('Mouse', 'general'),
('Ribbon Cartridge', 'general'),
('Printer Head - LQ-310', 'general'),
('Printer Head - LQ-590II', 'general'),
('LCD SAMSUNG A03S', 'lcd'),
('LCD SAMSUNG A04', 'lcd'),
('LCD SAMSUNG A05', 'lcd'),
('LCD SAMSUNG A13 5G', 'lcd'),
('LCD SAMSUNG A15 5G', 'lcd'),
('LCD SAMSUNG A24', 'lcd'),
('LCD REDMI NOTE 9S', 'lcd'),
('HDMI CABLE', 'general'),
('FLEX CABLE - LQ-310', 'general'),
('FLEX CABLE - LQ-590II', 'general'),
('VIDEO BALUN', 'general'),
('DC CONNECTOR', 'general');
