<?php
// database/migrate_po_rapbs_smtp.php
// Migrasi idempoten untuk:
// 1. SMTP terpisah Kepala Sekolah pada smtp_settings (scope = 'kepala_sekolah', po_recipient_email)
// 2. Relasi PO <-> RAPBS Unit, anggaran estimasi Sarpras, harga realistis Direktur Pengadaan,
//    status alur tambahan Non-RAPBS (Menunggu_Deputi_Pendidikan -> Menunggu_Direktur_Pendidikan),
//    dan pelacakan pengiriman email Kepala Sekolah ke Direktur Pengadaan
// 3. Tabel audit mutasi otomatis rapbs_po_transactions

require_once __DIR__ . '/../core/Database.php';

use Core\Database;

Database::connect();

if (!function_exists('poRapbsColExists')) {
    function poRapbsColExists(string $table, string $column): bool {
        $row = Database::fetch(
            "SELECT COUNT(*) as c FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?",
            [$table, $column]
        );
        return ((int)($row['c'] ?? 0)) > 0;
    }
}

// 1. Expand purchase_orders.status ENUM
try {
    Database::execute(
        "ALTER TABLE `purchase_orders` MODIFY COLUMN `status`
         ENUM('Draft','Menunggu_Kepsek','Menunggu_Deputi_Pendidikan','Menunggu_Direktur_Pendidikan','Menunggu_Direktur_Pengadaan','Menunggu_Direktur_Sarpras','Disetujui','Dalam_Pengerjaan','Selesai','Ditolak')
         NOT NULL DEFAULT 'Draft'"
    );
    echo "[OK] ENUM purchase_orders.status diperbarui.\n";
} catch (\Throwable $e) {
    echo "[SKIP] ENUM purchase_orders.status: " . $e->getMessage() . "\n";
}

// 2. purchase_orders columns
$poCols = [
    'academic_year_id'           => "INT(11) NULL DEFAULT NULL AFTER `unit_id`",
    'has_non_rapbs'              => "TINYINT(1) NOT NULL DEFAULT 0 AFTER `needs_contractor`",
    'estimated_grand_total'      => "DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER `has_non_rapbs`",
    'actual_grand_total'         => "DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER `estimated_grand_total`",
    'approved_deputi_id'         => "INT(11) NULL DEFAULT NULL AFTER `kepsek_notes`",
    'approved_deputi_name'       => "VARCHAR(150) NULL DEFAULT NULL AFTER `approved_deputi_id`",
    'approved_deputi_at'         => "DATETIME NULL DEFAULT NULL AFTER `approved_deputi_name`",
    'deputi_notes'               => "TEXT NULL AFTER `approved_deputi_at`",
    'approved_dir_pendidikan_id'   => "INT(11) NULL DEFAULT NULL AFTER `deputi_notes`",
    'approved_dir_pendidikan_name' => "VARCHAR(150) NULL DEFAULT NULL AFTER `approved_dir_pendidikan_id`",
    'approved_dir_pendidikan_at'   => "DATETIME NULL DEFAULT NULL AFTER `approved_dir_pendidikan_name`",
    'dir_pendidikan_notes'         => "TEXT NULL AFTER `approved_dir_pendidikan_at`",
    'kepsek_email_sent_at'       => "DATETIME NULL DEFAULT NULL AFTER `approved_kepsek_at`",
    'kepsek_email_sent_to'       => "VARCHAR(255) NULL DEFAULT NULL AFTER `kepsek_email_sent_at`",
    'rapbs_deducted_at'          => "DATETIME NULL DEFAULT NULL AFTER `auto_stocked_at`",
];

foreach ($poCols as $col => $def) {
    if (!poRapbsColExists('purchase_orders', $col)) {
        Database::execute("ALTER TABLE `purchase_orders` ADD COLUMN `{$col}` {$def}");
        echo "[OK] Kolom purchase_orders.{$col} ditambahkan.\n";
    } else {
        echo "[SKIP] Kolom purchase_orders.{$col} sudah ada.\n";
    }
}

// 3. purchase_order_items columns
$poiCols = [
    'rapbs_item_id'         => "INT(11) NULL DEFAULT NULL AFTER `rapbs`",
    'rapbs_pos_code'        => "VARCHAR(20) NULL DEFAULT NULL AFTER `rapbs_item_id`",
    'estimated_unit_price'  => "DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER `quantity_ordered`",
    'estimated_total_price' => "DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER `estimated_unit_price`",
    'actual_unit_price'     => "DECIMAL(15,2) NULL DEFAULT NULL AFTER `estimated_total_price`",
    'actual_total_price'    => "DECIMAL(15,2) NULL DEFAULT NULL AFTER `actual_unit_price`",
];

foreach ($poiCols as $col => $def) {
    if (!poRapbsColExists('purchase_order_items', $col)) {
        Database::execute("ALTER TABLE `purchase_order_items` ADD COLUMN `{$col}` {$def}");
        echo "[OK] Kolom purchase_order_items.{$col} ditambahkan.\n";
    } else {
        echo "[SKIP] Kolom purchase_order_items.{$col} sudah ada.\n";
    }
}

// 4. smtp_settings columns (terpisah dari units.smtp_* milik TU/Penagihan)
$smtpCols = [
    'scope'              => "VARCHAR(40) NOT NULL DEFAULT 'tu_penagihan' AFTER `unit_id`",
    'po_recipient_email' => "VARCHAR(255) NULL DEFAULT NULL AFTER `from_name`",
];

foreach ($smtpCols as $col => $def) {
    if (!poRapbsColExists('smtp_settings', $col)) {
        Database::execute("ALTER TABLE `smtp_settings` ADD COLUMN `{$col}` {$def}");
        echo "[OK] Kolom smtp_settings.{$col} ditambahkan.\n";
    } else {
        echo "[SKIP] Kolom smtp_settings.{$col} sudah ada.\n";
    }
}

// 5. rapbs_po_transactions table
Database::execute(
    "CREATE TABLE IF NOT EXISTS `rapbs_po_transactions` (
        `id` INT(11) NOT NULL AUTO_INCREMENT,
        `po_id` INT(11) NOT NULL,
        `po_item_id` INT(11) NOT NULL,
        `rapbs_item_id` INT(11) NOT NULL,
        `unit_id` INT(11) NOT NULL,
        `pos_code` VARCHAR(20) NOT NULL,
        `amount` DECIMAL(15,2) NOT NULL,
        `notes` VARCHAR(255) NULL,
        `created_by_user_id` INT(11) NULL,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_rpot_po` (`po_id`),
        KEY `idx_rpot_rapbs` (`rapbs_item_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;"
);
echo "[OK] Tabel rapbs_po_transactions dipastikan tersedia.\n";
