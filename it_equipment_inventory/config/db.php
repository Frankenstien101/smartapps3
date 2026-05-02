<?php
$host = '172.40.0.81';
$db   = 'if0_41372280_it_inventory';
$user = 'sa';
$pass = 'bspi.@dm1n';
$charset = 'UTF-8';

$dsn = "sqlsrv:Server=$host;Database=$db";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (PDOException $e) {
    die('Database connection failed: ' . $e->getMessage());
}

function ensure_users_site_column_supports_multi_site(PDO $pdo): void {
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    try {
        $sql = "
            SELECT CHARACTER_MAXIMUM_LENGTH
            FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_NAME = 'users'
              AND COLUMN_NAME = 'site'
        ";
        $stmt = $pdo->query($sql);
        $column = $stmt ? $stmt->fetch() : null;

        if ($column && (int)$column['CHARACTER_MAXIMUM_LENGTH'] < 255) {
            $pdo->exec('ALTER TABLE users ALTER COLUMN site VARCHAR(255) NULL');
        }
    } catch (Throwable $e) {
        // keep app running even if the auto-update cannot be applied
    }
}

function ensure_items_po_transaction_column(PDO $pdo): void {
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    try {
        $sql = "
            SELECT 1
            FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_NAME = 'items'
              AND COLUMN_NAME = 'po_transaction'
        ";
        $stmt = $pdo->query($sql);

        if (!$stmt || !$stmt->fetch()) {
            $pdo->exec('ALTER TABLE items ADD po_transaction VARCHAR(150) NULL');
        }
    } catch (Throwable $e) {
        // keep app running even if the auto-update cannot be applied
    }
}

function ensure_transmittal_history_support(PDO $pdo): void {
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    try {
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
                    transmittal_no VARCHAR(80) NOT NULL UNIQUE,
                    site VARCHAR(255) NULL,
                    prepared_by VARCHAR(120) NULL,
                    prepared_user_id INT NULL,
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
                    item_name VARCHAR(255) NULL,
                    type_label VARCHAR(80) NULL,
                    quantity INT NOT NULL DEFAULT 1,
                    requested_by VARCHAR(120) NULL,
                    remarks VARCHAR(MAX) NULL,
                    created_at DATETIME NOT NULL DEFAULT GETDATE(),
                    CONSTRAINT fk_transmittal_items_transmittal
                        FOREIGN KEY (transmittal_id) REFERENCES transmittals(id) ON DELETE CASCADE
                );
            END
        ");

        $stmt = $pdo->query("
            SELECT 1
            FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_NAME = 'stock_transactions'
              AND COLUMN_NAME = 'transmittal_no'
        ");

        if (!$stmt || !$stmt->fetch()) {
            $pdo->exec("ALTER TABLE stock_transactions ADD transmittal_no VARCHAR(80) NULL");
        }
    } catch (Throwable $e) {
        // keep app running even if the auto-update cannot be applied
    }
}

function ensure_asset_brand_model_library_support(PDO $pdo): void {
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    try {
        $pdo->exec("
            IF NOT EXISTS (
                SELECT 1
                FROM sys.objects
                WHERE object_id = OBJECT_ID(N'asset_brand_models')
                  AND type = 'U'
            )
            BEGIN
                CREATE TABLE asset_brand_models (
                    id INT IDENTITY(1,1) PRIMARY KEY,
                    device_type VARCHAR(30) NOT NULL,
                    brand_name VARCHAR(120) NOT NULL,
                    model_name VARCHAR(120) NOT NULL,
                    is_active BIT NOT NULL DEFAULT 1,
                    created_by INT NULL,
                    created_at DATETIME NOT NULL DEFAULT GETDATE(),
                    CONSTRAINT uq_asset_brand_models UNIQUE (device_type, brand_name, model_name),
                    CONSTRAINT fk_asset_brand_models_created_by
                        FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
                );

                CREATE INDEX idx_asset_device_brand
                    ON asset_brand_models (device_type, brand_name);
            END
        ");
    } catch (Throwable $e) {
        // keep app running even if the auto-update cannot be applied
    }
}

function ensure_admin_item_library_support(PDO $pdo): void {
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    try {
        $pdo->exec("
            IF NOT EXISTS (
                SELECT 1
                FROM sys.objects
                WHERE object_id = OBJECT_ID(N'admin_item_library')
                  AND type = 'U'
            )
            BEGIN
                CREATE TABLE admin_item_library (
                    id INT IDENTITY(1,1) PRIMARY KEY,
                    item_name VARCHAR(150) NOT NULL,
                    item_category VARCHAR(30) NOT NULL DEFAULT 'general',
                    is_active BIT NOT NULL DEFAULT 1,
                    created_by INT NULL,
                    created_at DATETIME NOT NULL DEFAULT GETDATE(),
                    CONSTRAINT uq_admin_item_library UNIQUE (item_name),
                    CONSTRAINT fk_admin_item_library_created_by
                        FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
                );

                CREATE INDEX idx_admin_item_library_category
                    ON admin_item_library (item_category);
            END
        ");

        $seedItems = [
            '3ply- Presell',
            '2ply- Presell',
            'Keyboard',
            'Mouse',
            'Ribbon Cartridge',
            'Printer Head - LQ-310',
            'Printer Head - LQ-590II',
            'LCD SAMSUNG A03S',
            'LCD SAMSUNG A04',
            'LCD SAMSUNG A05',
            'LCD SAMSUNG A13 5G',
            'LCD SAMSUNG A15 5G',
            'LCD SAMSUNG A24',
            'LCD REDMI NOTE 9S',
            'HDMI CABLE',
            'FLEX CABLE - LQ-310',
            'FLEX CABLE - LQ-590II',
            'VIDEO BALUN',
            'DC CONNECTOR'
        ];

        $checkStmt = $pdo->prepare("SELECT COUNT(*) AS cnt FROM admin_item_library WHERE item_name = ?");
        $insertStmt = $pdo->prepare("INSERT INTO admin_item_library (item_name, item_category) VALUES (?, ?)");

        foreach ($seedItems as $seedItem) {
            $seedCategory = stripos($seedItem, 'LCD ') === 0 ? 'lcd' : 'general';

            $checkStmt->execute([$seedItem]);
            $exists = $checkStmt->fetch();

            if (!$exists || (int)$exists['cnt'] === 0) {
                $insertStmt->execute([$seedItem, $seedCategory]);
            }
        }
    } catch (Throwable $e) {
        // keep app running even if the auto-update cannot be applied
    }
}

ensure_users_site_column_supports_multi_site($pdo);
ensure_items_po_transaction_column($pdo);
ensure_transmittal_history_support($pdo);
ensure_asset_brand_model_library_support($pdo);
ensure_admin_item_library_support($pdo);