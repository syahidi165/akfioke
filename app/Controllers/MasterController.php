<?php
// app/Controllers/MasterController.php
namespace App\Controllers;

use Core\Controller;
use Core\Auth;
use Core\Database;
use Core\AuditLog;
use Core\ExportHelper;
use Core\SecurityHelper;
use Core\Uploader;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPMailer\PHPMailer\PHPMailer;
use Core\Setting;
use Core\PromotionHelper;

class MasterController extends Controller {

    // --- 1. UNIT & SEKOLAH ---
    public function units(): void {
        $this->requireRole('operator_yayasan');
        $activeUnits = Database::fetchAll("SELECT * FROM units WHERE is_active = 1 ORDER BY id ASC");
        $archivedUnits = Database::fetchAll("SELECT * FROM units WHERE is_active = 0 ORDER BY deleted_at DESC, id ASC");
        $this->view('master/units', [
            'pageTitle'     => 'Kelola Yayasan & Unit Sekolah',
            'activeUnits'   => $activeUnits,
            'archivedUnits' => $archivedUnits,
            'units'         => $activeUnits // backward compatibility
        ]);
    }

    public function saveUnit(): void {
        $this->requireRole('operator_yayasan');
        $id = (int)($_POST['id'] ?? 0);
        $code = trim($_POST['code'] ?? '');
        $name = trim($_POST['name'] ?? '');
        $level = trim($_POST['level'] ?? 'SD');
        $kopTitle = trim($_POST['kop_title'] ?? 'YAYASAN ISLAM AL KAHFI BATAM');
        $kopSubtitle = trim($_POST['kop_subtitle'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $bankName = trim($_POST['bank_name'] ?? '');
        $bankAccount = trim($_POST['bank_account'] ?? '');
        $bankHolder = trim($_POST['bank_holder'] ?? '');
        $deleteLogo = !empty($_POST['delete_logo']);

        $npsn = trim($_POST['npsn'] ?? '');
        $akreditasi = trim($_POST['akreditasi'] ?? '');
        $nomorAkreditasi = trim($_POST['nomor_akreditasi'] ?? '');
        $akreditasiExpiredAt = !empty($_POST['akreditasi_expired_at']) ? trim($_POST['akreditasi_expired_at']) : null;
        $nomorIzinOperasional = trim($_POST['nomor_izin_operasional'] ?? '');
        $izinOperasionalExpiredAt = !empty($_POST['izin_operasional_expired_at']) ? trim($_POST['izin_operasional_expired_at']) : null;

        // Handle upload berkas logo jika ada
        $uploadedLogoPath = null;
        if (!empty($_FILES['logo']['tmp_name']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['logo'];
            $valImg = SecurityHelper::validatePublicImageUpload($file, 2 * 1024 * 1024, false);
            if (!$valImg['valid']) {
                $this->setFlash('danger', $valImg['message']);
                $this->redirect(Auth::baseUrl() . '/master/units');
                return;
            }
            $ext = $valImg['ext'];

            $targetDir = dirname(__DIR__, 2) . '/public/uploads/logos';
            if (!is_dir($targetDir)) {
                mkdir($targetDir, 0755, true);
            }

            $unitPrefix = $id > 0 ? $id : 'new_' . time();
            $filename = 'logo_unit_' . $unitPrefix . '_' . time() . '.' . $ext;
            $targetPath = $targetDir . '/' . $filename;

            if (move_uploaded_file($file['tmp_name'], $targetPath)) {
                $uploadedLogoPath = 'uploads/logos/' . $filename;
            }
        }

        if ($id > 0) {
            $old = Database::fetch("SELECT * FROM units WHERE id = ?", [$id]);
            $finalLogoPath = $old['logo_path'] ?? null;

            if ($uploadedLogoPath !== null) {
                // Hapus file logo lama
                if (!empty($old['logo_path'])) {
                    $oldFile = dirname(__DIR__, 2) . '/public/' . ltrim($old['logo_path'], '/');
                    if (is_file($oldFile)) {
                        @unlink($oldFile);
                    }
                }
                $finalLogoPath = $uploadedLogoPath;
            } elseif ($deleteLogo) {
                if (!empty($old['logo_path'])) {
                    $oldFile = dirname(__DIR__, 2) . '/public/' . ltrim($old['logo_path'], '/');
                    if (is_file($oldFile)) {
                        @unlink($oldFile);
                    }
                }
                $finalLogoPath = null;
            }

            Database::execute(
                "UPDATE units SET code = ?, name = ?, level = ?, kop_title = ?, kop_subtitle = ?, address = ?, phone = ?, email = ?, bank_name = ?, bank_account = ?, bank_holder = ?, logo_path = ?, npsn = ?, akreditasi = ?, nomor_akreditasi = ?, akreditasi_expired_at = ?, nomor_izin_operasional = ?, izin_operasional_expired_at = ?, updated_at = NOW() WHERE id = ?",
                [$code, $name, $level, $kopTitle, $kopSubtitle, $address, $phone, $email, $bankName, $bankAccount, $bankHolder, $finalLogoPath, $npsn, $akreditasi, $nomorAkreditasi, $akreditasiExpiredAt, $nomorIzinOperasional, $izinOperasionalExpiredAt, $id]
            );
            AuditLog::log('UPDATE_UNIT', 'units', $id, $old, $_POST);
            $this->setFlash('success', 'Data unit sekolah dan logo berhasil diperbarui.');
        } else {
            Database::execute(
                "INSERT INTO units (code, name, level, kop_title, kop_subtitle, address, phone, email, bank_name, bank_account, bank_holder, logo_path, npsn, akreditasi, nomor_akreditasi, akreditasi_expired_at, nomor_izin_operasional, izin_operasional_expired_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [$code, $name, $level, $kopTitle, $kopSubtitle, $address, $phone, $email, $bankName, $bankAccount, $bankHolder, $uploadedLogoPath, $npsn, $akreditasi, $nomorAkreditasi, $akreditasiExpiredAt, $nomorIzinOperasional, $izinOperasionalExpiredAt]
            );
            $newId = Database::lastInsertId();
            AuditLog::log('CREATE_UNIT', 'units', $newId, null, $_POST);
            $this->setFlash('success', 'Unit sekolah baru berhasil ditambahkan.');
        }
        $this->redirect(Auth::baseUrl() . '/master/units');
    }

    public function uploadUnitLogo(): void {
        $this->requireRole('operator_yayasan');
        $unitId = (int)($_POST['unit_id'] ?? 0);
        $unit = Database::fetch("SELECT * FROM units WHERE id = ?", [$unitId]);
        if (!$unit) {
            $this->setFlash('danger', 'Unit tidak ditemukan.');
            $this->redirect(Auth::baseUrl() . '/master/units');
            return;
        }

        if (!empty($_POST['delete_logo'])) {
            if (!empty($unit['logo_path'])) {
                $oldFile = dirname(__DIR__, 2) . '/public/' . ltrim($unit['logo_path'], '/');
                if (is_file($oldFile)) {
                    @unlink($oldFile);
                }
            }
            Database::execute("UPDATE units SET logo_path = NULL, updated_at = NOW() WHERE id = ?", [$unitId]);
            AuditLog::log('DELETE_UNIT_LOGO', 'units', $unitId, ['old_logo' => $unit['logo_path']], null);
            $this->setFlash('success', "Logo unit {$unit['name']} berhasil dihapus.");
            $this->redirect(Auth::baseUrl() . '/master/units');
            return;
        }

        if (empty($_FILES['logo']['tmp_name']) || $_FILES['logo']['error'] !== UPLOAD_ERR_OK) {
            $this->setFlash('danger', 'Silakan pilih berkas gambar logo.');
            $this->redirect(Auth::baseUrl() . '/master/units');
            return;
        }

        $file = $_FILES['logo'];
        $valImg = SecurityHelper::validatePublicImageUpload($file, 2 * 1024 * 1024, false);
        if (!$valImg['valid']) {
            $this->setFlash('danger', $valImg['message']);
            $this->redirect(Auth::baseUrl() . '/master/units');
            return;
        }
        $ext = $valImg['ext'];

        $targetDir = dirname(__DIR__, 2) . '/public/uploads/logos';
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0755, true);
        }

        $filename = 'logo_unit_' . $unitId . '_' . time() . '.' . $ext;
        $targetPath = $targetDir . '/' . $filename;

        if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
            $this->setFlash('danger', 'Gagal menyimpan berkas logo ke server.');
            $this->redirect(Auth::baseUrl() . '/master/units');
            return;
        }

        if (!empty($unit['logo_path'])) {
            $oldFile = dirname(__DIR__, 2) . '/public/' . ltrim($unit['logo_path'], '/');
            if (is_file($oldFile)) {
                @unlink($oldFile);
            }
        }

        $relativePath = 'uploads/logos/' . $filename;
        Database::execute("UPDATE units SET logo_path = ?, updated_at = NOW() WHERE id = ?", [$relativePath, $unitId]);
        AuditLog::log('UPLOAD_UNIT_LOGO', 'units', $unitId, ['old_logo' => $unit['logo_path']], ['new_logo' => $relativePath]);

        $this->setFlash('success', "Logo resmi untuk unit {$unit['name']} berhasil diperbarui.");
        $this->redirect(Auth::baseUrl() . '/master/units');
    }

    public function deleteUnit(): void {
        $this->requireRole('operator_yayasan');
        $unitId = (int)($_POST['id'] ?? 0);
        $reason = trim($_POST['reason'] ?? 'Unit dinonaktifkan / ditutup oleh Operator Yayasan');

        $unit = Database::fetch("SELECT * FROM units WHERE id = ?", [$unitId]);
        if (!$unit) {
            $this->setFlash('danger', 'Unit sekolah tidak ditemukan.');
            $this->redirect(Auth::baseUrl() . '/master/units');
            return;
        }

        // Soft delete: tandai is_active = 0, simpan deleted_at dan alasan
        // DATA HISTORIS & ARSIP (Rapor, Nilai Siswa, Pegawai, Tagihan) TETAP AMAN & TIDAK DIHAPUS DARI DATABASE
        Database::execute(
            "UPDATE units SET is_active = 0, deleted_at = NOW(), deleted_by = ?, deletion_reason = ? WHERE id = ?",
            [Auth::id(), $reason, $unitId]
        );

        AuditLog::log('ARCHIVE_UNIT', 'units', $unitId, ['name' => $unit['name'], 'code' => $unit['code']], ['reason' => $reason]);
        $this->setFlash('success', "Unit sekolah '{$unit['name']}' ({$unit['code']}) berhasil dinonaktifkan/diarsipkan. Seluruh data arsip, rapor, dan transaksi masa lalu tetap tersimpan utuh dan tidak hilang.");
        $this->redirect(Auth::baseUrl() . '/master/units');
    }

    public function restoreUnit(): void {
        $this->requireRole('operator_yayasan');
        $unitId = (int)($_POST['id'] ?? 0);

        $unit = Database::fetch("SELECT * FROM units WHERE id = ?", [$unitId]);
        if (!$unit) {
            $this->setFlash('danger', 'Unit sekolah tidak ditemukan.');
            $this->redirect(Auth::baseUrl() . '/master/units');
            return;
        }

        Database::execute(
            "UPDATE units SET is_active = 1, deleted_at = NULL, deleted_by = NULL, deletion_reason = NULL, updated_at = NOW() WHERE id = ?",
            [$unitId]
        );

        AuditLog::log('RESTORE_UNIT', 'units', $unitId, null, ['name' => $unit['name'], 'code' => $unit['code']]);
        $this->setFlash('success', "Unit sekolah '{$unit['name']}' ({$unit['code']}) berhasil dipulihkan kembali ke status Aktif.");
        $this->redirect(Auth::baseUrl() . '/master/units');
    }

    // --- 2. TAHUN AJARAN & PERSETUJUAN PINDAH TA ---
    public function academicYears(): void {
        $this->requireRole(['operator_yayasan', 'operator_sekolah']);
        $taList = Database::fetchAll("SELECT * FROM academic_years ORDER BY id DESC");
        $userUnitId = Auth::unitId();
        
        $approvals = Database::fetchAll(
            "SELECT a.*, u.name as unit_name, ta.name as ta_name, ta.semester 
             FROM academic_year_approvals a 
             JOIN units u ON a.unit_id = u.id 
             JOIN academic_years ta ON a.academic_year_id = ta.id 
             ORDER BY a.academic_year_id DESC, a.unit_id ASC"
        );

        $myPendingApproval = Database::fetch(
            "SELECT a.*, u.name as unit_name, ta.name as ta_name, ta.semester 
             FROM academic_year_approvals a 
             JOIN units u ON a.unit_id = u.id 
             JOIN academic_years ta ON a.academic_year_id = ta.id 
             WHERE a.unit_id = ? AND a.status = 'Menunggu' AND ta.is_active = 0 
             ORDER BY a.academic_year_id DESC LIMIT 1",
            [$userUnitId]
        );

        $units = Database::fetchAll("SELECT * FROM units ORDER BY id ASC");

        $storageOverview = \App\Services\AcademicYearArchiveService::getStorageOverview();

        $this->view('master/academic_years', [
            'pageTitle'         => 'Tahun Ajaran & Status Persetujuan Unit',
            'taList'            => $taList,
            'approvals'         => $approvals,
            'userUnitId'        => $userUnitId,
            'myPendingApproval' => $myPendingApproval,
            'units'             => $units,
            'storageOverview'   => $storageOverview,
        ]);
    }

    public function saveAcademicYear(): void {
        $this->requireRole('operator_yayasan');
        $name = trim($_POST['name'] ?? '');
        $semester = trim($_POST['semester'] ?? 'Ganjil');

        if (!empty($name)) {
            // Dalam Opsi B: 1 Tahun Ajaran menaungi Ganjil & Genap dalam 1 entitas TA
            $exists = Database::fetch("SELECT id, semester FROM academic_years WHERE name = ?", [$name]);
            if ($exists) {
                $this->setFlash('danger', "Tahun Ajaran {$name} sudah terdaftar. Dalam struktur Opsi B, 1 Tahun Ajaran terdiri dari 2 Semester. Anda dapat menggunakan tombol 'Alihkan Semester' pada tahun ajaran yang sedang aktif.");
                $this->redirect(Auth::baseUrl() . '/master/academic-years');
                return;
            }

            Database::execute("INSERT INTO academic_years (name, semester, is_active) VALUES (?, ?, 0)", [$name, $semester]);
            $newId = Database::lastInsertId();
            
            // Buat slot approval untuk seluruh 5 unit sekolah
            $units = Database::fetchAll("SELECT id FROM units");
            foreach ($units as $u) {
                Database::execute(
                    "INSERT INTO academic_year_approvals (academic_year_id, unit_id, status) VALUES (?, ?, 'Menunggu')",
                    [$newId, $u['id']]
                );
            }
            AuditLog::log('CREATE_ACADEMIC_YEAR', 'academic_years', $newId, null, ['name' => $name, 'semester' => $semester]);
            $this->setFlash('success', "Tahun ajaran baru {$name} berhasil diajukan untuk 1 tahun penuh. Menunggu persetujuan seluruh operator unit.");
        }
        $this->redirect(Auth::baseUrl() . '/master/academic-years');
    }

    public function switchSemester(): void {
        $this->requireRole('operator_yayasan');
        $taId = (int)($_POST['ta_id'] ?? 0);
        $targetSemester = trim($_POST['target_semester'] ?? 'Genap');

        if (!in_array($targetSemester, ['Ganjil', 'Genap'], true)) {
            $this->setFlash('danger', 'Pilihan semester tidak valid.');
            $this->redirect(Auth::baseUrl() . '/master/academic-years');
            return;
        }

        $ta = Database::fetch("SELECT * FROM academic_years WHERE id = ?", [$taId]);
        if (!$ta) {
            $this->setFlash('danger', 'Tahun ajaran tidak ditemukan.');
            $this->redirect(Auth::baseUrl() . '/master/academic-years');
            return;
        }

        Database::execute(
            "UPDATE academic_years SET semester = ?, updated_at = NOW() WHERE id = ?",
            [$targetSemester, $taId]
        );

        // Update session Auth
        Auth::setAcademicYear($taId);

        AuditLog::log('SWITCH_SEMESTER_TA', 'academic_years', $taId, $ta, [
            'previous_semester' => $ta['semester'],
            'new_semester'      => $targetSemester
        ]);

        $semDesc = ($targetSemester === 'Ganjil') ? 'Semester 1 (Ganjil: Juli - Desember)' : 'Semester 2 (Genap: Januari - Juni)';
        $this->setFlash('success', "Sub-Semester aktif untuk Tahun Ajaran {$ta['name']} berhasil dialihkan ke {$semDesc}. Seluruh data tahunan (AKFI Guru, Pegawai, Matriks 12 Bulan) tetap tersimpan utuh di Tahun Ajaran ini.");
        $this->redirect(Auth::baseUrl() . '/master/academic-years');
    }

    public function switchActiveYear(): void {
        $this->requireRole('operator_yayasan');
        $targetTaId = (int)($_POST['target_ta_id'] ?? 0);

        // Periksa apakah SELURUH operator sekolah telah menyetujui
        $pendingOrRejected = Database::fetchAll(
            "SELECT a.*, u.name as unit_name FROM academic_year_approvals a 
             JOIN units u ON a.unit_id = u.id 
             WHERE a.academic_year_id = ? AND a.status != 'Setuju'",
            [$targetTaId]
        );

        if (!empty($pendingOrRejected)) {
            $unitNames = array_column($pendingOrRejected, 'unit_name');
            $this->setFlash('error', 'Gagal pindah tahun ajaran! Masih ada unit yang belum menyetujui: ' . implode(', ', $unitNames));
            $this->redirect(Auth::baseUrl() . '/master/academic-years');
            return;
        }

        $previousTa = Database::fetch("SELECT * FROM academic_years WHERE is_active = 1");
        $targetTa = Database::fetch("SELECT * FROM academic_years WHERE id = ?", [$targetTaId]);

        // Checklist Kesiapan & Nonaktifkan TA lama, aktifkan TA baru
        Database::execute("UPDATE academic_years SET is_active = 0");
        Database::execute("UPDATE academic_years SET is_active = 1 WHERE id = ?", [$targetTaId]);

        // Ketika tahun ajaran baru terbentuk/diaktifkan, seluruh siswa dikeluarkan dari kelas dan halaqah
        // agar operator sekolah dapat melakukan penempatan siswa baru (fresh)
        Database::execute("DELETE FROM class_students WHERE academic_year_id = ?", [$targetTaId]);
        Database::execute("DELETE thm FROM tahfidz_halaqah_members thm 
                           JOIN tahfidz_halaqah th ON thm.halaqah_id = th.id 
                           WHERE th.academic_year_id = ?", [$targetTaId]);

        AuditLog::log('SWITCH_ACTIVE_YEAR', 'academic_years', $targetTaId);
        $this->setFlash('success', 'Tahun ajaran aktif berhasil diganti! Seluruh unit telah menyetujui. Seluruh siswa telah disiapkan fresh (dikeluarkan dari kelas & halaqah pada tahun ajaran baru).');
        $this->redirect(Auth::baseUrl() . '/master/academic-years');
    }

    public function approveAcademicYear(): void {
        $this->requireRole('operator_sekolah');
        $approvalId = (int)($_POST['approval_id'] ?? 0);
        $status = $_POST['status'] ?? 'Setuju'; // Setuju / Tidak Setuju
        $reason = trim($_POST['rejection_reason'] ?? '');
        $userId = Auth::id();
        $unitId = Auth::unitId();

        $app = Database::fetch("SELECT * FROM academic_year_approvals WHERE id = ? AND unit_id = ?", [$approvalId, $unitId]);
        if (!$app) {
            $this->setFlash('error', 'Data persetujuan tidak valid untuk unit Anda.');
            $this->redirect(Auth::baseUrl() . '/master/academic-years');
            return;
        }

        if ($status === 'Tidak Setuju' && empty($reason)) {
            $this->setFlash('error', 'Wajib menyertakan alasan jika menolak pengajuan pindah tahun ajaran.');
            $this->redirect(Auth::baseUrl() . '/master/academic-years');
            return;
        }

        Database::execute(
            "UPDATE academic_year_approvals SET status = ?, rejection_reason = ?, decided_by_user_id = ?, updated_at = NOW() WHERE id = ?",
            [$status, $reason, $userId, $approvalId]
        );

        AuditLog::log('APPROVE_ACADEMIC_YEAR', 'academic_year_approvals', $approvalId, $app, ['status' => $status, 'reason' => $reason]);
        $this->setFlash('success', "Keputusan persetujuan berhasil disimpan ({$status}).");
        $this->redirect(Auth::baseUrl() . '/master/academic-years');
    }

    // --- 2.1 HOT & COLD NAS STORAGE ARCHIVING (KHUSUS OPERATOR YAYASAN) ---
    public function archiveTaToNas(): void {
        $this->requireRole('operator_yayasan');
        $taId = (int)($_POST['ta_id'] ?? 0);
        $userId = Auth::id();

        $res = \App\Services\AcademicYearArchiveService::archiveAcademicYear($taId, $userId);
        if ($res['success']) {
            $this->setFlash('success', $res['message']);
        } else {
            $this->setFlash('error', $res['message']);
        }
        $this->redirect(Auth::baseUrl() . '/master/academic-years');
    }

    public function rehydrateTaFromNas(): void {
        $this->requireRole('operator_yayasan');
        $taId = (int)($_POST['ta_id'] ?? 0);
        $userId = Auth::id();

        $res = \App\Services\AcademicYearArchiveService::rehydrateAcademicYear($taId, $userId);
        if ($res['success']) {
            $this->setFlash('success', $res['message']);
        } else {
            $this->setFlash('error', $res['message']);
        }
        $this->redirect(Auth::baseUrl() . '/master/academic-years');
    }

    public function storageTransferInit(): void {
        $this->requireRole('operator_yayasan');
        $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
        $taId = (int)($input['ta_id'] ?? 0);
        $direction = ($input['direction'] ?? 'to_cold') === 'to_hot' ? 'to_hot' : 'to_cold';

        $res = \App\Services\AcademicYearArchiveService::prepareTransfer($taId, $direction);
        $this->json($res);
    }

    public function storageTransferStep(): void {
        $this->requireRole('operator_yayasan');
        $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
        $taId = (int)($input['ta_id'] ?? 0);
        $direction = ($input['direction'] ?? 'to_cold') === 'to_hot' ? 'to_hot' : 'to_cold';
        $fileItem = $input['file'] ?? [];

        $res = \App\Services\AcademicYearArchiveService::transferSingleFile($taId, $direction, $fileItem);
        $this->json($res);
    }

    public function storageTransferFinalize(): void {
        $this->requireRole('operator_yayasan');
        $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
        $taId = (int)($input['ta_id'] ?? 0);
        $direction = ($input['direction'] ?? 'to_cold') === 'to_hot' ? 'to_hot' : 'to_cold';
        $stats = $input['stats'] ?? [];
        $userId = Auth::id();

        $res = \App\Services\AcademicYearArchiveService::finalizeTransfer($taId, $direction, $userId, $stats);
        $this->json($res);
    }

    public function testNasConnectionAjax(): void {
        $this->requireRole('operator_yayasan');
        $test = \Core\Storage\StorageManager::testNasConnection();
        $this->json($test);
    }

    public function saveNasConfig(): void {
        $this->requireRole('operator_yayasan');
        
        $driver = trim($_POST['storage_cold_driver'] ?? 'local_path');
        $localPath = trim($_POST['storage_cold_local_path'] ?? '');
        $webdavUrl = trim($_POST['storage_cold_webdav_url'] ?? '');
        $webdavPath = trim($_POST['storage_cold_webdav_path'] ?? '');
        $webdavUser = trim($_POST['storage_cold_webdav_user'] ?? '');
        $webdavPass = trim($_POST['storage_cold_webdav_pass'] ?? '');
        $enabled = !empty($_POST['storage_cold_enabled']) ? 'true' : 'false';

        \Core\Setting::set('storage_cold_enabled', $enabled);
        \Core\Setting::set('storage_cold_driver', $driver);
        if ($localPath !== '') {
            \Core\Setting::set('storage_cold_local_path', $localPath);
        }
        \Core\Setting::set('storage_cold_webdav_url', $webdavUrl);
        \Core\Setting::set('storage_cold_webdav_path', $webdavPath);
        \Core\Setting::set('storage_cold_webdav_user', $webdavUser);
        if ($webdavPass !== '') {
            \Core\Setting::set('storage_cold_webdav_pass', $webdavPass);
        }
        if (isset($_POST['storage_cold_webdav_verify_ssl'])) {
            $verifySsl = !empty($_POST['storage_cold_webdav_verify_ssl']) ? 'true' : 'false';
            \Core\Setting::set('storage_cold_webdav_verify_ssl', $verifySsl);
        }

        \Core\Storage\StorageManager::reload();

        \Core\AuditLog::log('UPDATE_NAS_STORAGE_CONFIG', 'app_settings', 0, null, [
            'driver' => $driver,
            'enabled' => $enabled,
            'local_path' => $localPath
        ]);

        $this->setFlash('success', 'Konfigurasi Cold Storage NAS berhasil disimpan dan diperbarui.');
        $this->redirect(Auth::baseUrl() . '/master/academic-years');
    }

    public function downloadTaDbSnapshot(): void {
        $this->requireRole('operator_yayasan');
        $taId = (int)($_GET['id'] ?? 0);
        $ta = Database::fetch("SELECT * FROM academic_years WHERE id = ?", [$taId]);
        if (!$ta || empty($ta['archive_meta'])) {
            $this->setFlash('error', 'Snapshot database arsip tidak ditemukan.');
            $this->redirect(Auth::baseUrl() . '/master/academic-years');
            return;
        }

        $meta = json_decode($ta['archive_meta'], true);
        $relPath = $meta['db_snapshot'] ?? null;
        if (!$relPath) {
            $this->setFlash('error', 'Berkas snapshot belum tercatat untuk tahun ajaran ini.');
            $this->redirect(Auth::baseUrl() . '/master/academic-years');
            return;
        }

        $safeName = 'snapshot_ta_' . $taId . '_' . preg_replace('/[^a-zA-Z0-9]/', '_', $ta['name']) . '.sql';
        \Core\Storage\StorageManager::stream($relPath, $safeName, true);
    }

    // --- 3. PEGAWAI (GURU & KARYAWAN) & TURNOVER ---
    public function employees(): void {
        $this->requireRole(['operator_yayasan', 'operator_sekolah', 'direktur_pendidikan', 'hrd']);
        $unitFilter = (int)($_GET['unit_id'] ?? (Auth::hasRole('operator_sekolah') ? Auth::unitId() : 0));
        
        $sql = "SELECT e.*, u.name as unit_name, sup.nama as atasan_nama,
                       usr.id as account_user_id, usr.username, usr.is_active as user_is_active, usr.last_login_at,
                       GROUP_CONCAT(DISTINCT r.display_name ORDER BY ur.is_primary DESC, r.name ASC SEPARATOR ', ') as role_names,
                       GROUP_CONCAT(DISTINCT CONCAT(r.id, ':', r.name, ':', r.display_name) SEPARATOR '; ') as role_data
                FROM employees e 
                LEFT JOIN units u ON e.unit_id = u.id 
                LEFT JOIN employees sup ON e.atasan_langsung_id = sup.id 
                LEFT JOIN users usr ON e.user_id = usr.id 
                LEFT JOIN user_roles ur ON usr.id = ur.user_id 
                LEFT JOIN roles r ON ur.role_id = r.id 
                WHERE e.is_deleted = 0";
        $params = [];
        if ($unitFilter > 0) {
            $sql .= " AND e.unit_id = ?";
            $params[] = $unitFilter;
        } elseif ($unitFilter === -1) {
            $sql .= " AND (e.unit_id IS NULL OR e.unit_id = 0)";
        }
        $sql .= " GROUP BY e.id ORDER BY e.unit_id ASC, e.nama ASC";

        $employees = Database::fetchAll($sql, $params);
        $units = Database::fetchAll("SELECT * FROM units ORDER BY id ASC");
        $superiors = Database::fetchAll("SELECT id, nama, level_posisi FROM employees WHERE is_deleted = 0 ORDER BY nama ASC");
        $isYayasan = Auth::hasAnyRole(['operator_yayasan', 'direktur_pendidikan', 'deputi_pendidikan', 'pembina_yayasan']);
        if ($isYayasan) {
            // Operator Yayasan dapat meng-assign peran Direktur Pendidikan, Deputi Pendidikan, dsb.
            $roles = Database::fetchAll("SELECT * FROM roles WHERE name NOT IN ('operator_yayasan', 'pembina_yayasan') ORDER BY display_name ASC");
        } else {
            // Operator Sekolah tidak boleh meng-assign peran tingkat Yayasan/Direktur/Deputi
            $roles = Database::fetchAll("SELECT * FROM roles WHERE name NOT IN ('operator_yayasan', 'direktur_pendidikan', 'deputi_pendidikan', 'pembina_yayasan', 'operator_sekolah', 'direktur_pengadaan', 'direktur_sarpras', 'hrd') ORDER BY display_name ASC");
        }

        $pendingImport = $_SESSION['pending_employee_import'] ?? null;
        unset($_SESSION['pending_employee_import']);

        $this->view('master/employees', [
            'pageTitle'     => 'Data Master Guru, Karyawan & Akun Pengguna Yayasan',
            'employees'     => $employees,
            'units'         => $units,
            'superiors'     => $superiors,
            'roles'         => $roles,
            'unitFilter'    => $unitFilter,
            'pendingImport' => $pendingImport
        ]);
    }

    public function saveEmployee(): void {
        $this->requireRole('operator_yayasan');
        try {
            $id = (int)($_POST['id'] ?? 0);
            $nipy = trim($_POST['nipy'] ?? '');
            $nik = trim($_POST['nik'] ?? '');
            $nama = trim($_POST['nama'] ?? '');
            $gender = $_POST['gender'] ?? 'L';
            $tingkatPendidikan = trim($_POST['tingkat_pendidikan'] ?? 'S1');
            $birthplace = trim($_POST['birthplace'] ?? '');
            $birthdate = !empty($_POST['birthdate']) ? $_POST['birthdate'] : null;
            $tmt = !empty($_POST['tmt']) ? $_POST['tmt'] : date('Y-m-d');
            $levelPosisi = trim($_POST['level_posisi'] ?? 'Guru Mapel');
            $unitId = !empty($_POST['unit_id']) ? (int)$_POST['unit_id'] : null;
            $atasanId = !empty($_POST['atasan_langsung_id']) ? (int)$_POST['atasan_langsung_id'] : null;
            $noTelpAtasan = trim($_POST['no_telp_atasan'] ?? '');
            $contactPhone = trim($_POST['contact_phone'] ?? '');
            $email = trim($_POST['email'] ?? '');

            // Auto-generate username dari NIPY (huruf kecil) untuk menjamin keunikan akun tanpa duplikasi nama
            $generatedUsername = !empty($nipy) ? strtolower(trim($nipy)) : '';
            $username = $generatedUsername ?: trim($_POST['username'] ?? '');
            $password = trim($_POST['password'] ?? '');
            $userIsActive = isset($_POST['user_is_active']) ? (int)$_POST['user_is_active'] : 1;
            $selectedRoles = $_POST['roles'] ?? [];

            // Cegah Operator Sekolah meng-assign peran Direktur / Yayasan
            $isYayasanUser = Auth::hasAnyRole(['operator_yayasan', 'direktur_pendidikan', 'deputi_pendidikan', 'pembina_yayasan']);
            if (!$isYayasanUser && !empty($selectedRoles) && is_array($selectedRoles)) {
                $forbiddenRoles = ['direktur_pendidikan', 'deputi_pendidikan', 'pembina_yayasan', 'operator_yayasan', 'operator_sekolah', 'direktur_pengadaan', 'direktur_sarpras', 'hrd'];
                $filteredRoles = [];
                foreach ($selectedRoles as $rId) {
                    $r = Database::fetch("SELECT name FROM roles WHERE id = ?", [(int)$rId]);
                    if ($r && !in_array($r['name'], $forbiddenRoles, true)) {
                        $filteredRoles[] = (int)$rId;
                    }
                }
                $selectedRoles = $filteredRoles;
            }

            if ($id > 0) {
                $old = $this->assertUnitOwnership('employees', $id);
                $oldUnitId = (int)($old['unit_id'] ?? 0);

                // Validasi keunikan NIPY jika diubah
                if (!empty($nipy)) {
                    $checkNipy = Database::fetch("SELECT id, nama FROM employees WHERE nipy = ? AND id != ?", [$nipy, $id]);
                    if ($checkNipy) {
                        $this->setFlash('danger', "NIPY '{$nipy}' sudah digunakan oleh pegawai lain ({$checkNipy['nama']}).");
                        $this->redirect(Auth::baseUrl() . '/master/employees');
                        return;
                    }
                }

                // Deteksi jika unit sekolah dipindahkan secara manual oleh operator yayasan
                if ($oldUnitId > 0 && $oldUnitId !== $unitId) {
                    // Otomatis bersihkan jadwal supervisi, mapel pengampu, dan walas kelas di unit lama
                    $this->cleanupEmployeeFormerUnitData($id, $oldUnitId);

                    // Update unit_id akun user ke sekolah baru dan reset role unit lama jika role tidak dipilih ulang
                    $oldUserId = (int)($old['user_id'] ?? 0);
                    if ($oldUserId > 0 && empty($selectedRoles)) {
                        Database::execute("DELETE FROM user_roles WHERE user_id = ?", [$oldUserId]);
                    }

                    // Pindahkan draft AKFI jika unit baru adalah sekolah (unit_id > 0), atau hapus draft jika pindah ke kantor yayasan (unit_id = null)
                    if ($unitId !== null && $unitId > 0) {
                        Database::execute(
                            "UPDATE akfi_assessments SET unit_id = ? WHERE employee_id = ? AND status IN ('Draft', 'Diajukan')",
                            [$unitId, $id]
                        );
                    } else {
                        Database::execute(
                            "DELETE FROM akfi_assessments WHERE employee_id = ? AND status IN ('Draft', 'Diajukan')",
                            [$id]
                        );
                    }
                }

                Database::execute(
                    "UPDATE employees SET nipy = ?, nik = ?, nama = ?, gender = ?, tingkat_pendidikan = ?, birthplace = ?, birthdate = ?, tmt = ?, level_posisi = ?, unit_id = ?, atasan_langsung_id = ?, no_telp_atasan = ?, contact_phone = ?, email = ?, updated_at = NOW() WHERE id = ?",
                    [$nipy, $nik, $nama, $gender, $tingkatPendidikan, $birthplace, $birthdate, $tmt, $levelPosisi, $unitId, $atasanId, $noTelpAtasan, $contactPhone, $email, $id]
                );

                // Jika ada akun terkait atau username diisi
                $userId = (int)($old['user_id'] ?? 0);
                if ($userId > 0) {
                    // Update akun user yang sudah ada (username disinkronkan dengan NIPY)
                    if (!empty($username)) {
                        $uCheck = Database::fetch("SELECT id FROM users WHERE username = ? AND id != ?", [$username, $userId]);
                        if ($uCheck) {
                            $this->setFlash('warning', "Data pegawai diperbarui, namun username '{$username}' sudah dipakai akun lain.");
                            $this->redirect(Auth::baseUrl() . '/master/employees');
                            return;
                        }
                    }

                    $passSql = "";
                    $userParams = [$nama, $email ?: null, $contactPhone ?: null, $unitId, $userIsActive];
                    if (!empty($username)) {
                        $passSql .= ", username = ?";
                        $userParams[] = $username;
                    }
                    if (!empty($password)) {
                        $passSql .= ", password_hash = ?";
                        $userParams[] = password_hash($password, PASSWORD_DEFAULT);
                    }
                    $userParams[] = $userId;

                    Database::execute(
                        "UPDATE users SET full_name = ?, email = ?, phone = ?, unit_id = ?, is_active = ? {$passSql}, updated_at = NOW() WHERE id = ?",
                        $userParams
                    );

                    // Update roles jika ada yang dipilih
                    if (!empty($selectedRoles) && is_array($selectedRoles)) {
                        Database::execute("DELETE FROM user_roles WHERE user_id = ?", [$userId]);
                        foreach ($selectedRoles as $idx => $rId) {
                            $isPri = $idx === 0 ? 1 : 0;
                            Database::execute("INSERT IGNORE INTO user_roles (user_id, role_id, is_primary) VALUES (?, ?, ?)", [$userId, (int)$rId, $isPri]);
                        }
                    }
                } elseif (!empty($username)) {
                    // Pegawai belum punya akun, buatkan akun baru otomatis dari NIPY
                    $uCheck = Database::fetch("SELECT id FROM users WHERE username = ?", [$username]);
                    if ($uCheck) {
                        $this->setFlash('warning', "Pegawai diperbarui, namun username '{$username}' sudah digunakan.");
                        $this->redirect(Auth::baseUrl() . '/master/employees');
                        return;
                    }

                    $pwd = !empty($password) ? $password : 'password123';
                    $forceChange = ($pwd === 'password123') ? 1 : 0;
                    $passHash = password_hash($pwd, PASSWORD_DEFAULT);
                    Database::execute(
                        "INSERT INTO users (username, password_hash, full_name, email, phone, unit_id, is_active, force_change_password) 
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                        [$username, $passHash, $nama, $email ?: null, $contactPhone ?: null, $unitId, $userIsActive, $forceChange]
                    );
                    $newUserId = (int)Database::lastInsertId();
                    Database::execute("UPDATE employees SET user_id = ? WHERE id = ?", [$newUserId, $id]);

                    // Assign roles
                    if (!empty($selectedRoles) && is_array($selectedRoles)) {
                        foreach ($selectedRoles as $idx => $rId) {
                            $isPri = $idx === 0 ? 1 : 0;
                            Database::execute("INSERT IGNORE INTO user_roles (user_id, role_id, is_primary) VALUES (?, ?, ?)", [$newUserId, (int)$rId, $isPri]);
                        }
                    }
                }

                AuditLog::log('UPDATE_EMPLOYEE', 'employees', $id, $old, $_POST);
                $this->setFlash('success', 'Data pegawai dan akun login berhasil diperbarui.');
            } else {
                // Pegawai baru - periksa keunikan NIPY
                if (!empty($nipy)) {
                    $checkNipy = Database::fetch("SELECT id, user_id, nama, is_deleted FROM employees WHERE nipy = ?", [$nipy]);
                    if ($checkNipy) {
                        if ((int)$checkNipy['is_deleted'] === 0) {
                            $this->setFlash('danger', "NIPY '{$nipy}' sudah terdaftar untuk pegawai {$checkNipy['nama']}.");
                            $this->redirect(Auth::baseUrl() . '/master/employees');
                            return;
                        } else {
                            // Pulihkan (restore) dan perbarui pegawai yang sebelumnya dinonaktifkan
                            $resId = (int)$checkNipy['id'];
                            $resUserId = (int)($checkNipy['user_id'] ?? 0);

                            if ($resUserId > 0) {
                                $uCheck = Database::fetch("SELECT id FROM users WHERE username = ? AND id != ?", [$username, $resUserId]);
                                if ($uCheck) {
                                    $this->setFlash('danger', "Username auto-generated '{$username}' sudah digunakan akun lain.");
                                    $this->redirect(Auth::baseUrl() . '/master/employees');
                                    return;
                                }
                                $pwd = !empty($password) ? $password : 'password123';
                                $passHash = password_hash($pwd, PASSWORD_DEFAULT);
                                Database::execute(
                                    "UPDATE users SET username = ?, password_hash = ?, full_name = ?, email = ?, phone = ?, unit_id = ?, is_active = ?, updated_at = NOW() WHERE id = ?",
                                    [$username, $passHash, $nama, $email ?: null, $contactPhone ?: null, $unitId, $userIsActive, $resUserId]
                                );
                                $newUserId = $resUserId;
                            } elseif (!empty($username)) {
                                $uCheck = Database::fetch("SELECT id FROM users WHERE username = ?", [$username]);
                                if ($uCheck) {
                                    $this->setFlash('danger', "Username auto-generated '{$username}' sudah digunakan akun lain.");
                                    $this->redirect(Auth::baseUrl() . '/master/employees');
                                    return;
                                }
                                $pwd = !empty($password) ? $password : 'password123';
                                $forceChange = ($pwd === 'password123') ? 1 : 0;
                                $passHash = password_hash($pwd, PASSWORD_DEFAULT);
                                Database::execute(
                                    "INSERT INTO users (username, password_hash, full_name, email, phone, unit_id, is_active, force_change_password) 
                                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                                    [$username, $passHash, $nama, $email ?: null, $contactPhone ?: null, $unitId, $userIsActive, $forceChange]
                                );
                                $newUserId = (int)Database::lastInsertId();
                            } else {
                                $newUserId = null;
                            }

                            if ($newUserId > 0 && !empty($selectedRoles) && is_array($selectedRoles)) {
                                Database::execute("DELETE FROM user_roles WHERE user_id = ?", [$newUserId]);
                                foreach ($selectedRoles as $idx => $rId) {
                                    $isPri = $idx === 0 ? 1 : 0;
                                    Database::execute("INSERT IGNORE INTO user_roles (user_id, role_id, is_primary) VALUES (?, ?, ?)", [$newUserId, (int)$rId, $isPri]);
                                }
                            }

                            Database::execute(
                                "UPDATE employees SET user_id = ?, nipy = ?, nik = ?, nama = ?, gender = ?, tingkat_pendidikan = ?, birthplace = ?, birthdate = ?, tmt = ?, level_posisi = ?, unit_id = ?, atasan_langsung_id = ?, no_telp_atasan = ?, contact_phone = ?, email = ?, status = 'Aktif', is_deleted = 0, updated_at = NOW() WHERE id = ?",
                                [$newUserId, $nipy, $nik, $nama, $gender, $tingkatPendidikan, $birthplace, $birthdate, $tmt, $levelPosisi, $unitId, $atasanId, $noTelpAtasan, $contactPhone, $email, $resId]
                            );
                            AuditLog::log('RESTORE_EMPLOYEE', 'employees', $resId, null, $_POST);
                            $this->setFlash('success', 'Data pegawai berhasil dipulihkan kembali dan diperbarui.');
                            $this->redirect(Auth::baseUrl() . '/master/employees');
                            return;
                        }
                    }
                }

                // Pegawai baru - Akun login otomatis dibuat dari NIPY
                $newUserId = null;
                if (!empty($username)) {
                    $uCheck = Database::fetch("SELECT id FROM users WHERE username = ?", [$username]);
                    if ($uCheck) {
                        $this->setFlash('danger', "Username auto-generated '{$username}' sudah digunakan akun lain. Mohon periksa kembali NIPY.");
                        $this->redirect(Auth::baseUrl() . '/master/employees');
                        return;
                    }

                    $pwd = !empty($password) ? $password : 'password123';
                    $forceChange = ($pwd === 'password123') ? 1 : 0;
                    $passHash = password_hash($pwd, PASSWORD_DEFAULT);
                    Database::execute(
                        "INSERT INTO users (username, password_hash, full_name, email, phone, unit_id, is_active, force_change_password) 
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                        [$username, $passHash, $nama, $email ?: null, $contactPhone ?: null, $unitId, $userIsActive, $forceChange]
                    );
                    $newUserId = (int)Database::lastInsertId();

                    if (!empty($selectedRoles) && is_array($selectedRoles)) {
                        foreach ($selectedRoles as $idx => $rId) {
                            $isPri = $idx === 0 ? 1 : 0;
                            Database::execute("INSERT IGNORE INTO user_roles (user_id, role_id, is_primary) VALUES (?, ?, ?)", [$newUserId, (int)$rId, $isPri]);
                        }
                    }
                }

                Database::execute(
                    "INSERT INTO employees (user_id, nipy, nik, nama, gender, tingkat_pendidikan, birthplace, birthdate, tmt, level_posisi, unit_id, atasan_langsung_id, no_telp_atasan, contact_phone, email, status) 
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Aktif')",
                    [$newUserId, $nipy, $nik, $nama, $gender, $tingkatPendidikan, $birthplace, $birthdate, $tmt, $levelPosisi, $unitId, $atasanId, $noTelpAtasan, $contactPhone, $email]
                );
                $newId = Database::lastInsertId();
                AuditLog::log('CREATE_EMPLOYEE', 'employees', $newId, null, $_POST);
                $this->setFlash('success', 'Pegawai baru beserta akun auto-generated dari NIPY berhasil ditambahkan.');
            }
            $this->redirect(Auth::baseUrl() . '/master/employees');
        } catch (\Throwable $e) {
            error_log("Error saveEmployee: " . $e->getMessage());
            $this->setFlash('danger', 'Terjadi kesalahan sistem saat menyimpan data: ' . $e->getMessage());
            $this->redirect(Auth::baseUrl() . '/master/employees');
        }
    }

    public function deleteEmployee(): void {
        $this->requireRole('operator_yayasan');
        $id = (int)($_POST['id'] ?? 0);
        $old = Database::fetch("SELECT * FROM employees WHERE id = ?", [$id]);
        if ($old) {
            $userId = (int)($old['user_id'] ?? 0);

            // Bersihkan penugasan walas, jadwal supervisi, dan mapel
            $this->cleanupEmployeeFormerUnitData($id, null);

            // Periksa apakah pegawai memiliki riwayat aktivitas / penilaian
            $hasHistory = false;
            $historyTables = [
                'akfi_assessments' => 'employee_id',
                'employee_attendance' => 'employee_id',
                'supervisi_sessions' => 'teacher_id',
                'tahfidz_setoran_guru' => 'employee_id',
                'guru_berprestasi' => 'employee_id',
                'panitia_lomba_assignments' => 'teacher_id',
                'kegiatan_luar_kbm_participants' => 'employee_id'
            ];
            foreach ($historyTables as $tbl => $col) {
                try {
                    $chk = Database::fetch("SELECT COUNT(*) as c FROM `{$tbl}` WHERE `{$col}` = ?", [$id]);
                    if ($chk && (int)$chk['c'] > 0) {
                        $hasHistory = true;
                        break;
                    }
                } catch (\Throwable $e) {}
            }

            if (!$hasHistory) {
                // Pegawai baru tanpa histori transaksi/penilaian: hapus permanen agar tidak mengunci NIPY/akun
                Database::execute("DELETE FROM employees WHERE id = ?", [$id]);
                if ($userId > 0) {
                    Database::execute("DELETE FROM user_roles WHERE user_id = ?", [$userId]);
                    Database::execute("DELETE FROM users WHERE id = ?", [$userId]);
                }
                AuditLog::log('DELETE_EMPLOYEE', 'employees', $id, $old);
                $this->setFlash('success', 'Data pegawai berhasil dihapus permanen.');
            } else {
                // Pegawai memiliki riwayat AKFI / absensi: soft delete agar arsip tetap utuh
                Database::execute("UPDATE employees SET is_deleted = 1, status = 'Nonaktif' WHERE id = ?", [$id]);
                if ($userId > 0) {
                    Database::execute("UPDATE users SET is_active = 0 WHERE id = ?", [$userId]);
                    Database::execute("DELETE FROM user_roles WHERE user_id = ?", [$userId]);
                }
                AuditLog::log('SOFT_DELETE_EMPLOYEE', 'employees', $id, $old);
                $this->setFlash('success', 'Pegawai berhasil dinonaktifkan (arsip histori penilaian AKFI dipertahankan).');
            }
        }
        $this->redirect(Auth::baseUrl() . '/master/employees');
    }

    public function exportEmployees(): void {
        $this->requireRole(['operator_yayasan', 'operator_sekolah']);
        $unitFilter = (int)($_GET['unit_id'] ?? 0);
        $sql = "SELECT e.nipy, e.nik, e.nama, e.gender, e.tmt, e.level_posisi, u.name as unit_name, sup.nama as atasan_nama, e.contact_phone, e.email 
                FROM employees e 
                JOIN units u ON e.unit_id = u.id 
                LEFT JOIN employees sup ON e.atasan_langsung_id = sup.id 
                WHERE e.is_deleted = 0";
        $params = [];
        if ($unitFilter > 0) {
            $sql .= " AND e.unit_id = ?";
            $params[] = $unitFilter;
        }
        $sql .= " ORDER BY e.unit_id ASC, e.nama ASC";

        $rows = Database::fetchAll($sql, $params);
        $headers = ['NIPY', 'NIK', 'Nama Lengkap', 'JK', 'TMT', 'Level/Posisi', 'Unit Tugas', 'Atasan Langsung', 'No. HP', 'Email'];
        ExportHelper::excel('Data_Pegawai_AlKahfi', $headers, $rows, 'DAFTAR GURU & KARYAWAN YAYASAN ISLAM AL KAHFI BATAM');
    }

    public function templateEmployees(): void {
        $this->requireRole(['operator_yayasan', 'operator_sekolah']);
        $isYayasan = Auth::hasRole('operator_yayasan');
        
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Template Pegawai');

        // Headers
        $headers = [
            'A1' => 'No',
            'B1' => 'Nama Lengkap *',
            'C1' => 'NIPY',
            'D1' => 'NIK (KTP)',
            'E1' => 'Jenis Kelamin (L/P) *',
            'F1' => 'Unit Satuan Tugas',
            'G1' => 'Tingkat Pendidikan',
            'H1' => 'TMT (YYYY-MM-DD)',
            'I1' => 'Peran Sistem (Role) *',
            'J1' => 'Username Login',
            'K1' => 'Password Awal',
            'L1' => 'No. WhatsApp / HP',
            'M1' => 'Email'
        ];

        foreach ($headers as $cell => $text) {
            $sheet->setCellValue($cell, $text);
        }

        // Style Headers
        $sheet->getStyle('A1:M1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
            'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E3A8A']],
            'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER, 'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER],
            'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN]]
        ]);
        $sheet->getRowDimension(1)->setRowHeight(30);

        // Fetch valid roles
        $excludedRoles = ['direktur_pendidikan', 'pembina_yayasan', 'siswa', 'orang_tua', 'tutor_siswa', 'tutor_sebaya', 'panitia_lomba'];
        if (!$isYayasan) {
            $excludedRoles[] = 'operator_yayasan';
            $excludedRoles[] = 'deputi_pendidikan';
            $excludedRoles[] = 'operator_sekolah';
            $excludedRoles[] = 'direktur_pengadaan';
            $excludedRoles[] = 'direktur_sarpras';
            $excludedRoles[] = 'hrd';
        } else {
            $excludedRoles[] = 'operator_yayasan';
        }

        $placeholders = implode(',', array_fill(0, count($excludedRoles), '?'));
        $roles = Database::fetchAll("SELECT id, name, display_name FROM roles WHERE name NOT IN ($placeholders) ORDER BY display_name ASC", $excludedRoles);

        // Hidden Reference Sheet for Roles
        $refRoles = $spreadsheet->createSheet();
        $refRoles->setTitle('_RefRoles');
        foreach ($roles as $idx => $r) {
            $rowNum = $idx + 1;
            $refRoles->setCellValue("A{$rowNum}", $r['display_name']);
        }
        $refRoles->setSheetState(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet::SHEETSTATE_HIDDEN);

        // Fetch units for dropdown
        $units = Database::fetchAll("SELECT id, name, code FROM units ORDER BY id ASC");
        $refUnits = $spreadsheet->createSheet();
        $refUnits->setTitle('_RefUnits');
        $refUnits->setCellValue("A1", "Kantor Yayasan (Lintas Unit)");
        $uRow = 2;
        foreach ($units as $u) {
            $refUnits->setCellValue("A{$uRow}", $u['name'] . ' (' . $u['code'] . ')');
            $uRow++;
        }
        $refUnits->setSheetState(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet::SHEETSTATE_HIDDEN);

        // Dropdown Validation: Gender (Column E)
        $valGender = $sheet->getDataValidation('E2:E500');
        $valGender->setType(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::TYPE_LIST);
        $valGender->setErrorStyle(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::STYLE_STOP);
        $valGender->setAllowBlank(false);
        $valGender->setShowDropDown(true);
        $valGender->setShowErrorMessage(true);
        $valGender->setErrorTitle('Jenis Kelamin Tidak Valid');
        $valGender->setError('Nilai yang dimasukkan/dicopas tidak valid. Pilih L (Laki-laki) atau P (Perempuan) dari dropdown.');
        $valGender->setFormula1('"L,P"');

        // Dropdown Validation: Unit Satuan Tugas (Column F)
        $unitCount = max(1, count($units) + 1);
        $valUnit = $sheet->getDataValidation('F2:F500');
        $valUnit->setType(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::TYPE_LIST);
        $valUnit->setErrorStyle(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::STYLE_STOP);
        $valUnit->setAllowBlank(true);
        $valUnit->setShowDropDown(true);
        $valUnit->setShowErrorMessage(true);
        $valUnit->setErrorTitle('Unit Tidak Valid');
        $valUnit->setError('Nilai unit yang dimasukkan/dicopas tidak valid. Pilih salah satu unit dari daftar dropdown atau kosongkan.');
        $valUnit->setFormula1("_RefUnits!\$A\$1:\$A\${$unitCount}");

        // Dropdown Validation: Tingkat Pendidikan (Column G)
        $valEdu = $sheet->getDataValidation('G2:G500');
        $valEdu->setType(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::TYPE_LIST);
        $valEdu->setErrorStyle(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::STYLE_STOP);
        $valEdu->setAllowBlank(true);
        $valEdu->setShowDropDown(true);
        $valEdu->setShowErrorMessage(true);
        $valEdu->setErrorTitle('Pendidikan Tidak Valid');
        $valEdu->setError('Pilih tingkat pendidikan dari daftar dropdown (S1, S2, S3, D3, SMA/SMK).');
        $valEdu->setFormula1('"S1,S2,S3,D3,SMA/SMK"');

        // Dropdown Validation: Role (Column I)
        $roleCount = count($roles);
        if ($roleCount > 0) {
            $valRole = $sheet->getDataValidation('I2:I500');
            $valRole->setType(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::TYPE_LIST);
            $valRole->setErrorStyle(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::STYLE_STOP);
            $valRole->setAllowBlank(false);
            $valRole->setShowDropDown(true);
            $valRole->setShowErrorMessage(true);
            $valRole->setErrorTitle('Peran Sistem Tidak Valid');
            $valRole->setError('Nilai peran yang dicopas/dimasukkan tidak ada di daftar. Wajib memilih peran resmi dari daftar dropdown.');
            $valRole->setFormula1("_RefRoles!\$A\$1:\$A\${$roleCount}");
        }

        // Sample Rows
        $sampleUnit = !empty($units) ? ($units[0]['name'] . ' (' . $units[0]['code'] . ')') : 'Kantor Yayasan (Lintas Unit)';
        $sampleRole1 = $roles[0]['display_name'] ?? 'Guru Mapel Umum';
        $sampleRole2 = isset($roles[1]) ? $roles[1]['display_name'] : $sampleRole1;

        $sheet->setCellValue('A2', 1);
        $sheet->setCellValue('B2', 'Ahmad Fauzi, S.Pd');
        $sheet->setCellValue('C2', 'YAY-2024001');
        $sheet->setCellValue('D2', '2171010101010001');
        $sheet->setCellValue('E2', 'L');
        $sheet->setCellValue('F2', $sampleUnit);
        $sheet->setCellValue('G2', 'S1');
        $sheet->setCellValue('H2', '2022-07-01');
        $sheet->setCellValue('I2', $sampleRole1);
        $sheet->setCellValue('J2', 'ahmad.fauzi');
        $sheet->setCellValue('K2', 'password123');
        $sheet->setCellValue('L2', '081234567890');
        $sheet->setCellValue('M2', 'fauzi@alkahfi.sch.id');

        $sheet->setCellValue('A3', 2);
        $sheet->setCellValue('B3', 'Siti Rahmah, S.Pd');
        $sheet->setCellValue('C3', 'YAY-2024002');
        $sheet->setCellValue('D3', '2171010101010002');
        $sheet->setCellValue('E3', 'P');
        $sheet->setCellValue('F3', $sampleUnit);
        $sheet->setCellValue('G3', 'S1');
        $sheet->setCellValue('H3', '2023-01-15');
        $sheet->setCellValue('I3', $sampleRole2);
        $sheet->setCellValue('J3', 'siti.rahmah');
        $sheet->setCellValue('K3', 'password123');
        $sheet->setCellValue('L3', '081298765432');
        $sheet->setCellValue('M3', 'siti@alkahfi.sch.id');

        foreach (range('A', 'M') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $spreadsheet->setActiveSheetIndex(0);

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="Template_Import_Pegawai_AlKahfi.xlsx"');
        header('Cache-Control: max-age=0');
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }

    public function importEmployees(): void {
        $this->requireRole(['operator_yayasan', 'operator_sekolah']);
        $isYayasan = Auth::hasRole('operator_yayasan');

        $redirectUrl = Auth::baseUrl() . ($isYayasan ? '/master/employees' : '/users/school-accounts');

        if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            $this->setFlash('danger', 'Berkas Excel tidak valid atau gagal diunggah.');
            $this->redirect($redirectUrl);
            return;
        }

        $tmpFile = $_FILES['file']['tmp_name'];
        $ext = strtolower(pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['xlsx', 'xls'])) {
            $this->setFlash('danger', 'Hanya berkas Excel dengan ekstensi .xlsx atau .xls yang diperbolehkan.');
            $this->redirect($redirectUrl);
            return;
        }

        // Default Unit dari Modal (jika dipilih)
        $defaultModalUnitId = 0;
        if ($isYayasan) {
            $defaultModalUnitId = (int)($_POST['unit_id'] ?? 0);
            if ($defaultModalUnitId < 0) {
                $defaultModalUnitId = null; // Kantor Yayasan
            }
        } else {
            $defaultModalUnitId = Auth::unitId();
        }

        // Cache all active units for flexible matching
        $allUnits = Database::fetchAll("SELECT id, name, code FROM units");
        $unitById = [];
        $unitByCode = [];
        $unitByName = [];
        foreach ($allUnits as $u) {
            $uId = (int)$u['id'];
            $unitById[$uId] = $u;
            $unitByCode[strtolower(trim($u['code']))] = $u;
            $unitByName[strtolower(trim($u['name']))] = $u;
        }

        // Cache all roles and prepare normalized mapping & aliases
        $rolesRaw = Database::fetchAll("SELECT id, name, display_name FROM roles");
        $roleMap = [];
        $roleById = [];
        $fallbackRoleId = null;
        foreach ($rolesRaw as $r) {
            $rId = (int)$r['id'];
            $roleById[$rId] = $r;
            $normName = strtolower(trim($r['name']));
            $normDisp = strtolower(trim($r['display_name']));
            $roleMap[$normName] = $rId;
            $roleMap[$normDisp] = $rId;
            if ($normName === 'guru_mapel') {
                $fallbackRoleId = $rId;
            }
        }
        if (!$fallbackRoleId && !empty($rolesRaw)) {
            $fallbackRoleId = (int)$rolesRaw[0]['id'];
        }

        $roleAliases = [
            'guru' => $fallbackRoleId,
            'guru mapel' => $fallbackRoleId,
            'guru mapel umum' => $fallbackRoleId,
            'guru mata pelajaran' => $fallbackRoleId,
            'guru wali kelas' => $roleMap['walas'] ?? $fallbackRoleId,
            'wali kelas' => $roleMap['walas'] ?? $fallbackRoleId,
            'walas' => $roleMap['walas'] ?? $fallbackRoleId,
            'guru tahfidz' => $roleMap['guru_tahfidz'] ?? $fallbackRoleId,
            'tahfidz' => $roleMap['guru_tahfidz'] ?? $fallbackRoleId,
            'guru diniyah' => $roleMap['guru_diniyah'] ?? $fallbackRoleId,
            'diniyah' => $roleMap['guru_diniyah'] ?? $fallbackRoleId,
            'guru tk/kb' => $roleMap['guru_tk'] ?? ($roleMap['guru_mapel_kbtk'] ?? $fallbackRoleId),
            'guru tk' => $roleMap['guru_tk'] ?? ($roleMap['guru_mapel_kbtk'] ?? $fallbackRoleId),
            'guru kb' => $roleMap['guru_tk'] ?? ($roleMap['guru_mapel_kbtk'] ?? $fallbackRoleId),
            'guru kbtk' => $roleMap['guru_tk'] ?? ($roleMap['guru_mapel_kbtk'] ?? $fallbackRoleId),
            'guru kb/tk' => $roleMap['guru_tk'] ?? ($roleMap['guru_mapel_kbtk'] ?? $fallbackRoleId),
            'guru kelas tk' => $roleMap['guru_tk'] ?? ($roleMap['guru_mapel_kbtk'] ?? $fallbackRoleId),
            'guru kelas kb' => $roleMap['guru_tk'] ?? ($roleMap['guru_mapel_kbtk'] ?? $fallbackRoleId),
            'guru mapel kb/tk' => $roleMap['guru_mapel_kbtk'] ?? ($roleMap['guru_tk'] ?? $fallbackRoleId),
            'guru mapel kbtk' => $roleMap['guru_mapel_kbtk'] ?? ($roleMap['guru_tk'] ?? $fallbackRoleId),
            'kepala sekolah' => $roleMap['kepala_sekolah'] ?? $fallbackRoleId,
            'kepsek' => $roleMap['kepala_sekolah'] ?? $fallbackRoleId,
            'tata usaha' => $roleMap['tata_usaha'] ?? $fallbackRoleId,
            'tu' => $roleMap['tata_usaha'] ?? $fallbackRoleId,
            'staf tu' => $roleMap['tata_usaha'] ?? $fallbackRoleId,
            'staff tu' => $roleMap['tata_usaha'] ?? $fallbackRoleId,
            'operator sekolah' => $roleMap['operator_sekolah'] ?? $fallbackRoleId,
            'operator' => $roleMap['operator_sekolah'] ?? $fallbackRoleId,
            'ops' => $roleMap['operator_sekolah'] ?? $fallbackRoleId,
            'security' => $roleMap['security'] ?? $fallbackRoleId,
            'satpam' => $roleMap['security'] ?? $fallbackRoleId,
            'cleaning service' => $roleMap['cleaning_service'] ?? $fallbackRoleId,
            'cs' => $roleMap['cleaning_service'] ?? $fallbackRoleId,
            'kebersihan' => $roleMap['cleaning_service'] ?? $fallbackRoleId,
            'sarpras' => $roleMap['sarpras'] ?? $fallbackRoleId,
            'direktur pengadaan' => $roleMap['direktur_pengadaan'] ?? null,
            'direktur sarpras' => $roleMap['direktur_sarpras'] ?? null,
            'hrd' => $roleMap['hrd'] ?? null,
            'hrd yayasan' => $roleMap['hrd'] ?? null,
        ];

        try {
            $spreadsheet = IOFactory::load($tmpFile);
            $sheet = $spreadsheet->getActiveSheet();
            $highestRow = $sheet->getHighestRow();
            $highestColumn = $sheet->getHighestColumn();
            $highestColIndex = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($highestColumn);
        } catch (\Throwable $e) {
            $this->setFlash('danger', 'Gagal membaca berkas Excel: ' . $e->getMessage());
            $this->redirect($redirectUrl);
            return;
        }

        if ($highestRow < 2) {
            $this->setFlash('warning', 'Berkas Excel tidak memiliki baris data pegawai untuk diimpor.');
            $this->redirect($redirectUrl);
            return;
        }

        // Dynamic Header Mapping
        $colMap = [];
        for ($col = 1; $col <= $highestColIndex; $col++) {
            $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col);
            $headerText = strtolower(trim((string)$sheet->getCell("{$colLetter}1")->getValue()));
            if (empty($headerText)) continue;

            if (strpos($headerText, 'nama') !== false) {
                $colMap['nama'] = $colLetter;
            } elseif (strpos($headerText, 'nipy') !== false) {
                $colMap['nipy'] = $colLetter;
            } elseif (strpos($headerText, 'nik') !== false) {
                $colMap['nik'] = $colLetter;
            } elseif (strpos($headerText, 'kelamin') !== false || strpos($headerText, 'gender') !== false || $headerText === 'jk') {
                $colMap['gender'] = $colLetter;
            } elseif (strpos($headerText, 'unit') !== false || strpos($headerText, 'satuan') !== false || strpos($headerText, 'sekolah') !== false) {
                $colMap['unit'] = $colLetter;
            } elseif (strpos($headerText, 'posisi') !== false || strpos($headerText, 'jabatan') !== false) {
                $colMap['posisi'] = $colLetter;
            } elseif (strpos($headerText, 'pendidikan') !== false || strpos($headerText, 'tingkat') !== false) {
                $colMap['pendidikan'] = $colLetter;
            } elseif (strpos($headerText, 'tmt') !== false || strpos($headerText, 'mulai') !== false) {
                $colMap['tmt'] = $colLetter;
            } elseif (strpos($headerText, 'peran') !== false || strpos($headerText, 'role') !== false) {
                $colMap['role'] = $colLetter;
            } elseif (strpos($headerText, 'username') !== false || strpos($headerText, 'akun') !== false) {
                $colMap['username'] = $colLetter;
            } elseif (strpos($headerText, 'password') !== false || strpos($headerText, 'sandi') !== false) {
                $colMap['password'] = $colLetter;
            } elseif (strpos($headerText, 'wa') !== false || strpos($headerText, 'hp') !== false || strpos($headerText, 'telp') !== false || strpos($headerText, 'kontak') !== false) {
                $colMap['phone'] = $colLetter;
            } elseif (strpos($headerText, 'email') !== false || strpos($headerText, 'surel') !== false) {
                $colMap['email'] = $colLetter;
            }
        }

        // Fallbacks if not scanned:
        $hasPosisiInHeader = isset($colMap['posisi']);
        $colNama       = $colMap['nama'] ?? 'B';
        $colNipy       = $colMap['nipy'] ?? 'C';
        $colNik        = $colMap['nik'] ?? 'D';
        $colGender     = $colMap['gender'] ?? 'E';
        $colUnit       = $colMap['unit'] ?? 'F';
        $colPosisi     = $colMap['posisi'] ?? null;
        $colPendidikan = $colMap['pendidikan'] ?? ($hasPosisiInHeader ? 'H' : 'G');
        $colTmt        = $colMap['tmt'] ?? ($hasPosisiInHeader ? 'I' : 'H');
        $colRole       = $colMap['role'] ?? ($hasPosisiInHeader ? 'J' : 'I');
        $colUsername   = $colMap['username'] ?? ($hasPosisiInHeader ? 'K' : 'J');
        $colPassword   = $colMap['password'] ?? ($hasPosisiInHeader ? 'L' : 'K');
        $colPhone      = $colMap['phone'] ?? ($hasPosisiInHeader ? 'M' : 'L');
        $colEmail      = $colMap['email'] ?? ($hasPosisiInHeader ? 'N' : 'M');

        $imported = 0;
        $skipped = 0;
        $errors = [];

        for ($row = 2; $row <= $highestRow; $row++) {
            $namaCell = $sheet->getCell("{$colNama}{$row}");
            $nama = trim((string)$namaCell->getValue());
            if (empty($nama)) continue;

            $nipy = $colNipy ? trim((string)$sheet->getCell("{$colNipy}{$row}")->getValue()) : '';
            $nik  = $colNik ? trim((string)$sheet->getCell("{$colNik}{$row}")->getValue()) : '';
            
            // Gender - Validasi tegas untuk copas tidak valid
            $genderRaw = $colGender ? strtoupper(trim((string)$sheet->getCell("{$colGender}{$row}")->getValue())) : '';
            if (empty($genderRaw)) {
                $skipped++;
                $errors[] = "Baris {$row} ({$nama}): Kolom Jenis Kelamin wajib diisi dari pilihan dropdown (L atau P).";
                continue;
            }
            if (!in_array($genderRaw, ['L', 'P', 'LAKI-LAKI', 'PEREMPUAN'], true)) {
                $skipped++;
                $errors[] = "Baris {$row} ({$nama}): Jenis Kelamin '{$genderRaw}' tidak valid (pilihan dropdown: L atau P).";
                continue;
            }
            $gender = (str_starts_with($genderRaw, 'P')) ? 'P' : 'L';

            // Unit resolution - Validasi tegas jika dicopas unit yang tidak ada di daftar
            $targetUnitId = null;
            $uCode = 'YAY';

            if ($colUnit) {
                $unitVal = trim((string)$sheet->getCell("{$colUnit}{$row}")->getValue());
                $unitNorm = strtolower($unitVal);
                
                if (!empty($unitNorm) && !in_array($unitNorm, ['-', '0', 'yayasan', 'kantor yayasan', 'lintas unit', 'pusat', 'kantor yayasan (lintas unit)'])) {
                    // Check by code
                    if (isset($unitByCode[$unitNorm])) {
                        $targetUnitId = $unitByCode[$unitNorm]['id'];
                        $uCode = $unitByCode[$unitNorm]['code'];
                    } elseif (isset($unitByName[$unitNorm])) {
                        $targetUnitId = $unitByName[$unitNorm]['id'];
                        $uCode = $unitByName[$unitNorm]['code'];
                    } elseif (is_numeric($unitVal) && isset($unitById[(int)$unitVal])) {
                        $targetUnitId = (int)$unitVal;
                        $uCode = $unitById[$targetUnitId]['code'];
                    } else {
                        // Partial search in unit names
                        foreach ($allUnits as $u) {
                            if (stripos($u['name'], $unitVal) !== false || stripos($unitVal, $u['name']) !== false || stripos($unitVal, $u['code']) !== false) {
                                $targetUnitId = $u['id'];
                                $uCode = $u['code'];
                                break;
                            }
                        }
                    }

                    if ($targetUnitId === null) {
                        $skipped++;
                        $errors[] = "Baris {$row} ({$nama}): Unit Satuan '{$unitVal}' tidak valid / tidak ada dalam daftar dropdown unit.";
                        continue;
                    }
                }
            }

            // Fallback to default modal unit if not resolved from Excel
            if ($targetUnitId === null && $defaultModalUnitId && isset($unitById[$defaultModalUnitId])) {
                $targetUnitId = $defaultModalUnitId;
                $uCode = $unitById[$defaultModalUnitId]['code'];
            }

            // Tingkat Pendidikan - Validasi tegas untuk copas tidak valid
            $pendidikanRaw = $colPendidikan ? trim((string)$sheet->getCell("{$colPendidikan}{$row}")->getValue()) : '';
            $pendidikan = strtoupper($pendidikanRaw);
            $validEdu = ['S1', 'S2', 'S3', 'D3', 'D1', 'D2', 'D4', 'SMA/SMK', 'SMA', 'SMK', 'SMP', 'SD', 'MA', 'MTS'];
            if (!empty($pendidikan) && !in_array($pendidikan, $validEdu, true)) {
                $skipped++;
                $errors[] = "Baris {$row} ({$nama}): Tingkat Pendidikan '{$pendidikanRaw}' tidak valid (pilihan dropdown: S1, S2, S3, D3, SMA/SMK).";
                continue;
            }
            if (empty($pendidikan)) $pendidikan = 'S1';

            // TMT (Tanggal Mulai Tugas)
            $tmt = date('Y-m-d');
            if ($colTmt) {
                $tmtCell = $sheet->getCell("{$colTmt}{$row}");
                $tmtVal = $tmtCell->getValue();
                if (!empty($tmtVal)) {
                    if (is_numeric($tmtVal) && $tmtVal > 25000 && $tmtVal < 60000) {
                        try {
                            $tmt = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($tmtVal)->format('Y-m-d');
                        } catch (\Throwable $e) {
                            $tmt = date('Y-m-d');
                        }
                    } else {
                        $tmtStr = trim((string)$tmtVal);
                        if (preg_match('/^(\d{4})[-\/](\d{1,2})[-\/](\d{1,2})$/', $tmtStr, $m)) {
                            $tmt = sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]);
                        } elseif (preg_match('/^(\d{1,2})[-\/](\d{1,2})[-\/](\d{4})$/', $tmtStr, $m)) {
                            $tmt = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
                        }
                    }
                }
            }

            // Peran Sistem (Role) - Validasi tegas: wajib dropdown, tolak copas asing
            $roleRaw = $colRole ? trim((string)$sheet->getCell("{$colRole}{$row}")->getValue()) : '';
            $roleText = strtolower($roleRaw);
            if (empty($roleText)) {
                $skipped++;
                $errors[] = "Baris {$row} ({$nama}): Kolom Peran Sistem (Role) wajib diisi dari pilihan dropdown.";
                continue;
            }

            $roleId = $roleAliases[$roleText] ?? ($roleMap[$roleText] ?? null);
            if (!$roleId) {
                $skipped++;
                $errors[] = "Baris {$row} ({$nama}): Peran '{$roleRaw}' tidak valid / tidak ada dalam daftar dropdown pilihan peran sistem.";
                continue;
            }

            // Larang Operator Sekolah meng-assign peran yayasan/direktur melalui import
            if (!$isYayasan) {
                $checkRoleName = $roleById[$roleId]['name'] ?? '';
                if (in_array($checkRoleName, ['operator_yayasan', 'direktur_pendidikan', 'deputi_pendidikan', 'pembina_yayasan', 'direktur_pengadaan', 'direktur_sarpras', 'hrd'], true)) {
                    $skipped++;
                    $errors[] = "Baris {$row} ({$nama}): Operator Sekolah tidak diizinkan menetapkan peran '{$roleRaw}'. Hak menetapkan peran Direktur/HRD/Yayasan hanya dimiliki oleh Operator Yayasan.";
                    continue;
                }
            }

            // Tentukan level_posisi secara otomatis dan konsisten dari Peran Sistem resmi
            $roleObj = Database::fetch("SELECT display_name FROM roles WHERE id = ?", [$roleId]);
            $defaultPosisi = $roleObj['display_name'] ?? 'Guru Mapel Umum';

            $posisi = '';
            if ($colPosisi) {
                $posisi = trim((string)$sheet->getCell("{$colPosisi}{$row}")->getValue());
            }
            if (empty($posisi)) {
                $posisi = $defaultPosisi;
            }

            // NIPY Check / Generation
            $isRestore = false;
            $existingEmpId = null;
            $existingEmpUserId = null;

            if (!empty($nipy)) {
                $checkNipy = Database::fetch("SELECT id, user_id, nama, is_deleted FROM employees WHERE nipy = ?", [$nipy]);
                if ($checkNipy) {
                    if ((int)$checkNipy['is_deleted'] === 0) {
                        $skipped++;
                        $errors[] = "Baris {$row} ({$nama}): NIPY '{$nipy}' sudah terdaftar untuk {$checkNipy['nama']}.";
                        continue;
                    } else {
                        // Soft-deleted employee: restore & update
                        $isRestore = true;
                        $existingEmpId = (int)$checkNipy['id'];
                        $existingEmpUserId = (int)($checkNipy['user_id'] ?? 0);
                    }
                }
            } else {
                // Generate Unique NIPY
                do {
                    $genNipy = $uCode . '-' . date('y') . rand(1000, 9999);
                    $exists = Database::fetch("SELECT id FROM employees WHERE nipy = ?", [$genNipy]);
                } while ($exists);
                $nipy = $genNipy;
            }

            // Username Login
            $username = $colUsername ? trim((string)$sheet->getCell("{$colUsername}{$row}")->getValue()) : '';
            if (empty($username)) {
                // Auto create from clean NIPY or name
                $cleanNipy = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $nipy));
                if (!empty($cleanNipy)) {
                    $username = $cleanNipy;
                } else {
                    $username = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', substr($nama, 0, 8))) . '.' . strtolower($uCode);
                }
            } else {
                $username = strtolower(preg_replace('/[^a-zA-Z0-9._-]/', '', $username));
            }

            // Check username uniqueness
            $uCheck = Database::fetch("SELECT id FROM users WHERE username = ?", [$username]);
            if ($uCheck) {
                // If restore and username belongs to this employee's user, keep it
                if ($isRestore && $existingEmpUserId > 0 && (int)$uCheck['id'] === $existingEmpUserId) {
                    // Valid, reuse same user
                } else {
                    $foundUnique = false;
                    for ($suffix = 2; $suffix <= 20; $suffix++) {
                        $candidate = $username . $suffix;
                        $candCheck = Database::fetch("SELECT id FROM users WHERE username = ?", [$candidate]);
                        if (!$candCheck || ($isRestore && $existingEmpUserId > 0 && (int)$candCheck['id'] === $existingEmpUserId)) {
                            $username = $candidate;
                            $foundUnique = true;
                            break;
                        }
                    }
                    if (!$foundUnique) {
                        $skipped++;
                        $errors[] = "Baris {$row} ({$nama}): Username '{$username}' sudah digunakan.";
                        continue;
                    }
                }
            }

            // Password
            $password = $colPassword ? trim((string)$sheet->getCell("{$colPassword}{$row}")->getValue()) : '';
            if (empty($password)) $password = 'password123';

            // Phone & Email
            $phone = $colPhone ? trim((string)$sheet->getCell("{$colPhone}{$row}")->getValue()) : '';
            $email = $colEmail ? trim((string)$sheet->getCell("{$colEmail}{$row}")->getValue()) : '';

            // Execute Transaction per row
            Database::beginTransaction();
            try {
                $passHash = password_hash($password, PASSWORD_DEFAULT);
                $finalUserId = null;

                if ($isRestore && $existingEmpUserId > 0) {
                    $finalUserId = $existingEmpUserId;
                    $forceChange = ($password === 'password123') ? 1 : 0;
                    Database::execute(
                        "UPDATE users SET username = ?, password_hash = ?, full_name = ?, email = ?, phone = ?, unit_id = ?, is_active = 1, force_change_password = ?, updated_at = NOW() WHERE id = ?",
                        [$username, $passHash, $nama, $email ?: null, $phone ?: null, $targetUnitId, $forceChange, $finalUserId]
                    );
                } else {
                    $forceChange = ($password === 'password123') ? 1 : 0;
                    Database::execute(
                        "INSERT INTO users (username, password_hash, full_name, email, phone, unit_id, is_active, force_change_password)
                         VALUES (?, ?, ?, ?, ?, ?, 1, ?)",
                        [$username, $passHash, $nama, $email ?: null, $phone ?: null, $targetUnitId, $forceChange]
                    );
                    $finalUserId = (int)Database::lastInsertId();
                }

                Database::execute("DELETE FROM user_roles WHERE user_id = ?", [$finalUserId]);
                Database::execute("INSERT IGNORE INTO user_roles (user_id, role_id, is_primary) VALUES (?, ?, 1)", [$finalUserId, $roleId]);

                if ($isRestore && $existingEmpId > 0) {
                    Database::execute(
                        "UPDATE employees SET user_id = ?, nipy = ?, nik = ?, nama = ?, gender = ?, tingkat_pendidikan = ?, tmt = ?, level_posisi = ?, unit_id = ?, contact_phone = ?, email = ?, status = 'Aktif', is_deleted = 0, updated_at = NOW() WHERE id = ?",
                        [$finalUserId, $nipy, $nik ?: null, $nama, $gender, $pendidikan, $tmt, $posisi, $targetUnitId, $phone ?: null, $email ?: null, $existingEmpId]
                    );
                    $newEmpId = $existingEmpId;
                    AuditLog::log('RESTORE_IMPORT_EMPLOYEE', 'employees', $newEmpId, null, [
                        'username' => $username, 'unit_id' => $targetUnitId, 'role_id' => $roleId, 'nipy' => $nipy
                    ]);
                } else {
                    Database::execute(
                        "INSERT INTO employees (user_id, nipy, nik, nama, gender, tingkat_pendidikan, tmt, level_posisi, unit_id, contact_phone, email, status)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Aktif')",
                        [$finalUserId, $nipy, $nik ?: null, $nama, $gender, $pendidikan, $tmt, $posisi, $targetUnitId, $phone ?: null, $email ?: null]
                    );
                    $newEmpId = Database::lastInsertId();
                    AuditLog::log('IMPORT_EMPLOYEE', 'employees', $newEmpId, null, [
                        'username' => $username, 'unit_id' => $targetUnitId, 'role_id' => $roleId, 'nipy' => $nipy
                    ]);
                }

                Database::commit();
                $imported++;
            } catch (\Throwable $e) {
                Database::rollBack();
                $skipped++;
                $errors[] = "Baris {$row} ({$nama}): " . $e->getMessage();
            }
        }

        if ($imported > 0) {
            $msg = "Berhasil mengimpor {$imported} data pegawai dan akun login baru.";
            if ($skipped > 0) {
                $msg .= " ({$skipped} baris dilewati).";
            }
            $this->setFlash('success', $msg);
        } else {
            $errMsg = !empty($errors) ? (' ' . implode(' ', array_slice($errors, 0, 3))) : '';
            $this->setFlash('warning', 'Tidak ada data pegawai yang berhasil diimpor.' . $errMsg);
        }

        $this->redirect($redirectUrl);
    }

    // --- VERIFIKASI PRA-IMPOR GURU & KARYAWAN (PREVIEW & ROW FILTER/DELETE) ---
    public function verifyImportEmployees(): void {
        $this->requireRole(['operator_sekolah', 'operator_yayasan']);
        $isYayasan = Auth::hasRole('operator_yayasan');
        $redirectUrl = Auth::baseUrl() . ($isYayasan ? '/master/employees' : '/users/school-accounts');

        $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') 
            || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

        if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            $msg = 'Berkas Excel tidak valid atau gagal diunggah.';
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'message' => $msg]);
            } else {
                $this->setFlash('danger', $msg);
                $this->redirect($redirectUrl);
            }
            return;
        }

        $tmpFile = $_FILES['file']['tmp_name'];
        $ext = strtolower(pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['xlsx', 'xls'], true)) {
            $msg = 'Hanya berkas Excel dengan ekstensi .xlsx atau .xls yang diperbolehkan.';
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'message' => $msg]);
            } else {
                $this->setFlash('danger', $msg);
                $this->redirect($redirectUrl);
            }
            return;
        }

        // Default Unit dari modal (jika ada)
        $defaultModalUnitId = 0;
        if ($isYayasan) {
            $defaultModalUnitId = (int)($_POST['unit_id'] ?? 0);
            if ($defaultModalUnitId < 0) {
                $defaultModalUnitId = null; // Kantor Yayasan
            }
        } else {
            $defaultModalUnitId = Auth::unitId();
        }

        // Cache all active units
        $allUnits = Database::fetchAll("SELECT id, name, code FROM units");
        $unitById = [];
        $unitByCode = [];
        $unitByName = [];
        foreach ($allUnits as $u) {
            $uId = (int)$u['id'];
            $unitById[$uId] = $u;
            $unitByCode[strtolower(trim($u['code']))] = $u;
            $unitByName[strtolower(trim($u['name']))] = $u;
        }

        // Cache roles & aliases
        $rolesRaw = Database::fetchAll("SELECT id, name, display_name FROM roles");
        $roleMap = [];
        $roleById = [];
        $fallbackRoleId = null;
        foreach ($rolesRaw as $r) {
            $rId = (int)$r['id'];
            $roleById[$rId] = $r;
            $normName = strtolower(trim($r['name']));
            $normDisp = strtolower(trim($r['display_name']));
            $roleMap[$normName] = $rId;
            $roleMap[$normDisp] = $rId;
            if ($normName === 'guru_mapel') {
                $fallbackRoleId = $rId;
            }
        }
        if (!$fallbackRoleId && !empty($rolesRaw)) {
            $fallbackRoleId = (int)$rolesRaw[0]['id'];
        }

        $roleAliases = [
            'guru' => $fallbackRoleId,
            'guru mapel' => $fallbackRoleId,
            'guru mapel umum' => $fallbackRoleId,
            'guru mata pelajaran' => $fallbackRoleId,
            'guru wali kelas' => $roleMap['walas'] ?? $fallbackRoleId,
            'wali kelas' => $roleMap['walas'] ?? $fallbackRoleId,
            'walas' => $roleMap['walas'] ?? $fallbackRoleId,
            'guru tahfidz' => $roleMap['guru_tahfidz'] ?? $fallbackRoleId,
            'tahfidz' => $roleMap['guru_tahfidz'] ?? $fallbackRoleId,
            'guru diniyah' => $roleMap['guru_diniyah'] ?? $fallbackRoleId,
            'diniyah' => $roleMap['guru_diniyah'] ?? $fallbackRoleId,
            'guru tk/kb' => $roleMap['guru_tk'] ?? ($roleMap['guru_mapel_kbtk'] ?? $fallbackRoleId),
            'guru tk' => $roleMap['guru_tk'] ?? ($roleMap['guru_mapel_kbtk'] ?? $fallbackRoleId),
            'guru kb' => $roleMap['guru_tk'] ?? ($roleMap['guru_mapel_kbtk'] ?? $fallbackRoleId),
            'guru kbtk' => $roleMap['guru_tk'] ?? ($roleMap['guru_mapel_kbtk'] ?? $fallbackRoleId),
            'guru kb/tk' => $roleMap['guru_tk'] ?? ($roleMap['guru_mapel_kbtk'] ?? $fallbackRoleId),
            'guru kelas tk' => $roleMap['guru_tk'] ?? ($roleMap['guru_mapel_kbtk'] ?? $fallbackRoleId),
            'guru kelas kb' => $roleMap['guru_tk'] ?? ($roleMap['guru_mapel_kbtk'] ?? $fallbackRoleId),
            'guru mapel kb/tk' => $roleMap['guru_mapel_kbtk'] ?? ($roleMap['guru_tk'] ?? $fallbackRoleId),
            'guru mapel kbtk' => $roleMap['guru_mapel_kbtk'] ?? ($roleMap['guru_tk'] ?? $fallbackRoleId),
            'kepala sekolah' => $roleMap['kepala_sekolah'] ?? $fallbackRoleId,
            'kepsek' => $roleMap['kepala_sekolah'] ?? $fallbackRoleId,
            'tata usaha' => $roleMap['tata_usaha'] ?? $fallbackRoleId,
            'tu' => $roleMap['tata_usaha'] ?? $fallbackRoleId,
            'staf tu' => $roleMap['tata_usaha'] ?? $fallbackRoleId,
            'staff tu' => $roleMap['tata_usaha'] ?? $fallbackRoleId,
            'operator sekolah' => $roleMap['operator_sekolah'] ?? $fallbackRoleId,
            'operator' => $roleMap['operator_sekolah'] ?? $fallbackRoleId,
            'ops' => $roleMap['operator_sekolah'] ?? $fallbackRoleId,
            'security' => $roleMap['security'] ?? $fallbackRoleId,
            'satpam' => $roleMap['security'] ?? $fallbackRoleId,
            'cleaning service' => $roleMap['cleaning_service'] ?? $fallbackRoleId,
            'cs' => $roleMap['cleaning_service'] ?? $fallbackRoleId,
            'kebersihan' => $roleMap['cleaning_service'] ?? $fallbackRoleId,
            'sarpras' => $roleMap['sarpras'] ?? $fallbackRoleId,
            'direktur pengadaan' => $roleMap['direktur_pengadaan'] ?? null,
            'direktur sarpras' => $roleMap['direktur_sarpras'] ?? null,
            'hrd' => $roleMap['hrd'] ?? null,
            'hrd yayasan' => $roleMap['hrd'] ?? null,
        ];

        // Cache existing DB records to check duplicates
        $existingEmployeesRaw = Database::fetchAll("SELECT id, user_id, nipy, nik, nama, unit_id, is_deleted FROM employees");
        $existingNipyMap = [];
        $existingNikMap = [];
        $existingNamaMap = [];
        foreach ($existingEmployeesRaw as $e) {
            if ((int)$e['is_deleted'] === 0) {
                if (!empty($e['nipy'])) $existingNipyMap[strtolower(trim($e['nipy']))] = $e['nama'];
                if (!empty($e['nik'])) $existingNikMap[strtolower(trim($e['nik']))] = $e['nama'];
                $unitKey = $e['unit_id'] ? (int)$e['unit_id'] : 0;
                $existingNamaMap[$unitKey . '_' . strtolower(trim($e['nama']))] = $e['nipy'];
            }
        }

        $existingUsersRaw = Database::fetchAll("SELECT id, username, email FROM users");
        $existingUsernameMap = [];
        $existingEmailMap = [];
        foreach ($existingUsersRaw as $u) {
            $existingUsernameMap[strtolower(trim($u['username']))] = (int)$u['id'];
            if (!empty($u['email'])) $existingEmailMap[strtolower(trim($u['email']))] = (int)$u['id'];
        }

        try {
            $spreadsheet = IOFactory::load($tmpFile);
            $sheet = $spreadsheet->getActiveSheet();
            $highestRow = $sheet->getHighestRow();
            $highestColumn = $sheet->getHighestColumn();
            $highestColIndex = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($highestColumn);
        } catch (\Throwable $e) {
            $msg = 'Gagal membaca berkas Excel: ' . $e->getMessage();
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'message' => $msg]);
            } else {
                $this->setFlash('danger', $msg);
                $this->redirect($redirectUrl);
            }
            return;
        }

        // Dynamic Header Mapping
        $colMap = [];
        for ($col = 1; $col <= $highestColIndex; $col++) {
            $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col);
            $headerText = strtolower(trim((string)$sheet->getCell("{$colLetter}1")->getValue()));
            if (empty($headerText)) continue;

            if (strpos($headerText, 'nama') !== false) {
                $colMap['nama'] = $colLetter;
            } elseif (strpos($headerText, 'nipy') !== false) {
                $colMap['nipy'] = $colLetter;
            } elseif (strpos($headerText, 'nik') !== false) {
                $colMap['nik'] = $colLetter;
            } elseif (strpos($headerText, 'kelamin') !== false || strpos($headerText, 'gender') !== false || $headerText === 'jk') {
                $colMap['gender'] = $colLetter;
            } elseif (strpos($headerText, 'unit') !== false || strpos($headerText, 'satuan') !== false || strpos($headerText, 'sekolah') !== false) {
                $colMap['unit'] = $colLetter;
            } elseif (strpos($headerText, 'posisi') !== false || strpos($headerText, 'jabatan') !== false) {
                $colMap['posisi'] = $colLetter;
            } elseif (strpos($headerText, 'pendidikan') !== false || strpos($headerText, 'tingkat') !== false) {
                $colMap['pendidikan'] = $colLetter;
            } elseif (strpos($headerText, 'tmt') !== false || strpos($headerText, 'mulai') !== false) {
                $colMap['tmt'] = $colLetter;
            } elseif (strpos($headerText, 'peran') !== false || strpos($headerText, 'role') !== false) {
                $colMap['role'] = $colLetter;
            } elseif (strpos($headerText, 'username') !== false || strpos($headerText, 'akun') !== false) {
                $colMap['username'] = $colLetter;
            } elseif (strpos($headerText, 'password') !== false || strpos($headerText, 'sandi') !== false) {
                $colMap['password'] = $colLetter;
            } elseif (strpos($headerText, 'wa') !== false || strpos($headerText, 'hp') !== false || strpos($headerText, 'telp') !== false || strpos($headerText, 'kontak') !== false) {
                $colMap['phone'] = $colLetter;
            } elseif (strpos($headerText, 'email') !== false || strpos($headerText, 'surel') !== false) {
                $colMap['email'] = $colLetter;
            }
        }

        $hasPosisiInHeader = isset($colMap['posisi']);
        $colNama       = $colMap['nama'] ?? 'B';
        $colNipy       = $colMap['nipy'] ?? 'C';
        $colNik        = $colMap['nik'] ?? 'D';
        $colGender     = $colMap['gender'] ?? 'E';
        $colUnit       = $colMap['unit'] ?? 'F';
        $colPosisi     = $colMap['posisi'] ?? null;
        $colPendidikan = $colMap['pendidikan'] ?? ($hasPosisiInHeader ? 'H' : 'G');
        $colTmt        = $colMap['tmt'] ?? ($hasPosisiInHeader ? 'I' : 'H');
        $colRole       = $colMap['role'] ?? ($hasPosisiInHeader ? 'J' : 'I');
        $colUsername   = $colMap['username'] ?? ($hasPosisiInHeader ? 'K' : 'J');
        $colPassword   = $colMap['password'] ?? ($hasPosisiInHeader ? 'L' : 'K');
        $colPhone      = $colMap['phone'] ?? ($hasPosisiInHeader ? 'M' : 'L');
        $colEmail      = $colMap['email'] ?? ($hasPosisiInHeader ? 'N' : 'M');

        $parsedRows = [];
        $fileNamaSeen = [];
        $fileNipySeen = [];
        $fileNikSeen = [];
        $fileUsernameSeen = [];
        $fileEmailSeen = [];
        $validCount = 0;
        $invalidCount = 0;

        for ($row = 2; $row <= $highestRow; $row++) {
            $nama = trim((string)$sheet->getCell("{$colNama}{$row}")->getValue());
            $nipy = $colNipy ? trim((string)$sheet->getCell("{$colNipy}{$row}")->getValue()) : '';
            $nik  = $colNik ? trim((string)$sheet->getCell("{$colNik}{$row}")->getValue()) : '';

            if (empty($nama) && empty($nipy) && empty($nik)) {
                continue;
            }

            $errors = [];

            // 1. Validasi Nama & Cek Duplikat
            if (empty($nama)) {
                $errors[] = "Nama pegawai wajib diisi.";
            } else {
                $namaKey = strtolower($nama);
                if (isset($fileNamaSeen[$namaKey])) {
                    $errors[] = "Nama pegawai '{$nama}' duplikat di dalam berkas Excel (baris {$fileNamaSeen[$namaKey]}).";
                } else {
                    $fileNamaSeen[$namaKey] = $row;
                }
            }

            // 2. Gender
            $genderRaw = $colGender ? strtoupper(trim((string)$sheet->getCell("{$colGender}{$row}")->getValue())) : '';
            if (empty($genderRaw) || !in_array($genderRaw, ['L', 'P', 'LAKI-LAKI', 'PEREMPUAN'], true)) {
                $errors[] = "Jenis Kelamin '{$genderRaw}' tidak valid (wajib L atau P).";
                $gender = 'L';
            } else {
                $gender = (str_starts_with($genderRaw, 'P')) ? 'P' : 'L';
            }

            // 3. Unit resolution
            $targetUnitId = null;
            $targetUnitName = 'Kantor Yayasan (Lintas Unit)';
            $uCode = 'YAY';

            if ($colUnit) {
                $unitVal = trim((string)$sheet->getCell("{$colUnit}{$row}")->getValue());
                $unitNorm = strtolower($unitVal);
                if (!empty($unitNorm) && !in_array($unitNorm, ['-', '0', 'yayasan', 'kantor yayasan', 'lintas unit', 'pusat', 'kantor yayasan (lintas unit)'])) {
                    if (isset($unitByCode[$unitNorm])) {
                        $targetUnitId = $unitByCode[$unitNorm]['id'];
                        $targetUnitName = $unitByCode[$unitNorm]['name'];
                        $uCode = $unitByCode[$unitNorm]['code'];
                    } elseif (isset($unitByName[$unitNorm])) {
                        $targetUnitId = $unitByName[$unitNorm]['id'];
                        $targetUnitName = $unitByName[$unitNorm]['name'];
                        $uCode = $unitByName[$unitNorm]['code'];
                    } elseif (is_numeric($unitVal) && isset($unitById[(int)$unitVal])) {
                        $targetUnitId = (int)$unitVal;
                        $targetUnitName = $unitById[$targetUnitId]['name'];
                        $uCode = $unitById[$targetUnitId]['code'];
                    } else {
                        foreach ($allUnits as $u) {
                            if (stripos($u['name'], $unitVal) !== false || stripos($unitVal, $u['name']) !== false || stripos($unitVal, $u['code']) !== false) {
                                $targetUnitId = $u['id'];
                                $targetUnitName = $u['name'];
                                $uCode = $u['code'];
                                break;
                            }
                        }
                    }

                    if ($targetUnitId === null) {
                        $errors[] = "Unit Satuan '{$unitVal}' tidak ditemukan.";
                    }
                }
            }

            if ($targetUnitId === null && $defaultModalUnitId && isset($unitById[$defaultModalUnitId])) {
                $targetUnitId = $defaultModalUnitId;
                $targetUnitName = $unitById[$defaultModalUnitId]['name'];
                $uCode = $unitById[$defaultModalUnitId]['code'];
            }

            // Cek nama duplikat di DB untuk unit ini
            if (!empty($nama)) {
                $uKey = $targetUnitId ? (int)$targetUnitId : 0;
                $nKey = $uKey . '_' . strtolower($nama);
                if (isset($existingNamaMap[$nKey])) {
                    $errors[] = "Nama '{$nama}' sudah terdaftar aktif di unit ini (NIPY: {$existingNamaMap[$nKey]}).";
                }
            }

            // 4. NIPY & Duplikat
            if (!empty($nipy)) {
                $nipyKey = strtolower($nipy);
                if (isset($fileNipySeen[$nipyKey])) {
                    $errors[] = "NIPY '{$nipy}' duplikat di dalam berkas Excel (baris {$fileNipySeen[$nipyKey]}).";
                } else {
                    $fileNipySeen[$nipyKey] = $row;
                }

                if (isset($existingNipyMap[$nipyKey])) {
                    $errors[] = "NIPY '{$nipy}' sudah terdaftar untuk pegawai: {$existingNipyMap[$nipyKey]}.";
                }
            } else {
                $nipy = $uCode . '-' . date('y') . rand(1000, 9999);
            }

            // 5. NIK & Duplikat
            if (!empty($nik)) {
                $nikKey = strtolower($nik);
                if (isset($fileNikSeen[$nikKey])) {
                    $errors[] = "NIK '{$nik}' duplikat di dalam berkas Excel (baris {$fileNikSeen[$nikKey]}).";
                } else {
                    $fileNikSeen[$nikKey] = $row;
                }

                if (isset($existingNikMap[$nikKey])) {
                    $errors[] = "NIK '{$nik}' sudah terdaftar untuk pegawai: {$existingNikMap[$nikKey]}.";
                }
            }

            // 6. Pendidikan
            $pendidikanRaw = $colPendidikan ? trim((string)$sheet->getCell("{$colPendidikan}{$row}")->getValue()) : '';
            $pendidikan = strtoupper($pendidikanRaw);
            $validEdu = ['S1', 'S2', 'S3', 'D3', 'D1', 'D2', 'D4', 'SMA/SMK', 'SMA', 'SMK', 'SMP', 'SD', 'MA', 'MTS'];
            if (!empty($pendidikan) && !in_array($pendidikan, $validEdu, true)) {
                $errors[] = "Tingkat Pendidikan '{$pendidikanRaw}' tidak valid (pilihan: S1, S2, S3, D3, SMA/SMK).";
            }
            if (empty($pendidikan)) $pendidikan = 'S1';

            // 7. TMT
            $tmt = date('Y-m-d');
            if ($colTmt) {
                $tmtVal = $sheet->getCell("{$colTmt}{$row}")->getValue();
                if (!empty($tmtVal)) {
                    if (is_numeric($tmtVal) && $tmtVal > 25000 && $tmtVal < 60000) {
                        try {
                            $tmt = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($tmtVal)->format('Y-m-d');
                        } catch (\Throwable) {
                            $tmt = date('Y-m-d');
                        }
                    } else {
                        $tmtStr = trim((string)$tmtVal);
                        if (preg_match('/^(\d{4})[-\/](\d{1,2})[-\/](\d{1,2})$/', $tmtStr, $m)) {
                            $tmt = sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]);
                        } elseif (preg_match('/^(\d{1,2})[-\/](\d{1,2})[-\/](\d{4})$/', $tmtStr, $m)) {
                            $tmt = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
                        } else {
                            $errors[] = "Format TMT '{$tmtStr}' tidak valid.";
                        }
                    }
                }
            }

            // 8. Peran Sistem (Role)
            $roleRaw = $colRole ? trim((string)$sheet->getCell("{$colRole}{$row}")->getValue()) : '';
            $roleText = strtolower($roleRaw);
            if (empty($roleText)) {
                $errors[] = "Kolom Peran Sistem (Role) wajib diisi.";
                $roleId = $fallbackRoleId;
            } else {
                $roleId = $roleAliases[$roleText] ?? ($roleMap[$roleText] ?? null);
                if (!$roleId) {
                    $errors[] = "Peran '{$roleRaw}' tidak ditemukan dalam daftar peran resmi.";
                    $roleId = $fallbackRoleId;
                } elseif (!$isYayasan) {
                    $checkRoleName = $roleById[$roleId]['name'] ?? '';
                    if (in_array($checkRoleName, ['operator_yayasan', 'direktur_pendidikan', 'deputi_pendidikan', 'pembina_yayasan', 'direktur_pengadaan', 'direktur_sarpras', 'hrd'], true)) {
                        $errors[] = "Operator Sekolah tidak diizinkan menetapkan peran '{$roleRaw}'.";
                    }
                }
            }

            $roleObj = $roleById[$roleId] ?? ['name' => 'guru_mapel', 'display_name' => 'Guru Mapel Umum'];
            $posisi = '';
            if ($colPosisi) {
                $posisi = trim((string)$sheet->getCell("{$colPosisi}{$row}")->getValue());
            }
            if (empty($posisi)) {
                $posisi = $roleObj['display_name'] ?? 'Guru Mapel Umum';
            }

            // 9. Username
            $username = $colUsername ? trim((string)$sheet->getCell("{$colUsername}{$row}")->getValue()) : '';
            if (empty($username)) {
                $cleanNipy = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $nipy));
                $username = !empty($cleanNipy) ? $cleanNipy : (strtolower(preg_replace('/[^a-zA-Z0-9]/', '', substr($nama, 0, 8))) . '.' . strtolower($uCode));
            } else {
                $username = strtolower(preg_replace('/[^a-zA-Z0-9._-]/', '', $username));
            }

            $uKey = strtolower($username);
            if (isset($fileUsernameSeen[$uKey])) {
                $errors[] = "Username '{$username}' duplikat di dalam berkas Excel (baris {$fileUsernameSeen[$uKey]}).";
            } else {
                $fileUsernameSeen[$uKey] = $row;
            }
            if (isset($existingUsernameMap[$uKey])) {
                $errors[] = "Username '{$username}' sudah digunakan di sistem.";
            }

            // 10. Password, Phone & Email
            $password = $colPassword ? trim((string)$sheet->getCell("{$colPassword}{$row}")->getValue()) : '';
            if (empty($password)) $password = 'password123';

            $phone = $colPhone ? trim((string)$sheet->getCell("{$colPhone}{$row}")->getValue()) : '';
            $email = $colEmail ? trim((string)$sheet->getCell("{$colEmail}{$row}")->getValue()) : '';
            if (!empty($email)) {
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $errors[] = "Format email '{$email}' tidak valid.";
                } else {
                    $eKey = strtolower($email);
                    if (isset($fileEmailSeen[$eKey])) {
                        $errors[] = "Email '{$email}' duplikat di dalam berkas Excel (baris {$fileEmailSeen[$eKey]}).";
                    } else {
                        $fileEmailSeen[$eKey] = $row;
                    }
                    if (isset($existingEmailMap[$eKey])) {
                        $errors[] = "Email '{$email}' sudah digunakan di sistem.";
                    }
                }
            }

            $isValid = empty($errors);
            if ($isValid) {
                $validCount++;
            } else {
                $invalidCount++;
            }

            $parsedRows[] = [
                'temp_id'          => $row,
                'row_num'          => $row,
                'nama'             => $nama,
                'nipy'             => $nipy,
                'nik'              => $nik,
                'gender'           => $gender,
                'gender_raw'       => $genderRaw,
                'unit_id'          => $targetUnitId,
                'unit_name'        => $targetUnitName,
                'posisi'           => $posisi,
                'pendidikan'       => $pendidikan,
                'tmt'              => $tmt,
                'role_id'          => $roleId,
                'role_name'        => $roleObj['name'] ?? '',
                'role_display'     => $roleObj['display_name'] ?? '',
                'username'         => $username,
                'password'         => $password,
                'phone'            => $phone,
                'email'            => $email,
                'is_valid'         => $isValid,
                'errors'           => $errors
            ];
        }

        $responseData = [
            'success'       => true,
            'total_rows'    => count($parsedRows),
            'valid_count'   => $validCount,
            'invalid_count' => $invalidCount,
            'rows'          => $parsedRows
        ];

        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($responseData);
            return;
        } else {
            $_SESSION['pending_employee_import'] = $responseData;
            $this->redirect($redirectUrl);
            return;
        }
    }

    // --- KONFIRMASI SIMPAN PEGAWAI DARI HASIL VERIFIKASI ---
    public function confirmImportEmployees(): void {
        header('Content-Type: application/json; charset=utf-8');
        $this->requireRole(['operator_sekolah', 'operator_yayasan']);
        $isYayasan = Auth::hasRole('operator_yayasan');

        $employeesJson = $_POST['employees_json'] ?? '';
        $employees = json_decode($employeesJson, true);

        if (!is_array($employees) || empty($employees)) {
            echo json_encode(['success' => false, 'message' => 'Tidak ada data pegawai valid yang dikirim untuk disimpan.']);
            return;
        }

        $imported = 0;
        $skipped = 0;
        $errors = [];

        Database::beginTransaction();
        try {
            foreach ($employees as $emp) {
                if (empty($emp['is_valid'])) {
                    $skipped++;
                    continue;
                }

                $nama = trim($emp['nama'] ?? '');
                $nipy = trim($emp['nipy'] ?? '');
                $username = trim($emp['username'] ?? '');
                $roleId = (int)($emp['role_id'] ?? 0);
                if (empty($nama) || empty($username) || $roleId <= 0) {
                    $skipped++;
                    continue;
                }

                // Cek lagi ke database untuk mencegah duplikasi
                $uCheck = Database::fetch("SELECT id FROM users WHERE username = ?", [$username]);
                if ($uCheck) {
                    $skipped++;
                    $errors[] = "Username '{$username}' ({$nama}) sudah terdaftar di sistem.";
                    continue;
                }

                if (!empty($nipy)) {
                    $nCheck = Database::fetch("SELECT id, is_deleted FROM employees WHERE nipy = ?", [$nipy]);
                    if ($nCheck && (int)$nCheck['is_deleted'] === 0) {
                        $skipped++;
                        $errors[] = "NIPY '{$nipy}' ({$nama}) sudah terdaftar di sistem.";
                        continue;
                    }
                }

                $targetUnitId = !empty($emp['unit_id']) ? (int)$emp['unit_id'] : null;
                $nik = !empty($emp['nik']) ? trim($emp['nik']) : null;
                $gender = in_array(strtoupper($emp['gender'] ?? 'L'), ['L', 'P'], true) ? strtoupper($emp['gender']) : 'L';
                $pendidikan = !empty($emp['pendidikan']) ? trim($emp['pendidikan']) : 'S1';
                $tmt = !empty($emp['tmt']) ? $emp['tmt'] : date('Y-m-d');
                $posisi = !empty($emp['posisi']) ? trim($emp['posisi']) : 'Guru Mapel Umum';
                $password = !empty($emp['password']) ? $emp['password'] : 'password123';
                $phone = !empty($emp['phone']) ? trim($emp['phone']) : null;
                $email = !empty($emp['email']) ? trim($emp['email']) : null;

                $passHash = password_hash($password, PASSWORD_DEFAULT);
                $forceChange = ($password === 'password123') ? 1 : 0;

                Database::execute(
                    "INSERT INTO users (username, password_hash, full_name, email, phone, unit_id, is_active, force_change_password)
                     VALUES (?, ?, ?, ?, ?, ?, 1, ?)",
                    [$username, $passHash, $nama, $email, $phone, $targetUnitId, $forceChange]
                );
                $finalUserId = (int)Database::lastInsertId();

                Database::execute("INSERT IGNORE INTO user_roles (user_id, role_id, is_primary) VALUES (?, ?, 1)", [$finalUserId, $roleId]);

                Database::execute(
                    "INSERT INTO employees (user_id, nipy, nik, nama, gender, tingkat_pendidikan, tmt, level_posisi, unit_id, contact_phone, email, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Aktif')",
                    [$finalUserId, $nipy, $nik, $nama, $gender, $pendidikan, $tmt, $posisi, $targetUnitId, $phone, $email]
                );
                $newEmpId = (int)Database::lastInsertId();

                AuditLog::log('IMPORT_EMPLOYEE', 'employees', $newEmpId, null, [
                    'username' => $username, 'unit_id' => $targetUnitId, 'role_id' => $roleId, 'nipy' => $nipy
                ]);

                $imported++;
            }

            Database::commit();
        } catch (\Throwable $e) {
            Database::rollBack();
            echo json_encode(['success' => false, 'message' => 'Gagal menyimpan data pegawai ke database: ' . $e->getMessage()]);
            return;
        }

        $msg = "Alhamdulillah, berhasil memasukkan {$imported} data pegawai & akun login valid ke dalam sistem.";
        if ($skipped > 0) {
            $msg .= " ({$skipped} baris data bermasalah/duplikat dilewati).";
        }

        $this->setFlash('success', $msg);
        echo json_encode(['success' => true, 'message' => $msg, 'imported' => $imported, 'skipped' => $skipped]);
    }

    public function turnover(): void {
        $this->requireRole(['operator_yayasan', 'deputi_pendidikan', 'kepala_sekolah']);
        $unitFilter = (int)($_GET['unit_id'] ?? (Auth::hasRole('kepala_sekolah') ? Auth::unitId() : 0));

        $sql = "SELECT t.*, e.nama as employee_name, e.nipy, u_from.name as from_unit_name, u_to.name as to_unit_name, u_creator.full_name as creator_name 
                FROM employee_turnover_logs t 
                JOIN employees e ON t.employee_id = e.id 
                LEFT JOIN units u_from ON t.from_unit_id = u_from.id 
                LEFT JOIN units u_to ON t.to_unit_id = u_to.id 
                LEFT JOIN users u_creator ON t.created_by_user_id = u_creator.id";
        $params = [];
        if ($unitFilter > 0) {
            $sql .= " WHERE t.from_unit_id = ? OR t.to_unit_id = ?";
            $params = [$unitFilter, $unitFilter];
        }
        $sql .= " ORDER BY t.effective_date DESC";
        $logs = Database::fetchAll($sql, $params);

        // Hitung persentase turnover per unit
        // Rumus: jumlah pegawai keluar setahun / rata-rata jumlah pegawai * 100%
        $units = Database::fetchAll("SELECT * FROM units ORDER BY id ASC");
        $turnoverStats = [];
        foreach ($units as $u) {
            $totalActive = (int)Database::fetch("SELECT COUNT(*) as c FROM employees WHERE unit_id = ? AND is_deleted = 0", [$u['id']])['c'];
            $outCount = (int)Database::fetch(
                "SELECT COUNT(*) as c FROM employee_turnover_logs 
                 WHERE from_unit_id = ? AND action_type IN ('Mutasi Keluar', 'Resign', 'Diberhentikan', 'Pensiun') 
                 AND YEAR(effective_date) = YEAR(CURDATE())",
                [$u['id']]
            )['c'];
            $rate = ($totalActive + $outCount) > 0 ? round(($outCount / max(1, ($totalActive + $outCount / 2))) * 100, 2) : 0;
            $turnoverStats[$u['id']] = [
                'unit_name'   => $u['name'],
                'active'      => $totalActive,
                'out'         => $outCount,
                'rate'        => $rate,
                'is_safe'     => $rate <= 5.0
            ];
        }

        $employees = Database::fetchAll("SELECT e.id, e.nama, e.nipy, e.unit_id, e.level_posisi, u.name as unit_name 
                                          FROM employees e 
                                          LEFT JOIN units u ON e.unit_id = u.id 
                                          WHERE e.is_deleted = 0 
                                          ORDER BY e.nama ASC");

        $this->view('master/turnover', [
            'pageTitle'     => 'Turn Over Talent & Mutasi Pegawai',
            'logs'          => $logs,
            'turnoverStats' => $turnoverStats,
            'employees'     => $employees,
            'units'         => $units,
            'unitFilter'    => $unitFilter
        ]);
    }

    public function saveTurnover(): void {
        $this->requireRole('operator_yayasan');
        $employeeId = (int)($_POST['employee_id'] ?? 0);
        $actionType = $_POST['action_type'] ?? 'Mutasi Keluar';
        $fromUnitId = !empty($_POST['from_unit_id']) ? (int)$_POST['from_unit_id'] : null;
        $toUnitId = !empty($_POST['to_unit_id']) ? (int)$_POST['to_unit_id'] : null;
        $effectiveDate = !empty($_POST['effective_date']) ? $_POST['effective_date'] : date('Y-m-d');
        $reason = trim($_POST['reason'] ?? '');
        $userId = Auth::id();

        if ($employeeId > 0 && !empty($reason)) {
            Database::execute(
                "INSERT INTO employee_turnover_logs (employee_id, action_type, from_unit_id, to_unit_id, effective_date, reason, created_by_user_id) 
                 VALUES (?, ?, ?, ?, ?, ?, ?)",
                [$employeeId, $actionType, $fromUnitId, $toUnitId, $effectiveDate, $reason, $userId]
            );

            // Ambil data user pegawai
            $empRecord = Database::fetch("SELECT user_id, unit_id FROM employees WHERE id = ?", [$employeeId]);
            $empUserId = (int)($empRecord['user_id'] ?? 0);

            // Update unit pegawai jika mutasi
            if ($actionType === 'Mutasi Keluar' && $toUnitId) {
                Database::execute("UPDATE employees SET unit_id = ? WHERE id = ?", [$toUnitId, $employeeId]);
                
                if ($empUserId > 0) {
                    // Update unit_id akun user ke sekolah baru
                    Database::execute("UPDATE users SET unit_id = ? WHERE id = ?", [$toUnitId, $empUserId]);
                    // Reset peran dari sekolah lama sehingga belum punya peran di unit baru sampai ditetapkan operator sekolah baru
                    Database::execute("DELETE FROM user_roles WHERE user_id = ?", [$empUserId]);
                }

                // Otomatis bersihkan jadwal supervisi, mapel pengampu, dan walas kelas di unit lama
                $this->cleanupEmployeeFormerUnitData($employeeId, $fromUnitId);

                // Pindahkan draft AKFI berjalan ke unit baru agar tidak membebani unit lama, atau hapus jika mutasi ke yayasan/non-unit
                if ($toUnitId !== null && $toUnitId > 0) {
                    Database::execute(
                        "UPDATE akfi_assessments SET unit_id = ? WHERE employee_id = ? AND status IN ('Draft', 'Diajukan')",
                        [$toUnitId, $employeeId]
                    );
                } else {
                    Database::execute(
                        "DELETE FROM akfi_assessments WHERE employee_id = ? AND status IN ('Draft', 'Diajukan')",
                        [$employeeId]
                    );
                }
            } elseif (in_array($actionType, ['Resign', 'Diberhentikan', 'Pensiun'])) {
                Database::execute("UPDATE employees SET status = ?, is_deleted = 1 WHERE id = ?", [$actionType, $employeeId]);
                
                if ($empUserId > 0) {
                    Database::execute("UPDATE users SET is_active = 0 WHERE id = ?", [$empUserId]);
                    Database::execute("DELETE FROM user_roles WHERE user_id = ?", [$empUserId]);
                }

                // Otomatis bersihkan penugasan guru di semua unit karena pegawai keluar/nonaktif
                $this->cleanupEmployeeFormerUnitData($employeeId, null);

                // Bersihkan draft penilaian berjalan
                Database::execute("DELETE FROM akfi_assessments WHERE employee_id = ? AND status IN ('Draft', 'Diajukan')", [$employeeId]);
            }

            AuditLog::log('RECORD_TURNOVER', 'employee_turnover_logs', Database::lastInsertId(), null, $_POST);
            $this->setFlash('success', 'Catatan mutasi & turnover talent berhasil disimpan. Seluruh jadwal supervisi, mapel, dan rombel walas di unit lama telah otomatis dibersihkan.');
        }
        $this->redirect(Auth::baseUrl() . '/master/turnover');
    }

    /**
     * Otomatis membersihkan seluruh penugasan guru di unit lama (atau semua unit jika keluar)
     * Meliputi: Walas di kelas, Jadwal Supervisi, Penugasan Mata Pelajaran, dan Halaqah Tahfidz
     */
    private function cleanupEmployeeFormerUnitData(int $employeeId, ?int $formerUnitId): void {
        if ($employeeId <= 0) return;

        // 1. Keluarkan dari Jabatan Wali Kelas (classes) sehingga status rombel menjadi 'Wali kelas belum dipilih'
        try {
            if ($formerUnitId !== null && $formerUnitId > 0) {
                Database::execute(
                    "UPDATE classes SET walas_id = NULL 
                     WHERE unit_id = ? AND walas_id = ?",
                    [$formerUnitId, $employeeId]
                );
            } else {
                Database::execute(
                    "UPDATE classes SET walas_id = NULL 
                     WHERE walas_id = ?",
                    [$employeeId]
                );
            }
        } catch (\Throwable $e) {
            error_log("cleanup walas error: " . $e->getMessage());
        }

        // 2. Hapus dari Jadwal Supervisi Mengajar (supervisi_sessions) di mana guru menjadi peserta maupun supervisor
        try {
            if ($formerUnitId !== null && $formerUnitId > 0) {
                Database::execute(
                    "DELETE FROM supervisi_rubric_scores 
                     WHERE supervisi_id IN (SELECT id FROM supervisi_sessions WHERE unit_id = ? AND (teacher_id = ? OR supervisor_id = ?))",
                    [$formerUnitId, $employeeId, $employeeId]
                );
                Database::execute(
                    "DELETE FROM supervisi_sessions WHERE unit_id = ? AND (teacher_id = ? OR supervisor_id = ?)",
                    [$formerUnitId, $employeeId, $employeeId]
                );
            } else {
                Database::execute(
                    "DELETE FROM supervisi_rubric_scores 
                     WHERE supervisi_id IN (SELECT id FROM supervisi_sessions WHERE teacher_id = ? OR supervisor_id = ?)",
                    [$employeeId, $employeeId]
                );
                Database::execute(
                    "DELETE FROM supervisi_sessions WHERE teacher_id = ? OR supervisor_id = ?",
                    [$employeeId, $employeeId]
                );
            }
        } catch (\Throwable $e) {
            error_log("cleanup supervisi error: " . $e->getMessage());
        }

        // 3. Hapus Penugasan Pengampu Mata Pelajaran (teacher_subjects) di unit lama
        try {
            if ($formerUnitId !== null && $formerUnitId > 0) {
                Database::execute(
                    "DELETE FROM teacher_subjects 
                     WHERE employee_id = ? AND class_id IN (SELECT id FROM classes WHERE unit_id = ?)",
                    [$employeeId, $formerUnitId]
                );
            } else {
                Database::execute("DELETE FROM teacher_subjects WHERE employee_id = ?", [$employeeId]);
            }
        } catch (\Throwable $e) {
            error_log("cleanup subjects error: " . $e->getMessage());
        }

        // 4. Lepaskan Penugasan Tutor Halaqah Tahfidz (tahfidz_halaqah)
        try {
            if ($formerUnitId !== null && $formerUnitId > 0) {
                Database::execute(
                    "UPDATE tahfidz_halaqah SET tutor_employee_id = NULL WHERE tutor_employee_id = ? AND unit_id = ?",
                    [$employeeId, $formerUnitId]
                );
            } else {
                Database::execute(
                    "UPDATE tahfidz_halaqah SET tutor_employee_id = NULL WHERE tutor_employee_id = ?",
                    [$employeeId]
                );
            }
        } catch (\Throwable $e) {
            // Jika kolom tutor_employee_id di database berstatus NOT NULL, tangkap error agar tidak 500
            error_log("cleanup halaqah tutor note: " . $e->getMessage());
        }
    }

    // --- 4. MASTER TEMPLATE AKFI & MUSHAF MADINAH ---
    public function akfiTemplates(): void {
        $this->requireRole('operator_yayasan');
        $taId = Auth::academicYearId();
        $templates = Database::fetchAll("SELECT * FROM akfi_templates WHERE academic_year_id = ? ORDER BY id ASC", [$taId]);
        if (empty($templates)) {
            $templates = Database::fetchAll("SELECT * FROM akfi_templates ORDER BY id ASC");
        }
        $this->view('master/akfi_templates', [
            'pageTitle' => 'Master Template AKFI Seluruh Posisi',
            'templates' => $templates
        ]);
    }

    public function editAkfiTemplate(string $id): void {
        $this->requireRole('operator_yayasan');
        $template = Database::fetch("SELECT * FROM akfi_templates WHERE id = ?", [(int)$id]);
        if (!$template) {
            $this->setFlash('error', 'Template tidak ditemukan.');
            $this->redirect(Auth::baseUrl() . '/master/akfi-templates');
            return;
        }

        $items = Database::fetchAll("SELECT * FROM akfi_template_items WHERE template_id = ? ORDER BY section ASC, order_num ASC", [(int)$id]);
        $this->view('master/akfi_template_edit', [
            'pageTitle' => 'Edit Indikator Template: ' . $template['position_name'],
            'template'  => $template,
            'items'     => $items
        ]);
    }

    public function updateAkfiTemplate(): void {
        $this->requireRole('operator_yayasan');
        $templateId = (int)($_POST['template_id'] ?? 0);

        // Update item weights and targets first
        if (isset($_POST['items']) && is_array($_POST['items'])) {
            foreach ($_POST['items'] as $itemId => $val) {
                $targetVal = (float)($val['target_val'] ?? 100);
                $weight = (float)($val['weight'] ?? 5);
                Database::execute(
                    "UPDATE akfi_template_items SET target_val = ?, weight = ? WHERE id = ? AND template_id = ?",
                    [$targetVal, $weight, (int)$itemId, $templateId]
                );
            }
        }

        // Akumulasi otomatis bobot komponen utama dari butir indikator per bagian
        $sectionSums = Database::fetchAll(
            "SELECT section, SUM(weight) as total_weight FROM akfi_template_items WHERE template_id = ? GROUP BY section",
            [$templateId]
        );
        $bobotKinerja = 0.0;
        $bobotSikap = 0.0;
        $bobotAbsensi = 0.0;
        foreach ($sectionSums as $ss) {
            $sec = strtoupper(trim($ss['section']));
            $w = (float)$ss['total_weight'];
            if ($sec === 'A') $bobotKinerja = $w;
            elseif ($sec === 'B') $bobotSikap = $w;
            elseif ($sec === 'C') $bobotAbsensi = $w;
        }

        Database::execute(
            "UPDATE akfi_templates SET bobot_kinerja = ?, bobot_sikap = ?, bobot_absensi = ?, updated_at = NOW() WHERE id = ?",
            [$bobotKinerja, $bobotSikap, $bobotAbsensi, $templateId]
        );

        AuditLog::log('UPDATE_AKFI_TEMPLATE', 'akfi_templates', $templateId, null, [
            'bobot_kinerja' => $bobotKinerja,
            'bobot_sikap'   => $bobotSikap,
            'bobot_absensi' => $bobotAbsensi
        ]);
        $this->setFlash('success', 'Master Template AKFI berhasil diperbarui. Bobot komponen utama otomatis disinkronkan.');
        $this->redirect(Auth::baseUrl() . '/master/akfi-templates/edit/' . $templateId);
    }

    public function mushaf(): void {
        $this->requireRole(['operator_yayasan', 'koor_tahfidz', 'tutor_siswa', 'tutor_sebaya']);
        $surahs = Database::fetchAll("SELECT * FROM mushaf_surahs ORDER BY surah_number ASC");
        $this->view('master/mushaf', [
            'pageTitle' => 'Master Mushaf Al-Qur\'an Madinah (604 Halaman, 15 Baris)',
            'surahs'    => $surahs
        ]);
    }

    // --- 5. SISWA & AKUN ORTU (BERBASIS NO. KK) ---
    public function students(): void {
        $this->requireRole(['operator_sekolah', 'operator_yayasan', 'kepala_sekolah']);
        $unitId = Auth::hasRole('operator_sekolah') ? Auth::unitId() : (int)($_GET['unit_id'] ?? Auth::unitId());
        $taId = Auth::academicYearId();

        $filterClassId = isset($_GET['class_id']) && $_GET['class_id'] !== '' ? (int)$_GET['class_id'] : null;
        $filterNoKk = trim($_GET['no_kk'] ?? '');
        $filterQuery = trim($_GET['q'] ?? '');

        // Hitung total siswa lulus / pindah untuk referensi tautan di header
        $inactiveCount = (int)(Database::fetch(
            "SELECT COUNT(*) as c FROM students WHERE unit_id = ? AND status IN ('Lulus', 'Pindah', 'Alumni')",
            [$unitId]
        )['c'] ?? 0);

        // HANYA AMBIL SISWA AKTIF DI DATA SISWA
        $sql = "SELECT s.*, cs.class_id, u.name as unit_name, c.name as class_name, pu.username as parent_username 
                FROM students s 
                JOIN units u ON s.unit_id = u.id 
                LEFT JOIN class_students cs ON s.id = cs.student_id AND cs.status = 'Aktif' AND cs.academic_year_id = ? 
                LEFT JOIN classes c ON cs.class_id = c.id 
                LEFT JOIN users pu ON s.parent_user_id = pu.id 
                WHERE s.unit_id = ? AND s.status = 'Aktif'";
        $params = [$taId, $unitId];

        if ($filterClassId !== null) {
            if ($filterClassId === 0) {
                $sql .= " AND cs.class_id IS NULL";
            } elseif ($filterClassId > 0) {
                $sql .= " AND cs.class_id = ?";
                $params[] = $filterClassId;
            }
        }

        if (!empty($filterNoKk)) {
            $sql .= " AND s.no_kk LIKE ?";
            $params[] = '%' . $filterNoKk . '%';
        }

        if (!empty($filterQuery)) {
            $sql .= " AND (s.nama LIKE ? OR s.nis LIKE ? OR s.nisn LIKE ?)";
            $params[] = '%' . $filterQuery . '%';
            $params[] = '%' . $filterQuery . '%';
            $params[] = '%' . $filterQuery . '%';
        }

        $sql .= " ORDER BY s.nama ASC";
        $students = Database::fetchAll($sql, $params);

        $classes = Database::fetchAll("SELECT * FROM classes WHERE unit_id = ? AND academic_year_id = ? ORDER BY name ASC", [$unitId, $taId]);
        $units = Database::fetchAll("SELECT * FROM units ORDER BY id ASC");

        $pendingImport = $_SESSION['pending_student_import'] ?? null;
        unset($_SESSION['pending_student_import']);

        $this->view('master/students', [
            'pageTitle'     => 'Data Siswa Aktif & Akun Orang Tua Berbasis No. KK',
            'students'      => $students,
            'classes'       => $classes,
            'units'         => $units,
            'unitId'        => $unitId,
            'inactiveCount' => $inactiveCount,
            'filterClassId' => $filterClassId,
            'filterNoKk'    => $filterNoKk,
            'filterQuery'   => $filterQuery,
            'pendingImport' => $pendingImport
        ]);
    }

    // --- MENU TERSENDIRI: DATA SISWA LULUS & PINDAH (ALUMNI & MUTASI KELUAR) ---
    public function inactiveStudents(): void {
        $this->requireRole(['operator_sekolah', 'operator_yayasan', 'kepala_sekolah']);
        $unitId = Auth::hasRole('operator_sekolah') ? Auth::unitId() : (int)($_GET['unit_id'] ?? Auth::unitId());

        $filterStatus = trim($_GET['status'] ?? '');
        $filterNoKk = trim($_GET['no_kk'] ?? '');
        $filterQuery = trim($_GET['q'] ?? '');

        // Hitung statistik Lulus & Pindah
        $stats = [
            'total'  => 0,
            'lulus'  => 0,
            'pindah' => 0
        ];
        $countRows = Database::fetchAll(
            "SELECT status, COUNT(*) as c FROM students WHERE unit_id = ? AND status IN ('Lulus', 'Pindah', 'Alumni') GROUP BY status",
            [$unitId]
        );
        foreach ($countRows as $cr) {
            $stats['total'] += (int)$cr['c'];
            if ($cr['status'] === 'Lulus' || $cr['status'] === 'Alumni') $stats['lulus'] += (int)$cr['c'];
            elseif ($cr['status'] === 'Pindah') $stats['pindah'] += (int)$cr['c'];
        }

        $sql = "SELECT s.*, u.name as unit_name, pu.username as parent_username,
                       (SELECT c.name FROM class_students cs2 JOIN classes c ON cs2.class_id = c.id WHERE cs2.student_id = s.id ORDER BY cs2.id DESC LIMIT 1) as last_class_name,
                       (SELECT at.destination_name FROM alumni_tracking at WHERE at.student_id = s.id ORDER BY at.id DESC LIMIT 1) as alumni_destination,
                       (SELECT at.graduation_year FROM alumni_tracking at WHERE at.student_id = s.id ORDER BY at.id DESC LIMIT 1) as alumni_grad_year
                FROM students s 
                JOIN units u ON s.unit_id = u.id 
                LEFT JOIN users pu ON s.parent_user_id = pu.id 
                WHERE s.unit_id = ? AND s.status IN ('Lulus', 'Pindah', 'Alumni')";
        $params = [$unitId];

        if (!empty($filterStatus) && in_array($filterStatus, ['Lulus', 'Pindah', 'Alumni'])) {
            if ($filterStatus === 'Lulus') {
                $sql .= " AND s.status IN ('Lulus', 'Alumni')";
            } else {
                $sql .= " AND s.status = ?";
                $params[] = $filterStatus;
            }
        }

        if (!empty($filterNoKk)) {
            $sql .= " AND s.no_kk LIKE ?";
            $params[] = '%' . $filterNoKk . '%';
        }

        if (!empty($filterQuery)) {
            $sql .= " AND (s.nama LIKE ? OR s.nis LIKE ? OR s.nisn LIKE ?)";
            $params[] = '%' . $filterQuery . '%';
            $params[] = '%' . $filterQuery . '%';
            $params[] = '%' . $filterQuery . '%';
        }

        $sql .= " ORDER BY s.updated_at DESC, s.nama ASC";
        $students = Database::fetchAll($sql, $params);
        $units = Database::fetchAll("SELECT * FROM units ORDER BY id ASC");

        $this->view('master/students_inactive', [
            'pageTitle'     => 'Data Siswa Lulus & Pindah (Alumni & Mutasi)',
            'students'      => $students,
            'stats'         => $stats,
            'units'         => $units,
            'unitId'        => $unitId,
            'filterStatus'  => $filterStatus,
            'filterNoKk'    => $filterNoKk,
            'filterQuery'   => $filterQuery
        ]);
    }

    public function reactivateStudent(): void {
        $this->requireRole(['operator_sekolah', 'operator_yayasan']);
        $studentId = (int)($_POST['student_id'] ?? 0);
        $unitId = Auth::hasRole('operator_sekolah') ? Auth::unitId() : (int)($_POST['unit_id'] ?? Auth::unitId());

        $std = Database::fetch("SELECT * FROM students WHERE id = ? AND unit_id = ?", [$studentId, $unitId]);
        if ($std) {
            Database::execute("UPDATE students SET status = 'Aktif', updated_at = NOW() WHERE id = ?", [$studentId]);
            AuditLog::log('REACTIVATE_STUDENT', 'students', $studentId, $std, ['status' => 'Aktif']);
            $this->setFlash('success', "Siswa '{$std['nama']}' (NIS: {$std['nis']}) berhasil diaktifkan kembali dan kini muncul di Data Siswa Aktif & Penempatan Rombel.");
        } else {
            $this->setFlash('danger', "Siswa tidak ditemukan atau bukan bagian dari unit ini.");
        }
        $this->redirect(Auth::baseUrl() . '/students/alumni-mutasi');
    }

    public function exportInactiveStudents(): void {
        $this->requireRole(['operator_sekolah', 'operator_yayasan']);
        $unitId = Auth::hasRole('operator_sekolah') ? Auth::unitId() : (int)($_GET['unit_id'] ?? Auth::unitId());

        $rows = Database::fetchAll(
            "SELECT s.nis, s.nisn, s.nik, s.no_kk, s.nama, s.gender, s.status, s.birthplace, s.birthdate, s.father_name, s.parent_phone, u.name as unit_name 
             FROM students s 
             JOIN units u ON s.unit_id = u.id 
             WHERE s.unit_id = ? AND s.status IN ('Lulus', 'Pindah', 'Alumni') 
             ORDER BY s.status ASC, s.nama ASC",
            [$unitId]
        );
        $headers = ['NIS', 'NISN', 'NIK', 'Nomor KK', 'Nama Siswa', 'JK', 'Status', 'Tempat Lahir', 'Tgl Lahir', 'Nama Ayah/Wali', 'No. HP Ortu', 'Unit'];
        ExportHelper::excel('Data_Siswa_Lulus_Pindah_' . date('Ymd'), $headers, $rows, 'DATA SISWA LULUS & PINDAH YAYASAN ISLAM AL KAHFI BATAM');
    }

    private static bool $studentDapodikSchemaChecked = false;

    /**
     * Guard defensif idempoten untuk 13 kolom tambahan Dapodik pada tabel students.
     */
    private function ensureStudentDapodikSchema(): void {
        if (self::$studentDapodikSchemaChecked) {
            return;
        }
        self::$studentDapodikSchemaChecked = true;
        try {
            $cols = [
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
            foreach ($cols as $col => $def) {
                $exists = Database::fetch(
                    "SELECT COUNT(*) as c FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'students' AND COLUMN_NAME = ?",
                    [$col]
                );
                if ((int)($exists['c'] ?? 0) === 0) {
                    Database::execute("ALTER TABLE `students` ADD COLUMN `{$col}` {$def}");
                }
            }
        } catch (\Throwable $e) {
            // Abaikan bila tanpa privilege DDL di runtime
        }
    }

    /**
     * Normalisasi pembacaan angka panjang dari Excel (NIK, No KK, NISN, NIPD, HP)
     * agar tidak menjadi notasi ilmiah (2,17101E+15) dan mendeteksi nilai yang sudah korup.
     */
    private function normalizeExcelIdNumber($rawVal, string $type = 'generic'): array {
        if ($rawVal === null) {
            return ['value' => '', 'corrupted' => false, 'warning' => ''];
        }

        if (is_int($rawVal) || is_float($rawVal)) {
            $str = sprintf('%.0f', $rawVal);
        } else {
            $str = trim((string)$rawVal);
        }

        if ($str === '' || $str === '-' || strtoupper($str) === 'NULL') {
            return ['value' => '', 'corrupted' => false, 'warning' => ''];
        }

        // Deteksi string notasi ilmiah rusak seperti "2,17101E+15" atau "2.17101E+15"
        if (preg_match('/^\d+[.,]\d+e[+-]?\d+$/i', $str)) {
            return [
                'value'     => $str,
                'corrupted' => true,
                'warning'   => "Format ilmiah rusak ({$str}) — digit asli terpotong oleh Excel, harap perbaiki."
            ];
        }

        // Bersihkan trailing .0 bila angka bulat
        if (preg_match('/^(\d+)\.0+$/', $str, $m)) {
            $str = $m[1];
        }

        // Hapus spasi/tanda petik tunggal di awal
        $str = ltrim($str, "'");
        $str = trim($str);

        if ($type === 'phone') {
            $digits = preg_replace('/[^0-9]/', '', $str);
            if ($digits !== '' && str_starts_with($digits, '8') && strlen($digits) >= 9 && strlen($digits) <= 13) {
                $digits = '0' . $digits;
            }
            return ['value' => $digits !== '' ? $digits : $str, 'corrupted' => false, 'warning' => ''];
        }

        if (in_array($type, ['nik', 'no_kk'], true)) {
            $digits = preg_replace('/\s+/', '', $str);
            if ($digits !== '' && (!ctype_digit($digits) || strlen($digits) !== 16)) {
                return [
                    'value'     => $digits,
                    'corrupted' => true,
                    'warning'   => strtoupper($type) . " harus 16 digit (saat ini: " . strlen($digits) . " karakter)."
                ];
            }
            if ($digits !== '' && preg_match('/0{5,}$/', $digits) && strlen($digits) === 16) {
                return [
                    'value'     => $digits,
                    'corrupted' => true,
                    'warning'   => strtoupper($type) . " berakhiran 00000+ (indikasi bekas konversi ilmiah Excel)."
                ];
            }
            return ['value' => $digits, 'corrupted' => false, 'warning' => ''];
        }

        if ($type === 'nisn') {
            $digits = preg_replace('/\s+/', '', $str);
            if ($digits !== '' && ctype_digit($digits) && strlen($digits) === 9) {
                $digits = '0' . $digits;
            }
            return ['value' => $digits, 'corrupted' => false, 'warning' => ''];
        }

        return ['value' => $str, 'corrupted' => false, 'warning' => ''];
    }

    public function saveStudent(): void {
        $this->ensureStudentDapodikSchema();
        $this->requireRole('operator_sekolah');
        $id = (int)($_POST['id'] ?? 0);
        $nis = trim($_POST['nis'] ?? '');
        $nisn = trim($_POST['nisn'] ?? '');
        $nik = trim($_POST['nik'] ?? '');
        $noKk = trim($_POST['no_kk'] ?? '');
        $nama = trim($_POST['nama'] ?? '');
        $gender = $_POST['gender'] ?? 'L';
        $birthplace = trim($_POST['birthplace'] ?? '');
        $birthdate = !empty($_POST['birthdate']) ? $_POST['birthdate'] : null;
        $birthCertNo = trim($_POST['birth_certificate_no'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $rt = trim($_POST['rt'] ?? '');
        $rw = trim($_POST['rw'] ?? '');
        $dusun = trim($_POST['dusun'] ?? '');
        $kelurahan = trim($_POST['kelurahan'] ?? '');
        $kecamatan = trim($_POST['kecamatan'] ?? '');
        $kodePos = trim($_POST['kode_pos'] ?? '');
        $fatherName = trim($_POST['father_name'] ?? '');
        $fatherBirthYear = trim($_POST['father_birth_year'] ?? '');
        $fatherEducation = trim($_POST['father_education'] ?? '');
        $fatherNik = trim($_POST['father_nik'] ?? '');
        $motherName = trim($_POST['mother_name'] ?? '');
        $motherBirthYear = trim($_POST['mother_birth_year'] ?? '');
        $motherEducation = trim($_POST['mother_education'] ?? '');
        $motherNik = trim($_POST['mother_nik'] ?? '');
        $parentPhone = trim($_POST['parent_phone'] ?? '');
        $parentEmail = trim($_POST['parent_email'] ?? '');
        $classId = (int)($_POST['class_id'] ?? 0);
        $status = $_POST['status'] ?? 'Aktif';
        if (!in_array($status, ['Aktif', 'Lulus', 'Pindah', 'Alumni'], true)) {
            $status = 'Aktif';
        }
        $unitId = Auth::unitId();
        $taId = Auth::academicYearId();

        $parentUserId = null;
        if ($noKk !== '') {
            $parentUser = Database::fetch("SELECT id FROM users WHERE username = ?", [$noKk]);
            if (!$parentUser) {
                $pwdHash = password_hash('password123', PASSWORD_DEFAULT);
                Database::execute(
                    "INSERT INTO users (username, password_hash, email, full_name, phone, is_active, force_change_password) VALUES (?, ?, ?, ?, ?, 1, 1)",
                    [$noKk, $pwdHash, $parentEmail, $fatherName ?: "Orang Tua {$nama}", $parentPhone]
                );
                $parentUserId = (int)Database::lastInsertId();
                Database::execute("INSERT INTO user_roles (user_id, role_id, is_primary) SELECT ?, id, 1 FROM roles WHERE name = 'orang_tua'", [$parentUserId]);
            } else {
                $parentUserId = (int)$parentUser['id'];
            }
        }

        if ($id > 0) {
            $old = $this->assertUnitOwnership('students', $id);
            Database::execute(
                "UPDATE students
                 SET nis = ?, nisn = ?, nik = ?, no_kk = ?, nama = ?, gender = ?, birthplace = ?, birthdate = ?, birth_certificate_no = ?,
                     address = ?, rt = ?, rw = ?, dusun = ?, kelurahan = ?, kecamatan = ?, kode_pos = ?,
                     father_name = ?, father_birth_year = ?, father_education = ?, father_nik = ?,
                     mother_name = ?, mother_birth_year = ?, mother_education = ?, mother_nik = ?,
                     parent_phone = ?, parent_email = ?, parent_user_id = ?, status = ?, updated_at = NOW()
                 WHERE id = ?",
                [
                    $nis, $nisn, $nik, $noKk, $nama, $gender, $birthplace, $birthdate, $birthCertNo ?: null,
                    $address, $rt ?: null, $rw ?: null, $dusun ?: null, $kelurahan ?: null, $kecamatan ?: null, $kodePos ?: null,
                    $fatherName, $fatherBirthYear ?: null, $fatherEducation ?: null, $fatherNik ?: null,
                    $motherName, $motherBirthYear ?: null, $motherEducation ?: null, $motherNik ?: null,
                    $parentPhone, $parentEmail, $parentUserId, $status, $id
                ]
            );
            $studentId = $id;
            AuditLog::log('UPDATE_STUDENT', 'students', $id, $old, $_POST);
            $this->setFlash('success', 'Data siswa berhasil diperbarui.');
        } else {
            Database::execute(
                "INSERT INTO students (
                    nis, nisn, nik, no_kk, nama, gender, birthplace, birthdate, birth_certificate_no,
                    address, rt, rw, dusun, kelurahan, kecamatan, kode_pos,
                    father_name, father_birth_year, father_education, father_nik,
                    mother_name, mother_birth_year, mother_education, mother_nik,
                    parent_phone, parent_email, parent_user_id, unit_id, status
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [
                    $nis, $nisn, $nik, $noKk, $nama, $gender, $birthplace, $birthdate, $birthCertNo ?: null,
                    $address, $rt ?: null, $rw ?: null, $dusun ?: null, $kelurahan ?: null, $kecamatan ?: null, $kodePos ?: null,
                    $fatherName, $fatherBirthYear ?: null, $fatherEducation ?: null, $fatherNik ?: null,
                    $motherName, $motherBirthYear ?: null, $motherEducation ?: null, $motherNik ?: null,
                    $parentPhone, $parentEmail, $parentUserId, $unitId, $status
                ]
            );
            $studentId = (int)Database::lastInsertId();
            AuditLog::log('CREATE_STUDENT', 'students', $studentId, null, $_POST);
            $this->setFlash('success', 'Siswa baru berhasil ditambahkan' . ($noKk !== '' ? ' dan diintegrasikan ke akun Orang Tua (No. KK: ' . $noKk . ').' : '.'));
        }

        // Jika status bukan Aktif, keluarkan siswa dari kelas/rombel
        if ($status !== 'Aktif') {
            $classId = 0;
        }

        // Penempatan kelas siswa (Single Active Enrollment per Tahun Ajaran)
        if ($studentId > 0) {
            if ($classId > 0) {
                Database::execute(
                    "INSERT INTO class_students (class_id, student_id, academic_year_id, status) 
                     VALUES (?, ?, ?, 'Aktif') 
                     ON DUPLICATE KEY UPDATE class_id = VALUES(class_id), status = 'Aktif'",
                    [$classId, $studentId, $taId]
                );
            } else {
                // Jika dipilih 'Belum Ditentukan' (0), keluarkan dari kelas aktif di tahun ajaran ini
                Database::execute(
                    "DELETE FROM class_students WHERE student_id = ? AND academic_year_id = ?",
                    [$studentId, $taId]
                );
            }
        }

        $this->redirect(Auth::baseUrl() . '/students');
    }

    public function printParentCard(string $id): void {
        $this->requireRole('operator_sekolah');
        $this->assertUnitOwnership('students', (int)$id);
        $std = Database::fetch(
            "SELECT s.*, u.name as unit_name, pu.username as kk_user 
             FROM students s 
             JOIN units u ON s.unit_id = u.id 
             JOIN users pu ON s.parent_user_id = pu.id 
             WHERE s.id = ?",
            [(int)$id]
        );
        if (!$std) {
            die('Data siswa tidak ditemukan.');
        }

        $unit = Database::fetch("SELECT * FROM units WHERE id = ?", [$std['unit_id']]);
        $kop = ExportHelper::renderKop($unit);

        $html = "
        <html>
        <head>
            <style>
                body { font-family: Helvetica, Arial, sans-serif; font-size: 13px; color: #111; }
                .card-box { border: 2px solid #1e3a8a; border-radius: 12px; padding: 20px; max-width: 500px; margin: 20px auto; background: #f8fafc; }
                table { width: 100%; border-collapse: collapse; margin-top: 10px; }
                td { padding: 6px 4px; vertical-align: top; }
            </style>
        </head>
        <body>
            <div class='card-box'>
                {$kop}
                <h3 style='text-align: center; color: #1e3a8a; margin-top: 0;'>KARTU AKUN AKSES ORANG TUA SANTRI</h3>
                <p style='text-align: center; font-size: 11px; color: #555;'>Gunakan informasi login berikut untuk mengakses Rapor, Tagihan SPP, dan Survei Sekolah:</p>
                <table>
                    <tr><td style='width: 140px; font-weight: bold;'>Nama Santri</td><td>: {$std['nama']}</td></tr>
                    <tr><td style='font-weight: bold;'>NIS / NISN</td><td>: {$std['nis']} / " . ($std['nisn'] ?: '-') . "</td></tr>
                    <tr><td style='font-weight: bold;'>Unit Sekolah</td><td>: {$std['unit_name']}</td></tr>
                    <tr><td style='font-weight: bold;'>Nama Orang Tua</td><td>: {$std['father_name']}</td></tr>
                    <tr style='background: #e0f2fe;'><td style='font-weight: bold; color: #0369a1;'>Username (No. KK)</td><td style='font-weight: bold; color: #0369a1;'>: {$std['kk_user']}</td></tr>
                    <tr style='background: #e0f2fe;'><td style='font-weight: bold; color: #0369a1;'>Password Sementara</td><td style='font-weight: bold; color: #0369a1;'>: password123</td></tr>
                </table>
                <div style='margin-top: 16px; font-size: 10px; color: #666; border-top: 1px dashed #ccc; padding-top: 8px;'>
                    * Wajib ganti password saat login pertama kali. Satu akun No. KK berlaku untuk seluruh anak di Yayasan Islam Al Kahfi Batam.
                </div>
            </div>
        </body>
        </html>
        ";
        ExportHelper::pdf($html, 'Kartu_Akun_Ortu_' . $std['nis'], 'A4', 'portrait', true);
    }

    /**
     * Bangun header 28 kolom resmi format Dapodik (baris 1-4 kop, baris 5-6 header bertingkat)
     * dan tulis baris data dengan paksa format Teks (TYPE_STRING) pada semua angka identitas/HP.
     */
    private function populateDapodikStudentSheet(
        \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet,
        string $unitName,
        string $unitAddress,
        array $rows
    ): void {
        $sheet->setCellValue('A1', 'Daftar Peserta Didik');
        $sheet->setCellValue('A2', strtoupper($unitName));
        $sheet->setCellValue('A3', $unitAddress ?: 'Kecamatan Kec. Batam Kota, Kabupaten Kota Batam, Provinsi Prov. Kepulauan Riau');
        $sheet->setCellValue('A4', 'Tanggal Unduh: ' . date('Y-m-d H:i:s'));
        $sheet->setCellValue('C4', 'Pengunduh: ' . (Auth::user()['full_name'] ?? 'Operator Sekolah'));
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $sheet->getStyle('A2')->getFont()->setBold(true)->setSize(11);

        // Baris 5 & 6: Header bertingkat identik Dapodik (A..AB)
        $singleHeaders = [
            'A' => 'No',
            'B' => 'Nama',
            'C' => 'NIPD',
            'D' => 'JK',
            'E' => 'NISN',
            'F' => 'Tempat Lahir',
            'G' => 'Tanggal Lahir',
            'H' => 'NIK',
            'I' => 'Alamat',
            'J' => 'RT',
            'K' => 'RW',
            'L' => 'Dusun',
            'M' => 'Kelurahan',
            'N' => 'Kecamatan',
            'O' => 'Kode Pos',
            'P' => 'HP',
            'Q' => 'E-Mail',
            'Z' => 'Rombel Saat Ini',
            'AA' => 'No Registrasi Akta Lahir',
            'AB' => 'No KK',
        ];
        foreach ($singleHeaders as $col => $label) {
            $sheet->setCellValue("{$col}5", $label);
            $sheet->mergeCells("{$col}5:{$col}6");
        }

        $sheet->setCellValue('R5', 'Data Ayah');
        $sheet->mergeCells('R5:U5');
        $sheet->setCellValue('R6', 'Nama');
        $sheet->setCellValue('S6', 'Tahun Lahir');
        $sheet->setCellValue('T6', 'Jenjang Pendidikan');
        $sheet->setCellValue('U6', 'NIK');

        $sheet->setCellValue('V5', 'Data Ibu');
        $sheet->mergeCells('V5:Y5');
        $sheet->setCellValue('V6', 'Nama');
        $sheet->setCellValue('W6', 'Tahun Lahir');
        $sheet->setCellValue('X6', 'Jenjang Pendidikan');
        $sheet->setCellValue('Y6', 'NIK');

        $sheet->getStyle('A5:AB6')->applyFromArray([
            'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill'      => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => '047857']],
            'alignment' => [
                'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
                'vertical'   => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER,
                'wrapText'   => true,
            ],
            'borders'   => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN]],
        ]);
        $sheet->getRowDimension(5)->setRowHeight(22);
        $sheet->getRowDimension(6)->setRowHeight(22);

        $strType = \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING;
        $textCols = ['C', 'E', 'H', 'J', 'K', 'O', 'P', 'S', 'U', 'W', 'Y', 'AA', 'AB'];
        $rowNum = 7;
        foreach ($rows as $idx => $r) {
            $sheet->setCellValue("A{$rowNum}", $idx + 1);
            $sheet->setCellValueExplicit("B{$rowNum}", (string)($r['nama'] ?? ''), $strType);
            $sheet->setCellValueExplicit("C{$rowNum}", (string)($r['nis'] ?? ''), $strType);
            $sheet->setCellValue("D{$rowNum}", (string)($r['gender'] ?? 'L'));
            $sheet->setCellValueExplicit("E{$rowNum}", (string)($r['nisn'] ?? ''), $strType);
            $sheet->setCellValueExplicit("F{$rowNum}", (string)($r['birthplace'] ?? ''), $strType);
            $sheet->setCellValueExplicit("G{$rowNum}", (string)($r['birthdate'] ?? ''), $strType);
            $sheet->setCellValueExplicit("H{$rowNum}", (string)($r['nik'] ?? ''), $strType);
            $sheet->setCellValueExplicit("I{$rowNum}", (string)($r['address'] ?? ''), $strType);
            $sheet->setCellValueExplicit("J{$rowNum}", (string)($r['rt'] ?? ''), $strType);
            $sheet->setCellValueExplicit("K{$rowNum}", (string)($r['rw'] ?? ''), $strType);
            $sheet->setCellValueExplicit("L{$rowNum}", (string)($r['dusun'] ?? ''), $strType);
            $sheet->setCellValueExplicit("M{$rowNum}", (string)($r['kelurahan'] ?? ''), $strType);
            $sheet->setCellValueExplicit("N{$rowNum}", (string)($r['kecamatan'] ?? ''), $strType);
            $sheet->setCellValueExplicit("O{$rowNum}", (string)($r['kode_pos'] ?? ''), $strType);
            $sheet->setCellValueExplicit("P{$rowNum}", (string)($r['parent_phone'] ?? ''), $strType);
            $sheet->setCellValueExplicit("Q{$rowNum}", (string)($r['parent_email'] ?? ''), $strType);
            $sheet->setCellValueExplicit("R{$rowNum}", (string)($r['father_name'] ?? ''), $strType);
            $sheet->setCellValueExplicit("S{$rowNum}", (string)($r['father_birth_year'] ?? ''), $strType);
            $sheet->setCellValueExplicit("T{$rowNum}", (string)($r['father_education'] ?? ''), $strType);
            $sheet->setCellValueExplicit("U{$rowNum}", (string)($r['father_nik'] ?? ''), $strType);
            $sheet->setCellValueExplicit("V{$rowNum}", (string)($r['mother_name'] ?? ''), $strType);
            $sheet->setCellValueExplicit("W{$rowNum}", (string)($r['mother_birth_year'] ?? ''), $strType);
            $sheet->setCellValueExplicit("X{$rowNum}", (string)($r['mother_education'] ?? ''), $strType);
            $sheet->setCellValueExplicit("Y{$rowNum}", (string)($r['mother_nik'] ?? ''), $strType);
            $sheet->setCellValueExplicit("Z{$rowNum}", (string)($r['class_name'] ?? ''), $strType);
            $sheet->setCellValueExplicit("AA{$rowNum}", (string)($r['birth_certificate_no'] ?? ''), $strType);
            $sheet->setCellValueExplicit("AB{$rowNum}", (string)($r['no_kk'] ?? ''), $strType);
            $rowNum++;
        }

        $maxFormatRow = max($rowNum, 200);
        foreach ($textCols as $tc) {
            $sheet->getStyle("{$tc}7:{$tc}{$maxFormatRow}")
                ->getNumberFormat()
                ->setFormatCode(\PhpOffice\PhpSpreadsheet\Style\NumberFormat::FORMAT_TEXT);
        }

        $allCols = array_merge(range('A', 'Z'), ['AA', 'AB']);
        foreach ($allCols as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
    }

    public function exportStudents(): void {
        $this->ensureStudentDapodikSchema();
        $this->requireRole(['operator_sekolah', 'operator_yayasan']);
        $unitId = Auth::hasRole('operator_sekolah') ? Auth::unitId() : (int)($_GET['unit_id'] ?? Auth::unitId());
        $taId = Auth::academicYearId();

        $unit = Database::fetch("SELECT code, name, address FROM units WHERE id = ?", [$unitId]);
        $uCode = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($unit['code'] ?? 'UNIT'));

        $rows = Database::fetchAll(
            "SELECT s.*,
                    COALESCE(
                        (SELECT c2.name FROM class_students cs2 JOIN classes c2 ON cs2.class_id = c2.id
                         WHERE cs2.student_id = s.id AND cs2.status = 'Aktif' AND c2.academic_year_id = ?
                         ORDER BY cs2.id DESC LIMIT 1),
                        ''
                    ) as class_name
             FROM students s
             WHERE s.unit_id = ? AND s.status = 'Aktif'
             ORDER BY class_name ASC, s.nama ASC",
            [$taId, $unitId]
        );

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Daftar Peserta Didik');

        $this->populateDapodikStudentSheet($sheet, (string)($unit['name'] ?? 'Unit Sekolah'), (string)($unit['address'] ?? ''), $rows);

        $filename = 'Daftar_Peserta_Didik_' . $uCode . '_' . date('Ymd') . '.xlsx';
        if (ob_get_length()) {
            @ob_end_clean();
        }
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: max-age=0');

        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }

    public function templateStudents(): void {
        $this->ensureStudentDapodikSchema();
        $this->requireRole(['operator_sekolah', 'operator_yayasan']);
        $isYayasan = Auth::hasRole('operator_yayasan');
        $unitId = $isYayasan ? (int)($_GET['unit_id'] ?? Auth::unitId()) : Auth::unitId();
        $taId = Auth::academicYearId();

        $unit = Database::fetch("SELECT code, name, address FROM units WHERE id = ?", [$unitId]);
        $uCode = $unit['code'] ?? 'SCH';

        $classes = Database::fetchAll("SELECT id, name FROM classes WHERE unit_id = ? AND academic_year_id = ? ORDER BY name ASC", [$unitId, $taId]);
        $classCount = count($classes);
        $sampleClass = $classCount > 0 ? $classes[0]['name'] : '';

        $sampleRows = [[
            'nama'                 => 'Muhammad Fatih',
            'nis'                  => $uCode . '-' . date('Y') . '001',
            'gender'               => 'L',
            'nisn'                 => '0123456789',
            'birthplace'           => 'Batam',
            'birthdate'            => '2014-05-15',
            'nik'                  => '2171010101140001',
            'address'              => 'Perum Beverly Green Blok A5 No 1',
            'rt'                   => '2',
            'rw'                   => '6',
            'dusun'                => 'Belian',
            'kelurahan'            => 'Belian',
            'kecamatan'            => 'Kec. Batam Kota',
            'kode_pos'             => '29464',
            'parent_phone'         => '081234567890',
            'parent_email'         => 'fauzi.ortu@gmail.com',
            'father_name'          => 'Fauzi Rahmat',
            'father_birth_year'    => '1984',
            'father_education'     => 'S1',
            'father_nik'           => '2171010101840001',
            'mother_name'          => 'Siti Aminah',
            'mother_birth_year'    => '1987',
            'mother_education'     => 'S1',
            'mother_nik'           => '2171010101870002',
            'class_name'           => $sampleClass,
            'birth_certificate_no' => '2171-LU-15052014-0001',
            'no_kk'                => '2171010101100001',
        ]];

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Daftar Peserta Didik');

        $this->populateDapodikStudentSheet($sheet, (string)($unit['name'] ?? 'Unit Sekolah'), (string)($unit['address'] ?? ''), $sampleRows);

        if ($classCount > 0) {
            $refSheet = $spreadsheet->createSheet();
            $refSheet->setTitle('_RefClasses');
            foreach ($classes as $idx => $c) {
                $rowNum = $idx + 1;
                $refSheet->setCellValue("A{$rowNum}", $c['name']);
            }
            $refSheet->setSheetState(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet::SHEETSTATE_HIDDEN);

            $valClass = $sheet->getDataValidation('Z7:Z500');
            $valClass->setType(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::TYPE_LIST);
            $valClass->setErrorStyle(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::STYLE_STOP);
            $valClass->setAllowBlank(true);
            $valClass->setShowDropDown(true);
            $valClass->setShowErrorMessage(true);
            $valClass->setErrorTitle('Rombel / Kelas Tidak Valid');
            $valClass->setError('Pilih rombel dari daftar kelas resmi unit ini.');
            $valClass->setFormula1("_RefClasses!\$A\$1:\$A\${$classCount}");
        }

        $valGender = $sheet->getDataValidation('D7:D500');
        $valGender->setType(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::TYPE_LIST);
        $valGender->setErrorStyle(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::STYLE_STOP);
        $valGender->setAllowBlank(false);
        $valGender->setShowDropDown(true);
        $valGender->setShowErrorMessage(true);
        $valGender->setErrorTitle('JK Tidak Valid');
        $valGender->setError('Pilih L atau P.');
        $valGender->setFormula1('"L,P"');

        $spreadsheet->setActiveSheetIndex(0);

        if (ob_get_length()) {
            @ob_end_clean();
        }
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="Template_Dapodik_Siswa_' . $uCode . '.xlsx"');
        header('Cache-Control: max-age=0');
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }

    public function importStudents(): void {
        $this->requireRole(['operator_sekolah', 'operator_yayasan']);
        $isYayasan = Auth::hasRole('operator_yayasan');
        $unitId = $isYayasan ? (int)($_POST['unit_id'] ?? Auth::unitId()) : Auth::unitId();
        $taId = Auth::academicYearId();

        if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            $this->setFlash('danger', 'Berkas Excel tidak valid atau gagal diunggah.');
            $this->redirect(Auth::baseUrl() . '/students');
            return;
        }

        $tmpFile = $_FILES['file']['tmp_name'];
        $ext = strtolower(pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['xlsx', 'xls'])) {
            $this->setFlash('danger', 'Hanya berkas Excel dengan ekstensi .xlsx atau .xls yang diperbolehkan.');
            $this->redirect(Auth::baseUrl() . '/students');
            return;
        }

        // Load classes map for this unit & academic year
        $classesRaw = Database::fetchAll("SELECT id, name FROM classes WHERE unit_id = ? AND academic_year_id = ?", [$unitId, $taId]);
        $classMap = [];
        foreach ($classesRaw as $c) {
            $classMap[strtolower(trim($c['name']))] = (int)$c['id'];
        }

        $parentRole = Database::fetch("SELECT id FROM roles WHERE name = 'orang_tua'");
        $parentRoleId = $parentRole ? (int)$parentRole['id'] : 13;

        try {
            $spreadsheet = IOFactory::load($tmpFile);
            $sheet = $spreadsheet->getActiveSheet();
            $highestRow = $sheet->getHighestRow();
        } catch (\Throwable $e) {
            $this->setFlash('danger', 'Gagal membaca berkas Excel: ' . $e->getMessage());
            $this->redirect(Auth::baseUrl() . '/students');
            return;
        }

        $imported = 0;
        $skipped = 0;
        $errors = [];

        for ($row = 2; $row <= $highestRow; $row++) {
            $nama = trim((string)$sheet->getCell("B{$row}")->getValue());
            if (empty($nama)) continue;

            $nis = trim((string)$sheet->getCell("C{$row}")->getValue());
            $nisn = trim((string)$sheet->getCell("D{$row}")->getValue());
            $nik = trim((string)$sheet->getCell("E{$row}")->getValue());
            // Gender - Validasi tegas untuk copas tidak valid
            $genderRaw = strtoupper(trim((string)$sheet->getCell("F{$row}")->getValue()));
            if (empty($genderRaw) || !in_array($genderRaw, ['L', 'P', 'LAKI-LAKI', 'PEREMPUAN'], true)) {
                $skipped++;
                $errors[] = "Baris {$row} ({$nama}): Jenis Kelamin '{$genderRaw}' tidak valid (wajib pilih L atau P dari dropdown).";
                continue;
            }
            $gender = str_starts_with($genderRaw, 'P') ? 'P' : 'L';

            $birthplace = trim((string)$sheet->getCell("G{$row}")->getValue());
            $birthdate = trim((string)$sheet->getCell("H{$row}")->getValue());
            if (is_numeric($birthdate) && $birthdate > 0) {
                $birthdate = date('Y-m-d', \PhpOffice\PhpSpreadsheet\Shared\Date::excelToTimestamp($birthdate));
            } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $birthdate)) {
                $birthdate = null;
            }

            $noKk = trim((string)$sheet->getCell("I{$row}")->getValue());
            $fatherName = trim((string)$sheet->getCell("J{$row}")->getValue());
            $parentPhone = trim((string)$sheet->getCell("K{$row}")->getValue());
            
            // Email Orang Tua (Kolom L)
            $colLVal = trim((string)$sheet->getCell("L{$row}")->getValue());
            $colMVal = trim((string)$sheet->getCell("M{$row}")->getValue());
            
            // Cek backward compatibility jika user memakai template lama (tanpa kolom Email)
            $parentEmail = '';
            $classNameRaw = '';
            if (filter_var($colLVal, FILTER_VALIDATE_EMAIL)) {
                $parentEmail = $colLVal;
                $classNameRaw = $colMVal;
            } elseif (!empty($colMVal)) {
                $parentEmail = $colLVal;
                $classNameRaw = $colMVal;
            } else {
                // Jika kolom M kosong dan kolom L cocok dengan nama kelas, anggap template lama
                if (isset($classMap[strtolower($colLVal)])) {
                    $classNameRaw = $colLVal;
                } else {
                    $parentEmail = $colLVal;
                    $classNameRaw = $colMVal;
                }
            }

            // Validasi format email jika diisi
            if (!empty($parentEmail) && !filter_var($parentEmail, FILTER_VALIDATE_EMAIL)) {
                $skipped++;
                $errors[] = "Baris {$row} ({$nama}): Format email orang tua '{$parentEmail}' tidak valid.";
                continue;
            }
            
            // Kelas Penempatan - Validasi tegas untuk copas yang tidak ada di dropdown kelas
            $className = strtolower($classNameRaw);
            if (!empty($className)) {
                if (!isset($classMap[$className])) {
                    $skipped++;
                    $errors[] = "Baris {$row} ({$nama}): Kelas '{$classNameRaw}' tidak valid / tidak ada dalam daftar dropdown kelas aktif di unit ini.";
                    continue;
                }
            }

            if (empty($nis)) {
                $skipped++;
                $errors[] = "Baris {$row} ({$nama}): NIS wajib diisi.";
                continue;
            }

            $sCheck = Database::fetch("SELECT id FROM students WHERE nis = ?", [$nis]);
            if ($sCheck) {
                $skipped++;
                $errors[] = "Baris {$row}: NIS '{$nis}' sudah terdaftar untuk siswa lain.";
                continue;
            }

            if (empty($noKk)) {
                $noKk = 'KK-' . $nis;
            }

            $parentUser = Database::fetch("SELECT id, email FROM users WHERE username = ?", [$noKk]);
            if (!$parentUser) {
                $pHash = password_hash('password123', PASSWORD_DEFAULT);
                $pName = !empty($fatherName) ? $fatherName : ('Orang Tua ' . $nama);
                Database::execute(
                    "INSERT INTO users (username, password_hash, full_name, email, phone, unit_id, is_active, force_change_password)
                     VALUES (?, ?, ?, ?, ?, ?, 1, 0)",
                    [$noKk, $pHash, $pName, $parentEmail ?: null, $parentPhone ?: null, $unitId]
                );
                $parentUserId = (int)Database::lastInsertId();
                Database::execute("INSERT IGNORE INTO user_roles (user_id, role_id, is_primary) VALUES (?, ?, 1)", [$parentUserId, $parentRoleId]);
            } else {
                $parentUserId = (int)$parentUser['id'];
                $updateUserSql = "UPDATE users SET ";
                $updateUserParams = [];
                $updates = [];
                if (!empty($parentPhone)) {
                    $updates[] = "phone = COALESCE(NULLIF(phone, ''), ?)";
                    $updateUserParams[] = $parentPhone;
                }
                if (!empty($parentEmail)) {
                    $updates[] = "email = COALESCE(NULLIF(email, ''), ?)";
                    $updateUserParams[] = $parentEmail;
                }
                if (!empty($updates)) {
                    $updateUserSql .= implode(', ', $updates) . " WHERE id = ?";
                    $updateUserParams[] = $parentUserId;
                    Database::execute($updateUserSql, $updateUserParams);
                }
            }

            Database::execute(
                "INSERT INTO students (unit_id, parent_user_id, nis, nisn, nik, no_kk, nama, gender, birthplace, birthdate, father_name, parent_phone, parent_email, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Aktif')",
                [$unitId, $parentUserId, $nis, $nisn ?: null, $nik ?: null, $noKk, $nama, $gender, $birthplace ?: null, $birthdate, $fatherName ?: null, $parentPhone ?: null, $parentEmail ?: null]
            );
            $newStudentId = (int)Database::lastInsertId();

            if (!empty($className) && isset($classMap[$className])) {
                $targetClassId = $classMap[$className];
                Database::execute(
                    "INSERT INTO class_students (class_id, student_id, academic_year_id, status)
                     VALUES (?, ?, ?, 'Aktif')
                     ON DUPLICATE KEY UPDATE class_id = VALUES(class_id)",
                    [$targetClassId, $newStudentId, $taId]
                );
            }

            AuditLog::log('IMPORT_STUDENT', 'students', $newStudentId, null, [
                'nis' => $nis, 'no_kk' => $noKk, 'unit_id' => $unitId
            ]);

            $imported++;
        }

        if ($imported > 0) {
            $msg = "Berhasil mengimpor {$imported} data santri baru.";
            if ($skipped > 0) {
                $msg .= " ({$skipped} baris dilewati).";
            }
            $this->setFlash('success', $msg);
        } else {
            $this->setFlash('warning', 'Tidak ada data siswa yang berhasil diimpor. ' . implode(' ', array_slice($errors, 0, 3)));
        }

        $this->redirect(Auth::baseUrl() . '/students');
    }

    // --- VERIFIKASI PRA-IMPOR SISWA (FORMAT 28 KOLOM DAPODIK, ANCHOR NIS, KONFLIK KK & ROMBEL KETAT) ---
    public function verifyImportStudents(): void {
        $this->ensureStudentDapodikSchema();
        $this->requireRole(['operator_sekolah', 'operator_yayasan']);
        $isYayasan = Auth::hasRole('operator_yayasan');
        $unitId = $isYayasan ? (int)($_POST['unit_id'] ?? Auth::unitId()) : Auth::unitId();
        $taId = Auth::academicYearId();

        $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
            || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

        if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            $msg = 'Berkas Excel tidak valid atau gagal diunggah.';
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'message' => $msg]);
            } else {
                $this->setFlash('danger', $msg);
                $this->redirect(Auth::baseUrl() . "/students?unit_id={$unitId}");
            }
            return;
        }

        $tmpFile = $_FILES['file']['tmp_name'];
        $ext = strtolower(pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['xlsx', 'xls', 'csv'], true)) {
            $msg = 'Hanya berkas Excel (.xlsx, .xls, atau .csv) yang diperbolehkan.';
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'message' => $msg]);
            } else {
                $this->setFlash('danger', $msg);
                $this->redirect(Auth::baseUrl() . "/students?unit_id={$unitId}");
            }
            return;
        }

        // Kelas resmi yang sudah dibuat di sistem (tidak pernah membuat kelas baru dari Excel)
        $classesRaw = Database::fetchAll(
            "SELECT id, name FROM classes WHERE unit_id = ? AND academic_year_id = ? ORDER BY name ASC",
            [$unitId, $taId]
        );
        if (empty($classesRaw)) {
            $classesRaw = Database::fetchAll("SELECT id, name FROM classes WHERE unit_id = ? ORDER BY name ASC", [$unitId]);
        }

        $classList = [];
        $classMap = [];
        $normalizedClassMap = [];
        $normalizeClass = static function ($str): string {
            $str = strtolower(trim((string)$str));
            $str = preg_replace('/^(kelas|kls)\s+/i', '', $str);
            $str = preg_replace('/\s+/', ' ', $str);
            return trim($str);
        };

        foreach ($classesRaw as $c) {
            $cItem = ['id' => (int)$c['id'], 'name' => $c['name']];
            $classList[] = $cItem;
            $classMap[strtolower(trim($c['name']))] = $cItem;
            $normalizedClassMap[$normalizeClass($c['name'])] = $cItem;
        }

        // Peta siswa aktif di unit (Anchor utama: NIS)
        $unitStudentsRaw = Database::fetchAll(
            "SELECT s.*,
                    (SELECT cs2.class_id FROM class_students cs2 WHERE cs2.student_id = s.id AND cs2.academic_year_id = ? AND cs2.status = 'Aktif' ORDER BY cs2.id DESC LIMIT 1) as class_id,
                    (SELECT c2.name FROM class_students cs2 JOIN classes c2 ON cs2.class_id = c2.id WHERE cs2.student_id = s.id AND cs2.academic_year_id = ? AND cs2.status = 'Aktif' ORDER BY cs2.id DESC LIMIT 1) as class_name
             FROM students s
             WHERE s.unit_id = ?",
            [$taId, $taId, $unitId]
        );

        $unitByNis = [];
        $dbKkParents = [];
        foreach ($unitStudentsRaw as $st) {
            $uNis = strtolower(trim((string)($st['nis'] ?? '')));
            if ($uNis !== '') {
                $unitByNis[$uNis] = $st;
            }
            $uKk = trim((string)($st['no_kk'] ?? ''));
            if ($uKk !== '' && !str_starts_with($uKk, 'KK-')) {
                $dbKkParents[$uKk][] = [
                    'student_id'  => (int)$st['id'],
                    'nis'         => (string)$st['nis'],
                    'nama'        => (string)$st['nama'],
                    'father_name' => trim((string)($st['father_name'] ?? '')),
                    'mother_name' => trim((string)($st['mother_name'] ?? '')),
                ];
            }
        }

        $unit = Database::fetch("SELECT name FROM units WHERE id = ?", [$unitId]);
        $unitName = $unit['name'] ?? 'Satuan Unit';

        try {
            $spreadsheet = IOFactory::load($tmpFile);
            $sheet = $spreadsheet->getActiveSheet();
            $highestRow = $sheet->getHighestRow();
        } catch (\Throwable $e) {
            $msg = 'Gagal membaca berkas Excel: ' . $e->getMessage();
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'message' => $msg]);
            } else {
                $this->setFlash('danger', $msg);
                $this->redirect(Auth::baseUrl() . "/students?unit_id={$unitId}");
            }
            return;
        }

        // Deteksi baris mulai data: format Dapodik (baris 5 = header dengan NIPD & Data Ayah, data mulai baris 7) atau fallback baris 2
        $startRow = 2;
        for ($probe = 1; $probe <= min(10, $highestRow); $probe++) {
            $cB = strtolower(trim((string)$sheet->getCell("B{$probe}")->getValue()));
            $cC = strtolower(trim((string)$sheet->getCell("C{$probe}")->getValue()));
            if ($cB === 'nama' && ($cC === 'nipd' || str_contains($cC, 'nis'))) {
                $cR6 = strtolower(trim((string)$sheet->getCell("R" . ($probe + 1))->getValue()));
                $startRow = ($cR6 === 'nama') ? ($probe + 2) : ($probe + 1);
                break;
            }
        }

        $parseDateCell = static function ($raw): string {
            if ($raw === null || $raw === '') return '';
            if (is_numeric($raw)) {
                try {
                    return \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float)$raw)->format('Y-m-d');
                } catch (\Throwable $e) {
                    return '';
                }
            }
            $s = trim((string)$raw);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) return $s;
            $ts = strtotime(str_replace('/', '-', $s));
            return $ts ? date('Y-m-d', $ts) : '';
        };

        $fieldLabels = [
            'nama'                 => 'Nama Lengkap',
            'nisn'                 => 'NISN',
            'nik'                  => 'NIK Siswa',
            'gender'               => 'JK (L/P)',
            'birthplace'           => 'Tempat Lahir',
            'birthdate'            => 'Tanggal Lahir',
            'birth_certificate_no' => 'No. Akta Lahir',
            'address'              => 'Alamat',
            'rt'                   => 'RT',
            'rw'                   => 'RW',
            'dusun'                => 'Dusun',
            'kelurahan'            => 'Kelurahan',
            'kecamatan'            => 'Kecamatan',
            'kode_pos'             => 'Kode Pos',
            'parent_phone'         => 'HP Ortu',
            'parent_email'         => 'E-Mail',
            'father_name'          => 'Nama Ayah',
            'father_birth_year'    => 'Thn Lahir Ayah',
            'father_education'     => 'Pendidikan Ayah',
            'father_nik'           => 'NIK Ayah',
            'mother_name'          => 'Nama Ibu',
            'mother_birth_year'    => 'Thn Lahir Ibu',
            'mother_education'     => 'Pendidikan Ibu',
            'mother_nik'           => 'NIK Ibu',
            'no_kk'                => 'No. KK',
        ];

        $parsedRows = [];
        $fileNisSeen = [];
        $kkGroups = $dbKkParents;
        $newCount = 0;
        $updateCount = 0;
        $missingNisCount = 0;
        $needsClassCount = 0;
        $corruptNumCount = 0;

        for ($row = $startRow; $row <= $highestRow; $row++) {
            $nama = trim((string)($sheet->getCell("B{$row}")->getValue() ?? ''));
            $nisNorm = $this->normalizeExcelIdNumber($sheet->getCell("C{$row}")->getValue(), 'generic');
            $nis = $nisNorm['value'];
            if ($nama === '' && $nis === '') {
                continue;
            }

            $jkRaw = strtoupper(trim((string)($sheet->getCell("D{$row}")->getValue() ?? 'L')));
            $gender = ($jkRaw === 'P' || str_starts_with($jkRaw, 'PEREMPUAN')) ? 'P' : 'L';
            $nisnNorm = $this->normalizeExcelIdNumber($sheet->getCell("E{$row}")->getValue(), 'nisn');
            $birthplace = trim((string)($sheet->getCell("F{$row}")->getValue() ?? ''));
            $birthdate = $parseDateCell($sheet->getCell("G{$row}")->getValue());
            $nikNorm = $this->normalizeExcelIdNumber($sheet->getCell("H{$row}")->getValue(), 'nik');
            $address = trim((string)($sheet->getCell("I{$row}")->getValue() ?? ''));
            $rt = $this->normalizeExcelIdNumber($sheet->getCell("J{$row}")->getValue(), 'generic')['value'];
            $rw = $this->normalizeExcelIdNumber($sheet->getCell("K{$row}")->getValue(), 'generic')['value'];
            $dusun = trim((string)($sheet->getCell("L{$row}")->getValue() ?? ''));
            $kelurahan = trim((string)($sheet->getCell("M{$row}")->getValue() ?? ''));
            $kecamatan = trim((string)($sheet->getCell("N{$row}")->getValue() ?? ''));
            $kodePos = $this->normalizeExcelIdNumber($sheet->getCell("O{$row}")->getValue(), 'generic')['value'];
            $phoneNorm = $this->normalizeExcelIdNumber($sheet->getCell("P{$row}")->getValue(), 'phone');
            $parentEmail = trim((string)($sheet->getCell("Q{$row}")->getValue() ?? ''));

            $fatherName = trim((string)($sheet->getCell("R{$row}")->getValue() ?? ''));
            $fatherYear = trim((string)($sheet->getCell("S{$row}")->getValue() ?? ''));
            if ($fatherYear === '0') $fatherYear = '';
            $fatherEdu = trim((string)($sheet->getCell("T{$row}")->getValue() ?? ''));
            $fatherNikNorm = $this->normalizeExcelIdNumber($sheet->getCell("U{$row}")->getValue(), 'nik');

            $motherName = trim((string)($sheet->getCell("V{$row}")->getValue() ?? ''));
            $motherYear = trim((string)($sheet->getCell("W{$row}")->getValue() ?? ''));
            if ($motherYear === '0') $motherYear = '';
            $motherEdu = trim((string)($sheet->getCell("X{$row}")->getValue() ?? ''));
            $motherNikNorm = $this->normalizeExcelIdNumber($sheet->getCell("Y{$row}")->getValue(), 'nik');

            $rombelExcel = trim((string)($sheet->getCell("Z{$row}")->getValue() ?? ''));
            $aktaNo = trim((string)($sheet->getCell("AA{$row}")->getValue() ?? ''));
            $noKkNorm = $this->normalizeExcelIdNumber($sheet->getCell("AB{$row}")->getValue(), 'no_kk');

            $corruptedFields = [];
            foreach ([
                'nik'        => $nikNorm,
                'father_nik' => $fatherNikNorm,
                'mother_nik' => $motherNikNorm,
                'no_kk'      => $noKkNorm,
            ] as $fKey => $fNorm) {
                if (!empty($fNorm['corrupted'])) {
                    $corruptedFields[$fKey] = $fNorm['warning'];
                }
            }
            if (!empty($corruptedFields)) {
                $corruptNumCount++;
            }

            // Anchor: NIS siswa
            $nisMissing = ($nis === '');
            $nisDuplicateInFile = false;
            if (!$nisMissing) {
                $nisKey = strtolower($nis);
                if (isset($fileNisSeen[$nisKey])) {
                    $nisDuplicateInFile = true;
                } else {
                    $fileNisSeen[$nisKey] = $row;
                }
            } else {
                $missingNisCount++;
            }

            $matchedStudent = (!$nisMissing && isset($unitByNis[strtolower($nis)])) ? $unitByNis[strtolower($nis)] : null;
            $isUpdate = ($matchedStudent !== null);
            if ($isUpdate) {
                $updateCount++;
            } else {
                $newCount++;
            }

            // Cek rombel di sistem (hanya kelas yang sudah dibuat di sistem!)
            $matchedClass = null;
            if ($rombelExcel !== '') {
                $rLow = strtolower($rombelExcel);
                $rNorm = $normalizeClass($rombelExcel);
                if (isset($classMap[$rLow])) {
                    $matchedClass = $classMap[$rLow];
                } elseif (isset($normalizedClassMap[$rNorm])) {
                    $matchedClass = $normalizedClassMap[$rNorm];
                }
            }

            $classStatus = 'matched';
            $classChoice = '';
            if ($matchedClass) {
                $classChoice = (string)$matchedClass['id'];
            } else {
                $classStatus = 'needs_selection';
                $needsClassCount++;
                if ($isUpdate && !empty($matchedStudent['class_id'])) {
                    $classChoice = (string)$matchedStudent['class_id'];
                    $classStatus = 'keep_existing';
                    $needsClassCount--;
                }
            }

            $incoming = [
                'nama'                 => $nama,
                'nis'                  => $nis,
                'nisn'                 => $nisnNorm['value'],
                'nik'                  => $nikNorm['value'],
                'gender'               => $gender,
                'birthplace'           => $birthplace,
                'birthdate'            => $birthdate,
                'birth_certificate_no' => $aktaNo,
                'address'              => $address,
                'rt'                   => $rt,
                'rw'                   => $rw,
                'dusun'                => $dusun,
                'kelurahan'            => $kelurahan,
                'kecamatan'            => $kecamatan,
                'kode_pos'             => $kodePos,
                'parent_phone'         => $phoneNorm['value'],
                'parent_email'         => $parentEmail,
                'father_name'          => $fatherName,
                'father_birth_year'    => $fatherYear,
                'father_education'     => $fatherEdu,
                'father_nik'           => $fatherNikNorm['value'],
                'mother_name'          => $motherName,
                'mother_birth_year'    => $motherYear,
                'mother_education'     => $motherEdu,
                'mother_nik'           => $motherNikNorm['value'],
                'no_kk'                => $noKkNorm['value'],
            ];

            $diffs = [];
            if ($isUpdate) {
                foreach ($fieldLabels as $col => $lbl) {
                    $oldVal = trim((string)($matchedStudent[$col] ?? ''));
                    $newVal = trim((string)($incoming[$col] ?? ''));
                    if ($newVal !== '' && strcasecmp($oldVal, $newVal) !== 0 && $oldVal !== $newVal) {
                        $diffs[] = [
                            'field' => $col,
                            'label' => $lbl,
                            'old'   => $oldVal,
                            'new'   => $newVal,
                        ];
                    }
                }
            }

            if ($noKkNorm['value'] !== '' && empty($noKkNorm['corrupted'])) {
                $kkGroups[$noKkNorm['value']][] = [
                    'student_id'  => $isUpdate ? (int)$matchedStudent['id'] : 0,
                    'nis'         => $nis,
                    'nama'        => $nama,
                    'father_name' => $fatherName,
                    'mother_name' => $motherName,
                ];
            }

            $parsedRows[] = [
                'row_num'               => $row,
                'action_type'           => $isUpdate ? 'update' : 'insert',
                'matched_student_id'    => $isUpdate ? (int)$matchedStudent['id'] : null,
                'nis_missing'           => $nisMissing,
                'nis_duplicate_in_file' => $nisDuplicateInFile,
                'corrupted_fields'      => $corruptedFields,
                'rombel_excel'          => $rombelExcel,
                'class_status'          => $classStatus,
                'class_choice'          => $classChoice,
                'current_class_name'    => $isUpdate ? (string)($matchedStudent['class_name'] ?? '') : '',
                'diffs'                 => $diffs,
                'data'                  => $incoming,
            ];
        }

        // Deteksi konflik No. KK sama tetapi nama Ayah atau Ibu berbeda
        $kkConflicts = [];
        foreach ($kkGroups as $kkNum => $members) {
            if (count($members) < 2) continue;
            $fatherMap = [];
            $motherMap = [];
            foreach ($members as $m) {
                $fn = trim($m['father_name']);
                $mn = trim($m['mother_name']);
                if ($fn !== '') $fatherMap[strtolower($fn)] = $fn;
                if ($mn !== '') $motherMap[strtolower($mn)] = $mn;
            }
            if (count($fatherMap) > 1 || count($motherMap) > 1) {
                $kkConflicts[] = [
                    'no_kk'          => $kkNum,
                    'students'       => array_values(array_map(static fn($m) => ['nis' => $m['nis'], 'nama' => $m['nama']], $members)),
                    'father_options' => array_values($fatherMap),
                    'mother_options' => array_values($motherMap),
                ];
            }
        }

        $responseData = [
            'success'      => true,
            'unit_id'      => $unitId,
            'unit_name'    => $unitName,
            'classes'      => $classList,
            'kk_conflicts' => $kkConflicts,
            'summary'      => [
                'total_rows'        => count($parsedRows),
                'new_count'         => $newCount,
                'update_count'      => $updateCount,
                'missing_nis_count' => $missingNisCount,
                'needs_class_count' => $needsClassCount,
                'corrupt_num_count' => $corruptNumCount,
                'kk_conflict_count' => count($kkConflicts),
            ],
            'rows' => $parsedRows,
        ];

        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($responseData, JSON_UNESCAPED_UNICODE);
            return;
        }
        $_SESSION['pending_student_import'] = $responseData;
        $this->redirect(Auth::baseUrl() . "/students?unit_id={$unitId}");
    }

    // --- KONFIRMASI SIMPAN DATA SISWA HASIL VERIFIKASI ---
    public function confirmImportStudents(): void {
        $this->ensureStudentDapodikSchema();
        header('Content-Type: application/json; charset=utf-8');
        $this->requireRole(['operator_sekolah', 'operator_yayasan']);
        $isYayasan = Auth::hasRole('operator_yayasan');
        $unitId = $isYayasan ? (int)($_POST['unit_id'] ?? Auth::unitId()) : Auth::unitId();
        $taId = Auth::academicYearId();

        $students = json_decode($_POST['students_json'] ?? '', true);
        $kkResolutions = json_decode($_POST['kk_resolutions_json'] ?? '{}', true);
        if (!is_array($kkResolutions)) {
            $kkResolutions = [];
        }

        if (!is_array($students) || empty($students)) {
            echo json_encode(['success' => false, 'message' => 'Tidak ada data siswa yang dikirim untuk disimpan.']);
            return;
        }

        $validClassRows = Database::fetchAll("SELECT id FROM classes WHERE unit_id = ?", [$unitId]);
        $validClassIds = array_map(static fn($r) => (int)$r['id'], $validClassRows);

        $parentRole = Database::fetch("SELECT id FROM roles WHERE name = 'orang_tua'");
        $parentRoleId = $parentRole ? (int)$parentRole['id'] : 18;

        $allCols = [
            'nama', 'nis', 'nisn', 'nik', 'gender', 'birthplace', 'birthdate', 'birth_certificate_no',
            'address', 'rt', 'rw', 'dusun', 'kelurahan', 'kecamatan', 'kode_pos',
            'parent_phone', 'parent_email',
            'father_name', 'father_birth_year', 'father_education', 'father_nik',
            'mother_name', 'mother_birth_year', 'mother_education', 'mother_nik',
            'no_kk'
        ];

        $imported = 0;
        $updated = 0;
        $skipped = 0;
        $errors = [];

        Database::beginTransaction();
        try {
            foreach ($students as $s) {
                if (empty($s['selected'])) {
                    $skipped++;
                    continue;
                }

                $nis = trim((string)($s['nis'] ?? ''));
                $nama = trim((string)($s['nama'] ?? ''));
                if ($nis === '' || $nama === '') {
                    $skipped++;
                    $errors[] = "Baris dengan nama '{$nama}' dilewati karena NIS wajib diisi.";
                    continue;
                }

                $classChoice = trim((string)($s['class_choice'] ?? ''));
                if ($classChoice === '') {
                    $skipped++;
                    $errors[] = "Siswa '{$nama}' (NIS: {$nis}) belum dipilih rombel kelasnya (atau pilih Tanpa Rombel).";
                    continue;
                }
                $targetClassId = null;
                if ($classChoice !== '__NONE__') {
                    $cid = (int)$classChoice;
                    if (!in_array($cid, $validClassIds, true)) {
                        $skipped++;
                        $errors[] = "Kelas tidak valid untuk siswa '{$nama}' (NIS: {$nis}).";
                        continue;
                    }
                    $targetClassId = $cid;
                }

                // Terapkan resolusi konflik nama orang tua per No. KK
                $noKk = trim((string)($s['no_kk'] ?? ''));
                if ($noKk !== '' && isset($kkResolutions[$noKk])) {
                    if (!empty($kkResolutions[$noKk]['father_name'])) {
                        $s['father_name'] = trim((string)$kkResolutions[$noKk]['father_name']);
                    }
                    if (!empty($kkResolutions[$noKk]['mother_name'])) {
                        $s['mother_name'] = trim((string)$kkResolutions[$noKk]['mother_name']);
                    }
                }

                $existing = Database::fetch("SELECT * FROM students WHERE unit_id = ? AND nis = ? LIMIT 1", [$unitId, $nis]);

                // Sinkron akun login orang tua (hanya jika No KK valid & tidak kosong)
                $parentUserId = $existing ? ($existing['parent_user_id'] ?? null) : null;
                if ($noKk !== '') {
                    $pUser = Database::fetch("SELECT id FROM users WHERE username = ?", [$noKk]);
                    $fName = trim((string)($s['father_name'] ?? ''));
                    $pPhone = trim((string)($s['parent_phone'] ?? ''));
                    $pEmail = trim((string)($s['parent_email'] ?? ''));
                    if (!$pUser) {
                        $pHash = password_hash('password123', PASSWORD_DEFAULT);
                        Database::execute(
                            "INSERT INTO users (username, password_hash, full_name, email, phone, unit_id, is_active, force_change_password)
                             VALUES (?, ?, ?, ?, ?, ?, 1, 0)",
                            [$noKk, $pHash, $fName ?: "Orang Tua {$nama}", $pEmail ?: null, $pPhone ?: null, $unitId]
                        );
                        $parentUserId = (int)Database::lastInsertId();
                        Database::execute("INSERT IGNORE INTO user_roles (user_id, role_id, is_primary) VALUES (?, ?, 1)", [$parentUserId, $parentRoleId]);
                    } else {
                        $parentUserId = (int)$pUser['id'];
                        if ($fName !== '') {
                            Database::execute("UPDATE users SET full_name = ? WHERE id = ?", [$fName, $parentUserId]);
                        }
                    }
                }

                if ($existing) {
                    $studentId = (int)$existing['id'];
                    $setCols = ["parent_user_id = ?", "updated_at = NOW()"];
                    $setParams = [$parentUserId];
                    foreach ($allCols as $col) {
                        if ($col === 'nis') continue;
                        $val = trim((string)($s[$col] ?? ''));
                        if ($col === 'birthdate' && $val === '') {
                            continue;
                        }
                        if ($val !== '') {
                            $setCols[] = "{$col} = ?";
                            $setParams[] = $val;
                        }
                    }
                    $setParams[] = $studentId;
                    Database::execute("UPDATE students SET " . implode(', ', $setCols) . " WHERE id = ?", $setParams);
                    $updated++;
                } else {
                    $gender = in_array(strtoupper((string)($s['gender'] ?? 'L')), ['L', 'P'], true) ? strtoupper((string)$s['gender']) : 'L';
                    $birthdate = !empty($s['birthdate']) ? trim((string)$s['birthdate']) : null;
                    Database::execute(
                        "INSERT INTO students (
                            unit_id, parent_user_id, nama, nis, nisn, nik, gender, birthplace, birthdate, birth_certificate_no,
                            address, rt, rw, dusun, kelurahan, kecamatan, kode_pos, parent_phone, parent_email,
                            father_name, father_birth_year, father_education, father_nik,
                            mother_name, mother_birth_year, mother_education, mother_nik, no_kk, status
                         ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Aktif')",
                        [
                            $unitId, $parentUserId, $nama, $nis,
                            trim((string)($s['nisn'] ?? '')) ?: null,
                            trim((string)($s['nik'] ?? '')) ?: null,
                            $gender,
                            trim((string)($s['birthplace'] ?? '')) ?: null,
                            $birthdate,
                            trim((string)($s['birth_certificate_no'] ?? '')) ?: null,
                            trim((string)($s['address'] ?? '')) ?: null,
                            trim((string)($s['rt'] ?? '')) ?: null,
                            trim((string)($s['rw'] ?? '')) ?: null,
                            trim((string)($s['dusun'] ?? '')) ?: null,
                            trim((string)($s['kelurahan'] ?? '')) ?: null,
                            trim((string)($s['kecamatan'] ?? '')) ?: null,
                            trim((string)($s['kode_pos'] ?? '')) ?: null,
                            trim((string)($s['parent_phone'] ?? '')) ?: null,
                            trim((string)($s['parent_email'] ?? '')) ?: null,
                            trim((string)($s['father_name'] ?? '')) ?: null,
                            trim((string)($s['father_birth_year'] ?? '')) ?: null,
                            trim((string)($s['father_education'] ?? '')) ?: null,
                            trim((string)($s['father_nik'] ?? '')) ?: null,
                            trim((string)($s['mother_name'] ?? '')) ?: null,
                            trim((string)($s['mother_birth_year'] ?? '')) ?: null,
                            trim((string)($s['mother_education'] ?? '')) ?: null,
                            trim((string)($s['mother_nik'] ?? '')) ?: null,
                            $noKk
                        ]
                    );
                    $studentId = (int)Database::lastInsertId();
                    $imported++;
                }

                // Penempatan kelas resmi sistem atau Tanpa Rombel
                if ($targetClassId !== null) {
                    Database::execute(
                        "INSERT INTO class_students (class_id, student_id, academic_year_id, status)
                         VALUES (?, ?, ?, 'Aktif')
                         ON DUPLICATE KEY UPDATE class_id = VALUES(class_id), status = 'Aktif'",
                        [$targetClassId, $studentId, $taId]
                    );
                } elseif ($classChoice === '__NONE__') {
                    Database::execute("DELETE FROM class_students WHERE student_id = ? AND academic_year_id = ?", [$studentId, $taId]);
                }
            }

            // Seragamkan seluruh siswa di DB yang berbagi No. KK yang baru diselesaikan konfliknya
            foreach ($kkResolutions as $kkKey => $resData) {
                $kkKey = trim((string)$kkKey);
                if ($kkKey === '') continue;
                $resFather = trim((string)($resData['father_name'] ?? ''));
                $resMother = trim((string)($resData['mother_name'] ?? ''));
                if ($resFather !== '') {
                    Database::execute("UPDATE students SET father_name = ? WHERE unit_id = ? AND no_kk = ?", [$resFather, $unitId, $kkKey]);
                    Database::execute("UPDATE users SET full_name = ? WHERE username = ?", [$resFather, $kkKey]);
                }
                if ($resMother !== '') {
                    Database::execute("UPDATE students SET mother_name = ? WHERE unit_id = ? AND no_kk = ?", [$resMother, $unitId, $kkKey]);
                }
            }

            AuditLog::log('IMPORT_STUDENTS_DAPODIK', 'students', $unitId, null, [
                'imported'       => $imported,
                'updated'        => $updated,
                'skipped'        => $skipped,
                'kk_resolutions' => count($kkResolutions)
            ]);

            Database::commit();
        } catch (\Throwable $e) {
            Database::rollBack();
            echo json_encode(['success' => false, 'message' => 'Gagal menyimpan data siswa ke database: ' . $e->getMessage()]);
            return;
        }

        unset($_SESSION['pending_student_import']);

        $parts = [];
        if ($imported > 0) $parts[] = "{$imported} santri baru ditambahkan";
        if ($updated > 0) $parts[] = "{$updated} data santri lama diperbarui";
        $msg = !empty($parts)
            ? "Alhamdulillah, " . implode(', ', $parts) . "."
            : "Tidak ada perubahan data santri yang disimpan.";
        if ($skipped > 0) {
            $msg .= " ({$skipped} baris bermasalah/duplikat dilewati).";
        }

        $this->setFlash('success', $msg);
        echo json_encode([
            'success'  => true,
            'message'  => $msg,
            'imported' => $imported,
            'updated'  => $updated,
            'skipped'  => $skipped,
            'errors'   => $errors
        ], JSON_UNESCAPED_UNICODE);
    }

    // --- LEMBAR PROFIL LENGKAP SISWA + HISTORI NILAI + GRAFIK PERFORMA RADAR DINAMIS ---
    public function studentProfile(string $id): void {
        $this->ensureStudentDapodikSchema();
        $this->requireRole([
            'operator_yayasan', 'operator_sekolah', 'kepala_sekolah', 'waka_kurikulum',
            'guru', 'guru_mapel', 'guru_tk', 'guru_mapel_kbtk', 'deputi_pendidikan',
            'direktur_pendidikan', 'tu'
        ]);

        $studentId = (int)$id;
        $student = Database::fetch(
            "SELECT s.*, u.name as unit_name, u.code as unit_code,
                    (SELECT cs.class_id FROM class_students cs
                     WHERE cs.student_id = s.id AND cs.status = 'Aktif' ORDER BY cs.id DESC LIMIT 1) as current_class_id,
                    (SELECT c.name FROM class_students cs JOIN classes c ON cs.class_id = c.id
                     WHERE cs.student_id = s.id AND cs.status = 'Aktif' ORDER BY cs.id DESC LIMIT 1) as current_class_name
             FROM students s
             JOIN units u ON s.unit_id = u.id
             WHERE s.id = ?",
            [$studentId]
        );
        if (!$student) {
            $this->setFlash('danger', 'Data siswa tidak ditemukan.');
            $this->redirect(Auth::baseUrl() . '/students');
            return;
        }

        $activeRole = Auth::activeRoleName();
        $yayasanRoles = ['operator_yayasan', 'deputi_pendidikan', 'direktur_pendidikan'];
        if (!in_array($activeRole, $yayasanRoles, true) && (int)$student['unit_id'] !== (int)Auth::unitId()) {
            AuditLog::log('IDOR_STUDENT_PROFILE_BLOCKED', 'students', $studentId);
            $this->setFlash('danger', 'Akses ditolak: Anda hanya dapat melihat profil siswa di unit sekolah Anda.');
            $this->redirect(Auth::baseUrl() . '/students');
            return;
        }

        $academicYears = Database::fetchAll("SELECT * FROM academic_years ORDER BY id DESC");
        $selectedTaId = (int)($_GET['academic_year_id'] ?? Auth::academicYearId());
        $selectedSemester = $_GET['semester'] ?? 'all';
        if (!in_array($selectedSemester, ['all', '1', '2'], true)) {
            $selectedSemester = 'all';
        }

        $monthFilterSql = '';
        if ($selectedSemester === '1') {
            $monthFilterSql = " AND sg.month_num IN (7,8,9,10,11,12)";
        } elseif ($selectedSemester === '2') {
            $monthFilterSql = " AND sg.month_num IN (1,2,3,4,5,6)";
        }

        $gradeRows = Database::fetchAll(
            "SELECT sg.subject_id, sg.month_num, sg.score, sg.kkm,
                    sub.name as subject_name, sub.code as subject_code, sub.type as subject_type
             FROM student_grades sg
             JOIN subjects sub ON sg.subject_id = sub.id
             WHERE sg.student_id = ? AND sg.academic_year_id = ? {$monthFilterSql}
             ORDER BY sub.name ASC, sg.month_num ASC",
            [$studentId, $selectedTaId]
        );

        $subjectStats = [];
        foreach ($gradeRows as $gr) {
            $sid = (int)$gr['subject_id'];
            if (!isset($subjectStats[$sid])) {
                $subjectStats[$sid] = [
                    'subject_id'     => $sid,
                    'subject_name'   => $gr['subject_name'],
                    'subject_code'   => $gr['subject_code'],
                    'subject_type'   => $gr['subject_type'],
                    'scores'         => [],
                    'kkm_sum'        => 0.0,
                    'monthly_scores' => [],
                ];
            }
            $txt = strtoupper(trim(($gr['subject_name'] ?? '') . ' ' . ($gr['subject_code'] ?? '')));
            $isCombinedTahtaGrade = str_contains($txt, 'TAHTA') || (str_contains($txt, 'TAHFIDZ') && str_contains($txt, 'TAHSIN'));
            if ($isCombinedTahtaGrade && self::isTahtaWrittenExamEnabled((int)($student['unit_id'] ?? 3))) {
                $subjectStats[$sid]['subject_name'] = $gr['subject_name'] . ' (Ujian Tertulis)';
            }
            $scoreVal = (float)$gr['score'];
            $kkmVal = (float)($gr['kkm'] ?: 75);
            $subjectStats[$sid]['scores'][] = $scoreVal;
            $subjectStats[$sid]['kkm_sum'] += $kkmVal;
            $subjectStats[$sid]['monthly_scores'][(int)$gr['month_num']] = $scoreVal;
        }

        // Integrasikan nilai Tahfidz (Rumus A) & Tahsin dari Halaqah ke Profil Siswa bila belum ada di student_grades
        $hasTahfidzStat = false;
        $hasTahsinStat = false;
        foreach ($subjectStats as $ssCheck) {
            $sTxt = strtoupper(trim(($ssCheck['subject_name'] ?? '') . ' ' . ($ssCheck['subject_code'] ?? '')));
            if (str_contains($sTxt, 'TAHFIDZ') && !str_contains($sTxt, 'TAHSIN')) $hasTahfidzStat = true;
            if (str_contains($sTxt, 'TAHSIN') && !str_contains($sTxt, 'TAHFIDZ')) $hasTahsinStat = true;
        }

        $halaqahMonthFilter = '';
        if ($selectedSemester === '1') {
            $halaqahMonthFilter = " AND month_num IN (7,8,9,10,11,12)";
        } elseif ($selectedSemester === '2') {
            $halaqahMonthFilter = " AND month_num IN (1,2,3,4,5,6)";
        }
        $halaqahMonthlyRows = Database::fetchAll(
            "SELECT month_num, COALESCE(SUM(lines_count), 0) AS total_lines, AVG(tahsin_score) AS avg_tahsin
             FROM tahfidz_setoran_siswa
             WHERE student_id = ? AND academic_year_id = ? {$halaqahMonthFilter}
             GROUP BY month_num
             ORDER BY month_num ASC",
            [$studentId, $selectedTaId]
        );

        if (!empty($halaqahMonthlyRows) && (!$hasTahfidzStat || !$hasTahsinStat)) {
            $studentUnitId = (int)($student['unit_id'] ?? 3);
            $studentClassIdForKkm = (int)($student['current_class_id'] ?? 0);
            $targetHalaqah = TahfidzController::resolveMonthlyTargetLinesForStudent($studentId, $studentUnitId, $selectedTaId);

            $kkmTahfidz = 75.0;
            $kkmTahsin = 75.0;
            $foundClassTahfidz = false;
            $foundClassTahsin = false;

            if ($studentClassIdForKkm > 0) {
                self::ensureTeacherSubjectKpiColumn();
                $clsTahtaRows = Database::fetchAll(
                    "SELECT COALESCE(NULLIF(ts.deputi_kpi_category, ''), sub.deputi_kpi_category) AS eff_tahfidz_kpi,
                            COALESCE(NULLIF(ts.deputi_kpi_tahsin_category, ''), sub.deputi_kpi_tahsin_category) AS eff_tahsin_kpi
                     FROM teacher_subjects ts
                     JOIN subjects sub ON ts.subject_id = sub.id
                     WHERE ts.class_id = ? AND ts.academic_year_id = ?
                       AND (UPPER(sub.name) LIKE '%TAHTA%' OR UPPER(sub.code) LIKE '%TAHTA%' OR UPPER(sub.name) LIKE '%TAHFIDZ%' OR UPPER(sub.name) LIKE '%TAHSIN%')",
                    [$studentClassIdForKkm, $selectedTaId]
                );
                foreach ($clsTahtaRows as $ctr) {
                    if (!$foundClassTahfidz && !empty($ctr['eff_tahfidz_kpi'])) {
                        $sRow = Database::fetch("SELECT kkm_score FROM deputi_kpi_standards WHERE unit_id = ? AND academic_year_id = ? AND UPPER(TRIM(kpi_category)) = UPPER(TRIM(?)) LIMIT 1", [$studentUnitId, $selectedTaId, $ctr['eff_tahfidz_kpi']]);
                        if ($sRow) { $kkmTahfidz = (float)$sRow['kkm_score']; $foundClassTahfidz = true; }
                    }
                    if (!$foundClassTahsin && !empty($ctr['eff_tahsin_kpi'])) {
                        $sRow = Database::fetch("SELECT kkm_score FROM deputi_kpi_standards WHERE unit_id = ? AND academic_year_id = ? AND UPPER(TRIM(kpi_category)) = UPPER(TRIM(?)) LIMIT 1", [$studentUnitId, $selectedTaId, $ctr['eff_tahsin_kpi']]);
                        if ($sRow) { $kkmTahsin = (float)$sRow['kkm_score']; $foundClassTahsin = true; }
                    }
                }
            }

            if (!$foundClassTahfidz || !$foundClassTahsin) {
                $subDefaultRow = Database::fetch(
                    "SELECT deputi_kpi_category, deputi_kpi_tahsin_category
                     FROM subjects
                     WHERE unit_id = ? AND (UPPER(name) LIKE '%TAHTA%' OR UPPER(code) LIKE '%TAHTA%')
                     LIMIT 1",
                    [$studentUnitId]
                );
                if ($subDefaultRow) {
                    if (!$foundClassTahfidz && !empty($subDefaultRow['deputi_kpi_category'])) {
                        $sRow = Database::fetch("SELECT kkm_score FROM deputi_kpi_standards WHERE unit_id = ? AND academic_year_id = ? AND UPPER(TRIM(kpi_category)) = UPPER(TRIM(?)) LIMIT 1", [$studentUnitId, $selectedTaId, $subDefaultRow['deputi_kpi_category']]);
                        if ($sRow) { $kkmTahfidz = (float)$sRow['kkm_score']; $foundClassTahfidz = true; }
                    }
                    if (!$foundClassTahsin && !empty($subDefaultRow['deputi_kpi_tahsin_category'])) {
                        $sRow = Database::fetch("SELECT kkm_score FROM deputi_kpi_standards WHERE unit_id = ? AND academic_year_id = ? AND UPPER(TRIM(kpi_category)) = UPPER(TRIM(?)) LIMIT 1", [$studentUnitId, $selectedTaId, $subDefaultRow['deputi_kpi_tahsin_category']]);
                        if ($sRow) { $kkmTahsin = (float)$sRow['kkm_score']; $foundClassTahsin = true; }
                    }
                }
            }

            if (!$foundClassTahfidz || !$foundClassTahsin) {
                $kpiRows = Database::fetchAll(
                    "SELECT kpi_category, kkm_score FROM deputi_kpi_standards WHERE unit_id = ? AND academic_year_id = ?
                     AND (UPPER(kpi_category) LIKE '%TAHFIDZ%' OR UPPER(kpi_category) LIKE '%TAHFIZH%' OR UPPER(kpi_category) LIKE '%TAHSIN%')",
                    [$studentUnitId, $selectedTaId]
                );
                foreach ($kpiRows as $kr) {
                    $cat = strtoupper((string)$kr['kpi_category']);
                    if (!$foundClassTahfidz && (str_contains($cat, 'TAHFIDZ') || str_contains($cat, 'TAHFIZH')) && !str_contains($cat, 'TAHSIN')) {
                        $kkmTahfidz = (float)$kr['kkm_score'];
                    }
                    if (!$foundClassTahsin && str_contains($cat, 'TAHSIN') && !str_contains($cat, 'TAHFIDZ') && !str_contains($cat, 'TAHFIZH')) {
                        $kkmTahsin = (float)$kr['kkm_score'];
                    }
                }
            }

            if (!$hasTahfidzStat) {
                $tahfidzStat = [
                    'subject_id'     => 'halaqah_tahfidz',
                    'subject_name'   => 'Tahfidz (Halaqah)',
                    'subject_code'   => 'TAHFIDZ',
                    'subject_type'   => 'Halaqah',
                    'scores'         => [],
                    'kkm_sum'        => 0.0,
                    'monthly_scores' => [],
                ];
                foreach ($halaqahMonthlyRows as $hmr) {
                    $sc = TahfidzController::calculateTahfidzScoreRumusA((float)$hmr['total_lines'], (float)$targetHalaqah['monthly_lines']);
                    $tahfidzStat['scores'][] = $sc;
                    $tahfidzStat['kkm_sum'] += $kkmTahfidz;
                    $tahfidzStat['monthly_scores'][(int)$hmr['month_num']] = $sc;
                }
                if (!empty($tahfidzStat['scores'])) {
                    $subjectStats['halaqah_tahfidz'] = $tahfidzStat;
                }
            }

            if (!$hasTahsinStat) {
                $tahsinStat = [
                    'subject_id'     => 'halaqah_tahsin',
                    'subject_name'   => 'Tahsin (Halaqah)',
                    'subject_code'   => 'TAHSIN',
                    'subject_type'   => 'Halaqah',
                    'scores'         => [],
                    'kkm_sum'        => 0.0,
                    'monthly_scores' => [],
                ];
                foreach ($halaqahMonthlyRows as $hmr) {
                    if ($hmr['avg_tahsin'] !== null) {
                        $sc = round((float)$hmr['avg_tahsin'], 1);
                        $tahsinStat['scores'][] = $sc;
                        $tahsinStat['kkm_sum'] += $kkmTahsin;
                        $tahsinStat['monthly_scores'][(int)$hmr['month_num']] = $sc;
                    }
                }
                if (!empty($tahsinStat['scores'])) {
                    $subjectStats['halaqah_tahsin'] = $tahsinStat;
                }
            }
        }

        $radarLabels = [];
        $radarScores = [];
        $radarKkms = [];
        $radarHasScore = [];
        $overallSum = 0.0;
        $kkmPassedCount = 0;

        foreach ($subjectStats as &$ss) {
            $cnt = count($ss['scores']);
            $avg = $cnt > 0 ? round(array_sum($ss['scores']) / $cnt, 1) : 0.0;
            $kkmAvg = $cnt > 0 ? round($ss['kkm_sum'] / $cnt, 1) : 75.0;
            $ss['avg_score'] = $avg;
            $ss['avg_kkm'] = $kkmAvg;
            $ss['min_score'] = $cnt > 0 ? min($ss['scores']) : 0.0;
            $ss['max_score'] = $cnt > 0 ? max($ss['scores']) : 0.0;
            $ss['passed_kkm'] = ($avg >= $kkmAvg);
            $ss['predikat'] = ($avg >= 90) ? 'A' : (($avg >= 80) ? 'B' : (($avg >= $kkmAvg) ? 'C' : 'D'));

            $radarLabels[] = $ss['subject_name'];
            $radarScores[] = $avg;
            $radarKkms[] = $kkmAvg;
            $radarHasScore[] = true;
            $overallSum += $avg;
            if ($ss['passed_kkm']) {
                $kkmPassedCount++;
            }
        }
        unset($ss);

        // Lengkapi sudut poligon Radar (Hexagon/Octagon/Segi-N) dengan seluruh mapel kelas yang belum memiliki nilai
        $studentClassId = (int)($student['current_class_id'] ?? 0);
        $studentUnitId = (int)($student['unit_id'] ?? 3);
        $classSubjects = [];
        try {
            if ($studentClassId > 0) {
                self::ensureTeacherSubjectKpiColumn();
                $classSubjects = Database::fetchAll(
                    "SELECT DISTINCT sub.id, sub.name, sub.code, sub.type,
                            COALESCE(dks.kkm_score, 75) AS kkm_score
                     FROM teacher_subjects ts
                     JOIN subjects sub ON ts.subject_id = sub.id
                     LEFT JOIN deputi_kpi_standards dks
                       ON dks.unit_id = sub.unit_id
                      AND dks.academic_year_id = ts.academic_year_id
                      AND UPPER(TRIM(dks.kpi_category)) = UPPER(TRIM(COALESCE(NULLIF(ts.deputi_kpi_category, ''), sub.deputi_kpi_category, '')))
                     WHERE ts.class_id = ? AND ts.academic_year_id = ?
                     ORDER BY sub.type ASC, sub.name ASC",
                    [$studentClassId, $selectedTaId]
                );
            }
            if (empty($classSubjects)) {
                $classSubjects = Database::fetchAll(
                    "SELECT sub.id, sub.name, sub.code, sub.type, COALESCE(dks.kkm_score, 75) AS kkm_score
                     FROM subjects sub
                     LEFT JOIN deputi_kpi_standards dks
                       ON dks.unit_id = sub.unit_id AND dks.academic_year_id = ?
                      AND UPPER(TRIM(dks.kpi_category)) = UPPER(TRIM(COALESCE(sub.deputi_kpi_category, '')))
                     WHERE sub.unit_id = ?
                     ORDER BY sub.type ASC, sub.name ASC",
                    [$selectedTaId, $studentUnitId]
                );
            }
        } catch (\Throwable $e) {
            $classSubjects = [];
        }

        $hasHalaqahEntries = isset($subjectStats['halaqah_tahfidz']) || isset($subjectStats['halaqah_tahsin']);
        $seenClassSubIds = [];
        $appendRadarSubjects = function(array $subs) use (&$radarLabels, &$radarScores, &$radarKkms, &$radarHasScore, &$seenClassSubIds, $subjectStats, $hasHalaqahEntries) {
            foreach ($subs as $csSub) {
                $csId = (int)$csSub['id'];
                if (isset($seenClassSubIds[$csId]) || isset($subjectStats[$csId])) {
                    continue;
                }
                $seenClassSubIds[$csId] = true;
                $txt = strtoupper(trim(($csSub['name'] ?? '') . ' ' . ($csSub['code'] ?? '')));
                $isCombinedTahta = str_contains($txt, 'TAHTA') || (str_contains($txt, 'TAHFIDZ') && str_contains($txt, 'TAHSIN'));
                if ($isCombinedTahta && $hasHalaqahEntries) {
                    continue;
                }
                if ($hasHalaqahEntries && (
                    (isset($subjectStats['halaqah_tahfidz']) && str_contains($txt, 'TAHFIDZ') && !str_contains($txt, 'TAHSIN'))
                    || (isset($subjectStats['halaqah_tahsin']) && str_contains($txt, 'TAHSIN') && !str_contains($txt, 'TAHFIDZ'))
                )) {
                    continue;
                }
                $radarLabels[] = $csSub['name'];
                $radarScores[] = 0;
                $radarKkms[] = (float)($csSub['kkm_score'] ?: 75);
                $radarHasScore[] = false;
            }
        };

        $appendRadarSubjects($classSubjects);

        // Jika sudut poligon masih < 3 (misal kelas baru memetakan TAHTA saja), lengkapi dari master mapel unit
        if (count($radarLabels) < 3) {
            try {
                $unitSubjects = Database::fetchAll(
                    "SELECT sub.id, sub.name, sub.code, sub.type, COALESCE(dks.kkm_score, 75) AS kkm_score
                     FROM subjects sub
                     LEFT JOIN deputi_kpi_standards dks
                       ON dks.unit_id = sub.unit_id AND dks.academic_year_id = ?
                      AND UPPER(TRIM(dks.kpi_category)) = UPPER(TRIM(COALESCE(sub.deputi_kpi_category, '')))
                     WHERE sub.unit_id = ?
                     ORDER BY sub.type ASC, sub.name ASC",
                    [$selectedTaId, $studentUnitId]
                );
                $appendRadarSubjects($unitSubjects);
            } catch (\Throwable $e) {}
        }

        $subjectCount = count($subjectStats);
        $overallAvg = $subjectCount > 0 ? round($overallSum / $subjectCount, 1) : 0.0;
        $kkmPassRate = $subjectCount > 0 ? round(($kkmPassedCount / $subjectCount) * 100, 0) : 0;

        $attSummary = Database::fetch(
            "SELECT COALESCE(SUM(hadir), 0) as hadir, COALESCE(SUM(sakit), 0) as sakit,
                    COALESCE(SUM(izin), 0) as izin, COALESCE(SUM(COALESCE(alpha, alfa, 0)), 0) as alpha,
                    COALESCE(AVG(attendance_pct), 0) as avg_pct
             FROM student_attendance
             WHERE student_id = ? AND academic_year_id = ?",
            [$studentId, $selectedTaId]
        );

        // Jika sudut masih < 3 (misal unit KB/TK yang hanya memiliki Tahfidz & Tahsin), tambahkan sudut Kehadiran & Ketuntasan KKM agar selalu berbentuk Radar Polygon
        if (count($radarLabels) > 0 && count($radarLabels) < 3) {
            $attPct = round((float)($attSummary['avg_pct'] ?? 0), 1);
            $radarLabels[] = 'Kehadiran (%)';
            $radarScores[] = $attPct;
            $radarKkms[] = 90.0;
            $radarHasScore[] = ($attPct > 0);
        }
        if (count($radarLabels) > 0 && count($radarLabels) < 3) {
            $radarLabels[] = 'Ketuntasan KKM (%)';
            $radarScores[] = (float)$kkmPassRate;
            $radarKkms[] = 80.0;
            $radarHasScore[] = ($subjectCount > 0);
        }

        $tahfidzSummary = Database::fetch(
            "SELECT COUNT(*) as total_setoran, COALESCE(SUM(lines_count), 0) as total_lines,
                    COALESCE(AVG(NULLIF(tahfidz_score, 0)), 0) as avg_tahfidz,
                    COALESCE(AVG(NULLIF(tahsin_score, 0)), 0) as avg_tahsin
             FROM tahfidz_setoran_siswa
             WHERE student_id = ? AND academic_year_id = ?",
            [$studentId, $selectedTaId]
        );

        $siblings = [];
        $noKk = trim((string)($student['no_kk'] ?? ''));
        if ($noKk !== '' && !str_starts_with($noKk, 'KK-')) {
            $siblings = Database::fetchAll(
                "SELECT s.id, s.nama, s.nis, u.name as unit_name
                 FROM students s
                 JOIN units u ON s.unit_id = u.id
                 WHERE s.no_kk = ? AND s.id != ?
                 ORDER BY s.nama ASC",
                [$noKk, $studentId]
            );
        }

        $this->view('master/student_profile', [
            'pageTitle'        => 'Profil Siswa — ' . $student['nama'],
            'student'          => $student,
            'academicYears'    => $academicYears,
            'selectedTaId'     => $selectedTaId,
            'selectedSemester' => $selectedSemester,
            'subjectStats'     => array_values($subjectStats),
            'radarLabels'      => $radarLabels,
            'radarScores'      => $radarScores,
            'radarKkms'        => $radarKkms,
            'radarHasScore'    => $radarHasScore,
            'overallAvg'       => $overallAvg,
            'kkmPassRate'      => $kkmPassRate,
            'attSummary'       => $attSummary,
            'tahfidzSummary'   => $tahfidzSummary,
            'siblings'         => $siblings
        ]);
    }

    // --- 6. KELAS & MATA PELAJARAN ---
    public function classes(): void {
        $this->requireRole(['operator_sekolah', 'operator_yayasan']);
        self::ensureUserRolesUnitColumn();
        $unitId = Auth::hasRole('operator_sekolah') ? Auth::unitId() : (int)($_GET['unit_id'] ?? Auth::unitId());
        $taId = Auth::academicYearId();

        $classes = Database::fetchAll(
            "SELECT c.*, e.nama as walas_name, e.contact_phone as walas_phone, e.position as walas_position,
                    CASE WHEN e.id IS NOT NULL AND e.unit_id != c.unit_id THEN 1 ELSE 0 END as walas_is_cross_unit,
                    COUNT(cs.student_id) as student_count 
             FROM classes c 
             LEFT JOIN employees e ON c.walas_id = e.id AND e.is_deleted = 0 AND e.status = 'Aktif'
             LEFT JOIN class_students cs ON c.id = cs.class_id AND cs.status = 'Aktif' 
             WHERE c.unit_id = ? AND c.academic_year_id = ? 
             GROUP BY c.id ORDER BY c.level ASC, c.name ASC",
            [$unitId, $taId]
        );

        $teachers = Database::fetchAll(
            "SELECT e.id, e.nama, e.level_posisi, e.position, e.contact_phone,
                    CASE WHEN e.unit_id = ? THEN 0 ELSE 1 END as is_cross_unit,
                    home_u.name as home_unit_name,
                    GROUP_CONCAT(DISTINCT CASE WHEN (e.unit_id = ? AND COALESCE(ur.unit_id, 0) = 0) OR ur.unit_id = ? THEN r.display_name END ORDER BY ur.is_primary DESC, r.display_name ASC SEPARATOR ', ') as role_names,
                    MAX(CASE WHEN r.name = 'walas' AND ((e.unit_id = ? AND COALESCE(ur.unit_id, 0) = 0) OR ur.unit_id = ?) THEN 1 ELSE 0 END) as has_walas_role
             FROM employees e
             LEFT JOIN units home_u ON e.unit_id = home_u.id
             LEFT JOIN users u ON e.user_id = u.id
             LEFT JOIN user_roles ur ON u.id = ur.user_id
             LEFT JOIN roles r ON ur.role_id = r.id
             WHERE e.is_deleted = 0 AND e.status = 'Aktif'
               AND (
                   (
                       e.unit_id = ?
                       AND (
                           EXISTS (
                               SELECT 1 FROM user_roles ur2 
                               JOIN roles r2 ON ur2.role_id = r2.id 
                               WHERE ur2.user_id = e.user_id AND COALESCE(ur2.unit_id, 0) = 0 AND r2.name = 'walas'
                           )
                           OR e.id IN (
                               SELECT DISTINCT walas_id FROM classes WHERE unit_id = ? AND walas_id IS NOT NULL
                           )
                           OR EXISTS (
                               SELECT 1 FROM user_roles ur2 
                               JOIN roles r2 ON ur2.role_id = r2.id 
                               WHERE ur2.user_id = e.user_id AND COALESCE(ur2.unit_id, 0) = 0 AND r2.name IN (
                                   'guru_kelas', 'guru_mapel', 'guru_diniyah', 'guru_tahfidz', 
                                   'guru_tk', 'guru_mapel_kbtk', 'guru_supervisor', 
                                   'waka_kurikulum', 'waka_kesiswaan', 'koor_tahfidz', 'tutor_siswa', 'tutor_sebaya'
                               )
                           )
                           OR (
                               (e.position LIKE '%Guru%' OR e.level_posisi LIKE '%Guru%' 
                                OR e.position LIKE '%Wali%' OR e.level_posisi LIKE '%Wali%' 
                                OR e.position LIKE '%Walas%' OR e.level_posisi LIKE '%Walas%' 
                                OR e.position LIKE '%Waka%' OR e.level_posisi LIKE '%Waka%' 
                                OR e.position LIKE '%Tutor%' OR e.level_posisi LIKE '%Tutor%' 
                                OR e.position LIKE '%Pengajar%' OR e.level_posisi LIKE '%Pengajar%')
                               AND e.level_posisi NOT IN ('Direktur Pendidikan', 'Deputi Direktur', 'Kepala Sekolah', 'Tata Usaha Keuangan', 'Cleaning Services', 'Security', 'Operator Sekolah')
                               AND (e.position IS NULL OR e.position NOT IN ('Direktur Pendidikan', 'Deputi Direktur', 'Kepala Sekolah', 'Tata Usaha Keuangan', 'Cleaning Services', 'Security', 'Operator Sekolah'))
                           )
                       )
                   )
                   OR EXISTS (
                       SELECT 1 FROM user_roles urx
                       WHERE urx.user_id = e.user_id AND urx.unit_id = ?
                   )
               )
             GROUP BY e.id, e.nama, e.level_posisi, e.position, e.contact_phone, e.unit_id, home_u.name
             ORDER BY is_cross_unit ASC, has_walas_role DESC, e.nama ASC", 
            [$unitId, $unitId, $unitId, $unitId, $unitId, $unitId, $unitId, $unitId]
        );

        $unit = Database::fetch("SELECT * FROM units WHERE id = ?", [$unitId]);
        $unitLevel = $unit['level'] ?? 'SD';
        $fixedLevels = PromotionHelper::getFixedLevelsForUnit($unitLevel);
        
        $currentTa = Database::fetch("SELECT * FROM academic_years WHERE id = ?", [$taId]);
        $previousGenapYears = Database::fetchAll(
            "SELECT * FROM academic_years WHERE id != ? AND semester = 'Genap' ORDER BY id DESC", 
            [$taId]
        );

        $totalStudentsInClasses = 0;
        $assignedWalasCount = 0;
        foreach ($classes as $c) {
            $totalStudentsInClasses += (int)$c['student_count'];
            if (!empty($c['walas_name'])) {
                $assignedWalasCount++;
            }
        }

        $this->view('master/classes', [
            'pageTitle'              => 'Kelola Rombongan Belajar (Kelas) & Wali Kelas',
            'classes'                => $classes,
            'teachers'               => $teachers,
            'unit'                   => $unit,
            'unitId'                 => $unitId,
            'unitLevel'              => $unitLevel,
            'fixedLevels'            => $fixedLevels,
            'allFixedLevels'         => PromotionHelper::FIXED_LEVELS,
            'currentTa'              => $currentTa,
            'previousGenapYears'     => $previousGenapYears,
            'totalStudentsInClasses' => $totalStudentsInClasses,
            'assignedWalasCount'     => $assignedWalasCount
        ]);
    }

    public function saveClass(): void {
        $this->requireRole(['operator_sekolah', 'operator_yayasan']);
        self::ensureUserRolesUnitColumn();
        $id = (int)($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $level = PromotionHelper::normalizeLevel(trim($_POST['level'] ?? ''));
        $walasId = !empty($_POST['walas_id']) ? (int)$_POST['walas_id'] : null;
        $unitId = Auth::hasRole('operator_sekolah') ? Auth::unitId() : (int)($_POST['unit_id'] ?? Auth::unitId());
        $taId = Auth::academicYearId();

        // Validasi: pastikan wali kelas berasal dari unit sekolah yang sama ATAU guru lintas unit di unit ini
        if ($walasId) {
            $validWalas = Database::fetch(
                "SELECT e.id, e.user_id, e.unit_id
                 FROM employees e
                 WHERE e.id = ? AND e.is_deleted = 0 AND e.status = 'Aktif'
                   AND (
                       e.unit_id = ?
                       OR EXISTS (SELECT 1 FROM user_roles urx WHERE urx.user_id = e.user_id AND urx.unit_id = ?)
                   )",
                [$walasId, $unitId, $unitId]
            );
            if (!$validWalas) {
                $this->setFlash('danger', 'Validasi Gagal: Guru yang dipilih sebagai wali kelas bukan berasal dari unit sekolah Anda atau penugasan lintas unit.');
                $this->redirect(Auth::baseUrl() . '/classes');
                return;
            }
            // Pastikan user akun guru memiliki peran walas pada konteks unitnya (0 = induk, $unitId = lintas unit)
            if (!empty($validWalas['user_id'])) {
                $walasRole = Database::fetch("SELECT id FROM roles WHERE name = 'walas'");
                if ($walasRole) {
                    $roleUnitId = ((int)$validWalas['unit_id'] === $unitId) ? 0 : $unitId;
                    Database::execute(
                        "INSERT IGNORE INTO user_roles (user_id, role_id, unit_id, is_primary) VALUES (?, ?, ?, 0)",
                        [$validWalas['user_id'], (int)$walasRole['id'], $roleUnitId]
                    );
                }
            }
        }

        if ($id > 0) {
            if (Auth::hasRole('operator_sekolah')) {
                $checkClass = Database::fetch("SELECT id FROM classes WHERE id = ? AND unit_id = ?", [$id, $unitId]);
                if (!$checkClass) {
                    $this->setFlash('danger', 'Akses Ditolak: Anda tidak dapat mengubah kelas dari unit sekolah lain.');
                    $this->redirect(Auth::baseUrl() . '/classes');
                    return;
                }
            }
            Database::execute("UPDATE classes SET name = ?, level = ?, walas_id = ?, updated_at = NOW() WHERE id = ?", [$name, $level, $walasId, $id]);
            AuditLog::log('UPDATE_CLASS', 'classes', $id);
            $this->setFlash('success', 'Data kelas berhasil diperbarui.');
        } else {
            Database::execute(
                "INSERT INTO classes (unit_id, academic_year_id, name, level, walas_id) VALUES (?, ?, ?, ?, ?)",
                [$unitId, $taId, $name, $level, $walasId]
            );
            AuditLog::log('CREATE_CLASS', 'classes', Database::lastInsertId());
            $this->setFlash('success', 'Kelas baru berhasil ditambahkan.');
        }
        $this->redirect(Auth::baseUrl() . '/classes');
    }

    public function deleteClass(): void {
        $this->requireRole(['operator_sekolah', 'operator_yayasan']);
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            $this->setFlash('danger', 'ID rombel/kelas tidak valid.');
            $this->redirect(Auth::baseUrl() . '/classes');
            return;
        }

        $class = Database::fetch("SELECT * FROM classes WHERE id = ?", [$id]);
        if (!$class) {
            $this->setFlash('danger', 'Data rombel/kelas tidak ditemukan.');
            $this->redirect(Auth::baseUrl() . '/classes');
            return;
        }

        // Validasi Otoritas Unit (Multi-Unit Isolation)
        $isYayasan = Auth::hasRole('operator_yayasan');
        $userUnitId = Auth::unitId();
        if (!$isYayasan && (int)$class['unit_id'] !== (int)$userUnitId) {
            $this->setFlash('danger', 'Akses Ditolak: Anda tidak diizinkan menghapus rombel/kelas dari unit sekolah lain.');
            $this->redirect(Auth::baseUrl() . '/classes');
            return;
        }

        try {
            Database::beginTransaction();

            // 1. Hapus relasi jadwal halaqah dari jadwal kelas ini (child of class_schedules)
            Database::execute("
                DELETE csh FROM class_schedule_halaqahs csh
                JOIN class_schedules cs ON csh.schedule_id = cs.id
                WHERE cs.class_id = ?
            ", [$id]);

            // 2. Hapus seluruh jadwal pelajaran kelas ini
            Database::execute("DELETE FROM class_schedules WHERE class_id = ?", [$id]);

            // 3. Hapus penugasan guru mata pelajaran pada kelas ini
            Database::execute("DELETE FROM teacher_subjects WHERE class_id = ?", [$id]);

            // 4. Hapus skor rubrik supervisi (child of supervisi_sessions)
            Database::execute("
                DELETE ssr FROM supervisi_rubric_scores ssr
                JOIN supervisi_sessions ss ON ssr.supervisi_id = ss.id
                WHERE ss.class_id = ?
            ", [$id]);

            // 5. Hapus sesi supervisi kelas ini
            Database::execute("DELETE FROM supervisi_sessions WHERE class_id = ?", [$id]);

            // 6. Hapus data absensi siswa pada kelas ini
            Database::execute("DELETE FROM student_attendance WHERE class_id = ?", [$id]);

            // 7. Hapus data nilai siswa pada kelas ini
            Database::execute("DELETE FROM student_grades WHERE class_id = ?", [$id]);

            // 8. Hapus riwayat penempatan siswa di kelas ini (class_students)
            // Catatan: Data master siswa (tabel students) tetap aman & otomatis berstatus belum memiliki rombel
            Database::execute("DELETE FROM class_students WHERE class_id = ?", [$id]);

            // 9. Terakhir, hapus master data kelas
            Database::execute("DELETE FROM classes WHERE id = ?", [$id]);

            Database::commit();

            AuditLog::log('DELETE_CLASS', 'classes', $id, $class, [
                'name'     => $class['name'],
                'level'    => $class['level'],
                'unit_id'  => $class['unit_id']
            ]);

            $this->setFlash('success', "Rombel/Kelas '{$class['name']}' beserta seluruh data jadwal, penugasan guru, absensi, nilai, dan penempatan siswa berhasil dihapus secara bersih.");
        } catch (\Throwable $e) {
            Database::rollBack();
            $this->setFlash('danger', 'Gagal menghapus rombel/kelas: ' . $e->getMessage());
        }

        $this->redirect(Auth::baseUrl() . '/classes');
    }

    public function promoteClasses(): void {
        $this->requireRole(['operator_sekolah', 'operator_yayasan']);
        $unitId = Auth::hasRole('operator_sekolah') ? Auth::unitId() : (int)($_POST['unit_id'] ?? Auth::unitId());
        $toTaId = Auth::academicYearId();
        $fromTaId = (int)($_POST['from_ta_id'] ?? 0);
        $retainedIds = array_map('intval', $_POST['retained_students'] ?? []);

        if ($fromTaId <= 0 || $fromTaId === $toTaId) {
            $this->setFlash('danger', 'Pilih tahun ajaran asal (Semester Genap) yang valid untuk proses kenaikan kelas.');
            $this->redirect(Auth::baseUrl() . '/classes');
            return;
        }

        $fromTa = Database::fetch("SELECT * FROM academic_years WHERE id = ?", [$fromTaId]);
        $toTa = Database::fetch("SELECT * FROM academic_years WHERE id = ?", [$toTaId]);

        if (!$fromTa || !$toTa) {
            $this->setFlash('danger', 'Data tahun ajaran tidak valid.');
            $this->redirect(Auth::baseUrl() . '/classes');
            return;
        }

        if (!PromotionHelper::isPromotionEligible($fromTa, $toTa)) {
            $this->setFlash('danger', 'Kenaikan kelas hanya diperbolehkan untuk perpindahan dari Semester Genap ke Semester Ganjil di tahun ajaran yang berbeda.');
            $this->redirect(Auth::baseUrl() . '/classes');
            return;
        }

        $stats = PromotionHelper::executePromotion($fromTaId, $toTaId, $unitId, $retainedIds);

        AuditLog::log('MANUAL_CLASS_PROMOTION', 'classes', $toTaId, null, [
            'unit_id' => $unitId,
            'from_ta_id' => $fromTaId,
            'to_ta_id' => $toTaId,
            'stats' => $stats
        ]);

        $this->setFlash('success', "Proses kenaikan kelas berhasil! {$stats['promoted_count']} siswa naik kelas, {$stats['graduated_count']} siswa lulus, {$stats['retained_count']} siswa tinggal kelas, dan {$stats['classes_created']} rombel baru dibuat.");
        $this->redirect(Auth::baseUrl() . '/classes');
    }

    public function promotePreview(): void {
        $this->requireRole(['operator_sekolah', 'operator_yayasan']);
        $unitId = Auth::hasRole('operator_sekolah') ? Auth::unitId() : (int)($_GET['unit_id'] ?? Auth::unitId());
        $fromTaId = (int)($_GET['from_ta_id'] ?? 0);
        $toTaId = Auth::academicYearId();

        $fromTa = Database::fetch("SELECT * FROM academic_years WHERE id = ?", [$fromTaId]);
        $toTa = Database::fetch("SELECT * FROM academic_years WHERE id = ?", [$toTaId]);

        if (!$fromTa || !$toTa || !PromotionHelper::isPromotionEligible($fromTa, $toTa)) {
            echo json_encode(['success' => false, 'message' => 'Kenaikan kelas hanya berlaku dari Semester Genap ke Semester Ganjil di tahun ajaran yang berbeda.']);
            exit;
        }

        $classes = Database::fetchAll(
            "SELECT c.* FROM classes c WHERE c.unit_id = ? AND c.academic_year_id = ? ORDER BY c.level ASC, c.name ASC",
            [$unitId, $fromTaId]
        );

        $preview = [];
        foreach ($classes as $c) {
            $norm = PromotionHelper::normalizeLevel($c['level']);
            $targetLevel = PromotionHelper::PROMOTION_TARGETS[$norm] ?? '-';
            $targetName = ($targetLevel === 'LULUS') ? 'LULUS (Alumni)' : PromotionHelper::getTargetClassName($c['name'], $c['level'], $targetLevel);

            $students = Database::fetchAll(
                "SELECT s.id, s.nama, s.nis FROM class_students cs 
                 JOIN students s ON cs.student_id = s.id 
                 WHERE cs.class_id = ? AND cs.academic_year_id = ? AND cs.status = 'Aktif' ORDER BY s.nama ASC",
                [$c['id'], $fromTaId]
            );

            $preview[] = [
                'class_id'     => $c['id'],
                'current_name' => $c['name'],
                'current_level'=> $norm,
                'target_level' => $targetLevel,
                'target_name'  => $targetName,
                'is_graduating'=> ($targetLevel === 'LULUS'),
                'students'     => $students
            ];
        }

        echo json_encode(['success' => true, 'classes' => $preview]);
        exit;
    }

    // --- 7. PENEMPATAN & PEMINDAHAN SISWA KE DALAM KELAS (ROMBEL MANAGER) ---
    public function classPlacement(): void {
        $this->requireRole(['operator_sekolah', 'operator_yayasan']);
        $unitId = Auth::hasRole('operator_sekolah') ? Auth::unitId() : (int)($_GET['unit_id'] ?? Auth::unitId());
        $taId = Auth::academicYearId();
        $selectedClassId = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0;

        // Ambil daftar kelas di unit dan tahun ajaran ini
        $classes = Database::fetchAll(
            "SELECT c.*, e.nama as walas_name, 
                    COUNT(cs.student_id) as student_count 
             FROM classes c 
             LEFT JOIN employees e ON c.walas_id = e.id 
             LEFT JOIN class_students cs ON c.id = cs.class_id AND cs.status = 'Aktif' 
             WHERE c.unit_id = ? AND c.academic_year_id = ? 
             GROUP BY c.id ORDER BY c.level ASC, c.name ASC",
            [$unitId, $taId]
        );

        // Ambil semua siswa aktif di unit ini beserta kelas aktifnya
        $sql = "SELECT s.id, s.nis, s.nisn, s.nama, s.gender, s.nik, s.no_kk, 
                       cs.id as class_student_id, cs.class_id, c.name as class_name, c.level as class_level 
                FROM students s 
                LEFT JOIN class_students cs ON s.id = cs.student_id AND cs.academic_year_id = ? AND cs.status = 'Aktif' 
                LEFT JOIN classes c ON cs.class_id = c.id 
                WHERE s.unit_id = ? AND s.status = 'Aktif'";
        $params = [$taId, $unitId];

        if ($selectedClassId > 0) {
            $sql .= " AND cs.class_id = ?";
            $params[] = $selectedClassId;
        } elseif ($selectedClassId === -1) {
            // Filter santri yang belum masuk kelas
            $sql .= " AND cs.class_id IS NULL";
        }

        $sql .= " ORDER BY (cs.class_id IS NULL) DESC, c.name ASC, s.nama ASC";
        $students = Database::fetchAll($sql, $params);

        // Hitung total santri, sudah berkelas, belum berkelas
        $stats = Database::fetch(
            "SELECT 
                COUNT(s.id) as total_students,
                COUNT(cs.id) as assigned_students,
                SUM(CASE WHEN cs.id IS NULL THEN 1 ELSE 0 END) as unassigned_students
             FROM students s 
             LEFT JOIN class_students cs ON s.id = cs.student_id AND cs.academic_year_id = ? AND cs.status = 'Aktif' 
             WHERE s.unit_id = ? AND s.status = 'Aktif'",
            [$taId, $unitId]
        );

        $graduatedCount = (int)(Database::fetch(
            "SELECT COUNT(*) as c FROM students WHERE unit_id = ? AND status = 'Lulus'",
            [$unitId]
        )['c'] ?? 0);

        $this->view('master/class_placement', [
            'pageTitle'        => 'Penempatan Siswa Kelas & Rombongan Belajar',
            'classes'          => $classes,
            'students'         => $students,
            'stats'            => $stats,
            'graduatedCount'   => $graduatedCount,
            'selectedClassId'  => $selectedClassId,
            'unitId'           => $unitId
        ]);
    }

    public function assignStudentClass(): void {
        $this->requireRole(['operator_sekolah', 'operator_yayasan']);
        $studentId = (int)($_POST['student_id'] ?? 0);
        $classId = (int)($_POST['class_id'] ?? 0);
        $taId = Auth::academicYearId();
        $redirectUrl = $_POST['redirect_url'] ?? (Auth::baseUrl() . '/classes/placement');

        if ($studentId > 0 && $classId > 0) {
            Database::execute(
                "INSERT INTO class_students (class_id, student_id, academic_year_id, status) 
                 VALUES (?, ?, ?, 'Aktif') 
                 ON DUPLICATE KEY UPDATE class_id = VALUES(class_id), status = 'Aktif'",
                [$classId, $studentId, $taId]
            );
            $class = Database::fetch("SELECT name FROM classes WHERE id = ?", [$classId]);
            $student = Database::fetch("SELECT nama FROM students WHERE id = ?", [$studentId]);
            AuditLog::log('ASSIGN_STUDENT_CLASS', 'class_students', $studentId, null, ['class_id' => $classId]);
            $this->setFlash('success', "Santri " . ($student['nama'] ?? '') . " berhasil dimasukkan/dipindahkan ke kelas " . ($class['name'] ?? '') . ".");
        } else {
            $this->setFlash('danger', 'Santri dan kelas tujuan wajib dipilih.');
        }

        $this->redirect($redirectUrl);
    }

    public function removeStudentClass(): void {
        $this->requireRole(['operator_sekolah', 'operator_yayasan']);
        $studentId = (int)($_POST['student_id'] ?? 0);
        $taId = Auth::academicYearId();
        $redirectUrl = $_POST['redirect_url'] ?? (Auth::baseUrl() . '/classes/placement');

        if ($studentId > 0) {
            $student = Database::fetch("SELECT nama FROM students WHERE id = ?", [$studentId]);
            Database::execute(
                "DELETE FROM class_students WHERE student_id = ? AND academic_year_id = ?",
                [$studentId, $taId]
            );
            AuditLog::log('REMOVE_STUDENT_CLASS', 'class_students', $studentId);
            $this->setFlash('success', "Santri " . ($student['nama'] ?? '') . " berhasil dikeluarkan dari kelas.");
        } else {
            $this->setFlash('danger', 'ID Santri tidak valid.');
        }

        $this->redirect($redirectUrl);
    }

    public function batchPlacement(): void {
        $this->requireRole(['operator_sekolah', 'operator_yayasan']);
        $studentIds = $_POST['student_ids'] ?? [];
        $actionType = $_POST['action_type'] ?? 'assign'; // assign / remove
        $targetClassId = (int)($_POST['target_class_id'] ?? 0);
        $taId = Auth::academicYearId();
        $redirectUrl = $_POST['redirect_url'] ?? (Auth::baseUrl() . '/classes/placement');

        if (empty($studentIds) || !is_array($studentIds)) {
            $this->setFlash('danger', 'Pilih minimal satu santri untuk diproses.');
            $this->redirect($redirectUrl);
            return;
        }

        $count = count($studentIds);
        if ($actionType === 'remove') {
            foreach ($studentIds as $sid) {
                Database::execute(
                    "DELETE FROM class_students WHERE student_id = ? AND academic_year_id = ?",
                    [(int)$sid, $taId]
                );
            }
            $this->setFlash('success', "Sebanyak {$count} santri berhasil dikeluarkan dari kelas.");
        } elseif ($actionType === 'assign' && $targetClassId > 0) {
            $class = Database::fetch("SELECT name FROM classes WHERE id = ?", [$targetClassId]);
            foreach ($studentIds as $sid) {
                Database::execute(
                    "INSERT INTO class_students (class_id, student_id, academic_year_id, status) 
                     VALUES (?, ?, ?, 'Aktif') 
                     ON DUPLICATE KEY UPDATE class_id = VALUES(class_id), status = 'Aktif'",
                    [$targetClassId, (int)$sid, $taId]
                );
            }
            $this->setFlash('success', "Sebanyak {$count} santri berhasil dimasukkan ke kelas " . ($class['name'] ?? '') . ".");
        } else {
            $this->setFlash('danger', 'Aksi atau kelas tujuan tidak valid.');
        }

        $this->redirect($redirectUrl);
    }

    private static bool $tsKpiColChecked = false;

    public static function ensureTeacherSubjectKpiColumn(): void {
        if (self::$tsKpiColChecked) {
            return;
        }
        self::$tsKpiColChecked = true;
        try {
            $exists = Database::fetch(
                "SELECT COUNT(*) AS cnt FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'teacher_subjects' AND COLUMN_NAME = 'deputi_kpi_category'"
            );
            if ((int)($exists['cnt'] ?? 0) === 0) {
                Database::execute("ALTER TABLE `teacher_subjects` ADD COLUMN `deputi_kpi_category` VARCHAR(100) NULL DEFAULT NULL AFTER `academic_year_id`");
            }
            $existsTahsin = Database::fetch(
                "SELECT COUNT(*) AS cnt FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'teacher_subjects' AND COLUMN_NAME = 'deputi_kpi_tahsin_category'"
            );
            if ((int)($existsTahsin['cnt'] ?? 0) === 0) {
                Database::execute("ALTER TABLE `teacher_subjects` ADD COLUMN `deputi_kpi_tahsin_category` VARCHAR(100) NULL DEFAULT NULL AFTER `deputi_kpi_category`");
            }
            $existsSubTahsin = Database::fetch(
                "SELECT COUNT(*) AS cnt FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'subjects' AND COLUMN_NAME = 'deputi_kpi_tahsin_category'"
            );
            if ((int)($existsSubTahsin['cnt'] ?? 0) === 0) {
                Database::execute("ALTER TABLE `subjects` ADD COLUMN `deputi_kpi_tahsin_category` VARCHAR(100) NULL DEFAULT NULL AFTER `deputi_kpi_category`");
            }
        } catch (\Throwable $e) {
            // Abaikan bila tanpa hak DDL
        }
    }

    private static bool $tahtaWrittenColChecked = false;

    public static function ensureTahtaWrittenExamColumn(): void {
        if (self::$tahtaWrittenColChecked) {
            return;
        }
        self::$tahtaWrittenColChecked = true;
        try {
            $exists = Database::fetch(
                "SELECT COUNT(*) AS cnt FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'units' AND COLUMN_NAME = 'tahta_written_exam_enabled'"
            );
            if ((int)($exists['cnt'] ?? 0) === 0) {
                Database::execute("ALTER TABLE `units` ADD COLUMN `tahta_written_exam_enabled` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_active`");
            }
        } catch (\Throwable $e) {
            // Abaikan bila tanpa hak DDL
        }
    }

    public static function isTahtaWrittenExamEnabled(int $unitId): bool {
        if ($unitId <= 0) {
            return false;
        }
        self::ensureTahtaWrittenExamColumn();
        try {
            $row = Database::fetch("SELECT tahta_written_exam_enabled FROM units WHERE id = ?", [$unitId]);
            return !empty($row['tahta_written_exam_enabled']);
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function subjects(): void {
        $this->requireRole(['operator_sekolah', 'operator_yayasan']);
        self::ensureUserRolesUnitColumn();
        self::ensureTeacherSubjectKpiColumn();
        $unitId = Auth::hasRole('operator_sekolah') ? Auth::unitId() : (int)($_GET['unit_id'] ?? Auth::unitId());

        $subjects = Database::fetchAll("SELECT * FROM subjects WHERE unit_id = ? ORDER BY type ASC, name ASC", [$unitId]);
        $teachers = Database::fetchAll(
            "SELECT e.id, e.nama, e.level_posisi, e.position, e.unit_id as emp_unit_id, eu.code as homebase_unit_code
             FROM employees e
             LEFT JOIN units eu ON e.unit_id = eu.id
             LEFT JOIN users u ON e.user_id = u.id
             LEFT JOIN user_roles ur ON u.id = ur.user_id
             LEFT JOIN roles r ON ur.role_id = r.id
             WHERE e.is_deleted = 0 AND e.status = 'Aktif'
               AND (
                   e.unit_id = ?
                   OR EXISTS (
                       SELECT 1 FROM user_roles urx
                       WHERE urx.user_id = e.user_id AND urx.unit_id = ?
                   )
               )
               AND (
                   EXISTS (
                       SELECT 1 FROM user_roles ur2 
                       JOIN roles r2 ON ur2.role_id = r2.id 
                       WHERE ur2.user_id = e.user_id
                         AND (ur2.unit_id = 0 OR ur2.unit_id IS NULL OR ur2.unit_id = ?)
                         AND r2.name IN (
                             'walas', 'guru_kelas', 'guru_mapel', 'guru_diniyah', 'guru_tahfidz', 
                             'guru_tk', 'guru_mapel_kbtk', 'guru_supervisor', 
                             'waka_kurikulum', 'waka_kesiswaan', 'koor_tahfidz', 'tutor_siswa', 'tutor_sebaya'
                         )
                   )
                   OR (
                       e.unit_id = ?
                       AND (e.position LIKE '%Guru%' OR e.level_posisi LIKE '%Guru%' 
                        OR e.position LIKE '%Wali%' OR e.level_posisi LIKE '%Wali%' 
                        OR e.position LIKE '%Walas%' OR e.level_posisi LIKE '%Walas%' 
                        OR e.position LIKE '%Waka%' OR e.level_posisi LIKE '%Waka%' 
                        OR e.position LIKE '%Tutor%' OR e.level_posisi LIKE '%Tutor%' 
                        OR e.position LIKE '%Pengajar%' OR e.level_posisi LIKE '%Pengajar%')
                       AND e.level_posisi NOT IN ('Direktur Pendidikan', 'Deputi Direktur', 'Kepala Sekolah', 'Tata Usaha Keuangan', 'Cleaning Services', 'Security', 'Operator Sekolah')
                       AND (e.position IS NULL OR e.position NOT IN ('Direktur Pendidikan', 'Deputi Direktur', 'Kepala Sekolah', 'Tata Usaha Keuangan', 'Cleaning Services', 'Security', 'Operator Sekolah'))
                   )
               )
             GROUP BY e.id, e.nama, e.level_posisi, e.position, e.unit_id, eu.code
             ORDER BY e.nama ASC", 
            [$unitId, $unitId, $unitId, $unitId]
        );
        $classes = Database::fetchAll("SELECT id, name FROM classes WHERE unit_id = ? AND academic_year_id = ? ORDER BY name ASC", [$unitId, Auth::academicYearId()]);
        
        $assignments = Database::fetchAll(
            "SELECT ts.id, ts.employee_id, ts.subject_id, ts.class_id, ts.academic_year_id,
                    ts.deputi_kpi_category as override_kpi_category,
                    ts.deputi_kpi_tahsin_category as override_kpi_tahsin_category,
                    e.nama as teacher_name, e.nipy as teacher_nipy, e.position as teacher_position,
                    e.unit_id as emp_unit_id, eu.code as homebase_unit_code,
                    s.name as subject_name, s.code as subject_code, s.type as subject_type,
                    s.deputi_kpi_category as default_kpi_category,
                    c.name as class_name
             FROM teacher_subjects ts
             JOIN subjects s ON ts.subject_id = s.id
             JOIN employees e ON ts.employee_id = e.id AND e.is_deleted = 0 AND e.status = 'Aktif'
             LEFT JOIN units eu ON e.unit_id = eu.id
             JOIN classes c ON ts.class_id = c.id
             WHERE s.unit_id = ? AND ts.academic_year_id = ?
             ORDER BY c.name ASC, s.name ASC, e.nama ASC",
            [$unitId, Auth::academicYearId()]
        );

        $taId = Auth::academicYearId();
        $kpiStandards = Database::fetchAll(
            "SELECT * FROM deputi_kpi_standards WHERE unit_id = ? AND academic_year_id = ? ORDER BY kpi_category ASC",
            [$unitId, $taId]
        );

        $scheduleCounts = [];
        try {
            $schedRows = Database::fetchAll(
                "SELECT class_id, subject_id, COUNT(*) as cnt
                 FROM class_schedules
                 WHERE unit_id = ? AND academic_year_id = ? AND subject_id IS NOT NULL
                 GROUP BY class_id, subject_id",
                [$unitId, $taId]
            );
            foreach ($schedRows as $sr) {
                $scheduleCounts[$sr['class_id'] . '_' . $sr['subject_id']] = (int)$sr['cnt'];
            }
        } catch (\Throwable $e) {
            $scheduleCounts = [];
        }

        $halaqahByClass = TahfidzController::getClassHalaqahMap((int)$unitId, (int)$taId);
        $tahtaWrittenEnabled = self::isTahtaWrittenExamEnabled((int)$unitId);

        $this->view('master/subjects', [
            'pageTitle'           => 'Mata Pelajaran & Penugasan Guru Pengampu',
            'subjects'            => $subjects,
            'teachers'            => $teachers,
            'classes'             => $classes,
            'assignments'         => $assignments,
            'unitId'              => $unitId,
            'kpiStandards'        => $kpiStandards,
            'scheduleCounts'      => $scheduleCounts,
            'halaqahByClass'      => $halaqahByClass,
            'tahtaWrittenEnabled' => $tahtaWrittenEnabled
        ]);
    }

    public function saveSubject(): void {
        $this->requireRole(['operator_sekolah', 'operator_yayasan']);
        $id = (int)($_POST['id'] ?? 0);
        $code = trim($_POST['code'] ?? '');
        $name = trim($_POST['name'] ?? '');
        $type = $_POST['type'] ?? 'Umum';
        $hasKpiField = array_key_exists('deputi_kpi_category', $_POST);
        $deputiKpiCategory = ($hasKpiField && !empty($_POST['deputi_kpi_category'])) ? trim($_POST['deputi_kpi_category']) : null;
        $unitId = Auth::hasRole('operator_sekolah') ? Auth::unitId() : (int)($_POST['unit_id'] ?? Auth::unitId());

        if ($id > 0) {
            if (Auth::hasRole('operator_sekolah')) {
                $checkSub = Database::fetch("SELECT id FROM subjects WHERE id = ? AND unit_id = ?", [$id, $unitId]);
                if (!$checkSub) {
                    $this->setFlash('danger', 'Akses Ditolak: Anda tidak dapat mengubah mata pelajaran unit sekolah lain.');
                    $this->redirect(Auth::baseUrl() . '/subjects');
                    return;
                }
            }
            if ($hasKpiField) {
                Database::execute("UPDATE subjects SET code = ?, name = ?, type = ?, deputi_kpi_category = ?, updated_at = NOW() WHERE id = ?", [$code, $name, $type, $deputiKpiCategory, $id]);
            } else {
                Database::execute("UPDATE subjects SET code = ?, name = ?, type = ?, updated_at = NOW() WHERE id = ?", [$code, $name, $type, $id]);
            }
            AuditLog::log('UPDATE_SUBJECT', 'subjects', $id);
            if (!empty($deputiKpiCategory)) {
                try {
                    $taId = Auth::academicYearId();
                    $std = Database::fetch(
                        "SELECT kkm_score FROM deputi_kpi_standards WHERE unit_id = ? AND academic_year_id = ? AND UPPER(TRIM(kpi_category)) = UPPER(TRIM(?)) LIMIT 1",
                        [$unitId, $taId, $deputiKpiCategory]
                    );
                    if ($std) {
                        Database::execute(
                            "UPDATE student_grades SET kkm = ? WHERE subject_id = ? AND academic_year_id = ?",
                            [(float)$std['kkm_score'], $id, $taId]
                        );
                    }
                } catch (\Throwable $eSync) {
                    // Abaikan bila belum ada nilai
                }
            }
            $this->setFlash('success', 'Mata pelajaran berhasil diperbarui.');
        } else {
            Database::execute("INSERT INTO subjects (unit_id, code, name, type, deputi_kpi_category) VALUES (?, ?, ?, ?, ?)", [$unitId, $code, $name, $type, $deputiKpiCategory]);
            AuditLog::log('CREATE_SUBJECT', 'subjects', Database::lastInsertId());
            $this->setFlash('success', 'Mata pelajaran baru berhasil ditambahkan.');
        }
        $this->redirect(Auth::baseUrl() . '/subjects');
    }

    public function saveSubjectsBulk(): void {
        $this->requireRole(['operator_sekolah', 'operator_yayasan']);
        $unitId = Auth::hasRole('operator_sekolah') ? (int)Auth::unitId() : (int)($_POST['unit_id'] ?? Auth::unitId());
        $codes = $_POST['codes'] ?? [];
        $names = $_POST['names'] ?? [];
        $types = $_POST['types'] ?? [];
        $kpis = $_POST['deputi_kpi_categories'] ?? [];

        $unitRow = Database::fetch("SELECT code FROM units WHERE id = ?", [$unitId]);
        $unitCode = strtoupper(preg_replace('/[^A-Z0-9]/i', '', (string)($unitRow['code'] ?? 'UNIT')));
        if ($unitCode === '') $unitCode = 'UNIT';

        $allowedTypes = ['Umum', 'Diniyah', 'Tahfidz', 'Tahsin', 'Baca Latin', 'National Kurikulum'];
        $existingRows = Database::fetchAll("SELECT code, name FROM subjects WHERE unit_id = ?", [$unitId]);
        $existingCodes = [];
        $existingNames = [];
        foreach ($existingRows as $er) {
            $existingCodes[strtoupper(trim((string)$er['code']))] = true;
            $existingNames[strtoupper(trim((string)$er['name']))] = true;
        }

        $inserted = 0;
        $skippedDup = 0;
        foreach ($names as $idx => $rawName) {
            $name = trim((string)$rawName);
            if ($name === '') {
                continue;
            }
            $type = trim((string)($types[$idx] ?? 'Umum'));
            if (!in_array($type, $allowedTypes, true)) {
                $type = 'Umum';
            }
            $kpi = trim((string)($kpis[$idx] ?? ''));
            $kpiVal = ($kpi !== '') ? $kpi : null;

            $code = strtoupper(trim((string)($codes[$idx] ?? '')));
            if ($code === '') {
                $words = preg_split('/\s+/', preg_replace('/[^A-Za-z0-9\s]/', '', $name));
                $abbr = '';
                foreach ($words as $w) {
                    if ($w !== '') $abbr .= strtoupper(substr($w, 0, 3));
                }
                if ($abbr === '') $abbr = 'MP';
                $baseCode = $unitCode . '-' . substr($abbr, 0, 8);
                $code = $baseCode;
                $seq = 2;
                while (isset($existingCodes[$code])) {
                    $code = $baseCode . $seq;
                    $seq++;
                }
            }

            $nameUpper = strtoupper($name);
            if (isset($existingCodes[$code]) || isset($existingNames[$nameUpper])) {
                $skippedDup++;
                continue;
            }

            Database::execute(
                "INSERT INTO subjects (unit_id, code, name, type, deputi_kpi_category) VALUES (?, ?, ?, ?, ?)",
                [$unitId, substr($code, 0, 30), $name, $type, $kpiVal]
            );
            $newId = (int)Database::lastInsertId();
            AuditLog::log('CREATE_SUBJECT', 'subjects', $newId, null, ['code' => $code, 'name' => $name, 'bulk' => true]);
            $existingCodes[$code] = true;
            $existingNames[$nameUpper] = true;
            $inserted++;
        }

        if ($inserted > 0) {
            $msg = "{$inserted} mata pelajaran baru berhasil ditambahkan sekaligus.";
            if ($skippedDup > 0) {
                $msg .= " ({$skippedDup} baris dilewati karena kode/nama sudah ada).";
            }
            $this->setFlash('success', $msg);
        } elseif ($skippedDup > 0) {
            $this->setFlash('warning', "Tidak ada mata pelajaran baru ditambahkan karena seluruh {$skippedDup} baris sudah ada di unit ini.");
        } else {
            $this->setFlash('danger', 'Isi minimal 1 nama mata pelajaran untuk disimpan.');
        }

        $this->redirect(Auth::baseUrl() . '/subjects');
    }

    public function deleteSubject(): void {
        $this->requireRole(['operator_sekolah', 'operator_yayasan']);
        $id = (int)($_POST['id'] ?? 0);
        $unitId = Auth::hasRole('operator_sekolah') ? (int)Auth::unitId() : (int)($_POST['unit_id'] ?? Auth::unitId());

        if ($id <= 0) {
            $this->setFlash('danger', 'Mata pelajaran tidak valid.');
            $this->redirect(Auth::baseUrl() . '/subjects');
            return;
        }

        $sub = Database::fetch("SELECT * FROM subjects WHERE id = ?", [$id]);
        if (!$sub) {
            $this->setFlash('danger', 'Data mata pelajaran tidak ditemukan.');
            $this->redirect(Auth::baseUrl() . '/subjects');
            return;
        }

        if (Auth::hasRole('operator_sekolah') && (int)$sub['unit_id'] !== $unitId) {
            $this->setFlash('danger', 'Akses Ditolak: Anda tidak dapat menghapus mata pelajaran unit sekolah lain.');
            $this->redirect(Auth::baseUrl() . '/subjects');
            return;
        }

        // Cek apakah sudah memiliki data nilai siswa (student_grades)
        $gradeRow = Database::fetch("SELECT COUNT(*) as cnt FROM student_grades WHERE subject_id = ?", [$id]);
        $gradeCount = (int)($gradeRow['cnt'] ?? 0);
        if ($gradeCount > 0) {
            $this->setFlash('danger', "Mata pelajaran '{$sub['name']}' ({$sub['code']}) tidak dapat dihapus karena sudah memiliki {$gradeCount} data nilai siswa.");
            $this->redirect(Auth::baseUrl() . '/subjects');
            return;
        }

        try {
            // Lepaskan referensi opsional pada supervisi_sessions jika ada (FK RESTRICT)
            try {
                $supRow = Database::fetch("SELECT COUNT(*) as cnt FROM supervisi_sessions WHERE subject_id = ?", [$id]);
                if ((int)($supRow['cnt'] ?? 0) > 0) {
                    Database::execute("UPDATE supervisi_sessions SET subject_id = NULL WHERE subject_id = ?", [$id]);
                }
            } catch (\Throwable $eSup) {
                // Abaikan bila kolom tidak nullable; akan tertangkap oleh blok catch penghapusan di bawah
            }

            Database::execute("DELETE FROM subjects WHERE id = ?", [$id]);
            AuditLog::log('DELETE_SUBJECT', 'subjects', $id, $sub, null);
            $this->setFlash('success', "Mata pelajaran '{$sub['name']}' ({$sub['code']}) berhasil dihapus.");
        } catch (\Throwable $e) {
            $this->setFlash('danger', "Mata pelajaran '{$sub['name']}' tidak dapat dihapus karena masih terhubung dengan data sesi supervisi atau relasi akademik aktif lainnya.");
        }

        $this->redirect(Auth::baseUrl() . '/subjects');
    }

    public function deleteSubjectsBulk(): void {
        $this->requireRole(['operator_sekolah', 'operator_yayasan']);
        $unitId = Auth::hasRole('operator_sekolah') ? (int)Auth::unitId() : (int)($_POST['unit_id'] ?? Auth::unitId());
        $subjectIds = $_POST['subject_ids'] ?? [];
        if (!is_array($subjectIds)) {
            $subjectIds = [$subjectIds];
        }
        $subjectIds = array_values(array_unique(array_filter(array_map('intval', $subjectIds))));

        if (empty($subjectIds)) {
            $this->setFlash('danger', 'Pilih minimal 1 mata pelajaran untuk dihapus.');
            $this->redirect(Auth::baseUrl() . '/subjects');
            return;
        }

        $deletedCount = 0;
        $skippedHasGrades = [];
        $skippedFk = [];

        foreach ($subjectIds as $sid) {
            $sub = Database::fetch("SELECT * FROM subjects WHERE id = ?", [$sid]);
            if (!$sub) {
                continue;
            }
            if (Auth::hasRole('operator_sekolah') && (int)$sub['unit_id'] !== $unitId) {
                continue;
            }

            $gradeRow = Database::fetch("SELECT COUNT(*) as cnt FROM student_grades WHERE subject_id = ?", [$sid]);
            if ((int)($gradeRow['cnt'] ?? 0) > 0) {
                $skippedHasGrades[] = $sub['name'];
                continue;
            }

            try {
                try {
                    $supRow = Database::fetch("SELECT COUNT(*) as cnt FROM supervisi_sessions WHERE subject_id = ?", [$sid]);
                    if ((int)($supRow['cnt'] ?? 0) > 0) {
                        Database::execute("UPDATE supervisi_sessions SET subject_id = NULL WHERE subject_id = ?", [$sid]);
                    }
                } catch (\Throwable $eSup) {
                    // Abaikan
                }

                Database::execute("DELETE FROM subjects WHERE id = ?", [$sid]);
                AuditLog::log('DELETE_SUBJECT', 'subjects', $sid, $sub, ['bulk' => true]);
                $deletedCount++;
            } catch (\Throwable $e) {
                $skippedFk[] = $sub['name'];
            }
        }

        $notes = [];
        if (!empty($skippedHasGrades)) {
            $notes[] = count($skippedHasGrades) . ' mapel dilewati karena sudah memiliki nilai siswa (' . implode(', ', array_slice($skippedHasGrades, 0, 5)) . (count($skippedHasGrades) > 5 ? ', ...' : '') . ')';
        }
        if (!empty($skippedFk)) {
            $notes[] = count($skippedFk) . ' mapel dilewati karena masih terhubung dengan data akademik aktif';
        }

        if ($deletedCount > 0) {
            $msg = "{$deletedCount} mata pelajaran berhasil dihapus.";
            if (!empty($notes)) {
                $msg .= ' ' . implode('; ', $notes) . '.';
            }
            $this->setFlash('success', $msg);
        } else {
            $this->setFlash('warning', !empty($notes) ? implode('; ', $notes) . '.' : 'Tidak ada mata pelajaran yang dihapus.');
        }

        $this->redirect(Auth::baseUrl() . '/subjects');
    }

    public function assignTeacherSubject(): void {
        $this->requireRole(['operator_sekolah', 'operator_yayasan']);
        self::ensureTeacherSubjectKpiColumn();
        $unitId = Auth::hasRole('operator_sekolah') ? Auth::unitId() : (int)($_POST['unit_id'] ?? Auth::unitId());
        $employeeId = (int)($_POST['employee_id'] ?? 0);
        $subjectId = (int)($_POST['subject_id'] ?? 0);
        $classId = (int)($_POST['class_id'] ?? 0);
        $kpiRaw = trim((string)($_POST['deputi_kpi_category'] ?? ''));
        $kpiTahsinRaw = trim((string)($_POST['deputi_kpi_tahsin_category'] ?? ''));
        $kpiVal = $kpiRaw !== '' ? $kpiRaw : null;
        $kpiTahsinVal = $kpiTahsinRaw !== '' ? $kpiTahsinRaw : null;
        $taId = Auth::academicYearId();

        if ($subjectId && $classId) {
            self::ensureUserRolesUnitColumn();
            $sub = Database::fetch("SELECT id, name, code, type FROM subjects WHERE id = ? AND unit_id = ?", [$subjectId, $unitId]);
            $cls = Database::fetch("SELECT id, name FROM classes WHERE id = ? AND unit_id = ?", [$classId, $unitId]);

            if (!$sub || !$cls) {
                $this->setFlash('danger', 'Gagal menugaskan: Mata Pelajaran atau Kelas yang dipilih bukan berasal dari unit sekolah Anda.');
                $this->redirect(Auth::baseUrl() . '/subjects');
                return;
            }

            // Coba auto-tarik guru Halaqah jika mapel TAHTA/Tahfidz dan kelas sudah punya Halaqah (tidak wajib pilih guru manual)
            $syncedRows = $this->syncTahtaAssignmentForClass($unitId, $taId, $sub, $classId, $kpiVal, $kpiTahsinVal);
            if ($syncedRows !== null) {
                $this->setFlash('success', "Berhasil menugaskan & menyinkronkan otomatis " . count($syncedRows) . " guru Halaqah ke mapel {$sub['name']} di kelas {$cls['name']}.");
                $this->redirect(Auth::baseUrl() . '/subjects');
                return;
            }

            if (!$employeeId) {
                $this->setFlash('danger', 'Mohon pilih guru pengampu.');
                $this->redirect(Auth::baseUrl() . '/subjects');
                return;
            }

            // Validasi isolasi unit: guru berasal dari unit sekolah ini atau memiliki penugasan lintas unit ke unit ini
            $emp = Database::fetch(
                "SELECT e.id, e.nama 
                 FROM employees e 
                 WHERE e.id = ? AND e.is_deleted = 0 AND e.status = 'Aktif'
                   AND (
                       e.unit_id = ? 
                       OR EXISTS (SELECT 1 FROM user_roles urx WHERE urx.user_id = e.user_id AND urx.unit_id = ?)
                   )",
                [$employeeId, $unitId, $unitId]
            );

            if (!$emp) {
                $this->setFlash('danger', 'Gagal menugaskan: Guru yang dipilih bukan berasal dari unit sekolah Anda.');
                $this->redirect(Auth::baseUrl() . '/subjects');
                return;
            }

            $existing = Database::fetch(
                "SELECT id FROM teacher_subjects WHERE subject_id = ? AND class_id = ? AND academic_year_id = ?",
                [$subjectId, $classId, $taId]
            );

            if ($existing) {
                Database::execute(
                    "UPDATE teacher_subjects SET employee_id = ?, deputi_kpi_category = COALESCE(?, deputi_kpi_category) WHERE id = ?",
                    [$employeeId, $kpiVal, $existing['id']]
                );
                AuditLog::log('ASSIGN_TEACHER_SUBJECT', 'teacher_subjects', $existing['id'], null, [
                    'employee' => $emp['nama'],
                    'subject'  => $sub['name'],
                    'class'    => $cls['name']
                ]);
            } else {
                Database::execute(
                    "INSERT INTO teacher_subjects (employee_id, subject_id, class_id, academic_year_id, deputi_kpi_category) VALUES (?, ?, ?, ?, ?)",
                    [$employeeId, $subjectId, $classId, $taId, $kpiVal]
                );
                AuditLog::log('ASSIGN_TEACHER_SUBJECT', 'teacher_subjects', Database::lastInsertId(), null, [
                    'employee' => $emp['nama'],
                    'subject'  => $sub['name'],
                    'class'    => $cls['name']
                ]);
            }

            $this->setFlash('success', "Berhasil menugaskan {$emp['nama']} mengampu mapel {$sub['name']} di kelas {$cls['name']}.");
        } else {
            $this->setFlash('danger', 'Mohon lengkapi semua isian penugasan guru, mapel, dan kelas.');
        }
        $this->redirect(Auth::baseUrl() . '/subjects');
    }

    public function unassignTeacherSubject(): void {
        $this->requireRole(['operator_sekolah', 'operator_yayasan']);
        $assignmentId = (int)($_POST['assignment_id'] ?? 0);
        $unitId = Auth::hasRole('operator_sekolah') ? Auth::unitId() : (int)($_POST['unit_id'] ?? Auth::unitId());

        if ($assignmentId > 0) {
            $ts = Database::fetch(
                "SELECT ts.id, ts.employee_id, e.nama as teacher_name, s.name as subject_name, c.name as class_name
                 FROM teacher_subjects ts
                 JOIN employees e ON ts.employee_id = e.id
                 JOIN subjects s ON ts.subject_id = s.id
                 JOIN classes c ON ts.class_id = c.id
                 WHERE ts.id = ? AND s.unit_id = ?",
                [$assignmentId, $unitId]
            );

            if ($ts) {
                Database::execute("DELETE FROM teacher_subjects WHERE id = ?", [$assignmentId]);
                AuditLog::log('UNASSIGN_TEACHER_SUBJECT', 'teacher_subjects', $assignmentId, null, [
                    'teacher' => $ts['teacher_name'],
                    'subject' => $ts['subject_name'],
                    'class'   => $ts['class_name']
                ]);
                $this->setFlash('success', "Penugasan {$ts['teacher_name']} untuk mapel {$ts['subject_name']} di kelas {$ts['class_name']} berhasil dibatalkan (unassigned).");
            } else {
                $this->setFlash('danger', 'Data penugasan tidak ditemukan atau bukan milik unit sekolah Anda.');
            }
        }
        $this->redirect(Auth::baseUrl() . '/subjects');
    }

    private function sendJsonResponse(array $payload, int $statusCode = 200): void {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }

    private function fetchTeacherSubjectRow(int $assignmentId): ?array {
        self::ensureTeacherSubjectKpiColumn();
        return Database::fetch(
            "SELECT ts.id, ts.employee_id, ts.subject_id, ts.class_id, ts.academic_year_id,
                    ts.deputi_kpi_category as override_kpi_category,
                    ts.deputi_kpi_tahsin_category as override_kpi_tahsin_category,
                    e.nama as teacher_name, e.nipy as teacher_nipy, e.position as teacher_position,
                    e.unit_id as emp_unit_id, eu.code as homebase_unit_code,
                    s.name as subject_name, s.code as subject_code, s.type as subject_type,
                    s.deputi_kpi_category as default_kpi_category,
                    c.name as class_name
             FROM teacher_subjects ts
             JOIN subjects s ON ts.subject_id = s.id
             JOIN employees e ON ts.employee_id = e.id AND e.is_deleted = 0 AND e.status = 'Aktif'
             LEFT JOIN units eu ON e.unit_id = eu.id
             JOIN classes c ON ts.class_id = c.id
             WHERE ts.id = ?",
            [$assignmentId]
        ) ?: null;
    }

    private function getUnitScheduleCount(int $unitId, int $taId, int $classId, int $subjectId): int {
        try {
            $row = Database::fetch(
                "SELECT COUNT(*) as cnt FROM class_schedules WHERE unit_id = ? AND academic_year_id = ? AND class_id = ? AND subject_id = ?",
                [$unitId, $taId, $classId, $subjectId]
            );
            return (int)($row['cnt'] ?? 0);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * Sinkronkan seluruh guru Halaqah Koordinator Tahfidz ke teacher_subjects bila mapel adalah TAHTA/Tahfidz/Tahsin dan kelas memiliki halaqah.
     */
    private function syncTahtaAssignmentForClass(int $unitId, int $taId, array $sub, int $classId, ?string $kpiOverride = null, ?string $kpiTahsinOverride = null): ?array {
        if (!TahfidzController::isTahtaOrTahfidzSubject($sub)) {
            return null;
        }
        $hMap = TahfidzController::getClassHalaqahMap($unitId, $taId);
        $halaqahs = $hMap[$classId] ?? [];
        if (empty($halaqahs)) {
            return null;
        }
        $halaqahTeachersForClass = array_values(array_unique(array_column($halaqahs, 'teacher_id')));
        if (empty($halaqahTeachersForClass)) {
            return null;
        }

        $subjectId = (int)$sub['id'];
        $existingRows = Database::fetchAll(
            "SELECT id, employee_id, deputi_kpi_category, deputi_kpi_tahsin_category
             FROM teacher_subjects
             WHERE subject_id = ? AND class_id = ? AND academic_year_id = ?",
            [$subjectId, $classId, $taId]
        );
        foreach ($existingRows as $er) {
            if ($kpiOverride === null && !empty($er['deputi_kpi_category'])) {
                $kpiOverride = $er['deputi_kpi_category'];
            }
            if ($kpiTahsinOverride === null && !empty($er['deputi_kpi_tahsin_category'])) {
                $kpiTahsinOverride = $er['deputi_kpi_tahsin_category'];
            }
        }
        $existingEmpIds = [];
        foreach ($existingRows as $er) {
            $existingEmpIds[] = (int)$er['employee_id'];
            if (!in_array((int)$er['employee_id'], $halaqahTeachersForClass, true)) {
                Database::execute("DELETE FROM teacher_subjects WHERE id = ?", [(int)$er['id']]);
            }
        }

        $syncedIds = [];
        foreach ($halaqahTeachersForClass as $hEmpId) {
            if (!in_array($hEmpId, $existingEmpIds, true)) {
                Database::execute(
                    "INSERT INTO teacher_subjects (employee_id, subject_id, class_id, academic_year_id, deputi_kpi_category, deputi_kpi_tahsin_category)
                     VALUES (?, ?, ?, ?, ?, ?)",
                    [$hEmpId, $subjectId, $classId, $taId, $kpiOverride, $kpiTahsinOverride]
                );
                $syncedIds[] = (int)Database::lastInsertId();
            } else {
                foreach ($existingRows as $er) {
                    if ((int)$er['employee_id'] === $hEmpId) {
                        if ($kpiOverride !== null || $kpiTahsinOverride !== null) {
                            Database::execute(
                                "UPDATE teacher_subjects SET deputi_kpi_category = ?, deputi_kpi_tahsin_category = ? WHERE id = ?",
                                [$kpiOverride, $kpiTahsinOverride, (int)$er['id']]
                            );
                        }
                        $syncedIds[] = (int)$er['id'];
                        break;
                    }
                }
            }
        }

        $syncedRows = [];
        foreach ($syncedIds as $sidRow) {
            $r = $this->fetchTeacherSubjectRow($sidRow);
            if ($r) $syncedRows[] = $r;
        }
        return $syncedRows;
    }

    public function apiAssignTeacherSubject(): void {
        $this->requireRole(['operator_sekolah', 'operator_yayasan']);
        self::ensureUserRolesUnitColumn();
        $unitId = Auth::hasRole('operator_sekolah') ? Auth::unitId() : (int)($_POST['unit_id'] ?? Auth::unitId());
        $employeeId = (int)($_POST['employee_id'] ?? 0);
        $subjectId = (int)($_POST['subject_id'] ?? 0);
        $classId = (int)($_POST['class_id'] ?? 0);
        $taId = Auth::academicYearId();

        if (!$employeeId || !$subjectId || !$classId) {
            $this->sendJsonResponse(['ok' => false, 'message' => 'Data guru, mapel, dan kelas wajib diisi.'], 422);
        }

        $emp = Database::fetch(
            "SELECT e.id, e.nama
             FROM employees e
             WHERE e.id = ? AND e.is_deleted = 0 AND e.status = 'Aktif'
               AND (
                   e.unit_id = ?
                   OR EXISTS (SELECT 1 FROM user_roles urx WHERE urx.user_id = e.user_id AND urx.unit_id = ?)
               )",
            [$employeeId, $unitId, $unitId]
        );
        $sub = Database::fetch("SELECT id, name, code, type FROM subjects WHERE id = ? AND unit_id = ?", [$subjectId, $unitId]);
        $cls = Database::fetch("SELECT id, name FROM classes WHERE id = ? AND unit_id = ? AND academic_year_id = ?", [$classId, $unitId, $taId]);

        if (!$emp || !$sub || !$cls) {
            $this->sendJsonResponse(['ok' => false, 'message' => 'Guru, mata pelajaran, atau kelas bukan milik unit sekolah ini.'], 422);
        }

        // Jika mapel TAHTA/Tahfidz dan kelas sudah memiliki guru Halaqah dari Koordinator Tahfidz, tarik seluruh guru halaqah otomatis
        $syncedRows = $this->syncTahtaAssignmentForClass((int)$unitId, (int)$taId, $sub, $classId);
        if ($syncedRows !== null) {
            AuditLog::log('ASSIGN_TEACHER_SUBJECT_HALAQAH_SYNC', 'teacher_subjects', $syncedRows[0]['id'] ?? 0, null, [
                'subject' => $sub['name'],
                'class'   => $cls['name'],
                'teachers_count' => count($syncedRows)
            ]);
            $schedCount = $this->getUnitScheduleCount($unitId, $taId, $classId, $subjectId);
            $this->sendJsonResponse([
                'ok'                       => true,
                'assignment'               => $syncedRows[0] ?? null,
                'synced_halaqah_teachers'  => $syncedRows,
                'replaced'                 => false,
                'previous'                 => null,
                'schedule_count'           => $schedCount
            ]);
        }

        $existing = Database::fetch(
            "SELECT ts.id, ts.employee_id, e.nama as teacher_name
             FROM teacher_subjects ts
             LEFT JOIN employees e ON ts.employee_id = e.id
             WHERE ts.subject_id = ? AND ts.class_id = ? AND ts.academic_year_id = ?",
            [$subjectId, $classId, $taId]
        );

        $prevInfo = null;
        if ($existing) {
            $prevInfo = [
                'employee_id'  => (int)$existing['employee_id'],
                'teacher_name' => $existing['teacher_name'] ?? ''
            ];
            Database::execute("UPDATE teacher_subjects SET employee_id = ? WHERE id = ?", [$employeeId, $existing['id']]);
            $assignmentId = (int)$existing['id'];
        } else {
            Database::execute(
                "INSERT INTO teacher_subjects (employee_id, subject_id, class_id, academic_year_id) VALUES (?, ?, ?, ?)",
                [$employeeId, $subjectId, $classId, $taId]
            );
            $assignmentId = (int)Database::lastInsertId();
        }

        AuditLog::log('ASSIGN_TEACHER_SUBJECT', 'teacher_subjects', $assignmentId, null, [
            'employee' => $emp['nama'],
            'subject'  => $sub['name'],
            'class'    => $cls['name']
        ]);

        $row = $this->fetchTeacherSubjectRow($assignmentId);
        $schedCount = $this->getUnitScheduleCount($unitId, $taId, $classId, $subjectId);

        $this->sendJsonResponse([
            'ok'             => true,
            'assignment'     => $row,
            'replaced'       => (bool)$existing,
            'previous'       => $prevInfo,
            'schedule_count' => $schedCount
        ]);
    }

    public function apiUnassignTeacherSubject(): void {
        $this->requireRole(['operator_sekolah', 'operator_yayasan']);
        $unitId = Auth::hasRole('operator_sekolah') ? Auth::unitId() : (int)($_POST['unit_id'] ?? Auth::unitId());
        $taId = Auth::academicYearId();
        $assignmentId = (int)($_POST['assignment_id'] ?? 0);
        $subjectId = (int)($_POST['subject_id'] ?? 0);
        $classId = (int)($_POST['class_id'] ?? 0);

        if ($assignmentId > 0) {
            $ts = Database::fetch(
                "SELECT ts.id, ts.employee_id, ts.subject_id, ts.class_id,
                        e.nama as teacher_name, s.name as subject_name, c.name as class_name
                 FROM teacher_subjects ts
                 JOIN employees e ON ts.employee_id = e.id
                 JOIN subjects s ON ts.subject_id = s.id
                 JOIN classes c ON ts.class_id = c.id
                 WHERE ts.id = ? AND s.unit_id = ?",
                [$assignmentId, $unitId]
            );
        } elseif ($subjectId > 0 && $classId > 0) {
            $ts = Database::fetch(
                "SELECT ts.id, ts.employee_id, ts.subject_id, ts.class_id,
                        e.nama as teacher_name, s.name as subject_name, c.name as class_name
                 FROM teacher_subjects ts
                 JOIN employees e ON ts.employee_id = e.id
                 JOIN subjects s ON ts.subject_id = s.id
                 JOIN classes c ON ts.class_id = c.id
                 WHERE ts.subject_id = ? AND ts.class_id = ? AND ts.academic_year_id = ? AND s.unit_id = ?",
                [$subjectId, $classId, $taId, $unitId]
            );
        } else {
            $ts = null;
        }

        if (!$ts) {
            $this->sendJsonResponse(['ok' => false, 'message' => 'Data penugasan tidak ditemukan atau bukan milik unit ini.'], 404);
        }

        $unassignAllForSubject = !empty($_POST['unassign_all_for_subject']);
        if ($unassignAllForSubject && (int)$ts['subject_id'] > 0 && (int)$ts['class_id'] > 0) {
            Database::execute(
                "DELETE FROM teacher_subjects WHERE subject_id = ? AND class_id = ? AND academic_year_id = ?",
                [(int)$ts['subject_id'], (int)$ts['class_id'], $taId]
            );
        } else {
            Database::execute("DELETE FROM teacher_subjects WHERE id = ?", [(int)$ts['id']]);
        }
        AuditLog::log('UNASSIGN_TEACHER_SUBJECT', 'teacher_subjects', (int)$ts['id'], null, [
            'teacher' => $ts['teacher_name'],
            'subject' => $ts['subject_name'],
            'class'   => $ts['class_name']
        ]);

        $this->sendJsonResponse([
            'ok'             => true,
            'deleted'        => $ts,
            'unassigned_all' => $unassignAllForSubject
        ]);
    }

    public function apiAssignBulkTeacherSubject(): void {
        $this->requireRole(['operator_sekolah', 'operator_yayasan']);
        self::ensureUserRolesUnitColumn();
        $unitId = Auth::hasRole('operator_sekolah') ? Auth::unitId() : (int)($_POST['unit_id'] ?? Auth::unitId());
        $taId = Auth::academicYearId();
        $mode = trim($_POST['mode'] ?? '');

        $pairs = []; // Each: ['employee_id' => int, 'subject_id' => int, 'class_id' => int]

        if ($mode === 'parallel_classes') {
            $employeeId = (int)($_POST['employee_id'] ?? 0);
            $subjectId = (int)($_POST['subject_id'] ?? 0);
            $classIds = $_POST['class_ids'] ?? [];
            if (!is_array($classIds)) {
                $classIds = array_filter(array_map('intval', explode(',', (string)$classIds)));
            }
            foreach ($classIds as $cid) {
                $cid = (int)$cid;
                if ($employeeId && $subjectId && $cid) {
                    $pairs[] = ['employee_id' => $employeeId, 'subject_id' => $subjectId, 'class_id' => $cid];
                }
            }
        } elseif ($mode === 'multi_subjects') {
            $employeeId = (int)($_POST['employee_id'] ?? 0);
            $classId = (int)($_POST['class_id'] ?? 0);
            $subjectIds = $_POST['subject_ids'] ?? [];
            if (!is_array($subjectIds)) {
                $subjectIds = array_filter(array_map('intval', explode(',', (string)$subjectIds)));
            }
            foreach ($subjectIds as $sid) {
                $sid = (int)$sid;
                if ($employeeId && $sid && $classId) {
                    $pairs[] = ['employee_id' => $employeeId, 'subject_id' => $sid, 'class_id' => $classId];
                }
            }
        } elseif ($mode === 'copy_class') {
            $sourceClassId = (int)($_POST['source_class_id'] ?? 0);
            $targetClassId = (int)($_POST['target_class_id'] ?? 0);
            $overwrite = !empty($_POST['overwrite']) && $_POST['overwrite'] !== '0';
            if (!$sourceClassId || !$targetClassId || $sourceClassId === $targetClassId) {
                $this->sendJsonResponse(['ok' => false, 'message' => 'Kelas sumber dan kelas tujuan harus valid dan berbeda.'], 422);
            }
            $srcCls = Database::fetch("SELECT id FROM classes WHERE id = ? AND unit_id = ? AND academic_year_id = ?", [$sourceClassId, $unitId, $taId]);
            $tgtCls = Database::fetch("SELECT id FROM classes WHERE id = ? AND unit_id = ? AND academic_year_id = ?", [$targetClassId, $unitId, $taId]);
            if (!$srcCls || !$tgtCls) {
                $this->sendJsonResponse(['ok' => false, 'message' => 'Kelas sumber atau tujuan tidak ditemukan di unit ini.'], 422);
            }
            $srcRows = Database::fetchAll(
                "SELECT ts.employee_id, ts.subject_id, ts.deputi_kpi_category, ts.deputi_kpi_tahsin_category
                 FROM teacher_subjects ts
                 JOIN subjects s ON ts.subject_id = s.id
                 JOIN employees e ON ts.employee_id = e.id AND e.is_deleted = 0 AND e.status = 'Aktif'
                 WHERE ts.class_id = ? AND ts.academic_year_id = ? AND s.unit_id = ?",
                [$sourceClassId, $taId, $unitId]
            );
            foreach ($srcRows as $sr) {
                if (!$overwrite) {
                    $existsTgt = Database::fetch(
                        "SELECT id FROM teacher_subjects WHERE subject_id = ? AND class_id = ? AND academic_year_id = ?",
                        [(int)$sr['subject_id'], $targetClassId, $taId]
                    );
                    if ($existsTgt) {
                        continue;
                    }
                }
                $pairs[] = [
                    'employee_id'                  => (int)$sr['employee_id'],
                    'subject_id'                   => (int)$sr['subject_id'],
                    'class_id'                     => $targetClassId,
                    'override_kpi_category'        => $sr['deputi_kpi_category'] ?? null,
                    'override_kpi_tahsin_category' => $sr['deputi_kpi_tahsin_category'] ?? null
                ];
            }
        } else {
            $this->sendJsonResponse(['ok' => false, 'message' => 'Mode bulk tidak dikenali.'], 422);
        }

        if (empty($pairs)) {
            $this->sendJsonResponse(['ok' => false, 'message' => 'Tidak ada penugasan valid yang dapat diproses.'], 422);
        }

        $savedRows = [];
        $undoOps = [];

        foreach ($pairs as $p) {
            $emp = Database::fetch(
                "SELECT e.id, e.nama
                 FROM employees e
                 WHERE e.id = ? AND e.is_deleted = 0 AND e.status = 'Aktif'
                   AND (
                       e.unit_id = ?
                       OR EXISTS (SELECT 1 FROM user_roles urx WHERE urx.user_id = e.user_id AND urx.unit_id = ?)
                   )",
                [$p['employee_id'], $unitId, $unitId]
            );
            $sub = Database::fetch("SELECT id, name, code, type FROM subjects WHERE id = ? AND unit_id = ?", [$p['subject_id'], $unitId]);
            $cls = Database::fetch("SELECT id, name FROM classes WHERE id = ? AND unit_id = ? AND academic_year_id = ?", [$p['class_id'], $unitId, $taId]);
            if (!$emp || !$sub || !$cls) {
                continue;
            }

            $ovKpiParam = array_key_exists('override_kpi_category', $p) ? $p['override_kpi_category'] : null;
            $ovKpiTahsinParam = array_key_exists('override_kpi_tahsin_category', $p) ? $p['override_kpi_tahsin_category'] : null;
            $syncedRows = $this->syncTahtaAssignmentForClass((int)$unitId, (int)$taId, $sub, (int)$p['class_id'], $ovKpiParam, $ovKpiTahsinParam);
            if ($syncedRows !== null) {
                foreach ($syncedRows as $srRow) {
                    $savedRows[] = $srRow;
                }
                AuditLog::log('ASSIGN_TEACHER_SUBJECT_HALAQAH_SYNC', 'teacher_subjects', $syncedRows[0]['id'] ?? 0, null, [
                    'subject'        => $sub['name'],
                    'class'          => $cls['name'],
                    'teachers_count' => count($syncedRows),
                    'bulk'           => $mode
                ]);
                continue;
            }

            $existing = Database::fetch(
                "SELECT id, employee_id FROM teacher_subjects WHERE subject_id = ? AND class_id = ? AND academic_year_id = ?",
                [$p['subject_id'], $p['class_id'], $taId]
            );

            if ($existing) {
                $prevEmpId = (int)$existing['employee_id'];
                if (array_key_exists('override_kpi_category', $p)) {
                    Database::execute("UPDATE teacher_subjects SET employee_id = ?, deputi_kpi_category = ? WHERE id = ?", [$p['employee_id'], $p['override_kpi_category'], $existing['id']]);
                } else {
                    Database::execute("UPDATE teacher_subjects SET employee_id = ? WHERE id = ?", [$p['employee_id'], $existing['id']]);
                }
                $assignmentId = (int)$existing['id'];
                $undoOps[] = [
                    'action'               => 'updated',
                    'assignment_id'        => $assignmentId,
                    'previous_employee_id' => $prevEmpId,
                    'subject_id'           => $p['subject_id'],
                    'class_id'             => $p['class_id']
                ];
            } else {
                $ovKpi = $p['override_kpi_category'] ?? null;
                Database::execute(
                    "INSERT INTO teacher_subjects (employee_id, subject_id, class_id, academic_year_id, deputi_kpi_category) VALUES (?, ?, ?, ?, ?)",
                    [$p['employee_id'], $p['subject_id'], $p['class_id'], $taId, $ovKpi]
                );
                $assignmentId = (int)Database::lastInsertId();
                $undoOps[] = [
                    'action'        => 'inserted',
                    'assignment_id' => $assignmentId,
                    'subject_id'    => $p['subject_id'],
                    'class_id'      => $p['class_id']
                ];
            }

            AuditLog::log('ASSIGN_TEACHER_SUBJECT', 'teacher_subjects', $assignmentId, null, [
                'employee' => $emp['nama'],
                'subject'  => $sub['name'],
                'class'    => $cls['name'],
                'bulk'     => $mode
            ]);

            $row = $this->fetchTeacherSubjectRow($assignmentId);
            if ($row) {
                $savedRows[] = $row;
            }
        }

        $this->sendJsonResponse([
            'ok'             => true,
            'assignments'    => $savedRows,
            'affected_count' => count($savedRows),
            'undo_ops'       => $undoOps
        ]);
    }

    public function apiUpdateSubjectKpi(): void {
        $this->requireRole(['operator_sekolah', 'operator_yayasan']);
        self::ensureTeacherSubjectKpiColumn();
        $unitId = Auth::hasRole('operator_sekolah') ? Auth::unitId() : (int)($_POST['unit_id'] ?? Auth::unitId());
        $taId = Auth::academicYearId();
        $subjectId = (int)($_POST['subject_id'] ?? 0);
        $kpiSlot = trim((string)($_POST['kpi_slot'] ?? 'default'));
        $isTahsinSlot = ($kpiSlot === 'tahsin');
        $newKpi = trim((string)($_POST['deputi_kpi_category'] ?? ''));
        $newKpiVal = $newKpi !== '' ? $newKpi : null;

        if ($subjectId <= 0) {
            $this->sendJsonResponse(['ok' => false, 'message' => 'Mata pelajaran tidak valid.'], 422);
        }

        $sub = Database::fetch("SELECT id, name, deputi_kpi_category, deputi_kpi_tahsin_category FROM subjects WHERE id = ? AND unit_id = ?", [$subjectId, $unitId]);
        if (!$sub) {
            $this->sendJsonResponse(['ok' => false, 'message' => 'Mata pelajaran tidak ditemukan pada unit sekolah ini.'], 404);
        }

        if ($newKpiVal !== null) {
            $validStd = Database::fetch(
                "SELECT id FROM deputi_kpi_standards WHERE unit_id = ? AND academic_year_id = ? AND kpi_category = ?",
                [$unitId, $taId, $newKpiVal]
            );
            if (!$validStd) {
                $this->sendJsonResponse(['ok' => false, 'message' => 'Kategori Standar KPI tidak terdaftar pada unit sekolah ini.'], 422);
            }
        }

        $colName = $isTahsinSlot ? 'deputi_kpi_tahsin_category' : 'deputi_kpi_category';
        $prevKpi = $sub[$colName] ?? null;
        Database::execute(
            "UPDATE subjects SET {$colName} = ?, updated_at = NOW() WHERE id = ? AND unit_id = ?",
            [$newKpiVal, $subjectId, $unitId]
        );
        if (!$isTahsinSlot && $newKpiVal !== null) {
            try {
                $std = Database::fetch(
                    "SELECT kkm_score FROM deputi_kpi_standards WHERE unit_id = ? AND academic_year_id = ? AND UPPER(TRIM(kpi_category)) = UPPER(TRIM(?)) LIMIT 1",
                    [$unitId, $taId, $newKpiVal]
                );
                if ($std) {
                    Database::execute(
                        "UPDATE student_grades SET kkm = ? WHERE subject_id = ? AND academic_year_id = ?",
                        [(float)$std['kkm_score'], $subjectId, $taId]
                    );
                }
            } catch (\Throwable $eSync) {
                // Abaikan bila belum ada nilai
            }
        }
        AuditLog::log(
            'UPDATE_SUBJECT_KPI',
            'subjects',
            $subjectId,
            [$colName => $prevKpi],
            [$colName => $newKpiVal, 'kpi_slot' => $kpiSlot]
        );

        $this->sendJsonResponse([
            'ok'                         => true,
            'subject_id'                 => $subjectId,
            'kpi_slot'                   => $kpiSlot,
            'deputi_kpi_category'        => $isTahsinSlot ? ($sub['deputi_kpi_category'] ?? null) : $newKpiVal,
            'deputi_kpi_tahsin_category' => $isTahsinSlot ? $newKpiVal : ($sub['deputi_kpi_tahsin_category'] ?? null),
            'previous_kpi'               => $prevKpi
        ]);
    }

    public function apiUpdateAssignmentKpi(): void {
        $this->requireRole(['operator_sekolah', 'operator_yayasan']);
        self::ensureTeacherSubjectKpiColumn();
        $unitId = Auth::hasRole('operator_sekolah') ? Auth::unitId() : (int)($_POST['unit_id'] ?? Auth::unitId());
        $taId = Auth::academicYearId();
        $assignmentId = (int)($_POST['assignment_id'] ?? 0);
        $kpiSlot = trim((string)($_POST['kpi_slot'] ?? 'default'));
        $isTahsinSlot = ($kpiSlot === 'tahsin');
        $newKpi = trim((string)($_POST['deputi_kpi_category'] ?? ''));
        $newKpiVal = $newKpi !== '' ? $newKpi : null;

        if ($assignmentId <= 0) {
            $this->sendJsonResponse(['ok' => false, 'message' => 'Data pos mapel kelas tidak valid.'], 422);
        }

        $ts = Database::fetch(
            "SELECT ts.id, ts.subject_id, ts.class_id, ts.academic_year_id, ts.deputi_kpi_category, ts.deputi_kpi_tahsin_category,
                    s.name as subject_name, s.deputi_kpi_category as default_kpi_category, c.name as class_name
             FROM teacher_subjects ts
             JOIN subjects s ON ts.subject_id = s.id
             JOIN classes c ON ts.class_id = c.id
             WHERE ts.id = ? AND s.unit_id = ?",
            [$assignmentId, $unitId]
        );
        if (!$ts) {
            $this->sendJsonResponse(['ok' => false, 'message' => 'Pos mapel kelas tidak ditemukan di unit ini.'], 404);
        }

        if ($newKpiVal !== null) {
            $validStd = Database::fetch(
                "SELECT id FROM deputi_kpi_standards WHERE unit_id = ? AND academic_year_id = ? AND kpi_category = ?",
                [$unitId, $taId, $newKpiVal]
            );
            if (!$validStd) {
                $this->sendJsonResponse(['ok' => false, 'message' => 'Kategori Standar KPI tidak terdaftar pada unit ini.'], 422);
            }
        }

        $colName = $isTahsinSlot ? 'deputi_kpi_tahsin_category' : 'deputi_kpi_category';
        $prevKpi = $ts[$colName] ?? null;

        // Perbarui seluruh guru pada pos (subject_id, class_id, academic_year_id) yang sama agar kompak (termasuk multi-guru Halaqah)
        Database::execute(
            "UPDATE teacher_subjects SET {$colName} = ? WHERE subject_id = ? AND class_id = ? AND academic_year_id = ?",
            [$newKpiVal, (int)$ts['subject_id'], (int)$ts['class_id'], (int)$ts['academic_year_id']]
        );

        // Sinkronkan KKM pada student_grades untuk slot default
        if (!$isTahsinSlot) {
            $effectiveKpi = $newKpiVal ?: ($ts['default_kpi_category'] ?? null);
            if (!empty($effectiveKpi)) {
                try {
                    $std = Database::fetch(
                        "SELECT kkm_score FROM deputi_kpi_standards WHERE unit_id = ? AND academic_year_id = ? AND UPPER(TRIM(kpi_category)) = UPPER(TRIM(?)) LIMIT 1",
                        [$unitId, $taId, $effectiveKpi]
                    );
                    if ($std) {
                        Database::execute(
                            "UPDATE student_grades SET kkm = ? WHERE class_id = ? AND subject_id = ? AND academic_year_id = ?",
                            [(float)$std['kkm_score'], (int)$ts['class_id'], (int)$ts['subject_id'], (int)$ts['academic_year_id']]
                        );
                    }
                } catch (\Throwable $eSync) {
                    // Abaikan bila belum ada nilai
                }
            }
        }

        AuditLog::log(
            'UPDATE_ASSIGNMENT_KPI',
            'teacher_subjects',
            $assignmentId,
            [$colName => $prevKpi],
            [$colName => $newKpiVal, 'kpi_slot' => $kpiSlot, 'class' => $ts['class_name'], 'subject' => $ts['subject_name']]
        );

        $this->sendJsonResponse([
            'ok'                           => true,
            'assignment_id'                => $assignmentId,
            'subject_id'                   => (int)$ts['subject_id'],
            'class_id'                     => (int)$ts['class_id'],
            'kpi_slot'                     => $kpiSlot,
            'override_kpi_category'        => $isTahsinSlot ? ($ts['deputi_kpi_category'] ?? null) : $newKpiVal,
            'override_kpi_tahsin_category' => $isTahsinSlot ? $newKpiVal : ($ts['deputi_kpi_tahsin_category'] ?? null),
            'previous_kpi'                 => $prevKpi
        ]);
    }

    public function apiToggleTahtaWrittenExam(): void {
        $this->requireRole(['operator_sekolah', 'operator_yayasan']);
        self::ensureTahtaWrittenExamColumn();
        $unitId = Auth::hasRole('operator_sekolah') ? (int)Auth::unitId() : (int)($_POST['unit_id'] ?? Auth::unitId());
        $enabled = !empty($_POST['enabled']) && $_POST['enabled'] !== '0' ? 1 : 0;

        Database::execute("UPDATE units SET tahta_written_exam_enabled = ? WHERE id = ?", [$enabled, $unitId]);
        AuditLog::log('TOGGLE_TAHTA_WRITTEN_EXAM', 'units', $unitId, null, ['enabled' => (bool)$enabled]);

        $this->sendJsonResponse([
            'ok'      => true,
            'unit_id' => $unitId,
            'enabled' => (bool)$enabled
        ]);
    }

    // --- 7. AKUN PENGGUNA SEKOLAH (GURU, KARYAWAN, OPERATOR SEKOLAH) ---
    public function schoolAccounts(): void {
        $this->requireRole(['operator_sekolah', 'operator_yayasan', 'direktur_pendidikan', 'deputi_pendidikan']);
        self::ensureUserRolesUnitColumn();
        
        $isYayasan = Auth::hasRole('operator_yayasan') || Auth::hasRole('direktur_pendidikan') || Auth::hasRole('deputi_pendidikan');
        $allUnits = Database::fetchAll("SELECT * FROM units ORDER BY id ASC");
        
        // Multi-Unit Isolation:
        // Jika Operator Sekolah, unit_id dikunci mutlak ke Auth::unitId() (termasuk guru lintas unit yang ditugaskan ke unit ini)
        if (!$isYayasan) {
            $unitId = Auth::unitId();
            $unitFilter = $unitId;
        } else {
            // Operator Yayasan bisa memilih unit (default semua atau unit tertentu)
            $unitFilter = isset($_GET['unit_id']) && $_GET['unit_id'] !== '' ? (int)$_GET['unit_id'] : null;
            $unitId = $unitFilter ?: Auth::unitId();
        }

        if ($isYayasan) {
            $query = "SELECT u.id, u.username, u.full_name, u.email, u.phone, u.unit_id as user_unit_id, u.is_active, u.last_login_at, 
                             GROUP_CONCAT(DISTINCT CONCAT(r.id, ':', r.name, ':', r.display_name, ':', COALESCE(ur.unit_id, 0)) ORDER BY ur.is_primary DESC, r.id ASC SEPARATOR '; ') as role_data,
                             GROUP_CONCAT(DISTINCT r.display_name ORDER BY ur.is_primary DESC, r.id ASC SEPARATOR ', ') as role_names,
                             e.id as employee_id, e.level_posisi, e.nipy,
                             COALESCE(u_unit.name, e_unit.name) as unit_name,
                             COALESCE(u.unit_id, e.unit_id) as actual_unit_id,
                             0 as is_cross_unit
                      FROM users u 
                      JOIN user_roles ur ON u.id = ur.user_id 
                      JOIN roles r ON ur.role_id = r.id 
                      LEFT JOIN employees e ON u.id = e.user_id AND e.is_deleted = 0
                      LEFT JOIN units u_unit ON u.unit_id = u_unit.id
                      LEFT JOIN units e_unit ON e.unit_id = e_unit.id
                      WHERE COALESCE(ur.unit_id, 0) = 0 
                        AND r.name NOT IN ('orang_tua', 'siswa') ";
            $params = [];
            if ($unitFilter !== null) {
                $query .= "AND (u.unit_id = ? OR e.unit_id = ?) ";
                $params[] = $unitFilter;
                $params[] = $unitFilter;
            }
            $query .= "GROUP BY u.id, u.username, u.full_name, u.email, u.phone, u.unit_id, u.is_active, u.last_login_at, e.id, e.level_posisi, e.nipy, u_unit.name, e_unit.name, e.unit_id ORDER BY actual_unit_id ASC, u.full_name ASC";
        } else {
            // Operator Sekolah melihat pegawai unit induk DAN guru lintas unit yang ditugaskan di unit ini (ur.unit_id = $unitId)
            $query = "SELECT u.id, u.username, u.full_name, u.email, u.phone, u.unit_id as user_unit_id, u.is_active, u.last_login_at, 
                             GROUP_CONCAT(DISTINCT CONCAT(r.id, ':', r.name, ':', r.display_name, ':', COALESCE(ur.unit_id, 0)) ORDER BY ur.is_primary DESC, r.id ASC SEPARATOR '; ') as role_data,
                             GROUP_CONCAT(DISTINCT r.display_name ORDER BY ur.is_primary DESC, r.id ASC SEPARATOR ', ') as role_names,
                             e.id as employee_id, e.level_posisi, e.nipy,
                             COALESCE(u_unit.name, e_unit.name) as unit_name,
                             COALESCE(u.unit_id, e.unit_id) as actual_unit_id,
                             CASE WHEN COALESCE(u.unit_id, e.unit_id, 0) = ? THEN 0 ELSE 1 END as is_cross_unit
                      FROM users u 
                      JOIN user_roles ur ON u.id = ur.user_id 
                      JOIN roles r ON ur.role_id = r.id 
                      LEFT JOIN employees e ON u.id = e.user_id AND e.is_deleted = 0
                      LEFT JOIN units u_unit ON u.unit_id = u_unit.id
                      LEFT JOIN units e_unit ON e.unit_id = e_unit.id
                      WHERE ((COALESCE(ur.unit_id, 0) = 0 AND (u.unit_id = ? OR e.unit_id = ?)) OR COALESCE(ur.unit_id, 0) = ?)
                        AND r.name NOT IN ('orang_tua', 'siswa', 'operator_yayasan', 'direktur_pendidikan', 'deputi_pendidikan', 'pembina_yayasan', 'direktur_pengadaan', 'direktur_sarpras', 'hrd')
                      GROUP BY u.id, u.username, u.full_name, u.email, u.phone, u.unit_id, u.is_active, u.last_login_at, e.id, e.level_posisi, e.nipy, u_unit.name, e_unit.name, e.unit_id
                      ORDER BY is_cross_unit ASC, u.full_name ASC";
            $params = [$unitId, $unitId, $unitId, $unitId];
        }
        $users = Database::fetchAll($query, $params);

        // Ambil daftar peran (roles)
        if ($isYayasan) {
            // Operator Yayasan dapat meng-assign peran Direktur Pendidikan & Deputi
            $roles = Database::fetchAll("SELECT * FROM roles WHERE name NOT IN ('operator_yayasan', 'pembina_yayasan', 'orang_tua', 'siswa') ORDER BY display_name ASC");
        } else {
            // Operator Sekolah tidak boleh meng-assign peran Direktur/Deputi/Yayasan
            $roles = Database::fetchAll("SELECT * FROM roles WHERE name NOT IN ('operator_yayasan', 'direktur_pendidikan', 'deputi_pendidikan', 'pembina_yayasan', 'operator_sekolah', 'direktur_pengadaan', 'direktur_sarpras', 'hrd', 'orang_tua', 'siswa') ORDER BY display_name ASC");
        }

        // Ambil daftar pegawai yang sudah ada untuk pembuatan akun tanpa input nama baru
        $empSql = "SELECT e.id, e.nama, e.level_posisi, e.nipy, e.unit_id, e.email, e.contact_phone, e.user_id, u.name as unit_name, usr.username
                   FROM employees e
                   LEFT JOIN units u ON e.unit_id = u.id
                   LEFT JOIN users usr ON e.user_id = usr.id
                   WHERE e.is_deleted = 0 AND e.status = 'Aktif'";
        $empParams = [];
        if (!$isYayasan) {
            $empSql .= " AND e.unit_id = ?";
            $empParams[] = $unitId;
        }
        $empSql .= " ORDER BY e.unit_id ASC, e.nama ASC";
        $existingEmployees = Database::fetchAll($empSql, $empParams);

        $pendingImport = $_SESSION['pending_employee_import'] ?? null;
        unset($_SESSION['pending_employee_import']);

        $this->view('master/school_accounts', [
            'pageTitle'         => $isYayasan ? 'Kelola Akun Operator & Pengguna Seluruh Satuan Pendidikan' : 'Kelola Akun Guru & Karyawan Sekolah',
            'users'             => $users,
            'roles'             => $roles,
            'allUnits'          => $allUnits,
            'unitFilter'        => $unitFilter,
            'isYayasan'         => $isYayasan,
            'currentUnit'       => $unitId,
            'existingEmployees' => $existingEmployees,
            'pendingImport'     => $pendingImport
        ]);
    }

    public function createSchoolAccount(): void {
        $this->requireRole(['operator_sekolah', 'operator_yayasan']);
        $isYayasan = Auth::hasRole('operator_yayasan');

        $employeeId = (int)($_POST['employee_id'] ?? 0);
        $fullName = trim($_POST['full_name'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $password = trim($_POST['password'] ?? 'password123');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $posisi = trim($_POST['level_posisi'] ?? 'Guru Mapel');
        $selectedRoles = $_POST['roles'] ?? [];

        if ($isYayasan) {
            $targetUnitId = (int)($_POST['unit_id'] ?? 0);
        } else {
            $targetUnitId = Auth::unitId();
        }

        $forbiddenRoles = $isYayasan 
            ? ['operator_yayasan', 'direktur_pendidikan', 'pembina_yayasan'] 
            : ['operator_yayasan', 'direktur_pendidikan', 'deputi_pendidikan', 'pembina_yayasan', 'operator_sekolah'];

        $validRoleIds = [];
        foreach ($selectedRoles as $rId) {
            $r = Database::fetch("SELECT * FROM roles WHERE id = ?", [(int)$rId]);
            if ($r && !in_array($r['name'], $forbiddenRoles)) {
                $validRoleIds[] = (int)$r['id'];
            }
        }

        if (empty($validRoleIds)) {
            $this->setFlash('danger', 'Pilih minimal satu peran (role) yang valid untuk akun ini.');
            $this->redirect(Auth::baseUrl() . '/users/school-accounts' . ($isYayasan ? "?unit_id={$targetUnitId}" : ''));
            return;
        }

        // Operator sekolah WAJIB memilih dari daftar pegawai yang ada
        if (!$isYayasan && $employeeId <= 0) {
            $this->setFlash('danger', 'Operator Sekolah wajib memilih pegawai dari daftar pegawai yang ada.');
            $this->redirect(Auth::baseUrl() . '/users/school-accounts');
            return;
        }

        // KASUS 1: Mengambil dari daftar pegawai yang sudah ada (tidak membuat baris pegawai duplikat)
        if ($employeeId > 0) {
            $empQuery = "SELECT * FROM employees WHERE id = ? AND is_deleted = 0";
            $empParams = [$employeeId];
            if (!$isYayasan) {
                $empQuery .= " AND unit_id = ?";
                $empParams[] = Auth::unitId();
            }
            $emp = Database::fetch($empQuery, $empParams);
            if ($emp) {
                $targetUnitId = (int)$emp['unit_id'];
                $fullName = $emp['nama'];
                $email = $emp['email'] ?? '';
                $phone = $emp['contact_phone'] ?? '';
                // Username auto-generated dari NIPY
                if (!empty($emp['nipy'])) {
                    $username = strtolower(trim($emp['nipy']));
                }

                // A. Pegawai sudah memiliki akun login -> Tambahkan role ke akun ini
                if (!empty($emp['user_id'])) {
                    $userId = (int)$emp['user_id'];
                    foreach ($validRoleIds as $rId) {
                        Database::execute("INSERT IGNORE INTO user_roles (user_id, role_id, is_primary) VALUES (?, ?, 0)", [$userId, $rId]);
                    }
                    if (!empty($password) && $password !== 'password123') {
                        Database::execute("UPDATE users SET password_hash = ? WHERE id = ?", [password_hash($password, PASSWORD_DEFAULT), $userId]);
                    }
                    AuditLog::log('ASSIGN_ROLE_TO_EXISTING_EMPLOYEE', 'users', $userId, null, ['employee_id' => $employeeId, 'roles' => $validRoleIds]);
                    $this->setFlash('success', "Peran baru berhasil ditambahkan untuk akun {$emp['nama']}.");
                    $this->redirect(Auth::baseUrl() . '/users/school-accounts' . ($isYayasan ? "?unit_id={$targetUnitId}" : ''));
                    return;
                }

                // B. Pegawai belum memiliki akun login -> Buatkan akun login dan hubungkan ke ID pegawai ini
                if (empty($username)) {
                    $this->setFlash('danger', 'Username login wajib diisi.');
                    $this->redirect(Auth::baseUrl() . '/users/school-accounts' . ($isYayasan ? "?unit_id={$targetUnitId}" : ''));
                    return;
                }

                $exists = Database::fetch("SELECT id FROM users WHERE username = ?", [$username]);
                if ($exists) {
                    $this->setFlash('danger', "Username '{$username}' sudah digunakan. Silakan gunakan username lain.");
                    $this->redirect(Auth::baseUrl() . '/users/school-accounts' . ($isYayasan ? "?unit_id={$targetUnitId}" : ''));
                    return;
                }

                $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                $forceChange = ($password === 'password123') ? 1 : 0;
                Database::execute(
                    "INSERT INTO users (username, password_hash, full_name, email, phone, unit_id, is_active, force_change_password) 
                     VALUES (?, ?, ?, ?, ?, ?, 1, ?)",
                    [$username, $passwordHash, $fullName, $email ?: null, $phone ?: null, $targetUnitId, $forceChange]
                );
                $newUserId = (int)Database::lastInsertId();

                foreach ($validRoleIds as $idx => $rId) {
                    $isPrimary = $idx === 0 ? 1 : 0;
                    Database::execute("INSERT IGNORE INTO user_roles (user_id, role_id, is_primary) VALUES (?, ?, ?)", [$newUserId, $rId, $isPrimary]);
                }

                // Tautkan user_id ke baris pegawai yang sudah ada tanpa insert pegawai baru!
                Database::execute("UPDATE employees SET user_id = ?, updated_at = NOW() WHERE id = ?", [$newUserId, $employeeId]);

                AuditLog::log('LINK_USER_TO_EMPLOYEE', 'employees', $employeeId, null, ['user_id' => $newUserId, 'username' => $username]);
                $this->setFlash('success', "Akun Operator Sekolah berhasil dibuat dan ditautkan ke data pegawai {$fullName}.");
                $this->redirect(Auth::baseUrl() . '/users/school-accounts' . ($isYayasan ? "?unit_id={$targetUnitId}" : ''));
                return;
            }
        }

        // KASUS 2: Input manual akun dan pegawai baru dari awal
        if ($isYayasan && $targetUnitId <= 0) {
            $this->setFlash('danger', 'Unit sekolah wajib dipilih.');
            $this->redirect(Auth::baseUrl() . '/users/school-accounts');
            return;
        }

        if (empty($fullName) || empty($username)) {
            $this->setFlash('danger', 'Nama lengkap dan username wajib diisi.');
            $this->redirect(Auth::baseUrl() . '/users/school-accounts' . ($isYayasan ? "?unit_id={$targetUnitId}" : ''));
            return;
        }

        $exists = Database::fetch("SELECT id FROM users WHERE username = ?", [$username]);
        if ($exists) {
            $this->setFlash('danger', "Username '{$username}' sudah digunakan. Silakan gunakan username lain.");
            $this->redirect(Auth::baseUrl() . '/users/school-accounts' . ($isYayasan ? "?unit_id={$targetUnitId}" : ''));
            return;
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $forceChange = ($password === 'password123') ? 1 : 0;

        // 1. Insert user
        Database::execute(
            "INSERT INTO users (username, password_hash, full_name, email, phone, unit_id, is_active, force_change_password) 
             VALUES (?, ?, ?, ?, ?, ?, 1, ?)",
            [$username, $passwordHash, $fullName, $email ?: null, $phone ?: null, $targetUnitId, $forceChange]
        );
        $newUserId = (int)Database::lastInsertId();

        // 2. Insert user_roles
        foreach ($validRoleIds as $idx => $rId) {
            $isPrimary = $idx === 0 ? 1 : 0;
            Database::execute("INSERT IGNORE INTO user_roles (user_id, role_id, is_primary) VALUES (?, ?, ?)", [$newUserId, $rId, $isPrimary]);
        }

        // 3. Insert employees
        $unitRow = Database::fetch("SELECT code FROM units WHERE id = ?", [$targetUnitId]);
        $uCode = $unitRow['code'] ?? 'SCH';
        $nipy = $uCode . '-' . strtoupper(substr(preg_replace('/[^a-zA-Z]/', '', $username), 0, 4)) . '-' . rand(100, 999);

        Database::execute(
            "INSERT INTO employees (user_id, nipy, nama, gender, tmt, level_posisi, unit_id, contact_phone, email, status) 
             VALUES (?, ?, ?, 'L', CURDATE(), ?, ?, ?, ?, 'Aktif')",
            [$newUserId, $nipy, $fullName, $posisi, $targetUnitId, $phone ?: null, $email ?: null]
        );

        AuditLog::log('CREATE_USER_ACCOUNT', 'users', $newUserId, null, [
            'username' => $username,
            'unit_id'  => $targetUnitId,
            'roles'    => $validRoleIds
        ]);

        $this->setFlash('success', "Akun pengguna '{$username}' berhasil dibuat untuk unit {$uCode}.");
        $this->redirect(Auth::baseUrl() . '/users/school-accounts' . ($isYayasan ? "?unit_id={$targetUnitId}" : ''));
    }

    public function assignRole(): void {
        $this->requireRole(['operator_sekolah', 'operator_yayasan']);
        self::ensureUserRolesUnitColumn();
        $isYayasan = Auth::hasRole('operator_yayasan');
        $userId = (int)($_POST['user_id'] ?? 0);
        $roleId = (int)($_POST['role_id'] ?? 0);

        $targetUser = Database::fetch("SELECT * FROM users WHERE id = ?", [$userId]);
        $targetRole = Database::fetch("SELECT * FROM roles WHERE id = ?", [$roleId]);

        if (!$targetUser || !$targetRole) {
            $this->setFlash('danger', 'Data pengguna atau peran tidak ditemukan.');
            $this->redirect(Auth::baseUrl() . '/users/school-accounts');
            return;
        }

        $targetRoleUnitId = 0;
        $isCrossUnitAssigned = false;

        if (!$isYayasan) {
            $userEmp = Database::fetch("SELECT unit_id FROM employees WHERE user_id = ? AND is_deleted = 0 ORDER BY id DESC LIMIT 1", [$userId]);
            $userUnitId = (int)($targetUser['unit_id'] ?? 0);
            $empUnitId = (int)($userEmp['unit_id'] ?? 0);
            $myUnitId = (int)Auth::unitId();

            $isHomebase = ($userUnitId === $myUnitId || $empUnitId === $myUnitId);
            if (!$isHomebase) {
                $isCrossUnitAssigned = (bool)Database::fetch(
                    "SELECT 1 FROM user_roles WHERE user_id = ? AND unit_id = ? LIMIT 1",
                    [$userId, $myUnitId]
                );
            }

            if (!$isHomebase && !$isCrossUnitAssigned) {
                $this->setFlash('danger', 'Anda tidak memiliki otoritas mengubah akun di unit sekolah lain.');
                $this->redirect(Auth::baseUrl() . '/users/school-accounts');
                return;
            }

            if ($isCrossUnitAssigned) {
                // Guru lintas unit: peran tambahan diikat khusus ke unit tujuan & tidak boleh level manajerial/operator
                $forbiddenCross = ['operator_yayasan', 'direktur_pendidikan', 'deputi_pendidikan', 'pembina_yayasan', 'operator_sekolah', 'kepala_sekolah', 'direktur_pengadaan', 'direktur_sarpras', 'hrd', 'orang_tua', 'siswa'];
                if (in_array($targetRole['name'], $forbiddenCross, true)) {
                    $this->setFlash('danger', "Peran '{$targetRole['display_name']}' tidak dapat diberikan ke guru lintas unit (hanya peran operasional sekolah).");
                    $this->redirect(Auth::baseUrl() . '/users/school-accounts');
                    return;
                }
                $targetRoleUnitId = $myUnitId;
            } else {
                // Pegawai Unit Induk: jika users.unit_id belum sinkron, sinkronkan
                if ($userUnitId !== $myUnitId && $empUnitId === $myUnitId) {
                    Database::execute("UPDATE users SET unit_id = ? WHERE id = ?", [$myUnitId, $userId]);
                }

                $forbidden = ['operator_yayasan', 'direktur_pendidikan', 'deputi_pendidikan', 'pembina_yayasan', 'operator_sekolah', 'direktur_pengadaan', 'direktur_sarpras', 'hrd', 'orang_tua', 'siswa'];
                if (in_array($targetRole['name'], $forbidden, true)) {
                    $this->setFlash('danger', 'Anda tidak memiliki hak memberikan peran tersebut.');
                    $this->redirect(Auth::baseUrl() . '/users/school-accounts');
                    return;
                }
            }
        }

        // Cek apakah peran sudah dimiliki pengguna pada konteks unit tersebut
        $hasRole = Database::fetch(
            "SELECT 1 FROM user_roles WHERE user_id = ? AND role_id = ? AND COALESCE(unit_id, 0) = ?",
            [$userId, $roleId, $targetRoleUnitId]
        );
        if ($hasRole) {
            $this->setFlash('warning', "Pengguna telah memiliki peran '{$targetRole['display_name']}'.");
            $this->redirect(Auth::baseUrl() . '/users/school-accounts');
            return;
        }

        // Peran lintas unit selalu is_primary = 0 agar Unit Induk & 1 Rapor AKFI tidak berubah
        if ($isCrossUnitAssigned) {
            $isPrimary = 0;
        } else {
            $primaryCount = (int)(Database::fetch("SELECT COUNT(*) as c FROM user_roles WHERE user_id = ? AND is_primary = 1", [$userId])['c'] ?? 0);
            $isPrimary = ($primaryCount === 0) ? 1 : 0;
        }

        Database::execute(
            "INSERT INTO user_roles (user_id, role_id, unit_id, is_primary) VALUES (?, ?, ?, ?) 
             ON DUPLICATE KEY UPDATE is_primary = VALUES(is_primary)",
            [$userId, $roleId, $targetRoleUnitId, $isPrimary]
        );

        AuditLog::log('ASSIGN_ROLE', 'user_roles', $userId, null, [
            'role_id'   => $roleId,
            'role_name' => $targetRole['name'],
            'unit_id'   => $targetRoleUnitId
        ]);
        $suffix = $isCrossUnitAssigned ? ' (Lintas Unit)' : '';
        $this->setFlash('success', "Peran '{$targetRole['display_name']}'{$suffix} berhasil ditambahkan ke akun {$targetUser['username']}.");
        $this->redirect(Auth::baseUrl() . '/users/school-accounts');
    }

    public function unassignRole(): void {
        $this->requireRole(['operator_sekolah', 'operator_yayasan']);
        self::ensureUserRolesUnitColumn();
        $isYayasan = Auth::hasRole('operator_yayasan');
        $userId = (int)($_POST['user_id'] ?? 0);
        $roleId = (int)($_POST['role_id'] ?? 0);

        $targetUser = Database::fetch("SELECT * FROM users WHERE id = ?", [$userId]);
        $targetRole = Database::fetch("SELECT * FROM roles WHERE id = ?", [$roleId]);

        if (!$targetUser || !$targetRole) {
            $this->setFlash('danger', 'Data pengguna atau peran tidak ditemukan.');
            $this->redirect(Auth::baseUrl() . '/users/school-accounts');
            return;
        }

        $targetRoleUnitId = 0;
        $isCrossUnitAssigned = false;

        if (!$isYayasan) {
            $userEmp = Database::fetch("SELECT unit_id FROM employees WHERE user_id = ? AND is_deleted = 0 ORDER BY id DESC LIMIT 1", [$userId]);
            $userUnitId = (int)($targetUser['unit_id'] ?? 0);
            $empUnitId = (int)($userEmp['unit_id'] ?? 0);
            $myUnitId = (int)Auth::unitId();

            $isHomebase = ($userUnitId === $myUnitId || $empUnitId === $myUnitId);
            if (!$isHomebase) {
                $isCrossUnitAssigned = (bool)Database::fetch(
                    "SELECT 1 FROM user_roles WHERE user_id = ? AND unit_id = ? LIMIT 1",
                    [$userId, $myUnitId]
                );
            }

            if (!$isHomebase && !$isCrossUnitAssigned) {
                $this->setFlash('danger', 'Anda tidak memiliki otoritas mengubah akun di unit sekolah lain.');
                $this->redirect(Auth::baseUrl() . '/users/school-accounts');
                return;
            }

            $forbidden = ['operator_yayasan', 'direktur_pendidikan', 'deputi_pendidikan', 'pembina_yayasan', 'operator_sekolah', 'direktur_pengadaan', 'direktur_sarpras', 'hrd', 'orang_tua', 'siswa'];
            if ($isCrossUnitAssigned) {
                $forbidden[] = 'kepala_sekolah';
                $targetRoleUnitId = $myUnitId;
            }
            if (in_array($targetRole['name'], $forbidden, true)) {
                $this->setFlash('danger', 'Anda tidak memiliki hak mencabut peran tersebut.');
                $this->redirect(Auth::baseUrl() . '/users/school-accounts');
                return;
            }
        }

        if ($isCrossUnitAssigned) {
            $unitRoleCount = (int)(Database::fetch("SELECT COUNT(*) as cnt FROM user_roles WHERE user_id = ? AND unit_id = ?", [$userId, $targetRoleUnitId])['cnt'] ?? 0);
            if ($unitRoleCount <= 1) {
                $this->setFlash('warning', 'Peran lintas unit terakhir tidak dapat dicabut oleh Operator Sekolah (kelola melalui Operator Yayasan di menu Lintas Unit).');
                $this->redirect(Auth::baseUrl() . '/users/school-accounts');
                return;
            }
        } else {
            $roleCount = Database::fetch("SELECT COUNT(*) as cnt FROM user_roles WHERE user_id = ?", [$userId]);
            if (($roleCount['cnt'] ?? 0) <= 1) {
                $this->setFlash('warning', 'Peran tidak dapat dicabut karena pengguna wajib memiliki minimal satu peran aktif.');
                $this->redirect(Auth::baseUrl() . '/users/school-accounts');
                return;
            }
        }

        Database::execute(
            "DELETE FROM user_roles WHERE user_id = ? AND role_id = ? AND COALESCE(unit_id, 0) = ?",
            [$userId, $roleId, $targetRoleUnitId]
        );

        if (!$isCrossUnitAssigned) {
            $hasPrimary = Database::fetch("SELECT role_id FROM user_roles WHERE user_id = ? AND is_primary = 1", [$userId]);
            if (!$hasPrimary) {
                Database::execute("UPDATE user_roles SET is_primary = 1 WHERE user_id = ? ORDER BY COALESCE(unit_id, 0) ASC LIMIT 1", [$userId]);
            }
        }

        AuditLog::log('UNASSIGN_ROLE', 'user_roles', $userId, null, [
            'role_id'   => $roleId,
            'role_name' => $targetRole['name'],
            'unit_id'   => $targetRoleUnitId
        ]);
        $this->setFlash('success', "Peran '{$targetRole['display_name']}' berhasil dicabut dari akun {$targetUser['username']}.");
        $this->redirect(Auth::baseUrl() . '/users/school-accounts');
    }

    public function saveSchoolAccount(): void {
        $this->requireRole(['operator_sekolah', 'operator_yayasan']);
        $id = (int)($_POST['id'] ?? 0);
        $action = $_POST['action'] ?? 'reset_password';
        $returnTo = $_POST['return_to'] ?? '';
        $redirectUrl = ($returnTo === 'employees') 
            ? Auth::baseUrl() . '/master/employees' 
            : Auth::baseUrl() . '/users/school-accounts';

        if ($id > 0 && $action === 'reset_password') {
            $newHash = password_hash('password123', PASSWORD_DEFAULT);
            Database::execute("UPDATE users SET password_hash = ?, force_change_password = 1 WHERE id = ?", [$newHash, $id]);
            AuditLog::log('RESET_USER_PASSWORD', 'users', $id);
            $this->setFlash('success', 'Kata sandi akun berhasil direset ke "password123". Pengguna wajib mengganti password saat login.');
        } elseif ($id > 0 && $action === 'toggle_active') {
            $u = Database::fetch("SELECT is_active FROM users WHERE id = ?", [$id]);
            $newStatus = $u['is_active'] ? 0 : 1;
            Database::execute("UPDATE users SET is_active = ? WHERE id = ?", [$newStatus, $id]);
            AuditLog::log('TOGGLE_USER_ACTIVE', 'users', $id, null, ['is_active' => $newStatus]);
            $this->setFlash('success', 'Status akun berhasil diubah.');
        } elseif ($id > 0 && $action === 'edit_account') {
            $isYayasan = Auth::hasRole('operator_yayasan');
            $targetUser = Database::fetch("SELECT * FROM users WHERE id = ?", [$id]);
            if (!$targetUser) {
                $this->setFlash('danger', 'Data akun pengguna tidak ditemukan.');
                $this->redirect($redirectUrl);
                return;
            }

            // Otoritas unit untuk Operator Sekolah
            if (!$isYayasan) {
                $userEmp = Database::fetch("SELECT unit_id FROM employees WHERE user_id = ?", [$id]);
                $userUnitId = $targetUser['unit_id'] ?: ($userEmp['unit_id'] ?? 0);
                if ($userUnitId != Auth::unitId()) {
                    $this->setFlash('danger', 'Anda tidak memiliki hak mengubah data akun di unit sekolah lain.');
                    $this->redirect($redirectUrl);
                    return;
                }
            }

            if (!$isYayasan) {
                // Username, nama lengkap, alamat email, no hp, unit dikunci untuk operator sekolah
                $username = $targetUser['username'];
                $fullName = $targetUser['full_name'];
                $email = $targetUser['email'];
                $phone = $targetUser['phone'];
                $unitId = (int)$targetUser['unit_id'];
            } else {
                $username = trim($_POST['username'] ?? '');
                $fullName = trim($_POST['full_name'] ?? '');
                $email = trim($_POST['email'] ?? '');
                $phone = trim($_POST['phone'] ?? '');
                $unitId = !empty($_POST['unit_id']) ? (int)$_POST['unit_id'] : (int)$targetUser['unit_id'];
            }
            $password = trim($_POST['password'] ?? '');
            $isActive = isset($_POST['is_active']) ? (int)$_POST['is_active'] : (int)$targetUser['is_active'];

            if (empty($username) || empty($fullName)) {
                $this->setFlash('danger', 'Nama lengkap dan username tidak boleh kosong.');
                $this->redirect($redirectUrl);
                return;
            }

            // Periksa keunikan username
            $checkUser = Database::fetch("SELECT id FROM users WHERE username = ? AND id != ?", [$username, $id]);
            if ($checkUser) {
                $this->setFlash('danger', "Username '{$username}' sudah digunakan oleh pengguna lain.");
                $this->redirect($redirectUrl);
                return;
            }

            $updateParams = [$username, $fullName, $email ?: null, $phone ?: null, $isActive];
            $sqlExtra = "";
            if ($isYayasan && $unitId > 0) {
                $sqlExtra .= ", unit_id = ?";
                $updateParams[] = $unitId;
            }
            if (!empty($password)) {
                $sqlExtra .= ", password_hash = ?";
                $updateParams[] = password_hash($password, PASSWORD_DEFAULT);
            }
            $updateParams[] = $id;

            Database::execute(
                "UPDATE users SET username = ?, full_name = ?, email = ?, phone = ?, is_active = ?, updated_at = NOW() {$sqlExtra} WHERE id = ?",
                $updateParams
            );

            // Sinkronisasi data ke tabel employees jika akun ini ditautkan
            $empUpdateSql = "UPDATE employees SET nama = ?, email = ?, contact_phone = ?, updated_at = NOW()";
            $empParams = [$fullName, $email ?: null, $phone ?: null];
            if ($isYayasan && $unitId > 0) {
                $empUpdateSql .= ", unit_id = ?";
                $empParams[] = $unitId;
            }
            $empUpdateSql .= " WHERE user_id = ?";
            $empParams[] = $id;
            Database::execute($empUpdateSql, $empParams);

            // Kelola peran jika dikirimkan
            if (isset($_POST['roles']) && is_array($_POST['roles'])) {
                $forbiddenRoles = $isYayasan 
                    ? ['direktur_pendidikan', 'pembina_yayasan'] 
                    : ['direktur_pendidikan', 'deputi_pendidikan', 'pembina_yayasan', 'operator_yayasan', 'operator_sekolah', 'direktur_pengadaan', 'direktur_sarpras', 'hrd'];

                $selectedRoles = $_POST['roles'];
                $validRoleIds = [];
                foreach ($selectedRoles as $rId) {
                    $r = Database::fetch("SELECT * FROM roles WHERE id = ?", [(int)$rId]);
                    if ($r && !in_array($r['name'], $forbiddenRoles)) {
                        $validRoleIds[] = (int)$r['id'];
                    }
                }

                if (!empty($validRoleIds)) {
                    Database::execute("DELETE FROM user_roles WHERE user_id = ?", [$id]);
                    foreach ($validRoleIds as $idx => $rId) {
                        $isPri = $idx === 0 ? 1 : 0;
                        Database::execute("INSERT IGNORE INTO user_roles (user_id, role_id, is_primary) VALUES (?, ?, ?)", [$id, $rId, $isPri]);
                    }
                }
            }

            AuditLog::log('EDIT_USER_ACCOUNT', 'users', $id, $targetUser, $_POST);
            $this->setFlash('success', "Data akun dan profil pengguna '{$username}' berhasil diperbarui.");
        }
        $this->redirect($redirectUrl);
    }

    public function deleteSchoolAccount(): void {
        $this->requireRole('operator_yayasan');
        $id = (int)($_POST['id'] ?? 0);
        $returnTo = $_POST['return_to'] ?? '';
        $redirectUrl = ($returnTo === 'employees') 
            ? Auth::baseUrl() . '/master/employees' 
            : Auth::baseUrl() . '/users/school-accounts';

        if ($id <= 0) {
            $this->setFlash('danger', 'ID pengguna tidak valid.');
            $this->redirect($redirectUrl);
            return;
        }

        if ($id === (int)Auth::id()) {
            $this->setFlash('danger', 'Anda tidak dapat menghapus akun Anda sendiri.');
            $this->redirect($redirectUrl);
            return;
        }

        $targetUser = Database::fetch("SELECT * FROM users WHERE id = ?", [$id]);
        if (!$targetUser) {
            $this->setFlash('danger', 'Akun pengguna tidak ditemukan.');
            $this->redirect($redirectUrl);
            return;
        }

        $targetRoles = Database::fetchAll(
            "SELECT r.name FROM roles r JOIN user_roles ur ON r.id = ur.role_id WHERE ur.user_id = ?",
            [$id]
        );
        $roleNames = array_column($targetRoles, 'name');
        if (array_intersect($roleNames, ['operator_yayasan', 'direktur_pendidikan', 'deputi_pendidikan', 'pembina_yayasan'])) {
            $this->setFlash('danger', 'Akun dengan peran pengurus yayasan/direksi tidak dapat dihapus melalui menu ini.');
            $this->redirect($redirectUrl);
            return;
        }

        Database::execute("DELETE FROM user_roles WHERE user_id = ?", [$id]);
        Database::execute("UPDATE employees SET user_id = NULL WHERE user_id = ?", [$id]);
        Database::execute("DELETE FROM users WHERE id = ?", [$id]);

        AuditLog::log('DELETE_USER_ACCOUNT', 'users', $id, $targetUser, ['username' => $targetUser['username']]);
        $this->setFlash('success', "Akun operator/pengguna '{$targetUser['username']}' berhasil dihapus permanen.");
        $this->redirect($redirectUrl);
    }

    // --- 8. SETTING SMTP & TEMPLATE SURAT PENAGIHAN ---
    public function smtpSettings(): void {
        $this->requireRole(['operator_sekolah', 'operator_yayasan']);
        $unitId = Auth::unitId();
        $unit = Database::fetch("SELECT * FROM units WHERE id = ?", [$unitId]);

        $this->view('master/smtp_settings', [
            'pageTitle' => 'Pengaturan SMTP & Template Surat Penagihan SPP',
            'unit'      => $unit
        ]);
    }

    public function saveSmtpSettings(): void {
        $this->requireRole(['operator_sekolah', 'operator_yayasan']);
        $unitId = Auth::unitId();
        $smtpHost = trim($_POST['smtp_host'] ?? '');
        $smtpPort = (int)($_POST['smtp_port'] ?? 587);
        $smtpUser = trim($_POST['smtp_user'] ?? '');
        $smtpPass = trim($_POST['smtp_pass'] ?? '');
        $smtpEnc = $_POST['smtp_enc'] ?? 'tls';
        $template = trim($_POST['letter_template'] ?? '');

        // Simpan password SMTP secara terenkripsi
        $encryptedPass = !empty($smtpPass) ? SecurityHelper::encrypt($smtpPass) : null;

        $sql = "UPDATE units SET smtp_host = ?, smtp_port = ?, smtp_user = ?, smtp_enc = ?, letter_template = ?";
        $params = [$smtpHost, $smtpPort, $smtpUser, $smtpEnc, $template];

        if ($encryptedPass !== null) {
            $sql .= ", smtp_pass = ?";
            $params[] = $encryptedPass;
        }
        $sql .= " WHERE id = ?";
        $params[] = $unitId;

        Database::execute($sql, $params);
        AuditLog::log('UPDATE_SMTP_SETTINGS', 'units', $unitId);
        $this->setFlash('success', 'Pengaturan SMTP dan template surat berhasil disimpan.');
        $this->redirect(Auth::baseUrl() . '/settings/smtp');
    }

    public function testSmtp(): void {
        $this->requireRole(['operator_sekolah', 'operator_yayasan']);
        $targetEmail = trim($_POST['test_email'] ?? '');
        $unitId = Auth::unitId();
        $unit = Database::fetch("SELECT * FROM units WHERE id = ?", [$unitId]);

        if (empty($targetEmail) || empty($unit['smtp_host'])) {
            $this->setFlash('error', 'Konfigurasi SMTP belum lengkap atau email tujuan kosong.');
            $this->redirect(Auth::baseUrl() . '/settings/smtp');
            return;
        }

        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host       = trim($unit['smtp_host']);
            $mail->SMTPAuth   = true;
            $mail->Username   = trim($unit['smtp_user']);
            $mail->Password   = SecurityHelper::decrypt($unit['smtp_pass']) ?: ($unit['smtp_pass'] ?? '');
            $mail->Timeout    = 25;
            $mail->CharSet    = 'UTF-8';

            $port = (int)($unit['smtp_port'] ?: 587);
            $enc  = strtolower(trim($unit['smtp_enc'] ?? ''));
            if ($enc === 'ssl' || $port === 465) {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
                $mail->Port       = $port ?: 465;
            } elseif ($enc === 'tls' || $port === 587) {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                $mail->Port       = $port ?: 587;
            } else {
                $mail->SMTPSecure  = false;
                $mail->SMTPAutoTLS = false;
                $mail->Port        = $port ?: 25;
            }

            $mail->SMTPOptions = [
                'ssl' => [
                    'verify_peer'       => false,
                    'verify_peer_name'  => false,
                    'allow_self_signed' => true,
                ]
            ];

            $mail->setFrom(trim($unit['smtp_user']), $unit['name']);
            $mail->addAddress(trim($targetEmail));
            $mail->isHTML(true);
            $mail->Subject = 'Uji Coba Pengiriman Email SMTP - ' . $unit['name'];
            $mail->Body    = '<h3>Alhamdulillah, Pengiriman Email Berhasil!</h3><p>Server SMTP unit ' . htmlspecialchars($unit['name']) . ' telah terkonfigurasi dengan benar.</p>';

            $mail->send();
            $this->setFlash('success', "Email uji coba berhasil dikirim ke: {$targetEmail}");
        } catch (\Throwable $e) {
            $err = !empty($mail->ErrorInfo) ? $mail->ErrorInfo : $e->getMessage();
            $this->setFlash('error', 'Gagal mengirim email: ' . htmlspecialchars($err));
        }
        $this->redirect(Auth::baseUrl() . '/settings/smtp');
    }

    // --- 8B. SETTING SMTP TERPISAH KEPALA SEKOLAH (KHUSUS PO KE DIREKTUR PENGADAAN) ---
    private function ensureKepsekSmtpSchema(): void {
        try {
            $cols = [
                'scope'              => "VARCHAR(40) NOT NULL DEFAULT 'tu_penagihan' AFTER `unit_id`",
                'po_recipient_email' => "VARCHAR(255) NULL DEFAULT NULL AFTER `from_name`",
            ];
            foreach ($cols as $col => $def) {
                $exists = Database::fetch(
                    "SELECT COUNT(*) as c FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'smtp_settings' AND COLUMN_NAME = ?",
                    [$col]
                );
                if ((int)($exists['c'] ?? 0) === 0) {
                    Database::execute("ALTER TABLE `smtp_settings` ADD COLUMN `{$col}` {$def}");
                }
            }
        } catch (\Throwable $e) {
            // Abaikan bila tidak ada privilege DDL di runtime
        }
    }

    public function kepsekSmtpSettings(): void {
        $this->requireRole(['kepala_sekolah', 'operator_yayasan']);
        $this->ensureKepsekSmtpSchema();

        $isYayasan = Auth::hasRole('operator_yayasan') && Auth::activeRoleName() === 'operator_yayasan';
        $units = $isYayasan
            ? Database::fetchAll("SELECT * FROM units WHERE is_active = 1 ORDER BY id ASC")
            : Database::fetchAll("SELECT * FROM units WHERE id = ?", [Auth::unitId()]);

        $unitId = $isYayasan
            ? (int)($_GET['unit_id'] ?? ($units[0]['id'] ?? Auth::unitId()))
            : (int)Auth::unitId();

        $unit = Database::fetch("SELECT * FROM units WHERE id = ?", [$unitId]);
        $smtp = Database::fetch(
            "SELECT * FROM smtp_settings WHERE unit_id = ? AND scope = 'kepala_sekolah' LIMIT 1",
            [$unitId]
        );

        $dirPengadaanEmails = Database::fetchAll(
            "SELECT DISTINCT COALESCE(NULLIF(u.email,''), NULLIF(e.email,'')) as email, COALESCE(e.nama, u.full_name, u.username) as nama
             FROM users u
             JOIN user_roles ur ON u.id = ur.user_id
             JOIN roles r ON ur.role_id = r.id
             LEFT JOIN employees e ON e.user_id = u.id
             WHERE r.name = 'direktur_pengadaan' AND u.is_active = 1"
        );

        $this->view('master/smtp_kepsek', [
            'pageTitle'          => 'Pengaturan SMTP Kepala Sekolah (Email PO)',
            'unit'               => $unit,
            'units'              => $units,
            'selectedUnitId'     => $unitId,
            'isYayasan'          => $isYayasan,
            'smtp'               => $smtp,
            'dirPengadaanEmails' => $dirPengadaanEmails
        ]);
    }

    public function saveKepsekSmtpSettings(): void {
        $this->requireRole(['kepala_sekolah', 'operator_yayasan']);
        $this->ensureKepsekSmtpSchema();

        $isYayasan = Auth::hasRole('operator_yayasan') && Auth::activeRoleName() === 'operator_yayasan';
        $unitId = $isYayasan ? (int)($_POST['unit_id'] ?? Auth::unitId()) : (int)Auth::unitId();

        $host = trim($_POST['host'] ?? '');
        $port = (int)($_POST['port'] ?? 587);
        $username = trim($_POST['username'] ?? '');
        $password = trim($_POST['password'] ?? '');
        $encryption = trim($_POST['encryption'] ?? 'tls');
        $fromEmail = trim($_POST['from_email'] ?? $username);
        $fromName = trim($_POST['from_name'] ?? 'Kepala Sekolah');
        $poRecipientEmail = trim($_POST['po_recipient_email'] ?? '');

        if ($host === '' || $username === '') {
            $this->setFlash('danger', 'Host SMTP dan Username/Email pengirim wajib diisi.');
            $this->redirect(Auth::baseUrl() . '/settings/smtp-kepsek?unit_id=' . $unitId);
            return;
        }

        $existing = Database::fetch(
            "SELECT * FROM smtp_settings WHERE unit_id = ? AND scope = 'kepala_sekolah' LIMIT 1",
            [$unitId]
        );

        if ($existing) {
            $encPass = $password !== '' ? SecurityHelper::encrypt($password) : $existing['password'];
            Database::execute(
                "UPDATE smtp_settings
                 SET host = ?, port = ?, username = ?, password = ?, encryption = ?,
                     from_email = ?, from_name = ?, po_recipient_email = ?, updated_at = NOW()
                 WHERE id = ?",
                [$host, $port, $username, $encPass, $encryption, $fromEmail ?: $username, $fromName, $poRecipientEmail, $existing['id']]
            );
        } else {
            if ($password === '') {
                $this->setFlash('danger', 'Password / App Password SMTP wajib diisi saat konfigurasi pertama kali.');
                $this->redirect(Auth::baseUrl() . '/settings/smtp-kepsek?unit_id=' . $unitId);
                return;
            }
            $encPass = SecurityHelper::encrypt($password);
            Database::execute(
                "INSERT INTO smtp_settings (unit_id, scope, host, port, username, password, encryption, from_email, from_name, po_recipient_email)
                 VALUES (?, 'kepala_sekolah', ?, ?, ?, ?, ?, ?, ?, ?)",
                [$unitId, $host, $port, $username, $encPass, $encryption, $fromEmail ?: $username, $fromName, $poRecipientEmail]
            );
        }

        AuditLog::log('UPDATE_KEPSEK_SMTP_SETTINGS', 'smtp_settings', $unitId, null, [
            'host'               => $host,
            'from_email'         => $fromEmail ?: $username,
            'po_recipient_email' => $poRecipientEmail
        ]);

        $this->setFlash('success', 'Konfigurasi SMTP Kepala Sekolah (khusus PO) berhasil disimpan terpisah dari SMTP TU & Penagihan.');
        $this->redirect(Auth::baseUrl() . '/settings/smtp-kepsek?unit_id=' . $unitId);
    }

    public function testKepsekSmtp(): void {
        $this->requireRole(['kepala_sekolah', 'operator_yayasan']);
        $this->ensureKepsekSmtpSchema();

        $isYayasan = Auth::hasRole('operator_yayasan') && Auth::activeRoleName() === 'operator_yayasan';
        $unitId = $isYayasan ? (int)($_POST['unit_id'] ?? Auth::unitId()) : (int)Auth::unitId();
        $targetEmail = trim($_POST['test_email'] ?? '');

        $unit = Database::fetch("SELECT * FROM units WHERE id = ?", [$unitId]);
        $smtp = Database::fetch(
            "SELECT * FROM smtp_settings WHERE unit_id = ? AND scope = 'kepala_sekolah' LIMIT 1",
            [$unitId]
        );

        if ($targetEmail === '' || !$smtp || empty($smtp['host'])) {
            $this->setFlash('danger', 'Konfigurasi SMTP Kepala Sekolah belum lengkap atau email tujuan uji coba kosong.');
            $this->redirect(Auth::baseUrl() . '/settings/smtp-kepsek?unit_id=' . $unitId);
            return;
        }

        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host       = trim($smtp['host']);
            $mail->SMTPAuth   = true;
            $mail->Username   = trim($smtp['username']);
            $mail->Password   = SecurityHelper::decrypt($smtp['password']) ?: ($smtp['password'] ?? '');
            $mail->Timeout    = 25;
            $mail->CharSet    = 'UTF-8';

            $port = (int)($smtp['port'] ?: 587);
            $enc  = strtolower(trim($smtp['encryption'] ?? ''));
            if ($enc === 'ssl' || $port === 465) {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
                $mail->Port       = $port ?: 465;
            } elseif ($enc === 'tls' || $port === 587) {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                $mail->Port       = $port ?: 587;
            } else {
                $mail->SMTPSecure  = false;
                $mail->SMTPAutoTLS = false;
                $mail->Port        = $port ?: 25;
            }

            $mail->SMTPOptions = [
                'ssl' => [
                    'verify_peer'       => false,
                    'verify_peer_name'  => false,
                    'allow_self_signed' => true,
                ]
            ];

            $fromEmail = trim($smtp['from_email'] ?: $smtp['username']);
            $fromName  = trim($smtp['from_name'] ?: ('Kepala Sekolah ' . ($unit['name'] ?? '')));
            $mail->setFrom($fromEmail, $fromName);
            $mail->addAddress($targetEmail);
            $mail->isHTML(true);
            $mail->Subject = 'Uji Coba SMTP Kepala Sekolah (PO) - ' . ($unit['name'] ?? 'Unit');
            $mail->Body    = '<h3>Uji Coba SMTP Kepala Sekolah Berhasil!</h3><p>Konfigurasi SMTP khusus Kepala Sekolah unit <strong>' . htmlspecialchars($unit['name'] ?? '') . '</strong> (terpisah dari SMTP TU &amp; Penagihan) siap digunakan untuk mengirim notifikasi PO ke Direktur Pengadaan.</p>';

            $mail->send();
            $this->setFlash('success', "Email uji coba SMTP Kepala Sekolah berhasil dikirim ke: {$targetEmail}");
        } catch (\Throwable $e) {
            $err = !empty($mail->ErrorInfo) ? $mail->ErrorInfo : $e->getMessage();
            $this->setFlash('danger', 'Gagal mengirim email uji coba: ' . htmlspecialchars($err));
        }

        $this->redirect(Auth::baseUrl() . '/settings/smtp-kepsek?unit_id=' . $unitId);
    }

    private function ensureDeputiSmtpSchema(): void {
        $this->ensureKepsekSmtpSchema();
        try {
            $exists = Database::fetch(
                "SELECT COUNT(*) as c FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'smtp_settings' AND COLUMN_NAME = 'user_id'"
            );
            if ((int)($exists['c'] ?? 0) === 0) {
                Database::execute("ALTER TABLE `smtp_settings` ADD COLUMN `user_id` INT(11) NULL AFTER `unit_id`");
                Database::execute("ALTER TABLE `smtp_settings` ADD INDEX `idx_smtp_scope_user` (`scope`, `user_id`)");
            }
        } catch (\Throwable $e) {
            // Abaikan bila tidak ada privilege DDL di runtime
        }
    }

    public function deputiSmtpSettings(): void {
        $this->requireRole(['deputi_pendidikan', 'operator_yayasan']);
        $this->ensureDeputiSmtpSchema();

        $isYayasan = Auth::hasRole('operator_yayasan') && Auth::activeRoleName() === 'operator_yayasan';
        $deputis = Database::fetchAll(
            "SELECT DISTINCT u.id, COALESCE(e.nama, u.full_name, u.username) as nama, COALESCE(NULLIF(u.email,''), NULLIF(e.email,'')) as email
             FROM users u
             JOIN user_roles ur ON u.id = ur.user_id
             JOIN roles r ON ur.role_id = r.id
             LEFT JOIN employees e ON e.user_id = u.id AND e.is_deleted = 0
             WHERE r.name = 'deputi_pendidikan' AND u.is_active = 1
             ORDER BY nama ASC"
        );

        $deputiUserId = $isYayasan
            ? (int)($_GET['deputi_user_id'] ?? ($deputis[0]['id'] ?? Auth::id()))
            : (int)Auth::id();

        $selectedDeputi = null;
        foreach ($deputis as $d) {
            if ((int)$d['id'] === $deputiUserId) {
                $selectedDeputi = $d;
                break;
            }
        }

        $smtp = Database::fetch(
            "SELECT * FROM smtp_settings WHERE scope = 'deputi_pendidikan' AND user_id = ? LIMIT 1",
            [$deputiUserId]
        );

        $dirPengadaanEmails = Database::fetchAll(
            "SELECT DISTINCT COALESCE(NULLIF(u.email,''), NULLIF(e.email,'')) as email, COALESCE(e.nama, u.full_name, u.username) as nama
             FROM users u
             JOIN user_roles ur ON u.id = ur.user_id
             JOIN roles r ON ur.role_id = r.id
             LEFT JOIN employees e ON e.user_id = u.id
             WHERE r.name = 'direktur_pengadaan' AND u.is_active = 1"
        );

        $this->view('master/smtp_deputi', [
            'pageTitle'          => 'Pengaturan SMTP Deputi Pendidikan (PO Gedung Bersama)',
            'deputis'            => $deputis,
            'selectedDeputi'     => $selectedDeputi,
            'selectedDeputiId'   => $deputiUserId,
            'isYayasan'          => $isYayasan,
            'smtp'               => $smtp,
            'dirPengadaanEmails' => $dirPengadaanEmails
        ]);
    }

    public function saveDeputiSmtpSettings(): void {
        $this->requireRole(['deputi_pendidikan', 'operator_yayasan']);
        $this->ensureDeputiSmtpSchema();

        $isYayasan = Auth::hasRole('operator_yayasan') && Auth::activeRoleName() === 'operator_yayasan';
        $deputiUserId = $isYayasan ? (int)($_POST['deputi_user_id'] ?? Auth::id()) : (int)Auth::id();

        $host = trim($_POST['host'] ?? '');
        $port = (int)($_POST['port'] ?? 587);
        $username = trim($_POST['username'] ?? '');
        $password = trim($_POST['password'] ?? '');
        $encryption = trim($_POST['encryption'] ?? 'tls');
        $fromEmail = trim($_POST['from_email'] ?? $username);
        $fromName = trim($_POST['from_name'] ?? 'Deputi Pendidikan');
        $poRecipientEmail = trim($_POST['po_recipient_email'] ?? '');

        if ($host === '' || $username === '') {
            $this->setFlash('danger', 'Host SMTP dan Username/Email pengirim wajib diisi.');
            $this->redirect(Auth::baseUrl() . '/settings/smtp-deputi?deputi_user_id=' . $deputiUserId);
            return;
        }

        $existing = Database::fetch(
            "SELECT * FROM smtp_settings WHERE scope = 'deputi_pendidikan' AND user_id = ? LIMIT 1",
            [$deputiUserId]
        );

        if ($existing) {
            $encPass = $password !== '' ? SecurityHelper::encrypt($password) : $existing['password'];
            Database::execute(
                "UPDATE smtp_settings
                 SET host = ?, port = ?, username = ?, password = ?, encryption = ?,
                     from_email = ?, from_name = ?, po_recipient_email = ?, updated_at = NOW()
                 WHERE id = ?",
                [$host, $port, $username, $encPass, $encryption, $fromEmail ?: $username, $fromName, $poRecipientEmail, $existing['id']]
            );
        } else {
            if ($password === '') {
                $this->setFlash('danger', 'Password / App Password SMTP wajib diisi saat konfigurasi pertama kali.');
                $this->redirect(Auth::baseUrl() . '/settings/smtp-deputi?deputi_user_id=' . $deputiUserId);
                return;
            }
            $encPass = SecurityHelper::encrypt($password);
            Database::execute(
                "INSERT INTO smtp_settings (unit_id, user_id, scope, host, port, username, password, encryption, from_email, from_name, po_recipient_email)
                 VALUES (NULL, ?, 'deputi_pendidikan', ?, ?, ?, ?, ?, ?, ?, ?)",
                [$deputiUserId, $host, $port, $username, $encPass, $encryption, $fromEmail ?: $username, $fromName, $poRecipientEmail]
            );
        }

        AuditLog::log('UPDATE_DEPUTI_SMTP_SETTINGS', 'smtp_settings', $deputiUserId, null, [
            'host'               => $host,
            'from_email'         => $fromEmail ?: $username,
            'po_recipient_email' => $poRecipientEmail
        ]);

        $this->setFlash('success', 'Konfigurasi SMTP Deputi Pendidikan berhasil disimpan terpisah dari SMTP TU dan Kepala Sekolah.');
        $this->redirect(Auth::baseUrl() . '/settings/smtp-deputi?deputi_user_id=' . $deputiUserId);
    }

    public function testDeputiSmtp(): void {
        $this->requireRole(['deputi_pendidikan', 'operator_yayasan']);
        $this->ensureDeputiSmtpSchema();

        $isYayasan = Auth::hasRole('operator_yayasan') && Auth::activeRoleName() === 'operator_yayasan';
        $deputiUserId = $isYayasan ? (int)($_POST['deputi_user_id'] ?? Auth::id()) : (int)Auth::id();
        $targetEmail = trim($_POST['test_email'] ?? '');

        $smtp = Database::fetch(
            "SELECT * FROM smtp_settings WHERE scope = 'deputi_pendidikan' AND user_id = ? LIMIT 1",
            [$deputiUserId]
        );

        if ($targetEmail === '' || !$smtp || empty($smtp['host'])) {
            $this->setFlash('danger', 'Konfigurasi SMTP Deputi belum lengkap atau email tujuan uji coba kosong.');
            $this->redirect(Auth::baseUrl() . '/settings/smtp-deputi?deputi_user_id=' . $deputiUserId);
            return;
        }

        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host       = trim($smtp['host']);
            $mail->SMTPAuth   = true;
            $mail->Username   = trim($smtp['username']);
            $mail->Password   = SecurityHelper::decrypt($smtp['password']) ?: ($smtp['password'] ?? '');
            $mail->Timeout    = 25;
            $mail->CharSet    = 'UTF-8';

            $port = (int)($smtp['port'] ?: 587);
            $enc  = strtolower(trim($smtp['encryption'] ?? ''));
            if ($enc === 'ssl' || $port === 465) {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
                $mail->Port       = $port ?: 465;
            } elseif ($enc === 'tls' || $port === 587) {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                $mail->Port       = $port ?: 587;
            } else {
                $mail->SMTPSecure  = false;
                $mail->SMTPAutoTLS = false;
                $mail->Port        = $port ?: 25;
            }

            $mail->SMTPOptions = [
                'ssl' => [
                    'verify_peer'       => false,
                    'verify_peer_name'  => false,
                    'allow_self_signed' => true,
                ]
            ];

            $fromEmail = trim($smtp['from_email'] ?: $smtp['username']);
            $fromName  = trim($smtp['from_name'] ?: 'Deputi Pendidikan');
            $mail->setFrom($fromEmail, $fromName);
            $mail->addAddress($targetEmail);
            $mail->isHTML(true);
            $mail->Subject = 'Uji Coba SMTP Deputi Pendidikan (PO Gedung Bersama)';
            $mail->Body    = '<h3>Uji Coba SMTP Deputi Pendidikan Berhasil!</h3><p>Konfigurasi SMTP khusus Deputi Pendidikan (terpisah dari SMTP TU dan Kepala Sekolah) siap digunakan untuk mengirim notifikasi PO Gedung Bersama ke Direktur Pengadaan.</p>';

            $mail->send();
            $this->setFlash('success', "Email uji coba SMTP Deputi berhasil dikirim ke: {$targetEmail}");
        } catch (\Throwable $e) {
            $err = !empty($mail->ErrorInfo) ? $mail->ErrorInfo : $e->getMessage();
            $this->setFlash('danger', 'Gagal mengirim email uji coba: ' . htmlspecialchars($err));
        }

        $this->redirect(Auth::baseUrl() . '/settings/smtp-deputi?deputi_user_id=' . $deputiUserId);
    }

    // --- 9. PENGATURAN IDENTITAS & LOGO APLIKASI (MASEKO) ---
    public function appSettings(): void {
        $this->requireRole('operator_yayasan');

        $this->view('master/app_settings', [
            'pageTitle' => 'Identitas & Logo Aplikasi (MASEKO)',
            'settings'  => Setting::all()
        ]);
    }

    public function saveAppSettings(): void {
        $this->requireRole('operator_yayasan');

        $appName = trim($_POST['app_name'] ?? 'Manajemen Sekolah Berbasis Komputer (MASEKO)');
        $appShortName = trim($_POST['app_short_name'] ?? 'MASEKO');
        $appSubName = trim($_POST['app_sub_name'] ?? 'Manajemen Sekolah Berbasis Komputer');
        $deleteLogo = !empty($_POST['delete_logo']);

        Setting::set('app_name', $appName);
        Setting::set('app_short_name', $appShortName);
        Setting::set('app_sub_name', $appSubName);

        $currentLogo = Setting::get('app_logo', '');

        // Hapus logo jika dipilih
        if ($deleteLogo) {
            if (!empty($currentLogo)) {
                $oldPath = dirname(__DIR__, 2) . '/public/' . ltrim($currentLogo, '/');
                if (file_exists($oldPath)) {
                    @unlink($oldPath);
                }
            }
            Setting::set('app_logo', '');
            AuditLog::log('DELETE_APP_LOGO', 'app_settings', 0, ['logo' => $currentLogo], []);
        }

        // Upload logo baru
        if (!empty($_FILES['app_logo']['tmp_name']) && $_FILES['app_logo']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['app_logo'];
            $valLogo = SecurityHelper::validatePublicImageUpload($file, 2 * 1024 * 1024, true);
            if (!$valLogo['valid']) {
                $this->setFlash('error', $valLogo['message']);
                $this->redirect(Auth::baseUrl() . '/settings/app');
                return;
            }
            $ext = $valLogo['ext'];

            $targetDir = dirname(__DIR__, 2) . '/public/uploads/logos';
            if (!is_dir($targetDir)) {
                mkdir($targetDir, 0755, true);
            }

            $filename = 'app_logo_' . time() . '.' . $ext;
            $targetPath = $targetDir . '/' . $filename;

            // Hapus berkas lama jika ada
            if (!empty($currentLogo)) {
                $oldPath = dirname(__DIR__, 2) . '/public/' . ltrim($currentLogo, '/');
                if (file_exists($oldPath)) {
                    @unlink($oldPath);
                }
            }

            if (move_uploaded_file($file['tmp_name'], $targetPath)) {
                $relativePath = 'uploads/logos/' . $filename;
                Setting::set('app_logo', $relativePath);
                AuditLog::log('UPLOAD_APP_LOGO', 'app_settings', 0, ['old' => $currentLogo], ['new' => $relativePath]);
            }
        }

        // Handle Favicon
        $deleteFavicon = !empty($_POST['delete_favicon']);
        $currentFavicon = Setting::get('app_favicon', '');

        if ($deleteFavicon) {
            if (!empty($currentFavicon)) {
                $oldFavPath = dirname(__DIR__, 2) . '/public/' . ltrim($currentFavicon, '/');
                if (file_exists($oldFavPath)) {
                    @unlink($oldFavPath);
                }
            }
            Setting::set('app_favicon', '');
            AuditLog::log('DELETE_APP_FAVICON', 'app_settings', 0, ['favicon' => $currentFavicon], []);
        }

        if (!empty($_FILES['app_favicon']['tmp_name']) && $_FILES['app_favicon']['error'] === UPLOAD_ERR_OK) {
            $favFile = $_FILES['app_favicon'];
            $valFav = SecurityHelper::validatePublicImageUpload($favFile, 1 * 1024 * 1024, true);

            if ($valFav['valid']) {
                $favExt = $valFav['ext'];
                $targetDir = dirname(__DIR__, 2) . '/public/uploads/logos';
                if (!is_dir($targetDir)) {
                    mkdir($targetDir, 0755, true);
                }

                $favFilename = 'favicon_' . time() . '.' . $favExt;
                $targetFavPath = $targetDir . '/' . $favFilename;

                if (!empty($currentFavicon)) {
                    $oldFavPath = dirname(__DIR__, 2) . '/public/' . ltrim($currentFavicon, '/');
                    if (file_exists($oldFavPath)) {
                        @unlink($oldFavPath);
                    }
                }

                if (move_uploaded_file($favFile['tmp_name'], $targetFavPath)) {
                    $relFavPath = 'uploads/logos/' . $favFilename;
                    Setting::set('app_favicon', $relFavPath);
                    AuditLog::log('UPLOAD_APP_FAVICON', 'app_settings', 0, ['old' => $currentFavicon], ['new' => $relFavPath]);
                }
            } else {
                $this->setFlash('error', $valFav['message']);
                $this->redirect(Auth::baseUrl() . '/settings/app');
                return;
            }
        }

        AuditLog::log('UPDATE_APP_SETTINGS', 'app_settings', 0, null, [
            'app_name' => $appName,
            'app_short_name' => $appShortName,
            'app_sub_name' => $appSubName
        ]);

        $this->setFlash('success', 'Identitas, logo, dan favicon website berhasil diperbarui.');
        $this->redirect(Auth::baseUrl() . '/settings/app');
    }

    // --- 7B. AKUN ORANG TUA SISWA ---
    public function parentAccounts(): void {
        $this->requireRole(['operator_sekolah', 'operator_yayasan', 'direktur_pendidikan', 'deputi_pendidikan']);

        $isYayasan = Auth::hasRole('operator_yayasan') || Auth::hasRole('direktur_pendidikan') || Auth::hasRole('deputi_pendidikan');
        $allUnits = Database::fetchAll("SELECT * FROM units ORDER BY id ASC");

        if (!$isYayasan) {
            $unitId = Auth::unitId();
            $unitFilter = $unitId;
        } else {
            $unitFilter = isset($_GET['unit_id']) && $_GET['unit_id'] !== '' ? (int)$_GET['unit_id'] : null;
            $unitId = $unitFilter ?: Auth::unitId();
        }

        $search = trim($_GET['q'] ?? '');
        $statusFilter = trim($_GET['status'] ?? '');

        $query = "SELECT u.id, u.username, u.full_name, u.email, u.phone, u.unit_id as user_unit_id, u.is_active, u.last_login_at,
                         GROUP_CONCAT(DISTINCT CONCAT(s.nama, ' (', COALESCE(s.nis, '-'), ')') ORDER BY s.nama SEPARATOR '; ') as student_details,
                         GROUP_CONCAT(DISTINCT COALESCE(un.name, 'Unit ?') ORDER BY un.name SEPARATOR ', ') as student_units,
                         COALESCE(MAX(s.unit_id), u.unit_id) as actual_unit_id,
                         COUNT(DISTINCT s.id) as total_students
                  FROM users u
                  JOIN user_roles ur ON u.id = ur.user_id
                  JOIN roles r ON ur.role_id = r.id AND r.name = 'orang_tua'
                  LEFT JOIN students s ON (s.parent_user_id = u.id OR s.no_kk = u.username)
                  LEFT JOIN units un ON s.unit_id = un.id
                  WHERE 1=1 ";
        $params = [];

        if ($unitFilter !== null) {
            $query .= "AND (s.unit_id = ? OR u.unit_id = ?) ";
            $params[] = $unitFilter;
            $params[] = $unitFilter;
        }

        if ($statusFilter === 'active') {
            $query .= "AND u.is_active = 1 ";
        } elseif ($statusFilter === 'inactive') {
            $query .= "AND u.is_active = 0 ";
        }

        if ($search !== '') {
            $query .= "AND (u.username LIKE ? OR u.full_name LIKE ? OR u.phone LIKE ? OR u.email LIKE ? OR s.nama LIKE ? OR s.nis LIKE ? OR s.no_kk LIKE ?) ";
            $searchWildcard = "%{$search}%";
            for ($i = 0; $i < 7; $i++) {
                $params[] = $searchWildcard;
            }
        }

        $query .= "GROUP BY u.id, u.username, u.full_name, u.email, u.phone, u.unit_id, u.is_active, u.last_login_at ORDER BY u.id DESC";
        $parents = Database::fetchAll($query, $params);

        $statTotal = count($parents);
        $statActive = 0;
        $statWithStudents = 0;
        foreach ($parents as $p) {
            if (!empty($p['is_active'])) $statActive++;
            if ((int)($p['total_students'] ?? 0) > 0) $statWithStudents++;
        }

        $this->view('master/parent_accounts', [
            'pageTitle'        => $isYayasan ? 'Kelola Akun Orang Tua (Seluruh Unit)' : 'Kelola Akun Orang Tua Siswa',
            'parents'          => $parents,
            'allUnits'         => $allUnits,
            'unitFilter'       => $unitFilter,
            'isYayasan'        => $isYayasan,
            'currentUnit'      => $unitId,
            'search'           => $search,
            'statusFilter'     => $statusFilter,
            'statTotal'        => $statTotal,
            'statActive'       => $statActive,
            'statWithStudents' => $statWithStudents
        ]);
    }

    public function saveParentAccount(): void {
        $this->requireRole(['operator_sekolah', 'operator_yayasan']);
        \Core\CSRF::check();

        $id = (int)($_POST['id'] ?? 0);
        $action = $_POST['action'] ?? 'save_profile';
        $isYayasan = Auth::hasRole('operator_yayasan');

        if ($id <= 0) {
            $this->setFlash('danger', 'ID akun orang tua tidak valid.');
            $this->redirect(Auth::baseUrl() . '/users/parent-accounts');
            return;
        }

        $targetUser = Database::fetch("
            SELECT u.*, s.unit_id as student_unit_id 
            FROM users u
            JOIN user_roles ur ON u.id = ur.user_id
            JOIN roles r ON ur.role_id = r.id AND r.name = 'orang_tua'
            LEFT JOIN students s ON (s.parent_user_id = u.id OR s.no_kk = u.username)
            WHERE u.id = ?
            LIMIT 1
        ", [$id]);

        if (!$targetUser) {
            $this->setFlash('danger', 'Data akun orang tua tidak ditemukan.');
            $this->redirect(Auth::baseUrl() . '/users/parent-accounts');
            return;
        }

        // Multi-unit isolation for Operator Sekolah
        if (!$isYayasan) {
            $userUnitId = $targetUser['unit_id'] ?: ($targetUser['student_unit_id'] ?? 0);
            if ($userUnitId != 0 && $userUnitId != Auth::unitId()) {
                $this->setFlash('danger', 'Anda tidak memiliki hak mengubah akun orang tua dari unit sekolah lain.');
                $this->redirect(Auth::baseUrl() . '/users/parent-accounts');
                return;
            }
        }

        if ($action === 'toggle_active') {
            $newStatus = $targetUser['is_active'] ? 0 : 1;
            Database::execute("UPDATE users SET is_active = ?, updated_at = NOW() WHERE id = ?", [$newStatus, $id]);
            \Core\AuditLog::log('TOGGLE_PARENT_ACTIVE', 'users', $id, null, ['is_active' => $newStatus]);
            $this->setFlash('success', 'Status keaktifan akun orang tua berhasil diubah.');
            $this->redirect(Auth::baseUrl() . '/users/parent-accounts');
            return;
        }

        $fullName = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $isActive = isset($_POST['is_active']) ? 1 : 0;
        $newPassword = trim($_POST['new_password'] ?? '');

        $updateSql = "UPDATE users SET full_name = ?, email = ?, phone = ?, is_active = ?, updated_at = NOW()";
        $updateParams = [$fullName, $email ?: null, $phone ?: null, $isActive];

        if ($newPassword !== '') {
            $updateSql .= ", password_hash = ?, force_change_password = 1";
            $updateParams[] = password_hash($newPassword, PASSWORD_DEFAULT);
        }

        $updateSql .= " WHERE id = ?";
        $updateParams[] = $id;

        Database::execute($updateSql, $updateParams);

        // Update juga parent_phone & parent_email di students jika terkait
        Database::execute(
            "UPDATE students SET parent_phone = ?, parent_email = ? WHERE parent_user_id = ? OR no_kk = ?",
            [$phone ?: null, $email ?: null, $id, $targetUser['username']]
        );

        \Core\AuditLog::log('EDIT_PARENT_ACCOUNT', 'users', $id, $targetUser, $_POST);
        $this->setFlash('success', "Data akun orang tua '{$targetUser['username']}' ({$fullName}) berhasil diperbarui.");
        $this->redirect(Auth::baseUrl() . '/users/parent-accounts');
    }

    public function resetParentPassword(): void {
        $this->requireRole(['operator_sekolah', 'operator_yayasan']);
        \Core\CSRF::check();

        $id = (int)($_POST['id'] ?? 0);
        $isYayasan = Auth::hasRole('operator_yayasan');

        if ($id <= 0) {
            $this->setFlash('danger', 'ID akun orang tua tidak valid.');
            $this->redirect(Auth::baseUrl() . '/users/parent-accounts');
            return;
        }

        $targetUser = Database::fetch("
            SELECT u.*, s.unit_id as student_unit_id 
            FROM users u
            JOIN user_roles ur ON u.id = ur.user_id
            JOIN roles r ON ur.role_id = r.id AND r.name = 'orang_tua'
            LEFT JOIN students s ON (s.parent_user_id = u.id OR s.no_kk = u.username)
            WHERE u.id = ?
            LIMIT 1
        ", [$id]);

        if (!$targetUser) {
            $this->setFlash('danger', 'Data akun orang tua tidak ditemukan.');
            $this->redirect(Auth::baseUrl() . '/users/parent-accounts');
            return;
        }

        if (!$isYayasan) {
            $userUnitId = $targetUser['unit_id'] ?: ($targetUser['student_unit_id'] ?? 0);
            if ($userUnitId != 0 && $userUnitId != Auth::unitId()) {
                $this->setFlash('danger', 'Anda tidak memiliki hak mereset akun orang tua dari unit sekolah lain.');
                $this->redirect(Auth::baseUrl() . '/users/parent-accounts');
                return;
            }
        }

        $defaultPassword = 'password123';
        $newHash = password_hash($defaultPassword, PASSWORD_DEFAULT);
        Database::execute("UPDATE users SET password_hash = ?, force_change_password = 1, updated_at = NOW() WHERE id = ?", [$newHash, $id]);

        \Core\AuditLog::log('RESET_PARENT_PASSWORD', 'users', $id, null, ['username' => $targetUser['username']]);
        $this->setFlash('success', "Kata sandi akun orang tua '{$targetUser['username']}' ({$targetUser['full_name']}) berhasil direset ke '{$defaultPassword}'.");
        $this->redirect(Auth::baseUrl() . '/users/parent-accounts');
    }

    // --- 7C. PENGATURAN IZIN SWITCH AKUN (DELEGASI KE TU & OPERATOR SEKOLAH) ---
    public static function ensureSwitchPermissionsTable(): void {
        try {
            Database::execute("
                CREATE TABLE IF NOT EXISTS `user_switch_permissions` (
                    `id` int(11) NOT NULL AUTO_INCREMENT,
                    `user_id` int(11) NOT NULL,
                    `target_user_id` int(11) NOT NULL,
                    `created_by` int(11) DEFAULT NULL,
                    `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `user_target_unique` (`user_id`, `target_user_id`),
                    KEY `user_id` (`user_id`),
                    KEY `target_user_id` (`target_user_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
        } catch (\Throwable $e) {
            error_log('Gagal memastikan tabel user_switch_permissions: ' . $e->getMessage());
        }
    }

    public function switchPermissions(): void {
        $this->requireRole('operator_yayasan');
        self::ensureSwitchPermissionsTable();

        $allUnits = Database::fetchAll("SELECT * FROM units ORDER BY id ASC");

        // Ambil semua akun staf & guru yang berhak didelegasikan izin (TU, Operator, Kepsek, Guru; kecuali orang tua & siswa)
        $eligibleUsers = Database::fetchAll("
            SELECT u.id, u.username, u.full_name, u.email, u.phone, u.unit_id,
                   COALESCE(un.name, 'Lintas Unit') as unit_name,
                   r.name as role_name, r.display_name as role_display
            FROM users u
            JOIN user_roles ur ON u.id = ur.user_id
            JOIN roles r ON ur.role_id = r.id
            LEFT JOIN units un ON u.unit_id = un.id
            WHERE r.name NOT IN ('operator_yayasan', 'orang_tua', 'siswa') AND u.is_active = 1
            GROUP BY u.id, r.name
            ORDER BY un.name ASC, r.name ASC, u.full_name ASC
        ");

        // Ambil pemetaan izin yang sudah ada
        $permissions = Database::fetchAll("
            SELECT usp.id, usp.user_id, usp.target_user_id, usp.created_at,
                   u.full_name as target_name, u.username as target_username,
                   COALESCE(un.name, 'Yayasan') as target_unit_name,
                   r.display_name as target_role_display
            FROM user_switch_permissions usp
            JOIN users u ON usp.target_user_id = u.id
            LEFT JOIN units un ON u.unit_id = un.id
            LEFT JOIN user_roles ur ON u.id = ur.user_id AND ur.is_primary = 1
            LEFT JOIN roles r ON ur.role_id = r.id
            ORDER BY usp.user_id ASC, target_unit_name ASC, target_name ASC
        ");

        $permMap = [];
        foreach ($permissions as $p) {
            $permMap[$p['user_id']][] = $p;
        }

        // Ambil seluruh user target yang aktif yang bisa diberikan aksesnya (staf, kepsek, guru; bukan operator_yayasan, orang_tua, siswa)
        $allTargetUsers = Database::fetchAll("
            SELECT u.id, u.username, u.full_name, u.unit_id,
                   COALESCE(un.name, 'Yayasan / Lintas Unit') as unit_name,
                   r.display_name as role_display, r.name as role_name
            FROM users u
            LEFT JOIN units un ON u.unit_id = un.id
            JOIN user_roles ur ON u.id = ur.user_id AND ur.is_primary = 1
            JOIN roles r ON ur.role_id = r.id
            WHERE u.is_active = 1 AND r.name NOT IN ('operator_yayasan', 'orang_tua', 'siswa')
            ORDER BY un.name ASC, r.display_name ASC, u.full_name ASC
        ");

        $this->view('master/switch_permissions', [
            'pageTitle'      => 'Pengaturan Izin Switch Akun (TU, Operator, Kepsek & Guru)',
            'eligibleUsers'  => $eligibleUsers,
            'permMap'        => $permMap,
            'allTargetUsers' => $allTargetUsers,
            'allUnits'       => $allUnits
        ]);
    }

    public function saveSwitchPermissions(): void {
        $this->requireRole('operator_yayasan');
        \Core\CSRF::check();
        self::ensureSwitchPermissionsTable();

        try {
            $userId = (int)($_POST['user_id'] ?? 0);
            $targetUserIds = $_POST['target_user_ids'] ?? [];
            if (!is_array($targetUserIds)) {
                $targetUserIds = [];
            }

            $user = Database::fetch("SELECT id, full_name, username FROM users WHERE id = ?", [$userId]);
            if (!$user) {
                $this->setFlash('error', 'Pengguna tidak ditemukan.');
                $this->redirect(Auth::baseUrl() . '/settings/switch-permissions');
                return;
            }

            // Hapus izin lama untuk user ini
            Database::execute("DELETE FROM user_switch_permissions WHERE user_id = ?", [$userId]);

            // Simpan izin baru
            $inserted = 0;
            $operatorId = Auth::id();
            foreach ($targetUserIds as $tid) {
                $tid = (int)$tid;
                if ($tid > 0 && $tid !== $userId) {
                    // Pastikan target bukan operator_yayasan
                    $isYayasan = Database::fetch("SELECT 1 FROM user_roles ur JOIN roles r ON ur.role_id = r.id WHERE ur.user_id = ? AND r.name = 'operator_yayasan' LIMIT 1", [$tid]);
                    if (!$isYayasan) {
                        Database::execute(
                            "INSERT IGNORE INTO user_switch_permissions (user_id, target_user_id, created_by, created_at) VALUES (?, ?, ?, NOW())",
                            [$userId, $tid, $operatorId]
                        );
                        $inserted++;
                    }
                }
            }

            \Core\AuditLog::log('UPDATE_SWITCH_PERMISSIONS', 'user_switch_permissions', $userId, null, [
                'username' => $user['username'],
                'granted_count' => $inserted
            ]);

            $this->setFlash('success', "Izin alih akun untuk {$user['full_name']} (@{$user['username']}) berhasil diperbarui ({$inserted} akun target diizinkan).");
        } catch (\Throwable $e) {
            error_log('Gagal menyimpan izin switch akun: ' . $e->getMessage());
            $this->setFlash('error', 'Terjadi kesalahan saat menyimpan pengaturan izin: ' . $e->getMessage());
        }

        $this->redirect(Auth::baseUrl() . '/settings/switch-permissions');
    }

    public function revokeSwitchPermissions(): void {
        $this->requireRole('operator_yayasan');
        \Core\CSRF::check();
        self::ensureSwitchPermissionsTable();

        try {
            $userId = (int)($_POST['user_id'] ?? 0);
            Database::execute("DELETE FROM user_switch_permissions WHERE user_id = ?", [$userId]);

            \Core\AuditLog::log('REVOKE_ALL_SWITCH_PERMISSIONS', 'user_switch_permissions', $userId);
            $this->setFlash('success', 'Seluruh izin alih akun untuk pengguna tersebut berhasil dicabut.');
        } catch (\Throwable $e) {
            error_log('Gagal mencabut izin switch akun: ' . $e->getMessage());
            $this->setFlash('error', 'Terjadi kesalahan saat mencabut izin: ' . $e->getMessage());
        }

        $this->redirect(Auth::baseUrl() . '/settings/switch-permissions');
    }

    // --- 7D. PENUGASAN PERAN LINTAS UNIT (1 PEGAWAI = 1 RAPOR AKFI INDUK) ---
    public static function ensureUserRolesUnitColumn(): void {
        static $checked = false;
        if ($checked) {
            return;
        }
        $checked = true;

        try {
            $col = Database::fetch(
                "SELECT COUNT(*) as c FROM information_schema.COLUMNS 
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user_roles' AND COLUMN_NAME = 'unit_id'"
            );
            if ((int)($col['c'] ?? 0) === 0) {
                $indexes = Database::fetchAll("SHOW INDEX FROM `user_roles`");
                $idxNames = array_unique(array_column($indexes, 'Key_name'));
                if (!in_array('idx_ur_user_id', $idxNames, true)) {
                    Database::execute("ALTER TABLE `user_roles` ADD INDEX `idx_ur_user_id` (`user_id`)");
                }
                if (!in_array('idx_ur_role_id', $idxNames, true)) {
                    Database::execute("ALTER TABLE `user_roles` ADD INDEX `idx_ur_role_id` (`role_id`)");
                }
                Database::execute("ALTER TABLE `user_roles` ADD COLUMN `unit_id` INT NOT NULL DEFAULT 0 AFTER `role_id`");
                Database::execute("ALTER TABLE `user_roles` DROP PRIMARY KEY, ADD PRIMARY KEY (`user_id`, `role_id`, `unit_id`)");
                Database::execute("ALTER TABLE `user_roles` ADD INDEX `idx_ur_unit_id` (`unit_id`)");
            }
        } catch (\Throwable $e) {
            error_log('Gagal memastikan kolom user_roles.unit_id: ' . $e->getMessage());
        }
    }

    public function crossUnitAssignments(): void {
        $this->requireRole('operator_yayasan');
        self::ensureUserRolesUnitColumn();

        $allowedRoleNames = [
            'kepala_sekolah',
            'guru_mapel', 'guru_diniyah', 'guru_tahfidz', 'guru_tk', 'guru_mapel_kbtk',
            'walas', 'guru_supervisor', 'tutor_siswa', 'tutor_sebaya', 'koor_tahfidz',
            'waka_kurikulum', 'waka_kesiswaan', 'panitia_lomba', 'tata_usaha', 'sarpras'
        ];
        $inRoles = "'" . implode("','", $allowedRoleNames) . "'";

        $assignments = Database::fetchAll("
            SELECT ur.user_id, ur.role_id, ur.unit_id as target_unit_id,
                   e.id as employee_id, e.nama, e.nipy, e.position, e.unit_id as homebase_unit_id,
                   uh.code as homebase_code, uh.name as homebase_name,
                   ut.code as target_code, ut.name as target_name,
                   r.name as role_name, r.display_name as role_display
            FROM user_roles ur
            JOIN users u ON ur.user_id = u.id
            JOIN employees e ON e.user_id = u.id AND e.is_deleted = 0
            JOIN roles r ON ur.role_id = r.id
            JOIN units ut ON ur.unit_id = ut.id
            LEFT JOIN units uh ON e.unit_id = uh.id
            WHERE ur.unit_id > 0 AND (e.unit_id IS NULL OR ur.unit_id != e.unit_id)
            ORDER BY e.nama ASC, ut.id ASC, r.display_name ASC
        ");

        $employees = Database::fetchAll("
            SELECT e.id, e.user_id, e.nama, e.nipy, e.level_posisi, e.position, e.unit_id,
                   u_unit.code as unit_code, u_unit.name as unit_name
            FROM employees e
            JOIN users usr ON e.user_id = usr.id AND usr.is_active = 1
            LEFT JOIN units u_unit ON e.unit_id = u_unit.id
            WHERE e.is_deleted = 0 AND e.status = 'Aktif'
            ORDER BY e.nama ASC
        ");

        $units = Database::fetchAll("SELECT id, code, name FROM units WHERE is_active = 1 AND deleted_at IS NULL ORDER BY id ASC");
        $roles = Database::fetchAll("SELECT id, name, display_name FROM roles WHERE name IN ({$inRoles}) ORDER BY display_name ASC");

        $this->view('master/cross_unit', [
            'pageTitle'   => 'Penugasan Peran Lintas Unit',
            'assignments' => $assignments,
            'employees'   => $employees,
            'units'       => $units,
            'roles'       => $roles
        ]);
    }

    public function saveCrossUnitAssignment(): void {
        $this->requireRole('operator_yayasan');
        self::ensureUserRolesUnitColumn();

        $employeeId = (int)($_POST['employee_id'] ?? 0);
        $targetUnitId = (int)($_POST['target_unit_id'] ?? 0);
        $roleId = (int)($_POST['role_id'] ?? 0);

        $emp = Database::fetch("SELECT id, user_id, nama, unit_id FROM employees WHERE id = ? AND is_deleted = 0", [$employeeId]);
        $unit = Database::fetch("SELECT id, name, code FROM units WHERE id = ? AND is_active = 1 AND deleted_at IS NULL", [$targetUnitId]);
        $role = Database::fetch("SELECT id, name, display_name FROM roles WHERE id = ?", [$roleId]);

        $allowedRoleNames = [
            'kepala_sekolah',
            'guru_mapel', 'guru_diniyah', 'guru_tahfidz', 'guru_tk', 'guru_mapel_kbtk',
            'walas', 'guru_supervisor', 'tutor_siswa', 'tutor_sebaya', 'koor_tahfidz',
            'waka_kurikulum', 'waka_kesiswaan', 'panitia_lomba', 'tata_usaha', 'sarpras'
        ];

        if (!$emp || empty($emp['user_id']) || !$unit || !$role) {
            $this->setFlash('danger', 'Data pegawai (yang memiliki akun login), unit tujuan, atau peran tidak valid.');
            $this->redirect(Auth::baseUrl() . '/master/cross-unit');
            return;
        }

        if (!in_array($role['name'], $allowedRoleNames, true)) {
            $this->setFlash('danger', 'Peran yang dipilih tidak dapat ditugaskan sebagai peran lintas unit.');
            $this->redirect(Auth::baseUrl() . '/master/cross-unit');
            return;
        }

        if ((int)$emp['unit_id'] === $targetUnitId) {
            $this->setFlash('warning', 'Unit tujuan sama dengan Unit Induk pegawai. Untuk peran di unit induk, gunakan menu Akun Operator Sekolah.');
            $this->redirect(Auth::baseUrl() . '/master/cross-unit');
            return;
        }

        Database::execute(
            "INSERT INTO user_roles (user_id, role_id, unit_id, is_primary) VALUES (?, ?, ?, 0)
             ON DUPLICATE KEY UPDATE is_primary = is_primary",
            [(int)$emp['user_id'], $roleId, $targetUnitId]
        );

        AuditLog::log('ASSIGN_CROSS_UNIT_ROLE', 'user_roles', (int)$emp['user_id'], null, [
            'employee_id'    => $employeeId,
            'target_unit_id' => $targetUnitId,
            'role_name'      => $role['name']
        ]);

        $extraNote = ($role['name'] === 'kepala_sekolah')
            ? " (Rangkap Kepala Sekolah: administrasi/approval/TTD {$unit['name']} aktif via switcher header; 1 Rapor AKFI tetap pada Unit Induk)"
            : " (Rapor AKFI tetap 1 pada Unit Induk)";
        $this->setFlash('success', "Berhasil menugaskan {$emp['nama']} sebagai {$role['display_name']} di {$unit['name']}{$extraNote}.");
        $this->redirect(Auth::baseUrl() . '/master/cross-unit');
    }

    public function deleteCrossUnitAssignment(): void {
        $this->requireRole('operator_yayasan');
        self::ensureUserRolesUnitColumn();

        $userId = (int)($_POST['user_id'] ?? 0);
        $roleId = (int)($_POST['role_id'] ?? 0);
        $targetUnitId = (int)($_POST['target_unit_id'] ?? 0);

        if ($userId > 0 && $roleId > 0 && $targetUnitId > 0) {
            Database::execute(
                "DELETE FROM user_roles WHERE user_id = ? AND role_id = ? AND unit_id = ? AND unit_id > 0",
                [$userId, $roleId, $targetUnitId]
            );
            AuditLog::log('REVOKE_CROSS_UNIT_ROLE', 'user_roles', $userId, null, [
                'role_id'        => $roleId,
                'target_unit_id' => $targetUnitId
            ]);
            $this->setFlash('success', 'Penugasan lintas unit berhasil dicabut.');
        }

        $this->redirect(Auth::baseUrl() . '/master/cross-unit');
    }
}
