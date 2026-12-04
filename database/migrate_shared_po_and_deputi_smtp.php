<?php
/**
 * Migrasi Idempoten:
 * 1. Kolom smtp_settings.user_id + index untuk SMTP Deputi Pendidikan tersendiri
 * 2. Kolom purchase_orders: is_shared_building, shared_deputi_user_id, deputi_email_sent_at, deputi_email_sent_to
 * 3. Tabel purchase_order_shared_units & purchase_order_item_rapbs_splits
 * 4. Kolom assets: is_shared, shared_unit_ids, shared_unit_labels
 */

if (!class_exists('Core\\Database')) {
    require_once __DIR__ . '/../core/Database.php';
}

use Core\Database;

Database::connect();

$colExists = function (string $table, string $column): bool {
    $row = Database::fetch(
        "SELECT COUNT(*) AS cnt
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?",
        [$table, $column]
    );
    return ((int)($row['cnt'] ?? 0)) > 0;
};

$idxExists = function (string $table, string $indexName): bool {
    $row = Database::fetch(
        "SELECT COUNT(*) AS cnt
         FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?",
        [$table, $indexName]
    );
    return ((int)($row['cnt'] ?? 0)) > 0;
};

// 1. smtp_settings.user_id + idx_smtp_scope_user
if (!$colExists('smtp_settings', 'user_id')) {
    Database::execute("ALTER TABLE smtp_settings ADD COLUMN user_id INT(11) NULL AFTER unit_id");
    echo "[OK] smtp_settings.user_id ditambahkan.\n";
}
if (!$idxExists('smtp_settings', 'idx_smtp_scope_user')) {
    Database::execute("ALTER TABLE smtp_settings ADD INDEX idx_smtp_scope_user (scope, user_id)");
    echo "[OK] Index idx_smtp_scope_user ditambahkan.\n";
}

// 2. purchase_orders shared building columns
if (!$colExists('purchase_orders', 'is_shared_building')) {
    Database::execute("ALTER TABLE purchase_orders ADD COLUMN is_shared_building TINYINT(1) NOT NULL DEFAULT 0 AFTER needs_contractor");
    echo "[OK] purchase_orders.is_shared_building ditambahkan.\n";
}
if (!$colExists('purchase_orders', 'shared_deputi_user_id')) {
    Database::execute("ALTER TABLE purchase_orders ADD COLUMN shared_deputi_user_id INT(11) NULL AFTER is_shared_building");
    echo "[OK] purchase_orders.shared_deputi_user_id ditambahkan.\n";
}
if (!$colExists('purchase_orders', 'deputi_email_sent_at')) {
    Database::execute("ALTER TABLE purchase_orders ADD COLUMN deputi_email_sent_at DATETIME NULL AFTER kepsek_email_sent_to");
    echo "[OK] purchase_orders.deputi_email_sent_at ditambahkan.\n";
}
if (!$colExists('purchase_orders', 'deputi_email_sent_to')) {
    Database::execute("ALTER TABLE purchase_orders ADD COLUMN deputi_email_sent_to VARCHAR(255) NULL AFTER deputi_email_sent_at");
    echo "[OK] purchase_orders.deputi_email_sent_to ditambahkan.\n";
}

// 3. purchase_order_shared_units
Database::execute("
    CREATE TABLE IF NOT EXISTS purchase_order_shared_units (
        id INT(11) NOT NULL AUTO_INCREMENT,
        po_id INT(11) NOT NULL,
        unit_id INT(11) NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_po_shared_unit (po_id, unit_id),
        INDEX idx_shared_unit (unit_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");
echo "[OK] Tabel purchase_order_shared_units dipastikan tersedia.\n";

// 4. purchase_order_item_rapbs_splits
Database::execute("
    CREATE TABLE IF NOT EXISTS purchase_order_item_rapbs_splits (
        id INT(11) NOT NULL AUTO_INCREMENT,
        po_id INT(11) NOT NULL,
        po_item_id INT(11) NOT NULL,
        unit_id INT(11) NOT NULL,
        rapbs_item_id INT(11) NOT NULL,
        rapbs_pos_code VARCHAR(20) NULL,
        estimated_share DECIMAL(15,2) NOT NULL DEFAULT 0.00,
        actual_share DECIMAL(15,2) NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_po_item_unit_split (po_item_id, unit_id),
        INDEX idx_po_split_po (po_id),
        INDEX idx_po_split_rapbs (rapbs_item_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");
echo "[OK] Tabel purchase_order_item_rapbs_splits dipastikan tersedia.\n";

// 5. assets shared building columns
if (!$colExists('assets', 'is_shared')) {
    Database::execute("ALTER TABLE assets ADD COLUMN is_shared TINYINT(1) NOT NULL DEFAULT 0 AFTER unit_id");
    echo "[OK] assets.is_shared ditambahkan.\n";
}
if (!$colExists('assets', 'shared_unit_ids')) {
    Database::execute("ALTER TABLE assets ADD COLUMN shared_unit_ids VARCHAR(255) NULL AFTER is_shared");
    echo "[OK] assets.shared_unit_ids ditambahkan.\n";
}
if (!$colExists('assets', 'shared_unit_labels')) {
    Database::execute("ALTER TABLE assets ADD COLUMN shared_unit_labels VARCHAR(255) NULL AFTER shared_unit_ids");
    echo "[OK] assets.shared_unit_labels ditambahkan.\n";
}

echo "[DONE] Migrasi migrate_shared_po_and_deputi_smtp selesai.\n";
