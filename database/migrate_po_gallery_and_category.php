<?php
// database/migrate_po_gallery_and_category.php
// Migrasi idempoten untuk:
// 1. Tabel po_photo_gallery (galeri foto referensi PO terpisah per unit sekolah)
// 2. Backfill foto PO yang sudah ada ke po_photo_gallery per unit
// 3. Pembaruan kategori dokumen PO: 'Peremajaan' -> 'Pengadaan Baru'

require_once __DIR__ . '/../core/Database.php';

use Core\Database;

Database::connect();

// 1. Buat tabel po_photo_gallery
Database::execute(
    "CREATE TABLE IF NOT EXISTS `po_photo_gallery` (
        `id` INT(11) NOT NULL AUTO_INCREMENT,
        `unit_id` INT(11) NOT NULL,
        `label` VARCHAR(200) NOT NULL,
        `file_path` VARCHAR(255) NOT NULL,
        `file_hash` VARCHAR(64) NULL DEFAULT NULL,
        `uploaded_by_user_id` INT(11) NULL DEFAULT NULL,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_ppg_unit` (`unit_id`),
        KEY `idx_ppg_unit_hash` (`unit_id`, `file_hash`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;"
);
echo "[OK] Tabel po_photo_gallery dipastikan tersedia.\n";

// 2. Backfill foto PO lama ke galeri unit masing-masing (idempoten)
try {
    $existingPhotos = Database::fetchAll(
        "SELECT po.unit_id, poi.description, poi.photo, po.created_by_user_id
         FROM purchase_order_items poi
         JOIN purchase_orders po ON poi.po_id = po.id
         WHERE poi.photo IS NOT NULL AND TRIM(poi.photo) != ''"
    );
    $inserted = 0;
    foreach ($existingPhotos as $row) {
        $uid = (int)($row['unit_id'] ?? 0);
        $path = trim((string)($row['photo'] ?? ''));
        if ($uid <= 0 || $path === '') continue;

        $chk = Database::fetch(
            "SELECT id FROM po_photo_gallery WHERE unit_id = ? AND file_path = ? LIMIT 1",
            [$uid, $path]
        );
        if (!$chk) {
            Database::execute(
                "INSERT INTO po_photo_gallery (unit_id, label, file_path, uploaded_by_user_id, created_at)
                 VALUES (?, ?, ?, ?, NOW())",
                [$uid, mb_substr(trim((string)$row['description']), 0, 190) ?: 'Foto Referensi PO', $path, $row['created_by_user_id'] ?? null]
            );
            $inserted++;
        }
    }
    echo "[OK] Backfill galeri foto PO selesai ({$inserted} foto baru).\n";
} catch (\Throwable $e) {
    echo "[SKIP] Backfill galeri foto PO: " . $e->getMessage() . "\n";
}

// 3. Migrasikan kategori 'Peremajaan' -> 'Pengadaan Baru'
try {
    Database::execute("UPDATE purchase_orders SET po_category = 'Pengadaan Baru' WHERE po_category = 'Peremajaan'");
    echo "[OK] Kategori dokumen PO 'Peremajaan' dimigrasikan ke 'Pengadaan Baru'.\n";
} catch (\Throwable $e) {
    echo "[SKIP] Migrasi po_category: " . $e->getMessage() . "\n";
}
