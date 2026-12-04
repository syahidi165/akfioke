<?php
// database/migrate_students_dapodik_columns.php
// Migrasi idempoten untuk menyelaraskan tabel students dengan 28 kolom format resmi Dapodik:
// RT, RW, Dusun, Kelurahan, Kecamatan, Kode Pos, Tahun Lahir/Pendidikan/NIK Ayah & Ibu, No Registrasi Akta Lahir.

require_once __DIR__ . '/../core/Database.php';

use Core\Database;

Database::connect();

if (!function_exists('studentColExists')) {
    function studentColExists(string $table, string $column): bool {
        $row = Database::fetch(
            "SELECT COUNT(*) as c FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?",
            [$table, $column]
        );
        return ((int)($row['c'] ?? 0)) > 0;
    }
}

$studentCols = [
    'birth_certificate_no' => "VARCHAR(100) NULL DEFAULT NULL AFTER `birthdate`",
    'rt'                   => "VARCHAR(10) NULL DEFAULT NULL AFTER `address`",
    'rw'                   => "VARCHAR(10) NULL DEFAULT NULL AFTER `rt`",
    'dusun'                => "VARCHAR(100) NULL DEFAULT NULL AFTER `rw`",
    'kelurahan'            => "VARCHAR(100) NULL DEFAULT NULL AFTER `dusun`",
    'kecamatan'            => "VARCHAR(100) NULL DEFAULT NULL AFTER `kelurahan`",
    'kode_pos'             => "VARCHAR(15) NULL DEFAULT NULL AFTER `kecamatan`",
    'father_birth_year'    => "VARCHAR(10) NULL DEFAULT NULL AFTER `father_name`",
    'father_education'     => "VARCHAR(60) NULL DEFAULT NULL AFTER `father_birth_year`",
    'father_nik'           => "VARCHAR(30) NULL DEFAULT NULL AFTER `father_education`",
    'mother_birth_year'    => "VARCHAR(10) NULL DEFAULT NULL AFTER `mother_name`",
    'mother_education'     => "VARCHAR(60) NULL DEFAULT NULL AFTER `mother_birth_year`",
    'mother_nik'           => "VARCHAR(30) NULL DEFAULT NULL AFTER `mother_education`",
];

foreach ($studentCols as $col => $def) {
    if (!studentColExists('students', $col)) {
        Database::execute("ALTER TABLE `students` ADD COLUMN `{$col}` {$def}");
        echo "[OK] Kolom students.{$col} ditambahkan.\n";
    } else {
        echo "[SKIP] Kolom students.{$col} sudah ada.\n";
    }
}

try {
    Database::execute("ALTER TABLE `students` MODIFY COLUMN `no_kk` VARCHAR(30) NOT NULL DEFAULT ''");
    echo "[OK] Kolom students.no_kk dipastikan ber-default ''.\n";
} catch (\Throwable $e) {
    echo "[SKIP] students.no_kk: " . $e->getMessage() . "\n";
}
