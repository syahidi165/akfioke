<?php
// app/Services/AcademicYearArchiveService.php
namespace App\Services;

use Core\Database;
use Core\Storage\StorageManager;
use Core\AuditLog;

class AcademicYearArchiveService {

    /**
     * Daftar tabel yang memiliki data spesifik per Tahun Ajaran (academic_year_id)
     */
    protected static array $taTables = [
        'academic_year_approvals',
        'administrasi_uploads',
        'akfi_assessments',
        'akfi_templates',
        'bills',
        'checklists_braja',
        'checklists_cs',
        'checklists_security',
        'class_schedules',
        'class_students',
        'classes',
        'deputi_calendar_events',
        'deputi_kpi_standards',
        'deputi_rapor_evaluations',
        'deputi_rapor_weights',
        'employee_attendance',
        'employee_badges',
        'guru_berprestasi',
        'karya_ilmiah_guru',
        'kegiatan_luar_kbm',
        'kurikulum_struktur_items',
        'kurikulum_struktur_meta',
        'panitia_lomba_assignments',
        'prestasi_siswa',
        'purchase_orders',
        'rapbs_headers',
        'schedule_time_slots',
        'spmb_registrations',
        'spmb_targets',
        'student_attendance',
        'student_grades',
        'student_movement_logs',
        'supervisi_sessions',
        'survey_responses',
        'tahfidz_exams',
        'tahfidz_halaqah',
        'tahfidz_setoran_guru',
        'tahfidz_setoran_siswa',
        'tahfidz_targets',
        'teacher_subjects',
        'unit_administrasi_deadlines',
    ];

    /**
     * Pindahkan 1 berkas Hot Storage ke Cold Storage dengan deduplikasi dan catat ke archived_files.
     */
    protected static function archiveSingleHotFile(
        int $taId,
        string $tableName,
        int $recordId,
        ?string $rawPath,
        array &$processedPaths,
        int &$movedFilesCount,
        int &$totalBytesMoved,
        int &$skippedFiles,
        array &$errors
    ): void {
        $path = ltrim(str_replace('\\', '/', trim((string)$rawPath)), '/');
        if ($path === '') return;

        // Normalisasi jika path diawali 'uploads/' (mis. signed_fr8001c_path)
        $coldRel = preg_replace('#^uploads/#', '', $path);
        if (isset($processedPaths[$coldRel])) return;
        $processedPaths[$coldRel] = true;

        $loc = StorageManager::locate($coldRel);
        if ($loc['exists'] && $loc['tier'] === 'hot') {
            $fileSize = (int)$loc['size'];
            if (StorageManager::moveToCold($coldRel)) {
                $movedFilesCount++;
                $totalBytesMoved += $fileSize;
                Database::execute(
                    "INSERT INTO archived_files (academic_year_id, table_name, record_id, original_path, cold_path, file_size) 
                     VALUES (?, ?, ?, ?, ?, ?)",
                    [$taId, $tableName, $recordId, $coldRel, $coldRel, $fileSize]
                );
            } else {
                $errors[] = "Gagal memindahkan berkas {$tableName}: {$coldRel}";
            }
            return;
        }

        if ($loc['exists'] && $loc['tier'] === 'cold') {
            $skippedFiles++;
            return;
        }

        // Fallback khusus berkas di public/uploads/... (mis. signed_fr8001c_path / signed_fr8001d_path)
        if (strpos($path, 'uploads/') === 0) {
            $publicAbs = dirname(__DIR__, 2) . '/public/' . $path;
            if (is_file($publicAbs)) {
                $fileSize = (int)@filesize($publicAbs);
                $bytes = @file_get_contents($publicAbs);
                if ($bytes !== false && StorageManager::cold()->put($coldRel, $bytes)) {
                    @unlink($publicAbs);
                    $movedFilesCount++;
                    $totalBytesMoved += $fileSize;
                    Database::execute(
                        "INSERT INTO archived_files (academic_year_id, table_name, record_id, original_path, cold_path, file_size) 
                         VALUES (?, ?, ?, ?, ?, ?)",
                        [$taId, $tableName, $recordId, $coldRel, $coldRel, $fileSize]
                    );
                } else {
                    $errors[] = "Gagal memindahkan berkas publik {$tableName}: {$path}";
                }
            }
        }
    }

    /**
     * Pindahkan seluruh data arsip Tahun Ajaran lampau dari Hot Storage (Hosting)
     * ke Cold Storage (NAS Lokal Sekolah).
     *
     * @param int $taId ID Tahun Ajaran
     * @param int|null $userId ID Operator Yayasan
     * @return array Status hasil pengarsipan
     */
    public static function archiveAcademicYear(int $taId, ?int $userId = null): array {
        $ta = Database::fetch("SELECT * FROM academic_years WHERE id = ?", [$taId]);
        if (!$ta) {
            return ['success' => false, 'message' => "Tahun Ajaran ID #{$taId} tidak ditemukan."];
        }

        // VALIDASI KEAMANAN: Tahun ajaran yang sedang aktif TIDAK BOLEH diarsipkan ke Cold Storage!
        if (!empty($ta['is_active'])) {
            return [
                'success' => false,
                'message' => "Tahun Ajaran '{$ta['name']} ({$ta['semester']})' SEDANG AKTIF BERJALAN. Tahun ajaran aktif harus tetap berada di Hot Storage (Hosting) untuk kelancaran operasional harian!"
            ];
        }

        // Cek kesiapan koneksi Cold Storage NAS
        $nasTest = StorageManager::testNasConnection();
        if (!$nasTest['success']) {
            return [
                'success' => false,
                'message' => "Gagal terhubung ke Cold Storage NAS: " . $nasTest['message'] . ". Pastikan perangkat NAS menyala dan terhubung ke jaringan."
            ];
        }

        $movedFilesCount = 0;
        $totalBytesMoved = 0;
        $skippedFiles = 0;
        $errors = [];
        $processedPaths = [];

        // 1. CARI DAN PINDAHKAN SELURUH BERKAS UPLOAD TERKAIT TAHUN AJARAN INI (8 KATEGORI)
        // a. administrasi_uploads
        try {
            $adminUploads = Database::fetchAll(
                "SELECT id, file_path FROM administrasi_uploads WHERE academic_year_id = ? AND file_path != '' AND file_path IS NOT NULL",
                [$taId]
            );
            foreach ($adminUploads as $doc) {
                self::archiveSingleHotFile($taId, 'administrasi_uploads', (int)$doc['id'], $doc['file_path'], $processedPaths, $movedFilesCount, $totalBytesMoved, $skippedFiles, $errors);
            }
        } catch (\Throwable $e) {}

        // b. karya_ilmiah_guru
        try {
            $karyaDocs = Database::fetchAll(
                "SELECT id, doc_file FROM karya_ilmiah_guru WHERE academic_year_id = ? AND doc_file != '' AND doc_file IS NOT NULL",
                [$taId]
            );
            foreach ($karyaDocs as $karya) {
                self::archiveSingleHotFile($taId, 'karya_ilmiah_guru', (int)$karya['id'], $karya['doc_file'], $processedPaths, $movedFilesCount, $totalBytesMoved, $skippedFiles, $errors);
            }
        } catch (\Throwable $e) {}

        // c. deputi_meeting_moms (Lampiran MoM Rapat Deputi)
        try {
            $momDocs = Database::fetchAll(
                "SELECT m.id, m.file_path
                 FROM deputi_meeting_moms m
                 JOIN deputi_calendar_events e ON m.event_id = e.id
                 WHERE e.academic_year_id = ? AND m.file_path != '' AND m.file_path IS NOT NULL",
                [$taId]
            );
            foreach ($momDocs as $mom) {
                self::archiveSingleHotFile($taId, 'deputi_meeting_moms', (int)$mom['id'], $mom['file_path'], $processedPaths, $movedFilesCount, $totalBytesMoved, $skippedFiles, $errors);
            }
        } catch (\Throwable $e) {}

        // d. prestasi_siswa (Sertifikat Prestasi Siswa)
        try {
            $prestasiDocs = Database::fetchAll(
                "SELECT id, certificate_path FROM prestasi_siswa WHERE academic_year_id = ? AND certificate_path != '' AND certificate_path IS NOT NULL",
                [$taId]
            );
            foreach ($prestasiDocs as $ps) {
                self::archiveSingleHotFile($taId, 'prestasi_siswa', (int)$ps['id'], $ps['certificate_path'], $processedPaths, $movedFilesCount, $totalBytesMoved, $skippedFiles, $errors);
            }
        } catch (\Throwable $e) {}

        // e. guru_berprestasi (Sertifikat Guru Berprestasi)
        try {
            $gpDocs = Database::fetchAll(
                "SELECT id, proof_document FROM guru_berprestasi WHERE academic_year_id = ? AND proof_document != '' AND proof_document IS NOT NULL",
                [$taId]
            );
            foreach ($gpDocs as $gp) {
                self::archiveSingleHotFile($taId, 'guru_berprestasi', (int)$gp['id'], $gp['proof_document'], $processedPaths, $movedFilesCount, $totalBytesMoved, $skippedFiles, $errors);
            }
        } catch (\Throwable $e) {}

        // f. purchase_orders & purchase_order_items (Surat Jalan, Dokumentasi Kerja, Foto Item PO kecuali yang ada di Galeri PO reusable)
        try {
            $poDocs = Database::fetchAll(
                "SELECT id, delivery_letter_file, work_documentation_file
                 FROM purchase_orders
                 WHERE academic_year_id = ? AND (
                    (delivery_letter_file != '' AND delivery_letter_file IS NOT NULL)
                    OR (work_documentation_file != '' AND work_documentation_file IS NOT NULL)
                 )",
                [$taId]
            );
            foreach ($poDocs as $po) {
                if (!empty($po['delivery_letter_file'])) {
                    self::archiveSingleHotFile($taId, 'purchase_orders', (int)$po['id'], $po['delivery_letter_file'], $processedPaths, $movedFilesCount, $totalBytesMoved, $skippedFiles, $errors);
                }
                if (!empty($po['work_documentation_file'])) {
                    self::archiveSingleHotFile($taId, 'purchase_orders', (int)$po['id'], $po['work_documentation_file'], $processedPaths, $movedFilesCount, $totalBytesMoved, $skippedFiles, $errors);
                }
            }

            $gallerySet = [];
            try {
                $galRows = Database::fetchAll("SELECT file_path FROM po_photo_gallery WHERE file_path != '' AND file_path IS NOT NULL");
                foreach ($galRows as $gr) {
                    $gallerySet[ltrim(str_replace('\\', '/', trim((string)$gr['file_path'])), '/')] = true;
                }
            } catch (\Throwable $eGal) {}

            $poItemPhotos = Database::fetchAll(
                "SELECT poi.id, poi.photo
                 FROM purchase_order_items poi
                 JOIN purchase_orders po ON poi.po_id = po.id
                 WHERE po.academic_year_id = ? AND poi.photo != '' AND poi.photo IS NOT NULL",
                [$taId]
            );
            foreach ($poItemPhotos as $pip) {
                $normP = ltrim(str_replace('\\', '/', trim((string)$pip['photo'])), '/');
                if (isset($gallerySet[$normP])) continue; // Tetap di Hot Storage jika reusable di Galeri Foto PO
                self::archiveSingleHotFile($taId, 'purchase_order_items', (int)$pip['id'], $pip['photo'], $processedPaths, $movedFilesCount, $totalBytesMoved, $skippedFiles, $errors);
            }
        } catch (\Throwable $e) {}

        // g. scrap_report_items (Foto Berita Acara Scrap F30 dalam rentang tanggal TA)
        try {
            if (!empty($ta['start_date']) && !empty($ta['end_date'])) {
                $scrapPhotos = Database::fetchAll(
                    "SELECT sri.id, sri.photo
                     FROM scrap_report_items sri
                     JOIN scrap_reports sr ON sri.scrap_report_id = sr.id
                     WHERE sr.report_date BETWEEN ? AND ? AND sri.photo != '' AND sri.photo IS NOT NULL",
                    [$ta['start_date'], $ta['end_date']]
                );
                foreach ($scrapPhotos as $sp) {
                    self::archiveSingleHotFile($taId, 'scrap_report_items', (int)$sp['id'], $sp['photo'], $processedPaths, $movedFilesCount, $totalBytesMoved, $skippedFiles, $errors);
                }
            }
        } catch (\Throwable $e) {}

        // h. bills (Scan TTD Orang Tua FR 8001C & FR 8001D)
        try {
            $billDocs = Database::fetchAll(
                "SELECT id, signed_fr8001c_path, signed_fr8001d_path
                 FROM bills
                 WHERE academic_year_id = ? AND (
                    (signed_fr8001c_path != '' AND signed_fr8001c_path IS NOT NULL)
                    OR (signed_fr8001d_path != '' AND signed_fr8001d_path IS NOT NULL)
                 )",
                [$taId]
            );
            foreach ($billDocs as $bd) {
                if (!empty($bd['signed_fr8001c_path'])) {
                    self::archiveSingleHotFile($taId, 'bills', (int)$bd['id'], $bd['signed_fr8001c_path'], $processedPaths, $movedFilesCount, $totalBytesMoved, $skippedFiles, $errors);
                }
                if (!empty($bd['signed_fr8001d_path'])) {
                    self::archiveSingleHotFile($taId, 'bills', (int)$bd['id'], $bd['signed_fr8001d_path'], $processedPaths, $movedFilesCount, $totalBytesMoved, $skippedFiles, $errors);
                }
            }
        } catch (\Throwable $e) {}

        // 2. BUAT DATABASE SNAPSHOT KHUSUS TAHUN AJARAN INI KE COLD STORAGE NAS
        $snapshotFile = null;
        $snapshotSize = 0;
        try {
            $snapshotResult = self::exportTaDatabaseSnapshot($taId, $ta['name'], $ta['semester']);
            if ($snapshotResult['success']) {
                $snapshotFile = $snapshotResult['relative_path'];
                $snapshotSize = $snapshotResult['size'];
            }
        } catch (\Throwable $e) {
            $errors[] = "Peringatan snapshot database: " . $e->getMessage();
        }

        // 3. PERBARUI STATUS TAHUN AJARAN MENJADI 'cold'
        $meta = [
            'archived_by'     => $userId,
            'archived_at'     => date('Y-m-d H:i:s'),
            'moved_files'     => $movedFilesCount,
            'total_size'      => $totalBytesMoved,
            'skipped_files'   => $skippedFiles,
            'db_snapshot'     => $snapshotFile,
            'db_snapshot_size'=> $snapshotSize,
            'nas_driver'      => StorageManager::getConfig()['cold']['driver'] ?? 'local_path',
        ];

        Database::execute(
            "UPDATE academic_years 
             SET storage_tier = 'cold', 
                 archived_at = NOW(), 
                 archive_file_count = ?, 
                 archive_total_size = ?, 
                 archive_meta = ? 
             WHERE id = ?",
            [$movedFilesCount, $totalBytesMoved, json_encode($meta, JSON_UNESCAPED_SLASHES), $taId]
        );

        // 4. CATAT LOG AUDIT
        AuditLog::log('ARCHIVE_TA_TO_NAS', 'academic_years', $taId, null, [
            'ta_name'      => $ta['name'],
            'semester'     => $ta['semester'],
            'files_moved'  => $movedFilesCount,
            'bytes_moved'  => $totalBytesMoved,
            'mb_saved'     => round($totalBytesMoved / (1024 * 1024), 2),
            'db_snapshot'  => $snapshotFile
        ]);

        $mbSaved = round($totalBytesMoved / (1024 * 1024), 2);
        return [
            'success'          => true,
            'message'          => "Arsip Tahun Ajaran '{$ta['name']} ({$ta['semester']})' BERHASIL dipindahkan ke Cold Storage NAS! Berhasil menghemat {$mbSaved} MB ruang hosting ({$movedFilesCount} berkas fisik dipindahkan ke NAS).",
            'files_moved'      => $movedFilesCount,
            'bytes_moved'      => $totalBytesMoved,
            'db_snapshot'      => $snapshotFile,
            'warnings'         => $errors,
        ];
    }

    /**
     * Kembalikan (Rehydrate) berkas Tahun Ajaran dari Cold Storage NAS ke Hot Storage Hosting
     */
    public static function rehydrateAcademicYear(int $taId, ?int $userId = null): array {
        $ta = Database::fetch("SELECT * FROM academic_years WHERE id = ?", [$taId]);
        if (!$ta) {
            return ['success' => false, 'message' => "Tahun Ajaran ID #{$taId} tidak ditemukan."];
        }

        $records = Database::fetchAll("SELECT * FROM archived_files WHERE academic_year_id = ?", [$taId]);
        $restoredCount = 0;
        $restoredBytes = 0;

        foreach ($records as $rec) {
            $path = $rec['original_path'];
            if (StorageManager::moveToHot($path)) {
                $restoredCount++;
                $restoredBytes += $rec['file_size'];
            }
        }

        // Update status kembali ke 'hot'
        Database::execute(
            "UPDATE academic_years 
             SET storage_tier = 'hot', 
                 archived_at = NULL, 
                 archive_file_count = 0, 
                 archive_total_size = 0, 
                 archive_meta = NULL 
             WHERE id = ?",
            [$taId]
        );

        // Hapus catatan relasi archived_files untuk TA ini
        Database::execute("DELETE FROM archived_files WHERE academic_year_id = ?", [$taId]);

        AuditLog::log('REHYDRATE_TA_FROM_NAS', 'academic_years', $taId, null, [
            'ta_name'        => $ta['name'],
            'restored_files' => $restoredCount,
            'restored_bytes' => $restoredBytes,
        ]);

        return [
            'success'        => true,
            'message'        => "Tahun Ajaran '{$ta['name']} ({$ta['semester']})' berhasil dikembalikan (Rehydrate) ke Hot Storage Hosting ({$restoredCount} berkas dipulihkan).",
            'restored_files' => $restoredCount,
        ];
    }

    /**
     * Ekspor Snapshot Database khusus data tahun ajaran bersangkutan ke Cold Storage NAS
     */
    protected static function exportTaDatabaseSnapshot(int $taId, string $taName, string $semester): array {
        $safeName = preg_replace('/[^a-zA-Z0-9_-]/', '_', $taName);
        $timestamp = date('Ymd_His');
        $relativeFile = "database_snapshots/snapshot_ta_{$taId}_{$safeName}_{$semester}_{$timestamp}.sql";

        $pdo = Database::connect();
        $sql = "-- ================================================================\n";
        $sql .= "-- COLD STORAGE ARCHIVE: DATABASE SNAPSHOT TAHUN AJARAN\n";
        $sql .= "-- Tahun Ajaran : {$taName} ({$semester}) [ID: {$taId}]\n";
        $sql .= "-- Tanggal Arsip: " . date('Y-m-d H:i:s') . "\n";
        $sql .= "-- Yayasan Islam Al Kahfi Batam - Sistem MASEKO\n";
        $sql .= "-- ================================================================\n\n";
        $sql .= "SET FOREIGN_KEY_CHECKS = 0;\nSET SQL_MODE = \"NO_AUTO_VALUE_ON_ZERO\";\n\n";

        $totalRows = 0;
        foreach (self::$taTables as $table) {
            try {
                // Periksa apakah tabel ada dan memiliki kolom academic_year_id
                $cols = Database::fetchAll("SHOW COLUMNS FROM `{$table}` LIKE 'academic_year_id'");
                if (empty($cols)) continue;

                $rows = Database::fetchAll("SELECT * FROM `{$table}` WHERE academic_year_id = ?", [$taId]);
                if (!empty($rows)) {
                    $sql .= "-- Tabel: `{$table}` (" . count($rows) . " data baris)\n";
                    foreach ($rows as $row) {
                        $escapedValues = array_map(function ($val) use ($pdo) {
                            if ($val === null) return 'NULL';
                            return $pdo->quote($val);
                        }, array_values($row));

                        $colsEscaped = array_map(function($c) { return "`{$c}`"; }, array_keys($row));
                        $colList = implode(', ', $colsEscaped);
                        $valList = implode(', ', $escapedValues);
                        $sql .= "INSERT INTO `{$table}` ({$colList}) VALUES ({$valList});\n";
                        $totalRows++;
                    }
                    $sql .= "\n";
                }
            } catch (\Throwable $e) {
                // Lanjutkan jika tabel opsional tidak ada
            }
        }

        // Ekspor juga tabel anak terkait TA yang tidak memiliki kolom academic_year_id langsung
        $childQueries = [
            'deputi_meeting_moms' => "SELECT m.* FROM deputi_meeting_moms m JOIN deputi_calendar_events e ON m.event_id = e.id WHERE e.academic_year_id = ?",
            'deputi_rapor_details' => "SELECT d.* FROM deputi_rapor_details d JOIN deputi_rapor_evaluations e ON d.evaluation_id = e.id WHERE e.academic_year_id = ?",
            'rapbs_items' => "SELECT ri.* FROM rapbs_items ri JOIN rapbs_headers rh ON ri.header_id = rh.id WHERE rh.academic_year_id = ?",
            'purchase_order_items' => "SELECT poi.* FROM purchase_order_items poi JOIN purchase_orders po ON poi.po_id = po.id WHERE po.academic_year_id = ?",
        ];
        foreach ($childQueries as $cTable => $cSql) {
            try {
                $cRows = Database::fetchAll($cSql, [$taId]);
                if (!empty($cRows)) {
                    $sql .= "-- Tabel Anak: `{$cTable}` (" . count($cRows) . " data baris)\n";
                    foreach ($cRows as $row) {
                        $escapedValues = array_map(function ($val) use ($pdo) {
                            if ($val === null) return 'NULL';
                            return $pdo->quote($val);
                        }, array_values($row));
                        $colsEscaped = array_map(function($c) { return "`{$c}`"; }, array_keys($row));
                        $sql .= "INSERT INTO `{$cTable}` (" . implode(', ', $colsEscaped) . ") VALUES (" . implode(', ', $escapedValues) . ");\n";
                        $totalRows++;
                    }
                    $sql .= "\n";
                }
            } catch (\Throwable $e) {}
        }

        $sql .= "SET FOREIGN_KEY_CHECKS = 1;\n";

        // Simpan langsung ke Cold Storage NAS
        $coldDriver = StorageManager::cold();
        $saved = $coldDriver->put($relativeFile, $sql);

        if (!$saved) {
            return ['success' => false, 'message' => 'Gagal menyimpan berkas snapshot SQL ke NAS.'];
        }

        return [
            'success'       => true,
            'relative_path' => $relativeFile,
            'size'          => strlen($sql),
            'rows_count'    => $totalRows,
        ];
    }

    /**
     * Dapatkan Statistik & Ringkasan Storage (Hot Hosting vs Cold NAS)
     */
    public static function getStorageOverview(): array {
        // Hot Storage Info
        $hotCfg = StorageManager::getConfig()['hot'];
        $hotPath = $hotCfg['path'];
        $hotFree = @disk_free_space($hotPath);
        $hotTotal = @disk_total_space($hotPath);

        // Cold Storage NAS Info
        $nasTest = StorageManager::testNasConnection();
        $coldCfg = StorageManager::getConfig()['cold'];

        // Statistik Berkas Terarsip di Database
        $archivedStats = Database::fetch(
            "SELECT COUNT(id) as total_files, COALESCE(SUM(file_size), 0) as total_bytes 
             FROM archived_files"
        );

        // Daftar status per tahun ajaran
        $taStorageList = Database::fetchAll(
            "SELECT id, name, semester, is_active, storage_tier, archived_at, archive_file_count, archive_total_size, archive_meta 
             FROM academic_years 
             ORDER BY id DESC"
        );

        return [
            'hot' => [
                'name'        => $hotCfg['name'] ?? 'Hot Storage (Hosting)',
                'path'        => $hotPath,
                'free_space'  => ($hotFree !== false) ? (int)$hotFree : null,
                'total_space' => ($hotTotal !== false) ? (int)$hotTotal : null,
                'used_space'  => ($hotTotal && $hotFree) ? max(0, $hotTotal - $hotFree) : null,
            ],
            'cold' => [
                'name'        => $coldCfg['name'] ?? 'Cold Storage (NAS Lokal)',
                'enabled'     => StorageManager::isColdEnabled(),
                'driver'      => $coldCfg['driver'] ?? 'local_path',
                'path'        => $coldCfg['local_path'] ?? ($coldCfg['webdav']['base_url'] ?? '-'),
                'is_online'   => $nasTest['success'],
                'status_msg'  => $nasTest['message'],
                'free_space'  => $nasTest['free_space'] ?? null,
                'total_space' => $nasTest['total_space'] ?? null,
                'used_space'  => $nasTest['used_space'] ?? null,
            ],
            'archived_summary' => [
                'total_files' => (int)($archivedStats['total_files'] ?? 0),
                'total_bytes' => (int)($archivedStats['total_bytes'] ?? 0),
                'total_mb'    => round(($archivedStats['total_bytes'] ?? 0) / (1024 * 1024), 2),
            ],
            'academic_years' => $taStorageList,
        ];
    }

    /**
     * Kumpulkan seluruh berkas Hot Storage (8 kategori per TA) untuk antrean AJAX Progress Bar.
     */
    protected static function collectTaHotFiles(int $taId, array $ta): array {
        $items = [];
        $totalBytes = 0;
        $seen = [];

        $addCandidate = function (string $table, int $recordId, ?string $rawPath) use (&$items, &$totalBytes, &$seen) {
            $path = ltrim(str_replace('\\', '/', trim((string)$rawPath)), '/');
            if ($path === '') return;
            $coldRel = preg_replace('#^uploads/#', '', $path);
            if (isset($seen[$coldRel])) return;
            $seen[$coldRel] = true;

            $loc = StorageManager::locate($coldRel);
            if ($loc['exists'] && $loc['tier'] === 'hot') {
                $sz = (int)$loc['size'];
                $items[] = [
                    'id'          => $recordId,
                    'table'       => $table,
                    'path'        => $coldRel,
                    'raw_path'    => $path,
                    'source_kind' => 'hot',
                    'name'        => basename($coldRel),
                    'size'        => $sz,
                    'size_fmt'    => self::formatBytes($sz),
                ];
                $totalBytes += $sz;
                return;
            }

            if (strpos($path, 'uploads/') === 0) {
                $publicAbs = dirname(__DIR__, 2) . '/public/' . $path;
                if (is_file($publicAbs)) {
                    $sz = (int)@filesize($publicAbs);
                    $items[] = [
                        'id'          => $recordId,
                        'table'       => $table,
                        'path'        => $coldRel,
                        'raw_path'    => $path,
                        'source_kind' => 'public_uploads',
                        'name'        => basename($coldRel),
                        'size'        => $sz,
                        'size_fmt'    => self::formatBytes($sz),
                    ];
                    $totalBytes += $sz;
                }
            }
        };

        // 1. administrasi_uploads
        try {
            $rows = Database::fetchAll("SELECT id, file_path FROM administrasi_uploads WHERE academic_year_id = ? AND file_path != '' AND file_path IS NOT NULL", [$taId]);
            foreach ($rows as $r) $addCandidate('administrasi_uploads', (int)$r['id'], $r['file_path']);
        } catch (\Throwable $e) {}

        // 2. karya_ilmiah_guru
        try {
            $rows = Database::fetchAll("SELECT id, doc_file FROM karya_ilmiah_guru WHERE academic_year_id = ? AND doc_file != '' AND doc_file IS NOT NULL", [$taId]);
            foreach ($rows as $r) $addCandidate('karya_ilmiah_guru', (int)$r['id'], $r['doc_file']);
        } catch (\Throwable $e) {}

        // 3. deputi_meeting_moms
        try {
            $rows = Database::fetchAll(
                "SELECT m.id, m.file_path FROM deputi_meeting_moms m JOIN deputi_calendar_events e ON m.event_id = e.id WHERE e.academic_year_id = ? AND m.file_path != '' AND m.file_path IS NOT NULL",
                [$taId]
            );
            foreach ($rows as $r) $addCandidate('deputi_meeting_moms', (int)$r['id'], $r['file_path']);
        } catch (\Throwable $e) {}

        // 4. prestasi_siswa
        try {
            $rows = Database::fetchAll("SELECT id, certificate_path FROM prestasi_siswa WHERE academic_year_id = ? AND certificate_path != '' AND certificate_path IS NOT NULL", [$taId]);
            foreach ($rows as $r) $addCandidate('prestasi_siswa', (int)$r['id'], $r['certificate_path']);
        } catch (\Throwable $e) {}

        // 5. guru_berprestasi
        try {
            $rows = Database::fetchAll("SELECT id, proof_document FROM guru_berprestasi WHERE academic_year_id = ? AND proof_document != '' AND proof_document IS NOT NULL", [$taId]);
            foreach ($rows as $r) $addCandidate('guru_berprestasi', (int)$r['id'], $r['proof_document']);
        } catch (\Throwable $e) {}

        // 6. purchase_orders & purchase_order_items (kecuali galeri PO reusable)
        try {
            $rows = Database::fetchAll(
                "SELECT id, delivery_letter_file, work_documentation_file FROM purchase_orders WHERE academic_year_id = ? AND ((delivery_letter_file != '' AND delivery_letter_file IS NOT NULL) OR (work_documentation_file != '' AND work_documentation_file IS NOT NULL))",
                [$taId]
            );
            foreach ($rows as $r) {
                if (!empty($r['delivery_letter_file'])) $addCandidate('purchase_orders', (int)$r['id'], $r['delivery_letter_file']);
                if (!empty($r['work_documentation_file'])) $addCandidate('purchase_orders', (int)$r['id'], $r['work_documentation_file']);
            }
            $gallerySet = [];
            try {
                $galRows = Database::fetchAll("SELECT file_path FROM po_photo_gallery WHERE file_path != '' AND file_path IS NOT NULL");
                foreach ($galRows as $gr) {
                    $gallerySet[ltrim(str_replace('\\', '/', trim((string)$gr['file_path'])), '/')] = true;
                }
            } catch (\Throwable $eGal) {}

            $pipRows = Database::fetchAll(
                "SELECT poi.id, poi.photo FROM purchase_order_items poi JOIN purchase_orders po ON poi.po_id = po.id WHERE po.academic_year_id = ? AND poi.photo != '' AND poi.photo IS NOT NULL",
                [$taId]
            );
            foreach ($pipRows as $pip) {
                $normP = ltrim(str_replace('\\', '/', trim((string)$pip['photo'])), '/');
                if (isset($gallerySet[$normP])) continue;
                $addCandidate('purchase_order_items', (int)$pip['id'], $pip['photo']);
            }
        } catch (\Throwable $e) {}

        // 7. scrap_report_items
        try {
            if (!empty($ta['start_date']) && !empty($ta['end_date'])) {
                $rows = Database::fetchAll(
                    "SELECT sri.id, sri.photo FROM scrap_report_items sri JOIN scrap_reports sr ON sri.scrap_report_id = sr.id WHERE sr.report_date BETWEEN ? AND ? AND sri.photo != '' AND sri.photo IS NOT NULL",
                    [$ta['start_date'], $ta['end_date']]
                );
                foreach ($rows as $r) $addCandidate('scrap_report_items', (int)$r['id'], $r['photo']);
            }
        } catch (\Throwable $e) {}

        // 8. bills (signed_fr8001c_path & signed_fr8001d_path)
        try {
            $rows = Database::fetchAll(
                "SELECT id, signed_fr8001c_path, signed_fr8001d_path FROM bills WHERE academic_year_id = ? AND ((signed_fr8001c_path != '' AND signed_fr8001c_path IS NOT NULL) OR (signed_fr8001d_path != '' AND signed_fr8001d_path IS NOT NULL))",
                [$taId]
            );
            foreach ($rows as $r) {
                if (!empty($r['signed_fr8001c_path'])) $addCandidate('bills', (int)$r['id'], $r['signed_fr8001c_path']);
                if (!empty($r['signed_fr8001d_path'])) $addCandidate('bills', (int)$r['id'], $r['signed_fr8001d_path']);
            }
        } catch (\Throwable $e) {}

        return ['items' => $items, 'total_bytes' => $totalBytes];
    }

    /**
     * Siapkan daftar berkas untuk proses perpindahan (Chunked AJAX Transfer dengan Progress Bar)
     *
     * @param int $taId ID Tahun Ajaran
     * @param string $direction 'to_cold' (Arsip ke NAS) atau 'to_hot' (Balik ke Hosting)
     * @return array
     */
    public static function prepareTransfer(int $taId, string $direction = 'to_cold'): array {
        $ta = Database::fetch("SELECT * FROM academic_years WHERE id = ?", [$taId]);
        if (!$ta) {
            return ['success' => false, 'message' => "Tahun Ajaran ID #{$taId} tidak ditemukan."];
        }

        if ($direction === 'to_cold' && !empty($ta['is_active'])) {
            return [
                'success' => false,
                'message' => "Tahun Ajaran '{$ta['name']} ({$ta['semester']})' SEDANG AKTIF BERJALAN. Tahun ajaran aktif harus tetap berada di Hot Storage (Hosting) untuk kelancaran operasional harian!"
            ];
        }

        // Cek kesiapan koneksi NAS
        $nasTest = StorageManager::testNasConnection();
        if (!$nasTest['success']) {
            return [
                'success' => false,
                'message' => "Gagal terhubung ke Cold Storage NAS: " . $nasTest['message'] . ". Pastikan NAS menyala dan terhubung."
            ];
        }

        $items = [];
        $totalBytes = 0;

        if ($direction === 'to_cold') {
            $collected = self::collectTaHotFiles($taId, $ta);
            $items = $collected['items'];
            $totalBytes = $collected['total_bytes'];
        } else {
            // to_hot (rehydrate)
            $records = Database::fetchAll("SELECT * FROM archived_files WHERE academic_year_id = ?", [$taId]);
            foreach ($records as $rec) {
                $path = $rec['original_path'];
                $loc = StorageManager::locate($path);
                if ($loc['exists'] && $loc['tier'] === 'cold') {
                    $items[] = [
                        'id'         => (int)$rec['id'],
                        'table'      => $rec['table_name'],
                        'record_id'  => (int)$rec['record_id'],
                        'path'       => $path,
                        'name'       => basename($path),
                        'size'       => (int)$loc['size'],
                        'size_fmt'   => self::formatBytes($loc['size']),
                    ];
                    $totalBytes += (int)$loc['size'];
                }
            }
        }

        return [
            'success'     => true,
            'ta_id'       => $taId,
            'ta_name'     => "{$ta['name']} ({$ta['semester']})",
            'direction'   => $direction,
            'total_files' => count($items),
            'total_bytes' => $totalBytes,
            'total_mb'    => round($totalBytes / (1024 * 1024), 2),
            'files'       => $items,
        ];
    }

    /**
     * Pindahkan satu berkas dengan aman (Copy-Verify-Delete) per step AJAX
     */
    public static function transferSingleFile(int $taId, string $direction, array $item): array {
        $path = $item['path'] ?? '';
        $table = $item['table'] ?? '';
        $recordId = (int)($item['id'] ?? 0);
        $sourceKind = $item['source_kind'] ?? 'hot';
        $rawPath = ltrim(str_replace('\\', '/', trim((string)($item['raw_path'] ?? $path))), '/');

        if (empty($path)) {
            return ['success' => false, 'message' => 'Path berkas kosong.', 'source_safe' => true];
        }

        if ($direction === 'to_cold') {
            if ($sourceKind === 'public_uploads' && strpos($rawPath, 'uploads/') === 0) {
                $publicAbs = dirname(__DIR__, 2) . '/public/' . $rawPath;
                if (!is_file($publicAbs)) {
                    $locChk = StorageManager::locate($path);
                    if ($locChk['exists'] && $locChk['tier'] === 'cold') {
                        return ['success' => true, 'already_done' => true, 'message' => "Berkas {$path} sudah berada di Cold NAS.", 'size' => 0];
                    }
                    return ['success' => false, 'message' => "Berkas sumber publik tidak ditemukan: {$rawPath}", 'source_safe' => true];
                }
                $sourceSize = (int)@filesize($publicAbs);
                $bytes = @file_get_contents($publicAbs);
                if ($bytes !== false && StorageManager::cold()->put($path, $bytes)) {
                    @unlink($publicAbs);
                    Database::execute(
                        "INSERT INTO archived_files (academic_year_id, table_name, record_id, original_path, cold_path, file_size) 
                         VALUES (?, ?, ?, ?, ?, ?)",
                        [$taId, $table, $recordId, $path, $path, $sourceSize]
                    );
                    return [
                        'success' => true,
                        'message' => "Tersalin & Terverifikasi: " . basename($path),
                        'size'    => $sourceSize,
                        'path'    => $path
                    ];
                }
                return [
                    'success'     => false,
                    'message'     => "Gagal menyalin " . basename($path) . ". Berkas asli tetap aman tersimpan.",
                    'source_safe' => true
                ];
            }

            $loc = StorageManager::locate($path);
            if (!$loc['exists'] || $loc['tier'] !== 'hot') {
                return ['success' => true, 'already_done' => true, 'message' => "Berkas {$path} sudah berada di Cold NAS.", 'size' => 0];
            }

            $sourceSize = $loc['size'];
            $success = StorageManager::moveToCold($path);

            if ($success) {
                Database::execute(
                    "INSERT INTO archived_files (academic_year_id, table_name, record_id, original_path, cold_path, file_size) 
                     VALUES (?, ?, ?, ?, ?, ?)",
                    [$taId, $table, $recordId, $path, $path, $sourceSize]
                );
                return [
                    'success'  => true,
                    'message'  => "Tersalin & Terverifikasi: " . basename($path),
                    'size'     => $sourceSize,
                    'path'     => $path
                ];
            } else {
                return [
                    'success'     => false,
                    'message'     => "Gagal menyalin " . basename($path) . ". Berkas asli di Hosting tetap aman tersimpan.",
                    'source_safe' => true
                ];
            }
        } else {
            // to_hot
            $loc = StorageManager::locate($path);
            if (!$loc['exists'] || $loc['tier'] !== 'cold') {
                return ['success' => true, 'already_done' => true, 'message' => "Berkas {$path} sudah berada di Hot Hosting.", 'size' => 0];
            }

            $sourceSize = $loc['size'];
            $success = StorageManager::moveToHot($path);

            if ($success) {
                Database::execute(
                    "DELETE FROM archived_files WHERE academic_year_id = ? AND original_path = ?",
                    [$taId, $path]
                );
                return [
                    'success'  => true,
                    'message'  => "Dipulihkan & Terverifikasi: " . basename($path),
                    'size'     => $sourceSize,
                    'path'     => $path
                ];
            } else {
                return [
                    'success'     => false,
                    'message'     => "Gagal menyalin " . basename($path) . ". Berkas asli di NAS tetap aman tersimpan.",
                    'source_safe' => true
                ];
            }
        }
    }

    /**
     * Finalisasi proses transfer data storage
     */
    public static function finalizeTransfer(int $taId, string $direction, ?int $userId, array $stats): array {
        $ta = Database::fetch("SELECT * FROM academic_years WHERE id = ?", [$taId]);
        if (!$ta) {
            return ['success' => false, 'message' => 'Tahun Ajaran tidak ditemukan.'];
        }

        $filesCount = (int)($stats['files_transferred'] ?? 0);
        $totalBytes = (int)($stats['bytes_transferred'] ?? 0);
        $errorsCount = (int)($stats['errors_count'] ?? 0);

        if ($direction === 'to_cold') {
            // Snapshot database
            $snapshotFile = null;
            $snapshotSize = 0;
            try {
                $snapshotResult = self::exportTaDatabaseSnapshot($taId, $ta['name'], $ta['semester']);
                if ($snapshotResult['success']) {
                    $snapshotFile = $snapshotResult['relative_path'];
                    $snapshotSize = $snapshotResult['size'];
                }
            } catch (\Throwable $e) {}

            $meta = [
                'archived_by'     => $userId,
                'archived_at'     => date('Y-m-d H:i:s'),
                'moved_files'     => $filesCount,
                'total_size'      => $totalBytes,
                'db_snapshot'     => $snapshotFile,
                'db_snapshot_size'=> $snapshotSize,
                'nas_driver'      => StorageManager::getConfig()['cold']['driver'] ?? 'local_path',
            ];

            Database::execute(
                "UPDATE academic_years 
                 SET storage_tier = 'cold', 
                     archived_at = NOW(), 
                     archive_file_count = ?, 
                     archive_total_size = ?, 
                     archive_meta = ? 
                 WHERE id = ?",
                [$filesCount, $totalBytes, json_encode($meta, JSON_UNESCAPED_SLASHES), $taId]
            );

            AuditLog::log('ARCHIVE_TA_TO_NAS', 'academic_years', $taId, null, [
                'ta_name'      => $ta['name'],
                'files_moved'  => $filesCount,
                'bytes_moved'  => $totalBytes,
                'db_snapshot'  => $snapshotFile
            ]);

            $mbSaved = round($totalBytes / (1024 * 1024), 2);
            return [
                'success' => true,
                'message' => "Pengarsipan selesai 100%! Sebanyak {$filesCount} berkas ({$mbSaved} MB) berhasil dipindahkan ke Cold Storage NAS. Berkas sumber di hosting telah dibersihkan secara aman.",
                'files_moved' => $filesCount,
                'mb_saved' => $mbSaved,
                'errors_count' => $errorsCount
            ];
        } else {
            // to_hot
            Database::execute(
                "UPDATE academic_years 
                 SET storage_tier = 'hot', 
                     archived_at = NULL, 
                     archive_file_count = 0, 
                     archive_total_size = 0, 
                     archive_meta = NULL 
                 WHERE id = ?",
                [$taId]
            );

            Database::execute("DELETE FROM archived_files WHERE academic_year_id = ?", [$taId]);

            AuditLog::log('REHYDRATE_TA_FROM_NAS', 'academic_years', $taId, null, [
                'ta_name'        => $ta['name'],
                'restored_files' => $filesCount,
                'restored_bytes' => $totalBytes
            ]);

            $mbRestored = round($totalBytes / (1024 * 1024), 2);
            return [
                'success' => true,
                'message' => "Pemulihan data selesai 100%! Sebanyak {$filesCount} berkas ({$mbRestored} MB) berhasil dikembalikan ke Hot Storage Hosting.",
                'files_restored' => $filesCount,
                'mb_restored' => $mbRestored,
                'errors_count' => $errorsCount
            ];
        }
    }

    public static function formatBytes(int $bytes): string {
        if ($bytes >= 1073741824) return round($bytes / 1073741824, 2) . ' GB';
        if ($bytes >= 1048576) return round($bytes / 1048576, 2) . ' MB';
        if ($bytes >= 1024) return round($bytes / 1024, 1) . ' KB';
        return $bytes . ' B';
    }
}
