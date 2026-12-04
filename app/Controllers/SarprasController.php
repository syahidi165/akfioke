<?php
// app/Controllers/SarprasController.php
namespace App\Controllers;

use Core\Controller;
use Core\Auth;
use Core\Database;
use Core\AuditLog;
use Core\ExportHelper;
use Core\Notification;
use Core\SecurityHelper;
use Core\Uploader;
use PHPMailer\PHPMailer\PHPMailer;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class SarprasController extends Controller {

    private static bool $poSchemaChecked = false;

    /**
     * Guard defensif idempoten untuk memastikan kolom & tabel pembaruan PO tersedia.
     */
    private function ensurePoEnhancementSchema(): void {
        if (self::$poSchemaChecked) {
            return;
        }
        self::$poSchemaChecked = true;
        try {
            try {
                Database::execute(
                    "ALTER TABLE `purchase_orders` MODIFY COLUMN `status`
                     ENUM('Draft','Menunggu_Kepsek','Menunggu_Deputi_Pendidikan','Menunggu_Direktur_Pendidikan','Menunggu_Direktur_Pengadaan','Menunggu_Direktur_Sarpras','Disetujui','Dalam_Pengerjaan','Selesai','Ditolak')
                     NOT NULL DEFAULT 'Draft'"
                );
            } catch (\Throwable $eEnum) {
                // Abaikan bila sudah sesuai atau tanpa hak DDL
            }

            $poCols = [
                'po_category'                  => "VARCHAR(50) NOT NULL DEFAULT 'Perawatan' AFTER `request_date`",
                'academic_year_id'             => "INT(11) NULL DEFAULT NULL AFTER `unit_id`",
                'has_non_rapbs'                => "TINYINT(1) NOT NULL DEFAULT 0 AFTER `needs_contractor`",
                'estimated_grand_total'        => "DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER `has_non_rapbs`",
                'actual_grand_total'           => "DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER `estimated_grand_total`",
                'approved_deputi_id'           => "INT(11) NULL DEFAULT NULL AFTER `kepsek_notes`",
                'approved_deputi_name'         => "VARCHAR(150) NULL DEFAULT NULL AFTER `approved_deputi_id`",
                'approved_deputi_at'           => "DATETIME NULL DEFAULT NULL AFTER `approved_deputi_name`",
                'deputi_notes'                 => "TEXT NULL AFTER `approved_deputi_at`",
                'approved_dir_pendidikan_id'   => "INT(11) NULL DEFAULT NULL AFTER `deputi_notes`",
                'approved_dir_pendidikan_name' => "VARCHAR(150) NULL DEFAULT NULL AFTER `approved_dir_pendidikan_id`",
                'approved_dir_pendidikan_at'   => "DATETIME NULL DEFAULT NULL AFTER `approved_dir_pendidikan_name`",
                'dir_pendidikan_notes'         => "TEXT NULL AFTER `approved_dir_pendidikan_at`",
                'kepsek_email_sent_at'         => "DATETIME NULL DEFAULT NULL AFTER `approved_kepsek_at`",
                'kepsek_email_sent_to'         => "VARCHAR(255) NULL DEFAULT NULL AFTER `kepsek_email_sent_at`",
                'is_shared_building'           => "TINYINT(1) NOT NULL DEFAULT 0 AFTER `needs_contractor`",
                'shared_deputi_user_id'        => "INT(11) NULL DEFAULT NULL AFTER `is_shared_building`",
                'deputi_email_sent_at'         => "DATETIME NULL DEFAULT NULL AFTER `kepsek_email_sent_to`",
                'deputi_email_sent_to'         => "VARCHAR(255) NULL DEFAULT NULL AFTER `deputi_email_sent_at`",
                'rapbs_deducted_at'            => "DATETIME NULL DEFAULT NULL AFTER `auto_stocked_at`",
                'last_revised_at'              => "DATETIME NULL DEFAULT NULL AFTER `updated_at`",
                'last_revised_by_user_id'      => "INT(11) NULL DEFAULT NULL AFTER `last_revised_at`",
                'last_revised_by_name'         => "VARCHAR(150) NULL DEFAULT NULL AFTER `last_revised_by_user_id`",
                'revision_count'               => "INT(11) NOT NULL DEFAULT 0 AFTER `last_revised_by_name`",
            ];
            foreach ($poCols as $col => $def) {
                $exists = Database::fetch(
                    "SELECT COUNT(*) as c FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'purchase_orders' AND COLUMN_NAME = ?",
                    [$col]
                );
                if ((int)($exists['c'] ?? 0) === 0) {
                    Database::execute("ALTER TABLE `purchase_orders` ADD COLUMN `{$col}` {$def}");
                }
            }

            $poiCols = [
                'rapbs_item_id'         => "INT(11) NULL DEFAULT NULL AFTER `rapbs`",
                'rapbs_pos_code'        => "VARCHAR(20) NULL DEFAULT NULL AFTER `rapbs_item_id`",
                'estimated_unit_price'  => "DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER `quantity_ordered`",
                'estimated_total_price' => "DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER `estimated_unit_price`",
                'actual_unit_price'     => "DECIMAL(15,2) NULL DEFAULT NULL AFTER `estimated_total_price`",
                'actual_total_price'    => "DECIMAL(15,2) NULL DEFAULT NULL AFTER `actual_unit_price`",
            ];
            foreach ($poiCols as $col => $def) {
                $exists = Database::fetch(
                    "SELECT COUNT(*) as c FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'purchase_order_items' AND COLUMN_NAME = ?",
                    [$col]
                );
                if ((int)($exists['c'] ?? 0) === 0) {
                    Database::execute("ALTER TABLE `purchase_order_items` ADD COLUMN `{$col}` {$def}");
                }
            }

            $smtpCols = [
                'user_id'            => "INT(11) NULL DEFAULT NULL AFTER `unit_id`",
                'scope'              => "VARCHAR(40) NOT NULL DEFAULT 'tu_penagihan' AFTER `unit_id`",
                'po_recipient_email' => "VARCHAR(255) NULL DEFAULT NULL AFTER `from_name`",
            ];
            foreach ($smtpCols as $col => $def) {
                $exists = Database::fetch(
                    "SELECT COUNT(*) as c FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'smtp_settings' AND COLUMN_NAME = ?",
                    [$col]
                );
                if ((int)($exists['c'] ?? 0) === 0) {
                    Database::execute("ALTER TABLE `smtp_settings` ADD COLUMN `{$col}` {$def}");
                }
            }

            $assetCols = [
                'is_shared'          => "TINYINT(1) NOT NULL DEFAULT 0 AFTER `unit_id`",
                'shared_unit_ids'    => "VARCHAR(255) NULL DEFAULT NULL AFTER `is_shared`",
                'shared_unit_labels' => "VARCHAR(255) NULL DEFAULT NULL AFTER `shared_unit_ids`",
            ];
            foreach ($assetCols as $col => $def) {
                $exists = Database::fetch(
                    "SELECT COUNT(*) as c FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'assets' AND COLUMN_NAME = ?",
                    [$col]
                );
                if ((int)($exists['c'] ?? 0) === 0) {
                    Database::execute("ALTER TABLE `assets` ADD COLUMN `{$col}` {$def}");
                }
            }

            Database::execute(
                "CREATE TABLE IF NOT EXISTS `purchase_order_shared_units` (
                    `id` INT(11) NOT NULL AUTO_INCREMENT,
                    `po_id` INT(11) NOT NULL,
                    `unit_id` INT(11) NOT NULL,
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `uq_po_shared_unit` (`po_id`, `unit_id`),
                    KEY `idx_shared_unit` (`unit_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );

            Database::execute(
                "CREATE TABLE IF NOT EXISTS `purchase_order_item_rapbs_splits` (
                    `id` INT(11) NOT NULL AUTO_INCREMENT,
                    `po_id` INT(11) NOT NULL,
                    `po_item_id` INT(11) NOT NULL,
                    `unit_id` INT(11) NOT NULL,
                    `rapbs_item_id` INT(11) NOT NULL,
                    `rapbs_pos_code` VARCHAR(20) NULL DEFAULT NULL,
                    `estimated_share` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
                    `actual_share` DECIMAL(15,2) NULL DEFAULT NULL,
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `uq_po_item_unit_split` (`po_item_id`, `unit_id`),
                    KEY `idx_po_split_po` (`po_id`),
                    KEY `idx_po_split_rapbs` (`rapbs_item_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );

            Database::execute(
                "CREATE TABLE IF NOT EXISTS `purchase_order_revisions` (
                    `id` INT(11) NOT NULL AUTO_INCREMENT,
                    `po_id` INT(11) NOT NULL,
                    `revised_by_user_id` INT(11) NOT NULL,
                    `revised_by_name` VARCHAR(150) NOT NULL,
                    `revision_notes` TEXT NOT NULL,
                    `changes_json` LONGTEXT NULL,
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (`id`),
                    KEY `idx_po_rev_po_id` (`po_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;"
            );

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
        } catch (\Throwable $e) {
            // Abaikan jika user DB tidak memiliki privilege DDL di runtime
        }
    }

    /**
     * Daftarkan foto yang baru diupload Sarpras ke galeri foto unit agar bisa dipilih ulang di PO berikutnya.
     */
    private function registerGalleryPhoto(int $unitId, string $filePath, string $label): void {
        if ($unitId <= 0 || trim($filePath) === '') {
            return;
        }
        try {
            $cleanRel = ltrim(str_replace(['..', '\\'], ['', '/'], $filePath), '/');
            $fullPath = dirname(__DIR__, 2) . '/storage/uploads/' . $cleanRel;
            $hash = (is_file($fullPath)) ? hash_file('sha256', $fullPath) : null;

            if ($hash) {
                $dupHash = Database::fetch(
                    "SELECT id FROM po_photo_gallery WHERE unit_id = ? AND file_hash = ? LIMIT 1",
                    [$unitId, $hash]
                );
                if ($dupHash) {
                    return;
                }
            }
            $dupPath = Database::fetch(
                "SELECT id FROM po_photo_gallery WHERE unit_id = ? AND file_path = ? LIMIT 1",
                [$unitId, $filePath]
            );
            if ($dupPath) {
                return;
            }
            Database::execute(
                "INSERT INTO po_photo_gallery (unit_id, label, file_path, file_hash, uploaded_by_user_id, created_at)
                 VALUES (?, ?, ?, ?, ?, NOW())",
                [$unitId, mb_substr(trim($label) ?: 'Foto Referensi PO', 0, 190), $filePath, $hash, Auth::id()]
            );
        } catch (\Throwable $e) {
            // Abaikan bila gagal mencatat ke galeri
        }
    }

    /**
     * Format tanggal waktu pengadaan ke format Indonesia bila berformat YYYY-MM-DD,
     * dengan fallback aman untuk data lama yang masih berupa teks bebas.
     */
    public static function formatProcurementDate(?string $val): string {
        $val = trim((string)$val);
        if ($val === '') {
            return '-';
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $val)) {
            return SecurityHelper::formatTanggalIndo($val);
        }
        return $val;
    }

    /**
     * Ambil daftar Deputi Pendidikan yang membina unit tertentu.
     */
    private function getUnitDeputis(int $unitId): array {
        if ($unitId <= 0) {
            return [];
        }
        try {
            return Database::fetchAll(
                "SELECT u.id, COALESCE(e.nama, u.full_name, u.username) as nama
                 FROM deputi_units du
                 JOIN users u ON du.user_id = u.id
                 LEFT JOIN employees e ON e.user_id = u.id
                 WHERE du.unit_id = ? AND u.is_active = 1
                 ORDER BY u.id ASC",
                [$unitId]
            );
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Kirim email resmi pengajuan PO ke Direktur Pengadaan menggunakan SMTP terpisah milik Kepala Sekolah.
     */
    private function sendPoEmailToDirPengadaan(array $po, array $items): array {
        $unitId = (int)($po['unit_id'] ?? 0);
        $smtp = Database::fetch(
            "SELECT * FROM smtp_settings WHERE unit_id = ? AND scope = 'kepala_sekolah' LIMIT 1",
            [$unitId]
        );
        if (!$smtp || empty($smtp['host']) || empty($smtp['username'])) {
            return ['sent' => false, 'error' => 'SMTP Kepala Sekolah belum dikonfigurasi di menu Pengaturan SMTP (PO).'];
        }

        // Kumpulkan email Direktur Pengadaan dari akun aktif + override/cadangan di pengaturan SMTP KS
        $recipients = [];
        try {
            $dirUsers = Database::fetchAll(
                "SELECT DISTINCT COALESCE(NULLIF(u.email,''), NULLIF(e.email,'')) as email
                 FROM users u
                 JOIN user_roles ur ON u.id = ur.user_id
                 JOIN roles r ON ur.role_id = r.id
                 LEFT JOIN employees e ON e.user_id = u.id
                 WHERE r.name = 'direktur_pengadaan' AND u.is_active = 1"
            );
            foreach ($dirUsers as $du) {
                $em = trim((string)($du['email'] ?? ''));
                if ($em !== '' && filter_var($em, FILTER_VALIDATE_EMAIL)) {
                    $recipients[strtolower($em)] = $em;
                }
            }
        } catch (\Throwable $e) {
            // Abaikan bila query gagal
        }

        $overrideRaw = trim((string)($smtp['po_recipient_email'] ?? ''));
        if ($overrideRaw !== '') {
            $parts = preg_split('/[,;\s]+/', $overrideRaw);
            foreach ($parts as $p) {
                $em = trim($p);
                if ($em !== '' && filter_var($em, FILTER_VALIDATE_EMAIL)) {
                    $recipients[strtolower($em)] = $em;
                }
            }
        }

        if (empty($recipients)) {
            return ['sent' => false, 'error' => 'Email tujuan Direktur Pengadaan belum tersedia (isi email akun direktur_pengadaan atau kolom Email Tujuan di Pengaturan SMTP Kepala Sekolah).'];
        }

        $unit = Database::fetch("SELECT name FROM units WHERE id = ?", [$unitId]);
        $unitName = $unit['name'] ?? ($po['unit_name'] ?? 'Unit Sekolah');
        $poUrl = Auth::baseUrl() . '/sarpras/po/detail/' . (int)$po['id'];

        $rowsHtml = '';
        $grandEst = 0.0;
        foreach ($items as $it) {
            $qty = (int)($it['quantity_ordered'] ?? 1);
            $estUnit = (float)($it['estimated_unit_price'] ?? 0);
            $estTot = (float)($it['estimated_total_price'] ?? ($qty * $estUnit));
            $grandEst += $estTot;
            $posLabel = ($it['rapbs'] === 'YA')
                ? ('Pos ' . htmlspecialchars((string)($it['rapbs_pos_code'] ?? '-')) . (!empty($it['rapbs_keterangan']) ? ' - ' . htmlspecialchars($it['rapbs_keterangan']) : ''))
                : 'Non-RAPBS (Disetujui Deputi & Dir. Pendidikan)';
            $rowsHtml .= '<tr>'
                . '<td style="padding:6px;border:1px solid #cbd5e1;text-align:center;">' . (int)$it['item_no'] . '</td>'
                . '<td style="padding:6px;border:1px solid #cbd5e1;">' . htmlspecialchars((string)$it['description']) . '</td>'
                . '<td style="padding:6px;border:1px solid #cbd5e1;text-align:center;">' . $qty . ' ' . htmlspecialchars((string)$it['unit_of_measure']) . '</td>'
                . '<td style="padding:6px;border:1px solid #cbd5e1;">' . $posLabel . '</td>'
                . '<td style="padding:6px;border:1px solid #cbd5e1;text-align:right;">Rp ' . number_format($estTot, 0, ',', '.') . '</td>'
                . '</tr>';
        }

        $htmlBody = '
            <div style="font-family:Arial,sans-serif;color:#1e293b;max-width:720px;margin:0 auto;border:1px solid #cbd5e1;border-radius:8px;overflow:hidden;">
                <div style="background:#0f766e;color:#ffffff;padding:16px 20px;">
                    <h2 style="margin:0;font-size:18px;">Pengajuan Purchase Order (PO) Menunggu Persetujuan Pengadaan</h2>
                    <div style="font-size:13px;opacity:0.9;margin-top:4px;">' . htmlspecialchars($unitName) . ' — Ref: ' . htmlspecialchars((string)$po['po_number']) . '</div>
                </div>
                <div style="padding:20px;">
                    <p style="margin-top:0;">Assalamu\'alaikum Warahmatullahi Wabarakatuh,</p>
                    <p>Kepala Sekolah <strong>' . htmlspecialchars($unitName) . '</strong> telah menyetujui dan meneruskan pengajuan PO berikut untuk penetapan harga realistis &amp; persetujuan Direktur Pengadaan:</p>
                    <table style="width:100%;border-collapse:collapse;font-size:13px;margin-bottom:16px;">
                        <tr><td style="padding:4px 0;width:160px;"><strong>No. Referensi PO</strong></td><td>: ' . htmlspecialchars((string)$po['po_number']) . '</td></tr>
                        <tr><td style="padding:4px 0;"><strong>Kategori Dokumen</strong></td><td>: ' . htmlspecialchars((string)($po['po_category'] ?? 'Perawatan')) . '</td></tr>
                        <tr><td style="padding:4px 0;"><strong>Alasan Permintaan</strong></td><td>: ' . htmlspecialchars((string)$po['reason']) . '</td></tr>
                        <tr><td style="padding:4px 0;"><strong>Total Estimasi Sarpras</strong></td><td>: <strong>Rp ' . number_format($grandEst, 0, ',', '.') . '</strong></td></tr>
                    </table>
                    <table style="width:100%;border-collapse:collapse;font-size:12px;margin-bottom:18px;">
                        <thead>
                            <tr style="background:#f1f5f9;">
                                <th style="padding:8px;border:1px solid #cbd5e1;">No</th>
                                <th style="padding:8px;border:1px solid #cbd5e1;">Deskripsi Item</th>
                                <th style="padding:8px;border:1px solid #cbd5e1;">Qty</th>
                                <th style="padding:8px;border:1px solid #cbd5e1;">Pos RAPBS</th>
                                <th style="padding:8px;border:1px solid #cbd5e1;">Estimasi Anggaran</th>
                            </tr>
                        </thead>
                        <tbody>' . $rowsHtml . '</tbody>
                    </table>
                    <p style="margin-bottom:0;font-size:12px;color:#475569;">Silakan login ke sistem MASEKO/AKFIOKE untuk meninjau, menetapkan harga realistis, atau mengoreksi PO ini melalui tautan berikut:<br>
                    <a href="' . htmlspecialchars($poUrl) . '" style="color:#0f766e;font-weight:bold;">' . htmlspecialchars($poUrl) . '</a></p>
                </div>
            </div>';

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
            $fromName  = trim($smtp['from_name'] ?: ('Kepala Sekolah ' . $unitName));
            $mail->setFrom($fromEmail, $fromName);
            foreach ($recipients as $em) {
                $mail->addAddress($em);
            }
            $mail->isHTML(true);
            $mail->Subject = '[PO Sarpras] ' . $po['po_number'] . ' (' . $unitName . ') — Menunggu Persetujuan Pengadaan';
            $mail->Body    = $htmlBody;
            $mail->send();

            $sentTo = implode(', ', array_values($recipients));
            Database::execute(
                "UPDATE purchase_orders SET kepsek_email_sent_at = NOW(), kepsek_email_sent_to = ? WHERE id = ?",
                [$sentTo, (int)$po['id']]
            );
            AuditLog::log('SEND_PO_EMAIL_PENGADAAN', 'purchase_orders', (int)$po['id'], null, ['to' => $sentTo]);
            return ['sent' => true, 'to' => $sentTo];
        } catch (\Throwable $e) {
            $err = !empty($mail->ErrorInfo) ? $mail->ErrorInfo : $e->getMessage();
            return ['sent' => false, 'error' => $err];
        }
    }

    /**
     * Ambil Deputi Pendidikan pembina unit & seluruh unit lain yang berada di bawah Deputi yang sama.
     */
    private function getSameDeputiUnits(int $unitId): array {
        $deputis = $this->getUnitDeputis($unitId);
        if (empty($deputis)) {
            $u = Database::fetch("SELECT id, code, name FROM units WHERE id = ? AND is_active = 1 AND deleted_at IS NULL", [$unitId]);
            return [
                'deputi_user_id' => null,
                'deputi_name'    => '',
                'units'          => $u ? [$u] : []
            ];
        }
        $dep = $deputis[0];
        $depUserId = (int)$dep['id'];
        $unitIds = array_map('intval', DeputiController::getDeputiUnitIds($depUserId));
        if (empty($unitIds)) {
            $unitIds = [$unitId];
        }
        $ph = implode(',', array_fill(0, count($unitIds), '?'));
        $units = Database::fetchAll(
            "SELECT id, code, name FROM units WHERE id IN ({$ph}) AND is_active = 1 AND deleted_at IS NULL ORDER BY id ASC",
            $unitIds
        );
        return [
            'deputi_user_id' => $depUserId,
            'deputi_name'    => $dep['nama'] ?? 'Deputi Pendidikan',
            'units'          => $units
        ];
    }

    /**
     * Bagi total nominal secara seimbang ke seluruh unit (sisa pembulatan masuk ke unit pertama).
     */
    private function calculateEqualShares(float $totalAmount, array $unitIds): array {
        $unitIds = array_values(array_unique(array_map('intval', $unitIds)));
        $count = count($unitIds);
        if ($count <= 0) {
            return [];
        }
        $totalRounded = (int)round($totalAmount);
        $base = (int)floor($totalRounded / $count);
        $rem = $totalRounded - ($base * $count);
        $shares = [];
        foreach ($unitIds as $idx => $uid) {
            $shares[$uid] = (float)($base + ($idx === 0 ? $rem : 0));
        }
        return $shares;
    }

    private function getSharedPoUnits(int $poId): array {
        return Database::fetchAll(
            "SELECT u.id, u.code, u.name
             FROM purchase_order_shared_units posu
             JOIN units u ON posu.unit_id = u.id
             WHERE posu.po_id = ?
             ORDER BY u.id ASC",
            [$poId]
        );
    }

    private function getSharedPoItemSplits(int $poId): array {
        $rows = Database::fetchAll(
            "SELECT s.*, u.code as unit_code, u.name as unit_name,
                    ri.pos_code as rapbs_item_pos_code, ri.keterangan as rapbs_keterangan,
                    ri.plan_amount as rapbs_plan_amount, ri.real_amount as rapbs_real_amount
             FROM purchase_order_item_rapbs_splits s
             JOIN units u ON s.unit_id = u.id
             LEFT JOIN rapbs_items ri ON s.rapbs_item_id = ri.id
             WHERE s.po_id = ?
             ORDER BY s.po_item_id ASC, u.id ASC",
            [$poId]
        );
        $grouped = [];
        foreach ($rows as $r) {
            $grouped[(int)$r['po_item_id']][] = $r;
        }
        return $grouped;
    }

    private function getKepsekCcForUnits(array $unitIds): array {
        $unitIds = array_values(array_unique(array_filter(array_map('intval', $unitIds))));
        if (empty($unitIds)) {
            return [];
        }
        $ph = implode(',', array_fill(0, count($unitIds), '?'));
        return Database::fetchAll(
            "SELECT DISTINCT u.id as user_id, COALESCE(e.nama, u.full_name, u.username) as nama,
                    un.id as unit_id, un.code as unit_code, un.name as unit_name
             FROM users u
             JOIN user_roles ur ON u.id = ur.user_id
             JOIN roles r ON ur.role_id = r.id AND r.name = 'kepala_sekolah'
             LEFT JOIN employees e ON e.user_id = u.id AND e.is_deleted = 0
             JOIN units un ON un.id = CASE WHEN COALESCE(ur.unit_id, 0) > 0 THEN ur.unit_id ELSE u.unit_id END
             WHERE u.is_active = 1
               AND (CASE WHEN COALESCE(ur.unit_id, 0) > 0 THEN ur.unit_id ELSE u.unit_id END) IN ({$ph})
             ORDER BY un.id ASC, nama ASC",
            $unitIds
        );
    }

    private function notifySharedPoKepsekCc(array $unitIds, int $poId, string $poNumber, string $stageTitle, string $message, string $type = 'info'): void {
        $kepseks = $this->getKepsekCcForUnits($unitIds);
        foreach ($kepseks as $ks) {
            Notification::send(
                (int)$ks['user_id'],
                "[CC PO Gedung Bersama] {$poNumber} — {$stageTitle}",
                $message,
                $type,
                '/sarpras/po/detail/' . $poId
            );
        }
    }

    private function sendPoEmailToDirPengadaanFromDeputi(array $po, array $items, int $deputiUserId, array $sharedUnits = []): array {
        $smtp = Database::fetch(
            "SELECT * FROM smtp_settings WHERE scope = 'deputi_pendidikan' AND user_id = ? LIMIT 1",
            [$deputiUserId]
        );
        if (!$smtp || empty($smtp['host']) || empty($smtp['username'])) {
            return ['sent' => false, 'error' => 'SMTP Deputi Pendidikan belum dikonfigurasi di menu Pengaturan SMTP Deputi.'];
        }

        $recipients = [];
        try {
            $dirUsers = Database::fetchAll(
                "SELECT DISTINCT COALESCE(NULLIF(u.email,''), NULLIF(e.email,'')) as email
                 FROM users u
                 JOIN user_roles ur ON u.id = ur.user_id
                 JOIN roles r ON ur.role_id = r.id
                 LEFT JOIN employees e ON e.user_id = u.id
                 WHERE r.name = 'direktur_pengadaan' AND u.is_active = 1"
            );
            foreach ($dirUsers as $du) {
                $em = trim((string)($du['email'] ?? ''));
                if ($em !== '' && filter_var($em, FILTER_VALIDATE_EMAIL)) {
                    $recipients[strtolower($em)] = $em;
                }
            }
        } catch (\Throwable $e) {
            // Abaikan
        }

        $overrideRaw = trim((string)($smtp['po_recipient_email'] ?? ''));
        if ($overrideRaw !== '') {
            $parts = preg_split('/[,;\s]+/', $overrideRaw);
            foreach ($parts as $p) {
                $em = trim($p);
                if ($em !== '' && filter_var($em, FILTER_VALIDATE_EMAIL)) {
                    $recipients[strtolower($em)] = $em;
                }
            }
        }

        if (empty($recipients)) {
            return ['sent' => false, 'error' => 'Email tujuan Direktur Pengadaan belum tersedia (isi email akun direktur_pengadaan atau Email Tujuan di Pengaturan SMTP Deputi).'];
        }

        $unitLabels = !empty($sharedUnits)
            ? implode(', ', array_map(fn($u) => $u['code'] ?? $u['name'], $sharedUnits))
            : ($po['unit_name'] ?? 'Multi-Unit');
        $poUrl = Auth::baseUrl() . '/sarpras/po/detail/' . (int)$po['id'];

        $rowsHtml = '';
        $grandEst = 0.0;
        foreach ($items as $it) {
            $qty = (int)($it['quantity_ordered'] ?? 1);
            $estUnit = (float)($it['estimated_unit_price'] ?? 0);
            $estTot = (float)($it['estimated_total_price'] ?? ($qty * $estUnit));
            $grandEst += $estTot;
            $posLabel = ($it['rapbs'] === 'YA') ? 'RAPBS Split Seimbang (' . htmlspecialchars($unitLabels) . ')' : 'Non-RAPBS (Disetujui)';
            $rowsHtml .= '<tr>'
                . '<td style="padding:6px;border:1px solid #cbd5e1;text-align:center;">' . (int)$it['item_no'] . '</td>'
                . '<td style="padding:6px;border:1px solid #cbd5e1;">' . htmlspecialchars((string)$it['description']) . '</td>'
                . '<td style="padding:6px;border:1px solid #cbd5e1;text-align:center;">' . $qty . ' ' . htmlspecialchars((string)$it['unit_of_measure']) . '</td>'
                . '<td style="padding:6px;border:1px solid #cbd5e1;">' . $posLabel . '</td>'
                . '<td style="padding:6px;border:1px solid #cbd5e1;text-align:right;">Rp ' . number_format($estTot, 0, ',', '.') . '</td>'
                . '</tr>';
        }

        $htmlBody = '
            <div style="font-family:Arial,sans-serif;color:#1e293b;max-width:720px;margin:0 auto;border:1px solid #cbd5e1;border-radius:8px;overflow:hidden;">
                <div style="background:#0f766e;color:#ffffff;padding:16px 20px;">
                    <h2 style="margin:0;font-size:18px;">Pengajuan PO Gedung Bersama (Multi-Unit) Menunggu Pengadaan</h2>
                    <div style="font-size:13px;opacity:0.9;margin-top:4px;">Unit Terdampak: ' . htmlspecialchars($unitLabels) . ' — Ref: ' . htmlspecialchars((string)$po['po_number']) . '</div>
                </div>
                <div style="padding:20px;">
                    <p style="margin-top:0;">Assalamu\'alaikum Warahmatullahi Wabarakatuh,</p>
                    <p>Pengajuan <strong>PO Gedung Bersama (Multi-Unit)</strong> berikut telah disetujui oleh <strong>Deputi Pendidikan</strong> (dengan Kepala Sekolah unit terkait sebagai CC) dan diteruskan ke Direktur Pengadaan:</p>
                    <table style="width:100%;border-collapse:collapse;font-size:13px;margin:12px 0;">
                        <thead><tr style="background:#f1f5f9;">
                            <th style="padding:6px;border:1px solid #cbd5e1;">No</th>
                            <th style="padding:6px;border:1px solid #cbd5e1;text-align:left;">Barang / Jasa</th>
                            <th style="padding:6px;border:1px solid #cbd5e1;">Qty</th>
                            <th style="padding:6px;border:1px solid #cbd5e1;text-align:left;">Pembebanan</th>
                            <th style="padding:6px;border:1px solid #cbd5e1;text-align:right;">Estimasi Total</th>
                        </tr></thead>
                        <tbody>' . $rowsHtml . '</tbody>
                        <tfoot><tr>
                            <th colspan="4" style="padding:6px;border:1px solid #cbd5e1;text-align:right;">Total Estimasi</th>
                            <th style="padding:6px;border:1px solid #cbd5e1;text-align:right;">Rp ' . number_format($grandEst, 0, ',', '.') . '</th>
                        </tr></tfoot>
                    </table>
                    <p style="margin-top:16px;"><a href="' . htmlspecialchars($poUrl) . '" style="display:inline-block;background:#0f766e;color:#ffffff;padding:10px 18px;text-decoration:none;border-radius:6px;font-weight:bold;">Buka Detail PO di Sistem</a></p>
                </div>
            </div>';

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
            foreach ($recipients as $em) {
                $mail->addAddress($em);
            }
            $mail->isHTML(true);
            $mail->Subject = '[PO Gedung Bersama] ' . $po['po_number'] . ' (' . $unitLabels . ') — Menunggu Pengadaan';
            $mail->Body    = $htmlBody;
            $mail->send();

            $sentTo = implode(', ', array_values($recipients));
            Database::execute(
                "UPDATE purchase_orders SET deputi_email_sent_at = NOW(), deputi_email_sent_to = ? WHERE id = ?",
                [$sentTo, (int)$po['id']]
            );
            AuditLog::log('SEND_PO_EMAIL_DEPUTI_PENGADAAN', 'purchase_orders', (int)$po['id'], null, ['to' => $sentTo]);
            return ['sent' => true, 'to' => $sentTo];
        } catch (\Throwable $e) {
            $err = !empty($mail->ErrorInfo) ? $mail->ErrorInfo : $e->getMessage();
            return ['sent' => false, 'error' => $err];
        }
    }

    /**
     * Kirim notifikasi CC otomatis ke Deputi Pendidikan pembina unit pada setiap tahap PO.
     */
    private function notifyDeputiPoCc(int $unitId, int $poId, string $poNumber, string $stageTitle, string $message, string $type = 'info'): void {
        $deputis = $this->getUnitDeputis($unitId);
        $currentUserId = (int)Auth::id();
        $url = '/sarpras/po/detail/' . $poId;
        foreach ($deputis as $dep) {
            $depId = (int)($dep['id'] ?? 0);
            if ($depId > 0 && $depId !== $currentUserId) {
                Notification::send(
                    $depId,
                    "[CC PO Unit] {$stageTitle} ({$poNumber})",
                    $message,
                    $type,
                    $url
                );
            }
        }
    }

    /**
     * Kirim notifikasi ke Sarpras & Kepala Sekolah unit terkait (misal saat PO dikoreksi Direktur Pengadaan).
     */
    private function notifyUnitSarprasAndKepsek(int $unitId, int $poId, string $title, string $message, string $type = 'warning', ?int $createdByUserId = null): void {
        try {
            $recipients = Database::fetchAll(
                "SELECT DISTINCT u.id
                 FROM users u
                 JOIN user_roles ur ON u.id = ur.user_id
                 JOIN roles r ON ur.role_id = r.id
                 WHERE r.name IN ('sarpras', 'kepala_sekolah')
                   AND u.is_active = 1
                   AND COALESCE(ur.unit_id, u.unit_id) = ?",
                [$unitId]
            );
            $notifiedIds = [];
            $currentUserId = (int)Auth::id();
            $url = '/sarpras/po/detail/' . $poId;
            foreach ($recipients as $rec) {
                $uid = (int)($rec['id'] ?? 0);
                if ($uid > 0 && $uid !== $currentUserId && !isset($notifiedIds[$uid])) {
                    $notifiedIds[$uid] = true;
                    Notification::send($uid, $title, $message, $type, $url);
                }
            }
            if ($createdByUserId && $createdByUserId !== $currentUserId && !isset($notifiedIds[$createdByUserId])) {
                Notification::send($createdByUserId, $title, $message, $type, $url);
            }
        } catch (\Throwable $e) {
            // Abaikan error notifikasi agar tidak menggagalkan transaksi utama
        }
    }

    protected function checkSarprasAccess(): array {
        $this->requireAuth();
        $this->requireRole([
            'sarpras',
            'kepala_sekolah',
            'direktur_pengadaan',
            'direktur_sarpras',
            'operator_yayasan',
            'direktur_pendidikan',
            'deputi_pendidikan'
        ]);

        $activeRole = Auth::activeRoleName();
        $isYayasan = in_array($activeRole, ['direktur_pengadaan', 'direktur_sarpras', 'operator_yayasan', 'direktur_pendidikan', 'deputi_pendidikan'], true);
        $userUnitId = Auth::unitId();

        return [
            'activeRole' => $activeRole,
            'isYayasan'  => $isYayasan,
            'unitId'     => $userUnitId
        ];
    }

    // =========================================================================
    // 1. MASTER KATEGORI ASET
    // =========================================================================
    public function categories(): void {
        $access = $this->checkSarprasAccess();
        $categories = Database::fetchAll("SELECT c.*, COUNT(a.id) as total_assets 
                                          FROM asset_categories c 
                                          LEFT JOIN assets a ON c.id = a.category_id AND a.status = 'Aktif'
                                          GROUP BY c.id 
                                          ORDER BY c.name ASC");

        $this->view('sarpras/categories', [
            'pageTitle'  => 'Kategori Aset & Inventaris',
            'categories' => $categories,
            'access'     => $access
        ]);
    }

    public function saveCategory(): void {
        $access = $this->checkSarprasAccess();
        $id = (int)($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');

        if (empty($name)) {
            $this->setFlash('danger', 'Nama kategori wajib diisi.');
            $this->redirect(Auth::baseUrl() . '/sarpras/categories');
            return;
        }

        if ($id > 0) {
            Database::execute("UPDATE asset_categories SET name = ?, description = ?, updated_at = NOW() WHERE id = ?", [$name, $description, $id]);
            AuditLog::log('UPDATE_ASSET_CATEGORY', 'asset_categories', $id, null, ['name' => $name]);
            $this->setFlash('success', 'Kategori aset berhasil diperbarui.');
        } else {
            $exists = Database::fetch("SELECT id FROM asset_categories WHERE LOWER(name) = LOWER(?)", [$name]);
            if ($exists) {
                $this->setFlash('danger', 'Kategori dengan nama tersebut sudah ada.');
                $this->redirect(Auth::baseUrl() . '/sarpras/categories');
                return;
            }
            Database::execute("INSERT INTO asset_categories (name, description) VALUES (?, ?)", [$name, $description]);
            $newId = Database::lastInsertId();
            AuditLog::log('CREATE_ASSET_CATEGORY', 'asset_categories', $newId, null, ['name' => $name]);
            $this->setFlash('success', 'Kategori aset baru berhasil ditambahkan.');
        }

        $this->redirect(Auth::baseUrl() . '/sarpras/categories');
    }

    public function deleteCategory(): void {
        $access = $this->checkSarprasAccess();
        $id = (int)($_POST['id'] ?? 0);

        if ($id > 0) {
            $used = Database::fetch("SELECT COUNT(*) as c FROM assets WHERE category_id = ?", [$id])['c'] ?? 0;
            if ($used > 0) {
                $this->setFlash('danger', "Kategori tidak dapat dihapus karena sedang digunakan oleh {$used} aset.");
            } else {
                Database::execute("DELETE FROM asset_categories WHERE id = ?", [$id]);
                AuditLog::log('DELETE_ASSET_CATEGORY', 'asset_categories', $id, null, ['id' => $id]);
                $this->setFlash('success', 'Kategori aset berhasil dihapus.');
            }
        }
        $this->redirect(Auth::baseUrl() . '/sarpras/categories');
    }

    // =========================================================================
    // 2. DATA ASET SEKOLAH (PENDATAAN, FILTER, IMPORT, EXPORT)
    // =========================================================================
    public function assets(): void {
        $this->ensurePoEnhancementSchema();
        $access = $this->checkSarprasAccess();
        $isYayasan = $access['isYayasan'];
        $activeRole = $access['activeRole'];
        $userUnitId = (int)$access['unitId'];
        $isGlobalInventory = in_array($activeRole, ['operator_yayasan', 'direktur_pengadaan', 'direktur_sarpras', 'direktur_pendidikan'], true);

        $deputiUnitIds = [];
        if ($activeRole === 'deputi_pendidikan') {
            $deputiUnitIds = array_map('intval', DeputiController::getDeputiUnitIds((int)Auth::id()));
        }

        $unitFilter = $isYayasan ? (isset($_GET['unit_id']) && $_GET['unit_id'] !== '' ? (int)$_GET['unit_id'] : null) : $userUnitId;
        if ($activeRole === 'deputi_pendidikan' && $unitFilter !== null && !in_array($unitFilter, $deputiUnitIds, true)) {
            $unitFilter = null;
        }
        $categoryFilter = isset($_GET['category_id']) && $_GET['category_id'] !== '' ? (int)$_GET['category_id'] : null;
        $conditionFilter = trim($_GET['condition'] ?? '');
        $statusFilter = trim($_GET['status'] ?? 'Aktif');
        $assetScopeFilter = trim($_GET['asset_scope'] ?? '');

        $where = ["1=1"];
        $params = [];

        if ($activeRole === 'deputi_pendidikan') {
            if (empty($deputiUnitIds)) {
                $where[] = "1=0";
            } else {
                $ph = implode(',', array_fill(0, count($deputiUnitIds), '?'));
                $sharedConds = [];
                $sharedParams = [];
                foreach ($deputiUnitIds as $duid) {
                    $sharedConds[] = "FIND_IN_SET(?, a.shared_unit_ids)";
                    $sharedParams[] = (string)$duid;
                }
                $where[] = "(a.unit_id IN ({$ph}) OR (a.is_shared = 1 AND (" . implode(' OR ', $sharedConds) . ")))";
                foreach ($deputiUnitIds as $duid) {
                    $params[] = $duid;
                }
                foreach ($sharedParams as $sp) {
                    $params[] = $sp;
                }
            }
        }

        if ($unitFilter !== null) {
            $where[] = "(a.unit_id = ? OR (a.is_shared = 1 AND FIND_IN_SET(?, a.shared_unit_ids)))";
            $params[] = $unitFilter;
            $params[] = (string)$unitFilter;
        }
        if ($categoryFilter !== null) {
            $where[] = "a.category_id = ?";
            $params[] = $categoryFilter;
        }
        if (!empty($conditionFilter)) {
            $where[] = "a.condition_status = ?";
            $params[] = $conditionFilter;
        }
        if (!empty($statusFilter)) {
            $where[] = "a.status = ?";
            $params[] = $statusFilter;
        }
        if ($assetScopeFilter === 'unit_only') {
            $where[] = "COALESCE(a.is_shared, 0) = 0";
        } elseif ($assetScopeFilter === 'shared_only') {
            $where[] = "COALESCE(a.is_shared, 0) = 1";
        }

        $whereClause = implode(" AND ", $where);
        $assets = Database::fetchAll(
            "SELECT a.*, c.name as category_name, u.name as unit_name, u.code as unit_code,
                    e.nama as employee_holder_name, e.nipy as employee_holder_nipy
             FROM assets a
             LEFT JOIN asset_categories c ON a.category_id = c.id
             LEFT JOIN units u ON a.unit_id = u.id
             LEFT JOIN employees e ON a.user_holder_id = e.id
             WHERE {$whereClause}
             ORDER BY a.id DESC",
            $params
        );

        // Hitung statistik nilai aset terpisah: Aset Unit (is_shared = 0) vs Aset Bersama Gedung (is_shared = 1)
        $unitAssetCount = 0;
        $unitAssetTotalValue = 0.0;
        $sharedAssetCount = 0;
        $sharedAssetTotalValue = 0.0;
        foreach ($assets as $ast) {
            $val = (float)($ast['price'] ?? 0) * max(1, (int)($ast['quantity'] ?? 1));
            if (!empty($ast['is_shared'])) {
                $sharedAssetCount++;
                $sharedAssetTotalValue += $val;
            } else {
                $unitAssetCount++;
                $unitAssetTotalValue += $val;
            }
        }

        $categories = Database::fetchAll("SELECT * FROM asset_categories ORDER BY name ASC");
        if ($activeRole === 'deputi_pendidikan') {
            if (empty($deputiUnitIds)) {
                $units = [];
            } else {
                $ph = implode(',', array_fill(0, count($deputiUnitIds), '?'));
                $units = Database::fetchAll("SELECT * FROM units WHERE id IN ({$ph}) ORDER BY id ASC", $deputiUnitIds);
            }
        } else {
            $units = Database::fetchAll("SELECT * FROM units ORDER BY id ASC");
        }

        // Employees for dropdown pemegang
        $empWhere = ($unitFilter !== null) ? "WHERE (unit_id = ? OR unit_id IS NULL) AND is_deleted = 0" : "WHERE is_deleted = 0";
        $empParams = ($unitFilter !== null) ? [$unitFilter] : [];
        $employees = Database::fetchAll("SELECT id, nipy, nama, level_posisi FROM employees {$empWhere} ORDER BY nama ASC", $empParams);

        $this->view('sarpras/assets', [
            'pageTitle'             => $isGlobalInventory ? 'Inventaris Aset Seluruh Yayasan' : 'Daftar Aset & Inventaris Sekolah',
            'assets'                => $assets,
            'categories'            => $categories,
            'units'                 => $units,
            'employees'             => $employees,
            'access'                => $access,
            'isGlobalInventory'     => $isGlobalInventory,
            'selectedUnit'          => $unitFilter,
            'selectedCat'           => $categoryFilter,
            'selectedCond'          => $conditionFilter,
            'selectedStatus'        => $statusFilter,
            'assetScopeFilter'      => $assetScopeFilter,
            'unitAssetCount'        => $unitAssetCount,
            'unitAssetTotalValue'   => $unitAssetTotalValue,
            'sharedAssetCount'      => $sharedAssetCount,
            'sharedAssetTotalValue' => $sharedAssetTotalValue
        ]);
    }

    public function saveAsset(): void {
        $this->ensurePoEnhancementSchema();
        $access = $this->checkSarprasAccess();
        if (!in_array($access['activeRole'], ['sarpras', 'operator_yayasan', 'direktur_sarpras'], true)) {
            $this->setFlash('danger', 'Akses ditolak: Anda tidak berwenang mengelola data aset.');
            $this->redirect(Auth::baseUrl() . '/sarpras/assets');
            return;
        }
        $id = (int)($_POST['id'] ?? 0);
        $assetCode = trim($_POST['asset_code'] ?? '');
        $name = trim($_POST['name'] ?? '');
        $categoryId = (int)($_POST['category_id'] ?? 0);
        $purchaseDate = trim($_POST['purchase_date'] ?? date('Y-m-d'));
        $unitId = $access['isYayasan'] ? (int)($_POST['unit_id'] ?? $access['unitId']) : (int)$access['unitId'];
        $conditionStatus = trim($_POST['condition_status'] ?? 'Baik');
        $userHolderId = !empty($_POST['user_holder_id']) ? (int)$_POST['user_holder_id'] : null;
        $userHolderName = trim($_POST['user_holder_name'] ?? '');
        $location = trim($_POST['location'] ?? '');
        $price = (float)str_replace(['.', ','], ['', '.'], $_POST['price'] ?? '0');
        $isConsumable = !empty($_POST['is_consumable']) ? 1 : 0;
        $stockStatus = trim($_POST['stock_status'] ?? ($isConsumable ? 'Ready' : 'Aktif'));
        $quantity = max(1, (int)($_POST['quantity'] ?? 1));
        $notes = trim($_POST['notes'] ?? '');

        // Resolve holder name if holder_id selected
        if ($userHolderId > 0) {
            $emp = Database::fetch("SELECT nama FROM employees WHERE id = ?", [$userHolderId]);
            if ($emp && empty($userHolderName)) {
                $userHolderName = $emp['nama'];
            }
        }

        // Auto-generate asset code if empty
        if (empty($assetCode)) {
            $unit = Database::fetch("SELECT code FROM units WHERE id = ?", [$unitId]);
            $uCode = $unit['code'] ?? 'GEN';
            $year = date('Y', strtotime($purchaseDate));
            $prefix = $isConsumable ? "ATK/{$uCode}/{$year}" : "AST/{$uCode}/{$year}";
            $last = Database::fetch("SELECT id FROM assets ORDER BY id DESC LIMIT 1");
            $nextNum = sprintf("%03d", ($last['id'] ?? 0) + 1);
            $assetCode = "{$prefix}/{$nextNum}";
        }

        // Handle Photo Upload
        $photoPath = null;
        if (!empty($_FILES['photo']['name']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
            $up = Uploader::upload($_FILES['photo'], 'assets');
            if ($up['success']) {
                $photoPath = $up['file_path'];
            }
        }

        if ($id > 0) {
            $existing = Database::fetch("SELECT * FROM assets WHERE id = ?", [$id]);
            if (!$existing) {
                $this->setFlash('danger', 'Aset tidak ditemukan.');
                $this->redirect(Auth::baseUrl() . '/sarpras/assets');
                return;
            }
            if (!$access['isYayasan'] && (int)$existing['unit_id'] !== (int)$access['unitId']) {
                AuditLog::log('IDOR_ASSET_UPDATE_BLOCKED', 'assets', $id);
                $this->setFlash('danger', 'Akses ditolak: Anda tidak berwenang mengubah aset milik unit sekolah lain.');
                $this->redirect(Auth::baseUrl() . '/sarpras/assets');
                return;
            }
            $finalPhoto = $photoPath ?: $existing['photo'];
            Database::execute(
                "UPDATE assets SET asset_code = ?, name = ?, category_id = ?, purchase_date = ?, unit_id = ?, 
                 condition_status = ?, user_holder_id = ?, user_holder_name = ?, location = ?, price = ?, 
                 photo = ?, is_consumable = ?, stock_status = ?, quantity = ?, notes = ?, updated_at = NOW() 
                 WHERE id = ?",
                [$assetCode, $name, $categoryId, $purchaseDate, $unitId, $conditionStatus, $userHolderId, $userHolderName, $location, $price, $finalPhoto, $isConsumable, $stockStatus, $quantity, $notes, $id]
            );
            AuditLog::log('UPDATE_ASSET', 'assets', $id, null, ['code' => $assetCode, 'name' => $name]);
            $this->setFlash('success', "Aset {$name} ({$assetCode}) berhasil diperbarui.");
        } else {
            // Check unique code
            $codeCheck = Database::fetch("SELECT id FROM assets WHERE asset_code = ?", [$assetCode]);
            if ($codeCheck) {
                $assetCode .= '-' . time();
            }

            Database::execute(
                "INSERT INTO assets (asset_code, name, category_id, purchase_date, unit_id, condition_status, 
                 user_holder_id, user_holder_name, location, price, photo, is_consumable, stock_status, quantity, 
                 notes, created_by_user_id, status) 
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Aktif')",
                [$assetCode, $name, $categoryId, $purchaseDate, $unitId, $conditionStatus, $userHolderId, $userHolderName, $location, $price, $photoPath, $isConsumable, $stockStatus, $quantity, $notes, Auth::id()]
            );
            $newId = Database::lastInsertId();
            AuditLog::log('CREATE_ASSET', 'assets', $newId, null, ['code' => $assetCode, 'name' => $name]);
            $this->setFlash('success', "Aset baru {$name} ({$assetCode}) berhasil ditambahkan ke sistem.");
        }

        $this->redirect(Auth::baseUrl() . '/sarpras/assets');
    }

    public function deleteAsset(): void {
        $this->ensurePoEnhancementSchema();
        $access = $this->checkSarprasAccess();
        if (!in_array($access['activeRole'], ['sarpras', 'operator_yayasan', 'direktur_sarpras'], true)) {
            $this->setFlash('danger', 'Akses ditolak: Anda tidak berwenang menghapus data aset.');
            $this->redirect(Auth::baseUrl() . '/sarpras/assets');
            return;
        }
        $id = (int)($_POST['id'] ?? 0);

        if ($id > 0) {
            $asset = Database::fetch("SELECT * FROM assets WHERE id = ?", [$id]);
            if ($asset) {
                if (!$access['isYayasan'] && (int)$asset['unit_id'] !== (int)$access['unitId']) {
                    AuditLog::log('IDOR_ASSET_DELETE_BLOCKED', 'assets', $id);
                    $this->setFlash('danger', 'Akses ditolak: Anda tidak berwenang menghapus aset milik unit sekolah lain.');
                    $this->redirect(Auth::baseUrl() . '/sarpras/assets');
                    return;
                }
                Database::execute("DELETE FROM assets WHERE id = ?", [$id]);
                AuditLog::log('DELETE_ASSET', 'assets', $id, null, ['code' => $asset['asset_code'], 'name' => $asset['name']]);
                $this->setFlash('success', "Aset {$asset['name']} ({$asset['asset_code']}) berhasil dihapus dari sistem.");
            }
        }
        $this->redirect(Auth::baseUrl() . '/sarpras/assets');
    }

    // --- TEMPLATE IMPORT EXCEL ---
    public function templateAssets(): void {
        $this->checkSarprasAccess();
        
        $categories = Database::fetchAll("SELECT name FROM asset_categories ORDER BY name ASC");
        $catList = implode(', ', array_column($categories, 'name'));

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Template Import Aset');

        // Headers
        $headers = [
            'No Aset (Opsional)',
            'Nama/Merk/Brand*',
            'Kategori*',
            'Tgl Beli (YYYY-MM-DD)*',
            'Kondisi (Baik/Rusak Ringan/Rusak Berat)*',
            'User/Pemegang (Nama Pegawai)',
            'Lokasi/Ruangan',
            'Harga Satuan (Rp)',
            'Barang Pecah Belah/ATK? (YA/TIDAK)',
            'Jumlah/Stock',
            'Catatan/Keterangan'
        ];

        $colIdx = 1;
        foreach ($headers as $h) {
            $cellCoord = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIdx) . '1';
            $sheet->setCellValue($cellCoord, $h);
            $colIdx++;
        }

        // Header style
        $headerRange = 'A1:K1';
        $sheet->getStyle($headerRange)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0F766E']], // Teal 700
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]
        ]);
        $sheet->getRowDimension(1)->setRowHeight(28);

        // Sample Rows
        $sampleData = [
            [
                'AST/TK/2026/101',
                'Laptop Asus Core i5',
                'Elektronik & IT',
                date('Y-m-d'),
                'Baik',
                'Raka Valevi, S.Hum',
                'Ruang Guru TK',
                '8500000',
                'TIDAK',
                '1',
                'Inventaris KBM guru'
            ],
            [
                'ATK/TK/2026/102',
                'Spidol Whiteboard Snowman Hitam',
                'ATK / Habis Pakai',
                date('Y-m-d'),
                'Baik',
                'Tata Usaha',
                'Lemari ATK',
                '120000',
                'YA',
                '12',
                'Pecah belah / habis pakai (Ready)'
            ]
        ];

        $rowIdx = 2;
        foreach ($sampleData as $row) {
            $colIdx = 1;
            foreach ($row as $val) {
                $cellCoord = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIdx) . $rowIdx;
                $sheet->setCellValue($cellCoord, $val);
                $colIdx++;
            }
            $rowIdx++;
        }

        // Data Validation Dropdown: Kondisi (Column E)
        $valCond = $sheet->getDataValidation('E2:E500');
        $valCond->setType(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::TYPE_LIST);
        $valCond->setErrorStyle(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::STYLE_STOP);
        $valCond->setAllowBlank(false);
        $valCond->setShowDropDown(true);
        $valCond->setShowErrorMessage(true);
        $valCond->setErrorTitle('Kondisi Tidak Valid');
        $valCond->setError('Pilih kondisi aset dari daftar dropdown (Baik, Rusak Ringan, Rusak Berat, Afkir/Scrap).');
        $valCond->setFormula1('"Baik,Rusak Ringan,Rusak Berat,Afkir/Scrap"');

        // Data Validation Dropdown: Habis Pakai / ATK (Column I)
        $valAtk = $sheet->getDataValidation('I2:I500');
        $valAtk->setType(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::TYPE_LIST);
        $valAtk->setErrorStyle(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::STYLE_STOP);
        $valAtk->setAllowBlank(false);
        $valAtk->setShowDropDown(true);
        $valAtk->setShowErrorMessage(true);
        $valAtk->setErrorTitle('Pilihan Tidak Valid');
        $valAtk->setError('Pilih YA atau TIDAK dari daftar dropdown.');
        $valAtk->setFormula1('"YA,TIDAK"');

        foreach (range(1, count($headers)) as $c) {
            $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c);
            $sheet->getColumnDimension($colLetter)->setAutoSize(true);
        }

        if (ob_get_length()) ob_end_clean();
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="Template_Import_Aset_Sarpras.xlsx"');
        header('Cache-Control: max-age=0');

        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }

    // --- IMPORT EXCEL ---
    public function importAssets(): void {
        $access = $this->checkSarprasAccess();
        $targetUnitId = $access['isYayasan'] ? (int)($_POST['unit_id'] ?? $access['unitId']) : $access['unitId'];

        if (empty($_FILES['excel_file']['tmp_name'])) {
            $this->setFlash('danger', 'Silakan pilih berkas Excel (.xlsx / .xls) untuk diimpor.');
            $this->redirect(Auth::baseUrl() . '/sarpras/assets');
            return;
        }

        $categories = Database::fetchAll("SELECT id, name FROM asset_categories");
        $catMap = [];
        foreach ($categories as $c) {
            $catMap[strtolower(trim($c['name']))] = (int)$c['id'];
        }

        $unit = Database::fetch("SELECT code FROM units WHERE id = ?", [$targetUnitId]);
        $uCode = $unit['code'] ?? 'GEN';

        try {
            $spreadsheet = IOFactory::load($_FILES['excel_file']['tmp_name']);
            $sheet = $spreadsheet->getActiveSheet();
            $highestRow = $sheet->getHighestRow();
        } catch (\Throwable $e) {
            $this->setFlash('danger', 'Gagal membaca berkas Excel: ' . $e->getMessage());
            $this->redirect(Auth::baseUrl() . '/sarpras/assets');
            return;
        }

        $imported = 0;
        $skipped = 0;

        for ($row = 2; $row <= $highestRow; $row++) {
            $name = trim((string)$sheet->getCell("B{$row}")->getValue());
            if (empty($name)) continue;

            $assetCode = trim((string)$sheet->getCell("A{$row}")->getValue());
            $catText = strtolower(trim((string)$sheet->getCell("C{$row}")->getValue()));
            $purchaseDate = trim((string)$sheet->getCell("D{$row}")->getValue());
            if (empty($purchaseDate) || !strtotime($purchaseDate)) {
                $purchaseDate = date('Y-m-d');
            }

            $conditionRaw = trim((string)$sheet->getCell("E{$row}")->getValue());
            $validConditions = ['Baik', 'Rusak Ringan', 'Rusak Berat', 'Afkir/Scrap'];
            $condition = '';
            if (!empty($conditionRaw)) {
                foreach ($validConditions as $vc) {
                    if (strcasecmp($vc, $conditionRaw) === 0) {
                        $condition = $vc;
                        break;
                    }
                }
                if (empty($condition)) {
                    $skipped++;
                    $errors[] = "Baris {$row} ({$name}): Kondisi '{$conditionRaw}' tidak valid (wajib dipilih dari dropdown: Baik, Rusak Ringan, Rusak Berat, Afkir/Scrap).";
                    continue;
                }
            } else {
                $condition = 'Baik';
            }

            $holderName = trim((string)$sheet->getCell("F{$row}")->getValue());
            $location = trim((string)$sheet->getCell("G{$row}")->getValue());
            $price = (float)preg_replace('/[^0-9.]/', '', (string)$sheet->getCell("H{$row}")->getValue());
            
            $atkRaw = strtoupper(trim((string)$sheet->getCell("I{$row}")->getValue()));
            if (!empty($atkRaw) && !in_array($atkRaw, ['YA', 'TIDAK', '1', '0', 'TRUE', 'FALSE'], true)) {
                $skipped++;
                $errors[] = "Baris {$row} ({$name}): Kolom Habis Pakai / ATK '{$atkRaw}' tidak valid (wajib YA atau TIDAK dari dropdown).";
                continue;
            }
            $isConsumable = ($atkRaw === 'YA' || $atkRaw === '1' || $atkRaw === 'TRUE') ? 1 : 0;
            
            $qty = max(1, (int)$sheet->getCell("J{$row}")->getValue());
            $notes = trim((string)$sheet->getCell("K{$row}")->getValue());

            // Resolve Category
            $catId = $catMap[$catText] ?? null;
            if (!$catId) {
                // Buat kategori baru bila belum ada
                $cName = !empty($catText) ? ucwords($catText) : 'Lain-lain';
                Database::execute("INSERT INTO asset_categories (name) VALUES (?)", [$cName]);
                $catId = (int)Database::lastInsertId();
                $catMap[$catText] = $catId;
            }

            // Resolve Holder ID
            $holderId = null;
            if (!empty($holderName)) {
                $emp = Database::fetch("SELECT id FROM employees WHERE LOWER(nama) LIKE LOWER(?) OR LOWER(nipy) = LOWER(?) LIMIT 1", ['%' . $holderName . '%', $holderName]);
                if ($emp) {
                    $holderId = (int)$emp['id'];
                }
            }

            // Generate asset code if empty
            if (empty($assetCode)) {
                $year = date('Y', strtotime($purchaseDate));
                $prefix = $isConsumable ? "ATK/{$uCode}/{$year}" : "AST/{$uCode}/{$year}";
                $last = Database::fetch("SELECT id FROM assets ORDER BY id DESC LIMIT 1");
                $nextNum = sprintf("%03d", ($last['id'] ?? 0) + $imported + 1);
                $assetCode = "{$prefix}/{$nextNum}";
            }

            // Check duplicate asset code
            $chk = Database::fetch("SELECT id FROM assets WHERE asset_code = ?", [$assetCode]);
            if ($chk) {
                $assetCode .= '-' . $row . '-' . rand(10, 99);
            }

            $stockStatus = $isConsumable ? 'Ready' : 'Aktif';

            Database::execute(
                "INSERT INTO assets (asset_code, name, category_id, purchase_date, unit_id, condition_status, 
                 user_holder_id, user_holder_name, location, price, is_consumable, stock_status, quantity, 
                 notes, created_by_user_id, status) 
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Aktif')",
                [$assetCode, $name, $catId, $purchaseDate, $targetUnitId, $condition, $holderId, $holderName, $location, $price, $isConsumable, $stockStatus, $qty, $notes, Auth::id()]
            );

            $imported++;
        }

        AuditLog::log('IMPORT_ASSETS_EXCEL', 'assets', null, null, ['imported_count' => $imported]);
        $this->setFlash('success', "Proses import berhasil! {$imported} aset telah dimasukkan ke dalam sistem.");
        $this->redirect(Auth::baseUrl() . '/sarpras/assets');
    }

    // --- EKSPOR DATA ASET KE EXCEL ---
    public function exportAssets(): void {
        $this->ensurePoEnhancementSchema();
        $access = $this->checkSarprasAccess();
        $unitFilter = $access['isYayasan'] ? (isset($_GET['unit_id']) && $_GET['unit_id'] !== '' ? (int)$_GET['unit_id'] : null) : (int)$access['unitId'];
        $assetScopeFilter = trim($_GET['asset_scope'] ?? '');

        $where = ["1=1"];
        $params = [];
        if ($access['activeRole'] === 'deputi_pendidikan') {
            $deputiUnitIds = array_map('intval', DeputiController::getDeputiUnitIds((int)Auth::id()));
            if (empty($deputiUnitIds)) {
                $where[] = "1=0";
            } else {
                $ph = implode(',', array_fill(0, count($deputiUnitIds), '?'));
                $where[] = "a.unit_id IN ({$ph})";
                foreach ($deputiUnitIds as $duid) {
                    $params[] = $duid;
                }
            }
        }
        if ($unitFilter !== null) {
            $where[] = "(a.unit_id = ? OR (a.is_shared = 1 AND FIND_IN_SET(?, a.shared_unit_ids)))";
            $params[] = $unitFilter;
            $params[] = (string)$unitFilter;
        }
        if ($assetScopeFilter === 'unit_only') {
            $where[] = "COALESCE(a.is_shared, 0) = 0";
        } elseif ($assetScopeFilter === 'shared_only') {
            $where[] = "COALESCE(a.is_shared, 0) = 1";
        }

        $whereClause = implode(" AND ", $where);
        $assets = Database::fetchAll(
            "SELECT a.asset_code, a.name, c.name as category_name, a.purchase_date, u.name as unit_name,
                    a.condition_status, COALESCE(e.nama, a.user_holder_name, '-') as holder_name,
                    a.location, a.price, IF(a.is_consumable=1, 'ATK / Pecah Belah', 'Inventaris') as item_type,
                    a.quantity, a.stock_status, a.status
             FROM assets a
             LEFT JOIN asset_categories c ON a.category_id = c.id
             LEFT JOIN units u ON a.unit_id = u.id
             LEFT JOIN employees e ON a.user_holder_id = e.id
             WHERE {$whereClause}
             ORDER BY a.id DESC",
            $params
        );

        $headers = [
            'No Aset',
            'Nama / Merk / Brand',
            'Kategori',
            'Tgl Beli',
            'Unit Sekolah',
            'Kondisi',
            'User / Pemegang',
            'Lokasi',
            'Harga (Rp)',
            'Tipe Barang',
            'Jumlah / Stok',
            'Status Stok',
            'Status Aset'
        ];

        $rows = [];
        foreach ($assets as $a) {
            $rows[] = [
                $a['asset_code'],
                $a['name'],
                $a['category_name'] ?? '-',
                $a['purchase_date'],
                $a['unit_name'],
                $a['condition_status'],
                $a['holder_name'],
                $a['location'] ?? '-',
                $a['price'],
                $a['item_type'],
                $a['quantity'],
                $a['stock_status'],
                $a['status']
            ];
        }

        ExportHelper::excel('Rekap_Inventaris_Aset_' . date('Ymd'), $headers, $rows, 'DAFTAR INVENTARIS & ASET SEKOLAH YAYASAN ISLAM AL KAHFI BATAM');
    }

    // =========================================================================
    // 3. PURCHASE ORDER (PO) / FORMULIR PERMINTAAN BARANG
    // =========================================================================
    public function poIndex(): void {
        $this->ensurePoEnhancementSchema();
        $access = $this->checkSarprasAccess();
        $isYayasan = $access['isYayasan'];
        $userUnitId = $access['unitId'];
        $activeRole = $access['activeRole'];

        $deputiUnitIds = [];
        if ($activeRole === 'deputi_pendidikan') {
            $deputiUnitIds = array_map('intval', DeputiController::getDeputiUnitIds((int)Auth::id()));
        }

        $unitFilter = $isYayasan ? (isset($_GET['unit_id']) && $_GET['unit_id'] !== '' ? (int)$_GET['unit_id'] : null) : $userUnitId;
        if ($activeRole === 'deputi_pendidikan' && $unitFilter !== null && !in_array($unitFilter, $deputiUnitIds, true)) {
            $unitFilter = null;
        }
        $statusFilter = trim($_GET['status'] ?? '');
        $categoryFilter = trim($_GET['po_category'] ?? '');
        $contractorFilter = isset($_GET['filter']) && $_GET['filter'] === 'contractor';

        $where = ["1=1"];
        $params = [];

        if ($activeRole === 'deputi_pendidikan') {
            if (empty($deputiUnitIds)) {
                $where[] = "po.shared_deputi_user_id = ?";
                $params[] = (int)Auth::id();
            } else {
                $ph = implode(',', array_fill(0, count($deputiUnitIds), '?'));
                $where[] = "(po.unit_id IN ({$ph}) OR po.shared_deputi_user_id = ?)";
                foreach ($deputiUnitIds as $duid) {
                    $params[] = $duid;
                }
                $params[] = (int)Auth::id();
            }
        }

        if ($unitFilter !== null) {
            if ($isYayasan) {
                $where[] = "(po.unit_id = ? OR EXISTS (SELECT 1 FROM purchase_order_shared_units posu WHERE posu.po_id = po.id AND posu.unit_id = ?))";
                $params[] = $unitFilter;
                $params[] = $unitFilter;
            } else {
                $where[] = "(po.unit_id = ? OR (po.is_shared_building = 1 AND EXISTS (SELECT 1 FROM purchase_order_shared_units posu WHERE posu.po_id = po.id AND posu.unit_id = ?)))";
                $params[] = $unitFilter;
                $params[] = $unitFilter;
            }
        }
        if (!empty($statusFilter)) {
            $where[] = "po.status = ?";
            $params[] = $statusFilter;
        }
        if (!empty($categoryFilter)) {
            $where[] = "po.po_category = ?";
            $params[] = $categoryFilter;
        }
        if ($contractorFilter) {
            $where[] = "po.needs_contractor = 1";
        }

        $whereClause = implode(" AND ", $where);
        $orders = Database::fetchAll(
            "SELECT po.*, u.name as unit_name, u.code as unit_code,
                    COUNT(poi.id) as total_items,
                    SUM(poi.quantity_ordered) as total_ordered_qty,
                    (SELECT GROUP_CONCAT(u2.code ORDER BY u2.id ASC SEPARATOR ', ')
                     FROM purchase_order_shared_units posu2
                     JOIN units u2 ON posu2.unit_id = u2.id
                     WHERE posu2.po_id = po.id) as shared_unit_codes
             FROM purchase_orders po
             LEFT JOIN units u ON po.unit_id = u.id
             LEFT JOIN purchase_order_items poi ON po.id = poi.po_id
             WHERE {$whereClause}
             GROUP BY po.id
             ORDER BY po.id DESC",
            $params
        );

        if ($activeRole === 'deputi_pendidikan') {
            if (empty($deputiUnitIds)) {
                $units = [];
            } else {
                $ph = implode(',', array_fill(0, count($deputiUnitIds), '?'));
                $units = Database::fetchAll("SELECT * FROM units WHERE id IN ({$ph}) ORDER BY id ASC", $deputiUnitIds);
            }
        } else {
            $units = Database::fetchAll("SELECT * FROM units ORDER BY id ASC");
        }

        $this->view('sarpras/po_index', [
            'pageTitle'      => 'Formulir Permintaan Barang (Purchase Order)',
            'orders'         => $orders,
            'units'          => $units,
            'access'         => $access,
            'selectedUnit'   => $unitFilter,
            'statusFilter'   => $statusFilter,
            'categoryFilter' => $categoryFilter
        ]);
    }

    public function poCreate(): void {
        $this->ensurePoEnhancementSchema();
        $access = $this->checkSarprasAccess();
        if (!in_array($access['activeRole'], ['sarpras', 'operator_yayasan'], true)) {
            $this->setFlash('danger', 'Akses ditolak: Hanya Sarpras Unit atau Operator Yayasan yang dapat membuat Formulir PO.');
            $this->redirect(Auth::baseUrl() . '/sarpras/po');
            return;
        }
        $unitId = $access['unitId'];
        $unit = Database::fetch("SELECT * FROM units WHERE id = ?", [$unitId]);
        if (!$unit && !empty($access['isYayasan'])) {
            $unit = Database::fetch("SELECT * FROM units ORDER BY id ASC LIMIT 1");
            $unitId = (int)($unit['id'] ?? 2);
        }
        $units = Database::fetchAll("SELECT * FROM units ORDER BY id ASC");
        $categories = Database::fetchAll("SELECT * FROM asset_categories ORDER BY name ASC");

        // Prepare locations, sub-units, assets, RAPBS items, and photo gallery per unit
        $taId = (int)Auth::academicYearId();
        $assetsByUnit = [];
        $locationsByUnit = [];
        $subUnitsByUnit = [];
        $rapbsByUnit = [];
        $galleryByUnit = [];

        foreach ($units as $u) {
            $uid = (int)$u['id'];
            $uCode = $u['code'] ?? 'AIS';
            $uName = $u['name'] ?? 'Unit Sekolah';

            $galleryByUnit[$uid] = Database::fetchAll(
                "SELECT id, label, file_path, created_at
                 FROM po_photo_gallery
                 WHERE unit_id = ?
                 ORDER BY id DESC",
                [$uid]
            );

            $rapbsRows = Database::fetchAll(
                "SELECT ri.id, ri.pos_code, ri.keterangan, ri.plan_amount, ri.real_amount,
                        (ri.plan_amount - ri.real_amount) as remaining_amount,
                        rh.status as header_status
                 FROM rapbs_items ri
                 JOIN rapbs_headers rh ON ri.header_id = rh.id
                 WHERE rh.unit_id = ? AND rh.academic_year_id = ?
                 ORDER BY ri.pos_code ASC, ri.id ASC",
                [$uid, $taId]
            );
            $rapbsByUnit[$uid] = $rapbsRows;

            // Assets of this unit with total active stock
            $assets = Database::fetchAll(
                "SELECT a.id, a.name, a.category_id, 
                        COALESCE(c.name, 'Umum') as category_name,
                        COALESCE(a.location, '') as location,
                        SUM(a.quantity) as total_stock,
                        MAX(a.is_consumable) as is_consumable
                 FROM assets a
                 LEFT JOIN asset_categories c ON a.category_id = c.id
                 WHERE a.unit_id = ? AND a.status = 'Aktif'
                 GROUP BY a.name, a.category_id
                 ORDER BY a.name ASC",
                [$uid]
            );
            $assetsByUnit[$uid] = $assets;

            // Locations for this unit
            $dbLocs = Database::fetchAll(
                "SELECT DISTINCT location FROM assets WHERE unit_id = ? AND location IS NOT NULL AND TRIM(location) != ''",
                [$uid]
            );
            $classes = Database::fetchAll(
                "SELECT name FROM classes WHERE unit_id = ? ORDER BY name ASC",
                [$uid]
            );

            $locList = [
                $uName,
                "Kantor Guru {$uCode}",
                "Ruang TU {$uCode}",
                "Ruang Kepala Sekolah {$uCode}",
                "Gudang Sarpras {$uCode}",
                "Laboratorium {$uCode}",
                "Perpustakaan {$uCode}"
            ];
            foreach ($dbLocs as $dl) {
                $val = trim($dl['location'] ?? '');
                if (!empty($val)) $locList[] = $val;
            }
            foreach ($classes as $cl) {
                $val = trim($cl['name'] ?? '');
                if (!empty($val)) $locList[] = $val;
            }
            $locationsByUnit[$uid] = array_values(array_unique(array_filter($locList)));

            // Sub Units / Beban for this unit
            $subUnitsByUnit[$uid] = [
                "{$uCode} AIS (Utama)",
                "Tata Usaha / Keuangan {$uCode}",
                "Kurikulum {$uCode}",
                "Kesiswaan {$uCode}",
                "Tahfidz & Diniyah {$uCode}",
                "Sarana & Prasarana {$uCode}",
                "Kebersihan / CS {$uCode}",
                "Keamanan / Security {$uCode}",
                "SPMB / Panitia {$uCode}"
            ];
        }

        // Generate suggested PO Number: REQ/{UNIT}/MONTHYEAR/{SEQ}
        $uCode = $unit['code'] ?? 'AIS';
        $monthIndo = [
            'January' => 'JANUARI', 'February' => 'FEBRUARI', 'March' => 'MARET',
            'April' => 'APRIL', 'May' => 'MEI', 'June' => 'JUNI',
            'July' => 'JULI', 'August' => 'AGUSTUS', 'September' => 'SEPTEMBER',
            'October' => 'OKTOBER', 'November' => 'NOVEMBER', 'December' => 'DESEMBER'
        ];
        $mName = $monthIndo[date('F')] ?? strtoupper(date('F'));
        $myText = $mName . date('Y');
        $suggestedRef = "REQ/{$uCode}/{$myText}";

        $sameDeputiByUnit = [];
        foreach ($units as $u) {
            $uid = (int)$u['id'];
            $sameDeputiByUnit[$uid] = $this->getSameDeputiUnits($uid);
        }

        $this->view('sarpras/po_create', [
            'pageTitle'        => 'Buat Formulir Permintaan Barang (PO)',
            'unit'             => $unit,
            'units'            => $units,
            'categories'       => $categories,
            'suggestedRef'     => $suggestedRef,
            'access'           => $access,
            'assetsByUnit'     => $assetsByUnit,
            'locationsByUnit'  => $locationsByUnit,
            'subUnitsByUnit'   => $subUnitsByUnit,
            'rapbsByUnit'      => $rapbsByUnit,
            'galleryByUnit'    => $galleryByUnit,
            'sameDeputiByUnit' => $sameDeputiByUnit
        ]);
    }

    public function poDownloadExcelTemplate(): void {
        $this->ensurePoEnhancementSchema();
        $access = $this->checkSarprasAccess();
        if (!in_array($access['activeRole'], ['sarpras', 'operator_yayasan'], true)) {
            $this->setFlash('danger', 'Akses ditolak.');
            $this->redirect(Auth::baseUrl() . '/sarpras/po');
            return;
        }
        $unitId = $access['isYayasan'] ? (int)($_GET['unit_id'] ?? $access['unitId']) : (int)$access['unitId'];
        $unit = Database::fetch("SELECT * FROM units WHERE id = ?", [$unitId]);
        $uCode = $unit['code'] ?? 'AIS';
        $uName = $unit['name'] ?? 'Unit Sekolah';
        $taId = (int)Auth::academicYearId();

        $rapbsRows = Database::fetchAll(
            "SELECT ri.id, ri.pos_code, ri.keterangan, (ri.plan_amount - ri.real_amount) as remaining_amount, rh.status as header_status
             FROM rapbs_items ri
             JOIN rapbs_headers rh ON ri.header_id = rh.id
             WHERE rh.unit_id = ? AND rh.academic_year_id = ?
             ORDER BY ri.pos_code ASC, ri.id ASC",
            [$unitId, $taId]
        );
        $categories = Database::fetchAll("SELECT name FROM asset_categories ORDER BY name ASC");

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Form_PO');

        $sheet->setCellValue('A1', 'FORMULIR IMPORT PURCHASE ORDER (PO) - ' . strtoupper($uName));
        $sheet->mergeCells('A1:M1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $sheet->getStyle('A1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF0F766E');
        $sheet->getStyle('A1')->getFont()->getColor()->setARGB('FFFFFFFF');

        $headerMeta = [
            ['Kategori Dokumen (Perawatan / Pengadaan Baru) *', 'Perawatan'],
            ['Tanggal Pengajuan (YYYY-MM-DD) *', date('Y-m-d')],
            ['Tanggal Delivery (YYYY-MM-DD) *', date('Y-m-d', strtotime('+7 days'))],
            ['Lokasi Delivery *', $uName],
            ['Alasan Permintaan *', 'Kebutuhan operasional pembelajaran dan sarpras unit'],
            ['Butuh Kontraktor (YA / TIDAK)', 'TIDAK'],
            ['Catatan Khusus *', 'Mohon diproses sesuai spesifikasi pada daftar item'],
        ];
        $r = 2;
        foreach ($headerMeta as $hm) {
            $sheet->setCellValue("A{$r}", $hm[0]);
            $sheet->setCellValue("B{$r}", $hm[1]);
            $sheet->getStyle("A{$r}")->getFont()->setBold(true);
            $sheet->getStyle("A{$r}:B{$r}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
            $r++;
        }
        $sheet->setCellValue('A9', 'Catatan: Foto referensi barang tetap diupload manual atau dipilih dari Galeri Unit setelah data Excel diverifikasi di web.');
        $sheet->mergeCells('A9:M9');
        $sheet->getStyle('A9')->getFont()->setItalic(true)->getColor()->setARGB('FF92400E');

        $cols = [
            'No',
            'Deskripsi Item *',
            'Size / Spesifikasi *',
            'RAPBS (YA / TIDAK) *',
            'Pos RAPBS (Isi Kode/Keterangan bila YA)',
            'Satuan *',
            'Posisi Stok *',
            'ORDER *',
            'Estimasi Harga Satuan (Rp) *',
            'Waktu Pengadaan (YYYY-MM-DD) *',
            'Beban / Sub Unit *',
            'Kategori Aset *',
            'ATK / Habis Pakai (YA / TIDAK)'
        ];
        $colIdx = 1;
        foreach ($cols as $cTitle) {
            $cell = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIdx) . '11';
            $sheet->setCellValue($cell, $cTitle);
            $sheet->getStyle($cell)->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
            $sheet->getStyle($cell)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF1E3A8A');
            $sheet->getStyle($cell)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setWrapText(true);
            $colIdx++;
        }

        $samplePos = !empty($rapbsRows) ? ($rapbsRows[0]['pos_code'] . ' - ' . $rapbsRows[0]['keterangan']) : '501';
        $sampleCat = !empty($categories) ? $categories[0]['name'] : 'Elektronik';
        $sampleRow = [
            1,
            'Proyektor LCD Kelas',
            '3600 Lumens HDMI VGA',
            'YA',
            $samplePos,
            'unit',
            0,
            1,
            4500000,
            date('Y-m-d', strtotime('+14 days')),
            "{$uCode} AIS (Utama)",
            $sampleCat,
            'TIDAK'
        ];
        $colIdx = 1;
        foreach ($sampleRow as $val) {
            $cell = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIdx) . '12';
            $sheet->setCellValue($cell, $val);
            $sheet->getStyle($cell)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
            $colIdx++;
        }

        foreach (range('A', 'M') as $colLetter) {
            $sheet->getColumnDimension($colLetter)->setAutoSize(true);
        }
        $sheet->getColumnDimension('A')->setAutoSize(false)->setWidth(46);

        // Sheet 2: Referensi Unit
        $refSheet = $spreadsheet->createSheet();
        $refSheet->setTitle('Referensi_Unit');
        $refSheet->setCellValue('A1', 'DAFTAR POS RAPBS UNIT (' . $uName . ')');
        $refSheet->getStyle('A1')->getFont()->setBold(true);
        $refSheet->setCellValue('A2', 'ID');
        $refSheet->setCellValue('B2', 'Kode Pos');
        $refSheet->setCellValue('C2', 'Keterangan Item RAPBS');
        $refSheet->setCellValue('D2', 'Sisa Anggaran (Rp)');
        $refSheet->setCellValue('E2', 'Status RAPBS');
        $refSheet->getStyle('A2:E2')->getFont()->setBold(true);
        $rr = 3;
        foreach ($rapbsRows as $rp) {
            $refSheet->setCellValue("A{$rr}", (int)$rp['id']);
            $refSheet->setCellValue("B{$rr}", $rp['pos_code']);
            $refSheet->setCellValue("C{$rr}", $rp['keterangan']);
            $refSheet->setCellValue("D{$rr}", max(0, (float)$rp['remaining_amount']));
            $refSheet->setCellValue("E{$rr}", $rp['header_status']);
            $rr++;
        }

        $refSheet->setCellValue('G1', 'KATEGORI ASET TERDAFTAR');
        $refSheet->getStyle('G1')->getFont()->setBold(true);
        $cr = 2;
        foreach ($categories as $cat) {
            $refSheet->setCellValue("G{$cr}", $cat['name']);
            $cr++;
        }
        foreach (['A', 'B', 'C', 'D', 'E', 'G'] as $colLetter) {
            $refSheet->getColumnDimension($colLetter)->setAutoSize(true);
        }

        $spreadsheet->setActiveSheetIndex(0);
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="Template_PO_Sarpras_' . preg_replace('/[^A-Za-z0-9_-]/', '_', $uCode) . '.xlsx"');
        header('Cache-Control: max-age=0');
        $writer = IOFactory::createWriter($spreadsheet, 'Xlsx');
        $writer->save('php://output');
        exit;
    }

    public function poParseExcel(): void {
        $this->ensurePoEnhancementSchema();
        $access = $this->checkSarprasAccess();
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/json; charset=utf-8');

        if (!in_array($access['activeRole'], ['sarpras', 'operator_yayasan'], true)) {
            echo json_encode(['success' => false, 'message' => 'Akses ditolak.']);
            exit;
        }

        if (empty($_FILES['excel_file']['tmp_name']) || ($_FILES['excel_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            echo json_encode(['success' => false, 'message' => 'File Excel belum dipilih atau gagal diunggah.']);
            exit;
        }

        $unitId = $access['isYayasan'] ? (int)($_POST['unit_id'] ?? $access['unitId']) : (int)$access['unitId'];
        $taId = (int)Auth::academicYearId();

        $normalizeDate = static function ($raw): string {
            if ($raw === null || $raw === '') {
                return '';
            }
            if (is_numeric($raw)) {
                try {
                    $dt = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float)$raw);
                    return $dt->format('Y-m-d');
                } catch (\Throwable $e) {
                    return '';
                }
            }
            $str = trim((string)$raw);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $str)) {
                return $str;
            }
            $ts = strtotime(str_replace('/', '-', $str));
            return $ts ? date('Y-m-d', $ts) : '';
        };

        try {
            $spreadsheet = IOFactory::load($_FILES['excel_file']['tmp_name']);
            $sheet = $spreadsheet->getSheetByName('Form_PO') ?: $spreadsheet->getActiveSheet();

            $rawCategory = trim((string)$sheet->getCell('B2')->getCalculatedValue());
            if (stripos($rawCategory, 'Pengadaan') !== false || stripos($rawCategory, 'Peremajaan') !== false) {
                $poCategory = 'Pengadaan Baru';
            } else {
                $poCategory = 'Perawatan';
            }
            $requestDate = $normalizeDate($sheet->getCell('B3')->getCalculatedValue()) ?: date('Y-m-d');
            $deliveryDate = $normalizeDate($sheet->getCell('B4')->getCalculatedValue()) ?: date('Y-m-d', strtotime('+7 days'));
            $deliveryLocation = trim((string)$sheet->getCell('B5')->getCalculatedValue());
            $reason = trim((string)$sheet->getCell('B6')->getCalculatedValue());
            $contractorRaw = strtoupper(trim((string)$sheet->getCell('B7')->getCalculatedValue()));
            $needsContractor = in_array($contractorRaw, ['YA', 'Y', '1', 'YES', 'TRUE'], true) ? 1 : 0;
            $specialNotes = trim((string)$sheet->getCell('B8')->getCalculatedValue());

            $rapbsRows = Database::fetchAll(
                "SELECT ri.id, ri.pos_code, ri.keterangan, (ri.plan_amount - ri.real_amount) as remaining_amount
                 FROM rapbs_items ri
                 JOIN rapbs_headers rh ON ri.header_id = rh.id
                 WHERE rh.unit_id = ? AND rh.academic_year_id = ?
                 ORDER BY ri.pos_code ASC, ri.id ASC",
                [$unitId, $taId]
            );
            $categories = Database::fetchAll("SELECT id, name FROM asset_categories ORDER BY name ASC");

            $items = [];
            $highestRow = $sheet->getHighestDataRow();
            $grandTotal = 0.0;
            $rapbsRequested = [];
            $validCount = 0;
            $warningCount = 0;

            for ($r = 12; $r <= $highestRow; $r++) {
                $desc = trim((string)$sheet->getCell("B{$r}")->getCalculatedValue());
                $specs = trim((string)$sheet->getCell("C{$r}")->getCalculatedValue());
                if ($desc === '' && $specs === '') {
                    continue;
                }

                $rapbsRaw = strtoupper(trim((string)$sheet->getCell("D{$r}")->getCalculatedValue()));
                $rapbsMode = ($rapbsRaw === 'TIDAK') ? 'TIDAK' : 'YA';
                $rapbsQuery = trim((string)$sheet->getCell("E{$r}")->getCalculatedValue());
                $uom = trim((string)$sheet->getCell("F{$r}")->getCalculatedValue()) ?: 'unit';
                $stockPos = max(0, (int)$sheet->getCell("G{$r}")->getCalculatedValue());
                $qty = max(1, (int)$sheet->getCell("H{$r}")->getCalculatedValue());
                $estPriceRaw = (string)$sheet->getCell("I{$r}")->getCalculatedValue();
                $estPrice = (float)preg_replace('/[^0-9.]/', '', $estPriceRaw);
                $procTime = $normalizeDate($sheet->getCell("J{$r}")->getCalculatedValue()) ?: date('Y-m-d', strtotime('+14 days'));
                $costBurden = trim((string)$sheet->getCell("K{$r}")->getCalculatedValue());
                $catQuery = trim((string)$sheet->getCell("L{$r}")->getCalculatedValue());
                $consRaw = strtoupper(trim((string)$sheet->getCell("M{$r}")->getCalculatedValue()));
                $isConsumable = in_array($consRaw, ['YA', 'Y', '1', 'YES', 'TRUE'], true) ? 1 : 0;

                // Cocokkan kategori aset
                $matchedCatId = '';
                $matchedCatName = '';
                foreach ($categories as $cat) {
                    if (strcasecmp($cat['name'], $catQuery) === 0 || ($catQuery !== '' && stripos($cat['name'], $catQuery) !== false)) {
                        $matchedCatId = (int)$cat['id'];
                        $matchedCatName = $cat['name'];
                        break;
                    }
                }

                // Cocokkan Pos/Item RAPBS
                $matchedRapbsId = '';
                $matchedRapbsLabel = '';
                if ($rapbsMode === 'YA') {
                    foreach ($rapbsRows as $rp) {
                        $fullLabel = $rp['pos_code'] . ' - ' . $rp['keterangan'];
                        if (
                            ($rapbsQuery !== '' && (string)$rp['id'] === $rapbsQuery) ||
                            ($rapbsQuery !== '' && stripos($fullLabel, $rapbsQuery) !== false) ||
                            ($rapbsQuery !== '' && stripos($rp['keterangan'], $rapbsQuery) !== false) ||
                            ($rapbsQuery !== '' && trim($rp['pos_code']) === trim($rapbsQuery))
                        ) {
                            $matchedRapbsId = (int)$rp['id'];
                            $matchedRapbsLabel = "[Pos {$rp['pos_code']}] {$rp['keterangan']}";
                            if (!isset($rapbsRequested[$matchedRapbsId])) {
                                $rapbsRequested[$matchedRapbsId] = [
                                    'pos' => $rp['pos_code'],
                                    'ket' => $rp['keterangan'],
                                    'rem' => max(0, (float)$rp['remaining_amount']),
                                    'req' => 0.0
                                ];
                            }
                            $rapbsRequested[$matchedRapbsId]['req'] += ($qty * $estPrice);
                            break;
                        }
                    }
                }

                $issues = [];
                if ($desc === '') $issues[] = 'Deskripsi kosong';
                if ($specs === '') $issues[] = 'Spesifikasi kosong';
                if ($estPrice <= 0) $issues[] = 'Estimasi harga harus > 0';
                if ($rapbsMode === 'YA' && $matchedRapbsId === '') $issues[] = 'Pos RAPBS belum cocok (pilih manual di form)';
                if ($matchedCatId === '') $issues[] = 'Kategori aset belum cocok (pilih manual di form)';
                if ($costBurden === '') $issues[] = 'Beban/Sub Unit kosong';

                if (empty($issues)) {
                    $validCount++;
                } else {
                    $warningCount++;
                }

                $subTotal = $qty * $estPrice;
                $grandTotal += $subTotal;

                $items[] = [
                    'row_excel'        => $r,
                    'description'      => $desc,
                    'specs'            => $specs,
                    'rapbs'            => $rapbsMode,
                    'rapbs_item_id'    => $matchedRapbsId,
                    'rapbs_label'      => $matchedRapbsLabel ?: ($rapbsMode === 'TIDAK' ? 'Non-RAPBS (Deputi -> Dir. Pendidikan)' : 'Belum cocok'),
                    'unit_of_measure'  => $uom,
                    'stock_position'   => $stockPos,
                    'quantity_ordered' => $qty,
                    'estimated_unit_price' => $estPrice,
                    'subtotal'         => $subTotal,
                    'procurement_time' => $procTime,
                    'cost_burden_unit' => $costBurden,
                    'category_id'      => $matchedCatId,
                    'category_name'    => $matchedCatName ?: $catQuery,
                    'is_consumable'    => $isConsumable,
                    'issues'           => $issues
                ];
            }

            if (empty($items)) {
                echo json_encode(['success' => false, 'message' => 'Tidak ada baris item barang yang ditemukan mulai baris 12 pada sheet Form_PO.']);
                exit;
            }

            $overBudgetWarnings = [];
            foreach ($rapbsRequested as $rrData) {
                if ($rrData['req'] > $rrData['rem'] + 0.01) {
                    $overBudgetWarnings[] = "Pos {$rrData['pos']} ({$rrData['ket']}): total Rp "
                        . number_format($rrData['req'], 0, ',', '.')
                        . " melebihi sisa RAPBS Rp " . number_format($rrData['rem'], 0, ',', '.');
                }
            }

            echo json_encode([
                'success' => true,
                'header'  => [
                    'po_category'       => $poCategory,
                    'request_date'      => $requestDate,
                    'delivery_date'     => $deliveryDate,
                    'delivery_location' => $deliveryLocation,
                    'reason'            => $reason,
                    'needs_contractor'  => $needsContractor,
                    'special_notes'     => $specialNotes,
                ],
                'items'   => $items,
                'summary' => [
                    'total_items'          => count($items),
                    'valid_count'          => $validCount,
                    'warning_count'        => $warningCount,
                    'grand_total'          => $grandTotal,
                    'over_budget_warnings' => $overBudgetWarnings
                ]
            ], JSON_UNESCAPED_UNICODE);
            exit;
        } catch (\Throwable $e) {
            echo json_encode(['success' => false, 'message' => 'Gagal membaca file Excel: ' . $e->getMessage()]);
            exit;
        }
    }

    public function poSave(): void {
        $this->ensurePoEnhancementSchema();
        $access = $this->checkSarprasAccess();
        if (!in_array($access['activeRole'], ['sarpras', 'operator_yayasan'], true)) {
            $this->setFlash('danger', 'Akses ditolak: Hanya Sarpras Unit atau Operator Yayasan yang dapat menyimpan Formulir PO.');
            $this->redirect(Auth::baseUrl() . '/sarpras/po');
            return;
        }
        $unitId = $access['isYayasan'] ? (int)($_POST['unit_id'] ?? $access['unitId']) : $access['unitId'];
        
        $poNumber = trim($_POST['po_number'] ?? '');
        $requestDate = trim($_POST['request_date'] ?? '');
        $poCategory = trim($_POST['po_category'] ?? '');
        $reason = trim($_POST['reason'] ?? '');
        $procurementDivision = trim($_POST['procurement_division'] ?? 'Divisi Pengadaan Barang');
        $deliveryDate = trim($_POST['delivery_date'] ?? '');
        $deliveryLocation = trim($_POST['delivery_location'] ?? '');
        if ($deliveryLocation === '__CUSTOM__') {
            $deliveryLocation = trim($_POST['custom_delivery_location'] ?? '');
        }
        $specialNotes = trim($_POST['special_notes'] ?? '');
        $needsContractor = !empty($_POST['needs_contractor']) ? 1 : 0;
        $isSharedBuilding = !empty($_POST['is_shared_building']) ? 1 : 0;
        $sharedUnitIdsRaw = $_POST['shared_unit_ids'] ?? [];
        if (!is_array($sharedUnitIdsRaw)) {
            $sharedUnitIdsRaw = [];
        }
        $sharedUnitIds = array_values(array_unique(array_filter(array_map('intval', $sharedUnitIdsRaw))));
        $sharedDeputiUserId = null;

        if ($isSharedBuilding === 1) {
            if (!in_array($unitId, $sharedUnitIds, true)) {
                array_unshift($sharedUnitIds, $unitId);
            }
            if (count($sharedUnitIds) < 2) {
                $this->setFlash('danger', 'PO Gedung Bersama (Multi-Unit) wajib memilih minimal 2 unit sekolah terdampak.');
                $this->redirect(Auth::baseUrl() . '/sarpras/po/create');
                return;
            }
            $deputiInfo = $this->getSameDeputiUnits($unitId);
            $sharedDeputiUserId = $deputiInfo['deputi_user_id'] ?? null;
            $allowedDeputiUnitIds = array_map(fn($u) => (int)$u['id'], $deputiInfo['units'] ?? []);
            foreach ($sharedUnitIds as $suid) {
                if (!in_array($suid, $allowedDeputiUnitIds, true)) {
                    $this->setFlash('danger', 'PO Gedung Bersama hanya diperbolehkan untuk unit-unit yang berada di bawah Deputi Pendidikan yang sama.');
                    $this->redirect(Auth::baseUrl() . '/sarpras/po/create');
                    return;
                }
            }
        }

        if (
            empty($poNumber) ||
            empty($requestDate) ||
            !in_array($poCategory, ['Perawatan', 'Pengadaan Baru'], true) ||
            empty($reason) ||
            empty($procurementDivision) ||
            empty($deliveryDate) ||
            empty($deliveryLocation) ||
            empty($specialNotes)
        ) {
            $this->setFlash('danger', 'Seluruh isian formulir PO wajib diisi lengkap oleh Sarpras (termasuk Kategori Dokumen Perawatan/Pengadaan Baru, Tanggal Delivery, Lokasi Delivery, Alasan, dan Catatan Khusus).');
            $this->redirect(Auth::baseUrl() . '/sarpras/po/create');
            return;
        }

        // Validasi seluruh item barang sebelum insert ke database
        $descriptions = $_POST['description'] ?? [];
        $specs = $_POST['specs'] ?? [];
        $rapbs = $_POST['rapbs'] ?? [];
        $rapbsItemIds = $_POST['rapbs_item_id'] ?? [];
        $uom = $_POST['unit_of_measure'] ?? [];
        $stockPos = $_POST['stock_position'] ?? [];
        $qtyOrder = $_POST['quantity_ordered'] ?? [];
        $estUnitPrices = $_POST['estimated_unit_price'] ?? [];
        $procTime = $_POST['procurement_time'] ?? [];
        $costBurden = $_POST['cost_burden_unit'] ?? [];
        $isConsumables = $_POST['is_consumable'] ?? [];
        $catIds = $_POST['item_category_id'] ?? [];
        $galleryPhotoPaths = $_POST['gallery_photo_path'] ?? [];

        if (empty($descriptions) || !is_array($descriptions)) {
            $this->setFlash('danger', 'Minimal harus ada 1 item barang yang diminta pada Formulir PO.');
            $this->redirect(Auth::baseUrl() . '/sarpras/po/create');
            return;
        }

        $taId = (int)Auth::academicYearId();
        $validatedItems = [];
        $rapbsRequestedTotals = [];
        $hasNonRapbs = 0;
        $estimatedGrandTotal = 0.0;
        $rowNumber = 1;
        foreach ($descriptions as $i => $descRaw) {
            $desc = trim((string)$descRaw);
            $specVal = trim((string)($specs[$i] ?? ''));
            $rapbsVal = trim((string)($rapbs[$i] ?? ''));
            $rapbsItemIdVal = (int)($rapbsItemIds[$i] ?? 0);
            $uomVal = trim((string)($uom[$i] ?? ''));
            $stockRaw = $stockPos[$i] ?? '';
            $qtyVal = (int)($qtyOrder[$i] ?? 0);
            $estPriceRaw = $estUnitPrices[$i] ?? '';
            $estPriceVal = is_numeric($estPriceRaw) ? (float)$estPriceRaw : 0.0;
            $procTimeVal = trim((string)($procTime[$i] ?? ''));
            $costBurdenVal = trim((string)($costBurden[$i] ?? ''));
            if ($costBurdenVal === '__CUSTOM__') {
                $costBurdenVal = trim((string)($_POST['custom_cost_burden'][$i] ?? ''));
            }
            $catIdVal = (int)($catIds[$i] ?? 0);
            $isConsVal = !empty($isConsumables[$i]) ? 1 : 0;

            $hasUploadedPhoto = !empty($_FILES['item_photo']['name'][$i]) && ($_FILES['item_photo']['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK;
            $selectedGalleryPath = trim((string)($galleryPhotoPaths[$i] ?? ''));
            $hasGalleryPhoto = false;
            if (!$hasUploadedPhoto && $selectedGalleryPath !== '') {
                $galRow = Database::fetch(
                    "SELECT id, file_path FROM po_photo_gallery WHERE unit_id = ? AND file_path = ? LIMIT 1",
                    [$unitId, $selectedGalleryPath]
                );
                if ($galRow) {
                    $hasGalleryPhoto = true;
                    $selectedGalleryPath = $galRow['file_path'];
                } else {
                    $selectedGalleryPath = '';
                }
            }

            if (
                $desc === '' ||
                $specVal === '' ||
                !in_array($rapbsVal, ['YA', 'TIDAK'], true) ||
                $uomVal === '' ||
                $stockRaw === '' || !is_numeric($stockRaw) || (int)$stockRaw < 0 ||
                $qtyVal < 1 ||
                $estPriceVal <= 0 ||
                !preg_match('/^\d{4}-\d{2}-\d{2}$/', $procTimeVal) ||
                $costBurdenVal === '' ||
                $catIdVal <= 0 ||
                (!$hasUploadedPhoto && !$hasGalleryPhoto)
            ) {
                $this->setFlash('danger', "Semua kolom pada baris item ke-{$rowNumber} wajib diisi lengkap (termasuk Estimasi Anggaran > 0, Pos RAPBS bila YA, Tanggal Waktu Pengadaan, Kategori Aset, dan Foto Referensi dari upload atau Galeri Unit).");
                $this->redirect(Auth::baseUrl() . '/sarpras/po/create');
                return;
            }

            $estTotal = $qtyVal * $estPriceVal;
            $estimatedGrandTotal += $estTotal;
            $rapbsPosCode = null;
            $itemSharedSplits = [];

            if ($rapbsVal === 'YA') {
                if ($isSharedBuilding === 1) {
                    $sharedMapInput = $_POST['shared_rapbs_item_id'][$i] ?? [];
                    $shares = $this->calculateEqualShares($estTotal, $sharedUnitIds);
                    $posCodesSummary = [];
                    foreach ($sharedUnitIds as $suid) {
                        $sRapbsId = (int)($sharedMapInput[$suid] ?? 0);
                        if ($sRapbsId <= 0) {
                            $this->setFlash('danger', "Baris item ke-{$rowNumber} (PO Gedung Bersama): wajib memilih Pos/Item RAPBS untuk setiap unit terdampak.");
                            $this->redirect(Auth::baseUrl() . '/sarpras/po/create');
                            return;
                        }
                        $rapbsRow = Database::fetch(
                            "SELECT ri.id, ri.pos_code, ri.keterangan, ri.plan_amount, ri.real_amount, u.code as unit_code, u.name as unit_name
                             FROM rapbs_items ri
                             JOIN rapbs_headers rh ON ri.header_id = rh.id
                             JOIN units u ON rh.unit_id = u.id
                             WHERE ri.id = ? AND rh.unit_id = ? AND rh.academic_year_id = ?",
                            [$sRapbsId, $suid, $taId]
                        );
                        if (!$rapbsRow) {
                            $this->setFlash('danger', "Baris item ke-{$rowNumber}: Pos/Item RAPBS salah satu unit tidak valid untuk tahun ajaran aktif.");
                            $this->redirect(Auth::baseUrl() . '/sarpras/po/create');
                            return;
                        }
                        $shareAmt = (float)($shares[$suid] ?? 0);
                        $posCodesSummary[] = $rapbsRow['unit_code'] . ':' . $rapbsRow['pos_code'];
                        if ($suid === $unitId) {
                            $rapbsItemIdVal = $sRapbsId;
                            $rapbsPosCode = $rapbsRow['pos_code'];
                        }
                        $itemSharedSplits[] = [
                            'unit_id'         => $suid,
                            'rapbs_item_id'   => $sRapbsId,
                            'rapbs_pos_code'  => $rapbsRow['pos_code'],
                            'estimated_share' => $shareAmt,
                        ];
                        if (!isset($rapbsRequestedTotals[$sRapbsId])) {
                            $rapbsRequestedTotals[$sRapbsId] = [
                                'row'       => $rapbsRow,
                                'requested' => 0.0,
                            ];
                        }
                        $rapbsRequestedTotals[$sRapbsId]['requested'] += $shareAmt;
                    }
                    if ($rapbsPosCode === null && !empty($itemSharedSplits)) {
                        $rapbsPosCode = $itemSharedSplits[0]['rapbs_pos_code'];
                    }
                } else {
                    if ($rapbsItemIdVal <= 0) {
                        $this->setFlash('danger', "Baris item ke-{$rowNumber} bertanda RAPBS = YA: wajib memilih Pos/Item RAPBS unit.");
                        $this->redirect(Auth::baseUrl() . '/sarpras/po/create');
                        return;
                    }
                    $rapbsRow = Database::fetch(
                        "SELECT ri.id, ri.pos_code, ri.keterangan, ri.plan_amount, ri.real_amount, u.code as unit_code, u.name as unit_name
                         FROM rapbs_items ri
                         JOIN rapbs_headers rh ON ri.header_id = rh.id
                         JOIN units u ON rh.unit_id = u.id
                         WHERE ri.id = ? AND rh.unit_id = ? AND rh.academic_year_id = ?",
                        [$rapbsItemIdVal, $unitId, $taId]
                    );
                    if (!$rapbsRow) {
                        $this->setFlash('danger', "Baris item ke-{$rowNumber}: Pos/Item RAPBS yang dipilih tidak valid untuk unit & tahun ajaran aktif.");
                        $this->redirect(Auth::baseUrl() . '/sarpras/po/create');
                        return;
                    }
                    $rapbsPosCode = $rapbsRow['pos_code'];
                    if (!isset($rapbsRequestedTotals[$rapbsItemIdVal])) {
                        $rapbsRequestedTotals[$rapbsItemIdVal] = [
                            'row'       => $rapbsRow,
                            'requested' => 0.0,
                        ];
                    }
                    $rapbsRequestedTotals[$rapbsItemIdVal]['requested'] += $estTotal;
                }
            } else {
                $hasNonRapbs = 1;
                $rapbsItemIdVal = null;
            }

            $validatedItems[] = [
                'orig_index'            => $i,
                'item_no'               => $rowNumber,
                'description'           => $desc,
                'specs'                 => $specVal,
                'rapbs'                 => $rapbsVal,
                'rapbs_item_id'         => $rapbsItemIdVal,
                'rapbs_pos_code'        => $rapbsPosCode,
                'unit_of_measure'       => $uomVal,
                'stock_position'        => (int)$stockRaw,
                'quantity_ordered'      => $qtyVal,
                'estimated_unit_price'  => $estPriceVal,
                'estimated_total_price' => $estTotal,
                'procurement_time'      => $procTimeVal,
                'cost_burden_unit'      => $costBurdenVal,
                'is_consumable'         => $isConsVal,
                'category_id'           => $catIdVal,
                'gallery_photo_path'    => $selectedGalleryPath,
                'shared_splits'         => $itemSharedSplits,
            ];
            $rowNumber++;
        }

        // Validasi Over-Budget RAPBS sebelum menyimpan PO
        foreach ($rapbsRequestedTotals as $rData) {
            $rRow = $rData['row'];
            $remaining = (float)$rRow['plan_amount'] - (float)$rRow['real_amount'];
            $reqTotal = (float)$rData['requested'];
            if ($reqTotal > $remaining + 0.01) {
                $uLabel = !empty($rRow['unit_code']) ? " ({$rRow['unit_code']})" : '';
                $this->setFlash(
                    'danger',
                    "OVER BUDGET! Pengajuan pada Pos {$rRow['pos_code']} ({$rRow['keterangan']}){$uLabel} sebesar Rp "
                    . number_format($reqTotal, 0, ',', '.')
                    . " melebihi sisa anggaran RAPBS unit (Rp " . number_format(max(0, $remaining), 0, ',', '.') . "). Pengajuan diblokir hingga unit merevisi RAPBS."
                );
                $this->redirect(Auth::baseUrl() . '/sarpras/po/create');
                return;
            }
        }

        // Check unique PO number
        $chk = Database::fetch("SELECT id FROM purchase_orders WHERE po_number = ?", [$poNumber]);
        if ($chk) {
            $poNumber .= '/' . rand(10, 99);
        }

        $user = Auth::user();
        $employee = Database::fetch("SELECT nama FROM employees WHERE user_id = ?", [Auth::id()]);
        $requestedByName = $employee['nama'] ?? ($user['full_name'] ?? 'Sarpras Unit');
        $initialStatus = ($isSharedBuilding === 1) ? 'Menunggu_Deputi_Pendidikan' : 'Menunggu_Kepsek';

        Database::execute(
            "INSERT INTO purchase_orders (po_number, unit_id, academic_year_id, created_by_user_id, request_date, po_category, reason, 
             procurement_division, delivery_date, delivery_location, special_notes, needs_contractor, is_shared_building, shared_deputi_user_id, has_non_rapbs, estimated_grand_total,
             status, requested_by_name, requested_by_title, requested_at) 
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Sarpras', NOW())",
            [$poNumber, $unitId, $taId, Auth::id(), $requestDate, $poCategory, $reason, $procurementDivision, $deliveryDate, $deliveryLocation, $specialNotes, $needsContractor, $isSharedBuilding, $sharedDeputiUserId, $hasNonRapbs, $estimatedGrandTotal, $initialStatus, $requestedByName]
        );

        $poId = (int)Database::lastInsertId();

        if ($isSharedBuilding === 1) {
            foreach ($sharedUnitIds as $suid) {
                Database::execute(
                    "INSERT IGNORE INTO purchase_order_shared_units (po_id, unit_id) VALUES (?, ?)",
                    [$poId, $suid]
                );
            }
        }

        foreach ($validatedItems as $vItem) {
            $i = $vItem['orig_index'];
            $itemPhotoPath = !empty($vItem['gallery_photo_path']) ? $vItem['gallery_photo_path'] : null;
            if (!empty($_FILES['item_photo']['name'][$i]) && $_FILES['item_photo']['error'][$i] === UPLOAD_ERR_OK) {
                $fileArr = [
                    'name'     => $_FILES['item_photo']['name'][$i],
                    'type'     => $_FILES['item_photo']['type'][$i],
                    'tmp_name' => $_FILES['item_photo']['tmp_name'][$i],
                    'error'    => $_FILES['item_photo']['error'][$i],
                    'size'     => $_FILES['item_photo']['size'][$i]
                ];
                $up = Uploader::upload($fileArr, 'po_items');
                if ($up['success']) {
                    $itemPhotoPath = $up['file_path'];
                    $this->registerGalleryPhoto($unitId, $itemPhotoPath, $vItem['description']);
                }
            }

            Database::execute(
                "INSERT INTO purchase_order_items (po_id, item_no, description, specs, rapbs, rapbs_item_id, rapbs_pos_code, unit_of_measure, 
                 stock_position, quantity_ordered, estimated_unit_price, estimated_total_price, procurement_time, cost_burden_unit, photo, is_consumable, category_id, status) 
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending')",
                [
                    $poId,
                    $vItem['item_no'],
                    $vItem['description'],
                    $vItem['specs'],
                    $vItem['rapbs'],
                    $vItem['rapbs_item_id'],
                    $vItem['rapbs_pos_code'],
                    $vItem['unit_of_measure'],
                    $vItem['stock_position'],
                    $vItem['quantity_ordered'],
                    $vItem['estimated_unit_price'],
                    $vItem['estimated_total_price'],
                    $vItem['procurement_time'],
                    $vItem['cost_burden_unit'],
                    $itemPhotoPath,
                    $vItem['is_consumable'],
                    $vItem['category_id']
                ]
            );
            $poItemId = (int)Database::lastInsertId();

            if ($isSharedBuilding === 1 && !empty($vItem['shared_splits'])) {
                foreach ($vItem['shared_splits'] as $sp) {
                    Database::execute(
                        "INSERT INTO purchase_order_item_rapbs_splits (po_id, po_item_id, unit_id, rapbs_item_id, rapbs_pos_code, estimated_share)
                         VALUES (?, ?, ?, ?, ?, ?)",
                        [$poId, $poItemId, $sp['unit_id'], $sp['rapbs_item_id'], $sp['rapbs_pos_code'], $sp['estimated_share']]
                    );
                }
            }
        }

        AuditLog::log('CREATE_PURCHASE_ORDER', 'purchase_orders', $poId, null, [
            'po_number'          => $poNumber,
            'po_category'        => $poCategory,
            'needs_contractor'   => $needsContractor,
            'is_shared_building' => $isSharedBuilding,
            'shared_units'       => $sharedUnitIds,
            'items_count'        => count($validatedItems)
        ]);

        if ($isSharedBuilding === 1) {
            if (!empty($sharedDeputiUserId)) {
                Notification::send(
                    (int)$sharedDeputiUserId,
                    "[Approval PO Gedung Bersama] {$poNumber}",
                    "Sarpras {$requestedByName} mengajukan PO Gedung Bersama (Multi-Unit) {$poNumber}: {$reason}. Mohon persetujuan Deputi Pendidikan.",
                    'warning',
                    '/sarpras/po/detail/' . $poId
                );
            } else {
                $this->notifyDeputiPoCc(
                    $unitId,
                    $poId,
                    $poNumber,
                    "Approval PO Gedung Bersama ({$poCategory})",
                    "Sarpras {$requestedByName} mengajukan PO Gedung Bersama {$poNumber}: {$reason}. Mohon persetujuan Deputi Pendidikan.",
                    'warning'
                );
            }
            $this->notifySharedPoKepsekCc(
                $sharedUnitIds,
                $poId,
                $poNumber,
                'Pengajuan Baru (CC)',
                "Sarpras {$requestedByName} mengajukan PO Gedung Bersama {$poNumber} yang melibatkan unit Anda. Status saat ini: Menunggu Persetujuan Deputi Pendidikan.",
                'info'
            );
            $this->setFlash('success', "PO Gedung Bersama ({$poNumber}) berhasil dibuat dan diteruskan ke Deputi Pendidikan (Kepala Sekolah unit terkait otomatis menjadi CC).");
        } else {
            // CC otomatis ke Deputi Pendidikan pembina unit
            $this->notifyDeputiPoCc(
                $unitId,
                $poId,
                $poNumber,
                "PO Baru ({$poCategory})",
                "Sarpras {$requestedByName} mengajukan PO {$poNumber} kategori {$poCategory}: {$reason}. Status saat ini: Menunggu Kepala Sekolah.",
                'info'
            );
            $this->setFlash('success', "Formulir Permintaan Barang ({$poNumber}) berhasil dibuat dan diteruskan ke Kepala Sekolah untuk persetujuan.");
        }
        $this->redirect(Auth::baseUrl() . '/sarpras/po/detail/' . $poId);
    }

    public function poDetail(int $id): void {
        $this->ensurePoEnhancementSchema();
        $access = $this->checkSarprasAccess();
        $po = Database::fetch(
            "SELECT po.*, u.name as unit_name, u.code as unit_code, u.address as unit_address, u.phone as unit_phone 
             FROM purchase_orders po 
             LEFT JOIN units u ON po.unit_id = u.id 
             WHERE po.id = ?",
            [$id]
        );

        if (!$po) {
            $this->setFlash('danger', 'Data Purchase Order tidak ditemukan.');
            $this->redirect(Auth::baseUrl() . '/sarpras/po');
            return;
        }

        $sharedUnits = !empty($po['is_shared_building']) ? $this->getSharedPoUnits($id) : [];
        $sharedUnitIds = array_map(fn($u) => (int)$u['id'], $sharedUnits);

        if ($access['activeRole'] === 'deputi_pendidikan') {
            $deputiUnitIds = array_map('intval', DeputiController::getDeputiUnitIds((int)Auth::id()));
            $hasSharedDeputiAccess = !empty($po['is_shared_building']) && (
                (int)($po['shared_deputi_user_id'] ?? 0) === (int)Auth::id()
                || count(array_intersect($sharedUnitIds, $deputiUnitIds)) > 0
            );
            if (!in_array((int)$po['unit_id'], $deputiUnitIds, true) && !$hasSharedDeputiAccess) {
                AuditLog::log('IDOR_PO_DETAIL_BLOCKED', 'purchase_orders', $id);
                $this->setFlash('danger', 'Akses ditolak: Anda hanya dapat memantau PO dari unit sekolah binaan Anda.');
                $this->redirect(Auth::baseUrl() . '/sarpras/po');
                return;
            }
        } elseif (!$access['isYayasan'] && (int)$po['unit_id'] !== (int)$access['unitId']) {
            $isUnitInSharedPo = !empty($po['is_shared_building']) && in_array((int)$access['unitId'], $sharedUnitIds, true);
            if (!$isUnitInSharedPo) {
                AuditLog::log('IDOR_PO_DETAIL_BLOCKED', 'purchase_orders', $id);
                $this->setFlash('danger', 'Akses ditolak: Anda hanya dapat melihat detail PO dari unit sekolah Anda sendiri.');
                $this->redirect(Auth::baseUrl() . '/sarpras/po');
                return;
            }
        }

        $items = Database::fetchAll("SELECT poi.*, c.name as category_name,
                                            ri.pos_code as rapbs_item_pos_code,
                                            ri.keterangan as rapbs_keterangan,
                                            ri.plan_amount as rapbs_plan_amount,
                                            ri.real_amount as rapbs_real_amount
                                     FROM purchase_order_items poi 
                                     LEFT JOIN asset_categories c ON poi.category_id = c.id 
                                     LEFT JOIN rapbs_items ri ON poi.rapbs_item_id = ri.id
                                     WHERE poi.po_id = ? 
                                     ORDER BY poi.item_no ASC", [$id]);

        $revisions = Database::fetchAll(
            "SELECT * FROM purchase_order_revisions WHERE po_id = ? ORDER BY created_at DESC, id DESC",
            [$id]
        );
        foreach ($revisions as &$rev) {
            $decoded = json_decode((string)($rev['changes_json'] ?? '[]'), true);
            $rev['changes'] = is_array($decoded) ? $decoded : [];
        }
        unset($rev);

        $deputiCcList = $this->getUnitDeputis((int)$po['unit_id']);
        $kepsekCcList = !empty($po['is_shared_building']) ? $this->getKepsekCcForUnits($sharedUnitIds) : [];
        $itemRapbsSplits = !empty($po['is_shared_building']) ? $this->getSharedPoItemSplits($id) : [];
        $categories = Database::fetchAll("SELECT * FROM asset_categories ORDER BY name ASC");

        $this->view('sarpras/po_detail', [
            'pageTitle'       => 'Detail PO ' . $po['po_number'],
            'po'              => $po,
            'items'           => $items,
            'access'          => $access,
            'revisions'       => $revisions,
            'deputiCcList'    => $deputiCcList,
            'kepsekCcList'    => $kepsekCcList,
            'sharedUnits'     => $sharedUnits,
            'itemRapbsSplits' => $itemRapbsSplits,
            'categories'      => $categories
        ]);
    }

    // --- APPROVAL ALUR PO ---
    public function poApproveKepsek(): void {
        $this->ensurePoEnhancementSchema();
        $this->requireRole(['kepala_sekolah', 'operator_yayasan']);
        $poId = (int)($_POST['po_id'] ?? 0);
        $notes = trim($_POST['kepsek_notes'] ?? '');

        $po = Database::fetch("SELECT po.*, u.name as unit_name FROM purchase_orders po LEFT JOIN units u ON po.unit_id = u.id WHERE po.id = ?", [$poId]);
        if (!$po) {
            $this->setFlash('danger', 'PO tidak ditemukan.');
            $this->redirect(Auth::baseUrl() . '/sarpras/po');
            return;
        }

        if (!Auth::hasRole('operator_yayasan') && (int)$po['unit_id'] !== (int)Auth::unitId()) {
            AuditLog::log('IDOR_PO_APPROVE_BLOCKED', 'purchase_orders', $poId);
            $this->setFlash('danger', 'Akses ditolak: Anda hanya berwenang menyetujui PO milik unit sekolah Anda sendiri.');
            $this->redirect(Auth::baseUrl() . '/sarpras/po');
            return;
        }

        $user = Auth::user();
        $emp = Database::fetch("SELECT nama FROM employees WHERE user_id = ?", [Auth::id()]);
        $name = $emp['nama'] ?? ($user['full_name'] ?? 'Kepala Sekolah');

        $hasNonRapbs = (int)($po['has_non_rapbs'] ?? 0) === 1;
        $nextStatus = $hasNonRapbs ? 'Menunggu_Deputi_Pendidikan' : 'Menunggu_Direktur_Pengadaan';

        Database::execute(
            "UPDATE purchase_orders SET status = ?, 
             approved_kepsek_id = ?, approved_kepsek_name = ?, approved_kepsek_at = NOW(), 
             kepsek_notes = ?, updated_at = NOW() 
             WHERE id = ?",
            [$nextStatus, Auth::id(), $name, $notes, $poId]
        );

        AuditLog::log('APPROVE_PO_KEPSEK', 'purchase_orders', $poId, null, [
            'approver'    => $name,
            'next_status' => $nextStatus
        ]);

        if ($hasNonRapbs) {
            // Item Non-RAPBS wajib disetujui Deputi Pendidikan & Direktur Pendidikan terlebih dahulu
            $deputis = $this->getUnitDeputis((int)$po['unit_id']);
            foreach ($deputis as $dep) {
                $depId = (int)($dep['id'] ?? 0);
                if ($depId > 0) {
                    Notification::send(
                        $depId,
                        "[Approval PO Non-RAPBS] {$po['po_number']}",
                        "PO {$po['po_number']} memuat pengajuan Non-RAPBS dan telah disetujui Kepala Sekolah ({$name}). Mohon persetujuan Deputi Pendidikan sebelum diteruskan ke Direktur Pendidikan.",
                        'warning',
                        '/sarpras/po/detail/' . $poId
                    );
                }
            }
            $this->setFlash('success', "PO {$po['po_number']} disetujui Kepala Sekolah. Karena terdapat item Non-RAPBS, PO diteruskan ke Deputi Pendidikan & Direktur Pendidikan untuk persetujuan anggaran tambahan.");
        } else {
            $items = Database::fetchAll(
                "SELECT poi.*, ri.keterangan as rapbs_keterangan
                 FROM purchase_order_items poi
                 LEFT JOIN rapbs_items ri ON poi.rapbs_item_id = ri.id
                 WHERE poi.po_id = ?
                 ORDER BY poi.item_no ASC",
                [$poId]
            );
            $emailRes = $this->sendPoEmailToDirPengadaan($po, $items);

            $this->notifyDeputiPoCc(
                (int)$po['unit_id'],
                $poId,
                $po['po_number'],
                'Disetujui Kepala Sekolah',
                "PO {$po['po_number']} telah disetujui Kepala Sekolah ({$name}) dan diteruskan ke Direktur Pengadaan.",
                'info'
            );

            if (!empty($emailRes['sent'])) {
                $this->setFlash('success', "PO {$po['po_number']} disetujui Kepala Sekolah, diteruskan ke Direktur Pengadaan, dan email resmi berhasil dikirim ke: {$emailRes['to']}.");
            } else {
                $this->setFlash('warning', "PO {$po['po_number']} disetujui Kepala Sekolah dan diteruskan ke Direktur Pengadaan, namun email otomatis tidak terkirim: " . ($emailRes['error'] ?? 'SMTP belum dikonfigurasi') . ".");
            }
        }
        $this->redirect(Auth::baseUrl() . '/sarpras/po/detail/' . $poId);
    }

    public function poApproveDeputi(): void {
        $this->ensurePoEnhancementSchema();
        $this->requireRole(['deputi_pendidikan', 'operator_yayasan']);
        $poId = (int)($_POST['po_id'] ?? 0);
        $notes = trim($_POST['deputi_notes'] ?? '');

        $po = Database::fetch("SELECT * FROM purchase_orders WHERE id = ?", [$poId]);
        if (!$po || $po['status'] !== 'Menunggu_Deputi_Pendidikan') {
            $this->setFlash('danger', 'PO tidak ditemukan atau tidak sedang menunggu persetujuan Deputi Pendidikan.');
            $this->redirect(Auth::baseUrl() . '/sarpras/po');
            return;
        }

        if (Auth::activeRoleName() === 'deputi_pendidikan') {
            $deputiUnitIds = array_map('intval', DeputiController::getDeputiUnitIds((int)Auth::id()));
            $isSharedDeputi = !empty($po['is_shared_building']) && (int)($po['shared_deputi_user_id'] ?? 0) === (int)Auth::id();
            if (!in_array((int)$po['unit_id'], $deputiUnitIds, true) && !$isSharedDeputi) {
                $this->setFlash('danger', 'Akses ditolak: Anda hanya berwenang menyetujui PO unit binaan Anda.');
                $this->redirect(Auth::baseUrl() . '/sarpras/po');
                return;
            }
        }

        $user = Auth::user();
        $emp = Database::fetch("SELECT nama FROM employees WHERE user_id = ?", [Auth::id()]);
        $name = $emp['nama'] ?? ($user['full_name'] ?? 'Deputi Pendidikan');

        $isShared = !empty($po['is_shared_building']);
        $hasNonRapbs = !empty($po['has_non_rapbs']);
        $nextStatus = ($isShared && !$hasNonRapbs) ? 'Menunggu_Direktur_Pengadaan' : 'Menunggu_Direktur_Pendidikan';

        Database::execute(
            "UPDATE purchase_orders SET status = ?,
             approved_deputi_id = ?, approved_deputi_name = ?, approved_deputi_at = NOW(),
             deputi_notes = ?, updated_at = NOW()
             WHERE id = ?",
            [$nextStatus, Auth::id(), $name, $notes, $poId]
        );

        AuditLog::log('APPROVE_PO_DEPUTI', 'purchase_orders', $poId, null, [
            'approver'    => $name,
            'next_status' => $nextStatus
        ]);

        if ($nextStatus === 'Menunggu_Direktur_Pengadaan') {
            $sharedUnits = $this->getSharedPoUnits($poId);
            $sharedUnitIds = array_map(fn($u) => (int)$u['id'], $sharedUnits);
            $items = Database::fetchAll(
                "SELECT poi.*, ri.keterangan as rapbs_keterangan
                 FROM purchase_order_items poi
                 LEFT JOIN rapbs_items ri ON poi.rapbs_item_id = ri.id
                 WHERE poi.po_id = ?
                 ORDER BY poi.item_no ASC",
                [$poId]
            );
            $deputiSenderId = (int)($po['shared_deputi_user_id'] ?: Auth::id());
            $emailRes = $this->sendPoEmailToDirPengadaanFromDeputi($po, $items, $deputiSenderId, $sharedUnits);

            Notification::broadcastToRole(
                'direktur_pengadaan',
                "[PO Gedung Bersama] {$po['po_number']}",
                "PO Gedung Bersama {$po['po_number']} telah disetujui Deputi Pendidikan ({$name}) dan menunggu penetapan harga pengadaan.",
                'info',
                '/sarpras/po/detail/' . $poId
            );
            $this->notifySharedPoKepsekCc(
                $sharedUnitIds,
                $poId,
                $po['po_number'],
                'Disetujui Deputi → Pengadaan',
                "PO Gedung Bersama {$po['po_number']} disetujui Deputi Pendidikan ({$name}) dan diteruskan ke Direktur Pengadaan.",
                'info'
            );

            if (!empty($emailRes['sent'])) {
                $this->setFlash('success', "PO Gedung Bersama {$po['po_number']} disetujui Deputi Pendidikan, diteruskan ke Direktur Pengadaan, dan email resmi berhasil dikirim via SMTP Deputi ke: {$emailRes['to']}.");
            } else {
                $this->setFlash('warning', "PO Gedung Bersama {$po['po_number']} disetujui Deputi Pendidikan dan diteruskan ke Direktur Pengadaan, namun email otomatis belum terkirim: " . ($emailRes['error'] ?? 'SMTP Deputi belum dikonfigurasi') . ".");
            }
        } else {
            Notification::broadcastToRole(
                'direktur_pendidikan',
                "[Approval PO Non-RAPBS] {$po['po_number']}",
                "Deputi Pendidikan ({$name}) telah menyetujui pengajuan pada PO {$po['po_number']}. Mohon persetujuan Direktur Pendidikan.",
                'warning',
                '/sarpras/po/detail/' . $poId
            );
            if ($isShared) {
                $sharedUnits = $this->getSharedPoUnits($poId);
                $this->notifySharedPoKepsekCc(
                    array_map(fn($u) => (int)$u['id'], $sharedUnits),
                    $poId,
                    $po['po_number'],
                    'Disetujui Deputi → Dir. Pendidikan',
                    "PO Gedung Bersama (Non-RAPBS) {$po['po_number']} disetujui Deputi Pendidikan ({$name}) dan diteruskan ke Direktur Pendidikan.",
                    'info'
                );
            }
            $this->setFlash('success', "Pengajuan PO {$po['po_number']} disetujui Deputi Pendidikan dan diteruskan ke Direktur Pendidikan.");
        }
        $this->redirect(Auth::baseUrl() . '/sarpras/po/detail/' . $poId);
    }

    public function poApproveDirPendidikan(): void {
        $this->ensurePoEnhancementSchema();
        $this->requireRole(['direktur_pendidikan', 'operator_yayasan']);
        $poId = (int)($_POST['po_id'] ?? 0);
        $notes = trim($_POST['dir_pendidikan_notes'] ?? '');

        $po = Database::fetch("SELECT po.*, u.name as unit_name FROM purchase_orders po LEFT JOIN units u ON po.unit_id = u.id WHERE po.id = ?", [$poId]);
        if (!$po || $po['status'] !== 'Menunggu_Direktur_Pendidikan') {
            $this->setFlash('danger', 'PO tidak ditemukan atau tidak sedang menunggu persetujuan Direktur Pendidikan.');
            $this->redirect(Auth::baseUrl() . '/sarpras/po');
            return;
        }

        $user = Auth::user();
        $emp = Database::fetch("SELECT nama FROM employees WHERE user_id = ?", [Auth::id()]);
        $name = $emp['nama'] ?? ($user['full_name'] ?? 'Direktur Pendidikan');

        Database::execute(
            "UPDATE purchase_orders SET status = 'Menunggu_Direktur_Pengadaan',
             approved_dir_pendidikan_id = ?, approved_dir_pendidikan_name = ?, approved_dir_pendidikan_at = NOW(),
             dir_pendidikan_notes = ?, updated_at = NOW()
             WHERE id = ?",
            [Auth::id(), $name, $notes, $poId]
        );

        AuditLog::log('APPROVE_PO_DIR_PENDIDIKAN', 'purchase_orders', $poId, null, ['approver' => $name]);

        $items = Database::fetchAll(
            "SELECT poi.*, ri.keterangan as rapbs_keterangan
             FROM purchase_order_items poi
             LEFT JOIN rapbs_items ri ON poi.rapbs_item_id = ri.id
             WHERE poi.po_id = ?
             ORDER BY poi.item_no ASC",
            [$poId]
        );
        if (!empty($po['is_shared_building'])) {
            $sharedUnits = $this->getSharedPoUnits($poId);
            $deputiSenderId = (int)($po['shared_deputi_user_id'] ?: ($po['approved_deputi_id'] ?? 0));
            $emailRes = $deputiSenderId > 0
                ? $this->sendPoEmailToDirPengadaanFromDeputi($po, $items, $deputiSenderId, $sharedUnits)
                : $this->sendPoEmailToDirPengadaan($po, $items);
            $this->notifySharedPoKepsekCc(
                array_map(fn($u) => (int)$u['id'], $sharedUnits),
                $poId,
                $po['po_number'],
                'Disetujui Dir. Pendidikan → Pengadaan',
                "PO Gedung Bersama (Non-RAPBS) {$po['po_number']} disetujui Direktur Pendidikan ({$name}) dan diteruskan ke Direktur Pengadaan.",
                'info'
            );
        } else {
            $emailRes = $this->sendPoEmailToDirPengadaan($po, $items);
        }

        $this->notifyDeputiPoCc(
            (int)$po['unit_id'],
            $poId,
            $po['po_number'],
            'Disetujui Direktur Pendidikan (Non-RAPBS)',
            "PO Non-RAPBS {$po['po_number']} disetujui Direktur Pendidikan ({$name}) dan diteruskan ke Direktur Pengadaan.",
            'info'
        );

        if (!empty($emailRes['sent'])) {
            $this->setFlash('success', "PO Non-RAPBS {$po['po_number']} disetujui Direktur Pendidikan, diteruskan ke Direktur Pengadaan, dan email resmi berhasil dikirim ke: {$emailRes['to']}.");
        } else {
            $this->setFlash('warning', "PO Non-RAPBS {$po['po_number']} disetujui Direktur Pendidikan dan diteruskan ke Direktur Pengadaan, namun email otomatis belum terkirim: " . ($emailRes['error'] ?? 'SMTP Kepala Sekolah belum dikonfigurasi') . ".");
        }
        $this->redirect(Auth::baseUrl() . '/sarpras/po/detail/' . $poId);
    }

    public function poRevise(): void {
        $this->ensurePoEnhancementSchema();
        $this->requireRole(['direktur_pengadaan', 'operator_yayasan']);

        $poId = (int)($_POST['po_id'] ?? 0);
        $revisionNotes = trim($_POST['revision_notes'] ?? '');

        $po = Database::fetch("SELECT * FROM purchase_orders WHERE id = ?", [$poId]);
        if (!$po) {
            $this->setFlash('danger', 'PO tidak ditemukan.');
            $this->redirect(Auth::baseUrl() . '/sarpras/po');
            return;
        }

        if (in_array($po['status'], ['Selesai', 'Ditolak'], true)) {
            $this->setFlash('warning', 'PO yang sudah Selesai atau Ditolak tidak dapat dikoreksi.');
            $this->redirect(Auth::baseUrl() . '/sarpras/po/detail/' . $poId);
            return;
        }

        if ($revisionNotes === '') {
            $this->setFlash('danger', 'Catatan koreksi wajib diisi agar Sarpras dan Kepala Sekolah mengetahui alasan perubahan.');
            $this->redirect(Auth::baseUrl() . '/sarpras/po/detail/' . $poId);
            return;
        }

        $user = Auth::user();
        $emp = Database::fetch("SELECT nama FROM employees WHERE user_id = ?", [Auth::id()]);
        $reviserName = $emp['nama'] ?? ($user['name'] ?? 'Direktur Pengadaan');

        $newCategory = trim($_POST['po_category'] ?? ($po['po_category'] ?? 'Perawatan'));
        if (!in_array($newCategory, ['Perawatan', 'Pengadaan Baru'], true)) {
            $newCategory = ($po['po_category'] === 'Peremajaan') ? 'Pengadaan Baru' : ($po['po_category'] ?: 'Perawatan');
        }
        $newReason = trim($_POST['reason'] ?? $po['reason']);
        $newDeliveryDate = trim($_POST['delivery_date'] ?? ($po['delivery_date'] ?? ''));
        $newDeliveryDateSql = $newDeliveryDate !== '' ? $newDeliveryDate : null;
        $newDeliveryLocation = trim($_POST['delivery_location'] ?? $po['delivery_location']);
        $newNeedsContractor = !empty($_POST['needs_contractor']) ? 1 : 0;
        $newSpecialNotes = trim($_POST['special_notes'] ?? ($po['special_notes'] ?? ''));

        $changes = [];
        $trackChange = static function (string $field, string $label, string $oldVal, string $newVal) use (&$changes): void {
            if (trim($oldVal) !== trim($newVal)) {
                $changes[] = [
                    'field' => $field,
                    'label' => $label,
                    'old'   => trim($oldVal) !== '' ? trim($oldVal) : '-',
                    'new'   => trim($newVal) !== '' ? trim($newVal) : '-',
                ];
            }
        };

        $trackChange('po_category', 'Kategori Dokumen PO', (string)($po['po_category'] ?? 'Perawatan'), $newCategory);
        $trackChange('reason', 'Alasan Permintaan', (string)$po['reason'], $newReason);
        $trackChange(
            'delivery_date',
            'Tanggal Delivery',
            self::formatProcurementDate($po['delivery_date'] ?? ''),
            self::formatProcurementDate($newDeliveryDateSql ?? '')
        );
        $trackChange('delivery_location', 'Lokasi Delivery', (string)$po['delivery_location'], $newDeliveryLocation);
        $trackChange(
            'needs_contractor',
            'Butuh Kontraktor',
            ((int)$po['needs_contractor'] === 1 ? 'Ya' : 'Tidak'),
            ($newNeedsContractor === 1 ? 'Ya' : 'Tidak')
        );
        $trackChange('special_notes', 'Catatan Khusus', (string)($po['special_notes'] ?? ''), $newSpecialNotes);

        Database::execute(
            "UPDATE purchase_orders
             SET po_category = ?, reason = ?, delivery_date = ?, delivery_location = ?,
                 needs_contractor = ?, special_notes = ?,
                 last_revised_at = NOW(), last_revised_by_user_id = ?, last_revised_by_name = ?,
                 revision_count = COALESCE(revision_count, 0) + 1, updated_at = NOW()
             WHERE id = ?",
            [
                $newCategory,
                $newReason,
                $newDeliveryDateSql,
                $newDeliveryLocation,
                $newNeedsContractor,
                $newSpecialNotes,
                Auth::id(),
                $reviserName,
                $poId
            ]
        );

        // Koreksi item barang
        $itemIds = $_POST['item_id'] ?? [];
        $itemDescs = $_POST['item_description'] ?? [];
        $itemSpecs = $_POST['item_specs'] ?? [];
        $itemRapbs = $_POST['item_rapbs'] ?? [];
        $itemUom = $_POST['item_uom'] ?? [];
        $itemQty = $_POST['item_qty'] ?? [];
        $itemProcTime = $_POST['item_procurement_time'] ?? [];
        $itemCostBurden = $_POST['item_cost_burden'] ?? [];
        $itemCatId = $_POST['item_category_id'] ?? [];
        $itemCons = $_POST['item_is_consumable'] ?? [];

        $existingItems = Database::fetchAll("SELECT * FROM purchase_order_items WHERE po_id = ? ORDER BY item_no ASC", [$poId]);
        $itemMap = [];
        foreach ($existingItems as $ei) {
            $itemMap[(int)$ei['id']] = $ei;
        }

        foreach ($itemIds as $idx => $rawId) {
            $itemId = (int)$rawId;
            if (!isset($itemMap[$itemId])) {
                continue;
            }
            $oldItem = $itemMap[$itemId];
            $no = (int)$oldItem['item_no'];

            $descNew = trim((string)($itemDescs[$idx] ?? $oldItem['description']));
            $specsNew = trim((string)($itemSpecs[$idx] ?? $oldItem['specs']));
            $rapbsNew = (isset($itemRapbs[$idx]) && $itemRapbs[$idx] === 'TIDAK') ? 'TIDAK' : 'YA';
            $uomNew = trim((string)($itemUom[$idx] ?? $oldItem['unit_of_measure']));
            $qtyNew = max(1, (int)($itemQty[$idx] ?? $oldItem['quantity_ordered']));
            $procTimeNew = trim((string)($itemProcTime[$idx] ?? ($oldItem['procurement_time'] ?? '')));
            $costBurdenNew = trim((string)($itemCostBurden[$idx] ?? ($oldItem['cost_burden_unit'] ?? '')));
            $catIdNew = !empty($itemCatId[$idx]) ? (int)$itemCatId[$idx] : null;
            $consNew = !empty($itemCons[$itemId]) ? 1 : 0;

            $trackChange("item_{$no}_desc", "Item #{$no} - Deskripsi", (string)$oldItem['description'], $descNew);
            $trackChange("item_{$no}_specs", "Item #{$no} - Spesifikasi", (string)($oldItem['specs'] ?? ''), $specsNew);
            $trackChange("item_{$no}_rapbs", "Item #{$no} - RAPBS", (string)$oldItem['rapbs'], $rapbsNew);
            $trackChange("item_{$no}_uom", "Item #{$no} - Satuan", (string)$oldItem['unit_of_measure'], $uomNew);
            $trackChange("item_{$no}_qty", "Item #{$no} - Jumlah Order", (string)$oldItem['quantity_ordered'], (string)$qtyNew);
            $trackChange(
                "item_{$no}_proc_time",
                "Item #{$no} - Waktu Pengadaan",
                self::formatProcurementDate($oldItem['procurement_time'] ?? ''),
                self::formatProcurementDate($procTimeNew)
            );
            $trackChange("item_{$no}_cost", "Item #{$no} - Beban/Sub Unit", (string)($oldItem['cost_burden_unit'] ?? ''), $costBurdenNew);
            $trackChange(
                "item_{$no}_cons",
                "Item #{$no} - ATK/Habis Pakai",
                ((int)$oldItem['is_consumable'] === 1 ? 'Ya' : 'Tidak'),
                ($consNew === 1 ? 'Ya' : 'Tidak')
            );

            Database::execute(
                "UPDATE purchase_order_items
                 SET description = ?, specs = ?, rapbs = ?, unit_of_measure = ?,
                     quantity_ordered = ?, procurement_time = ?, cost_burden_unit = ?,
                     category_id = ?, is_consumable = ?
                 WHERE id = ? AND po_id = ?",
                [$descNew, $specsNew, $rapbsNew, $uomNew, $qtyNew, $procTimeNew, $costBurdenNew, $catIdNew, $consNew, $itemId, $poId]
            );
        }

        Database::execute(
            "INSERT INTO purchase_order_revisions (po_id, revised_by_user_id, revised_by_name, revision_notes, changes_json, created_at)
             VALUES (?, ?, ?, ?, ?, NOW())",
            [$poId, Auth::id(), $reviserName, $revisionNotes, json_encode($changes, JSON_UNESCAPED_UNICODE)]
        );

        AuditLog::log('REVISE_PO_PENGADAAN', 'purchase_orders', $poId, null, [
            'reviser'       => $reviserName,
            'changes_count' => count($changes),
            'notes'         => $revisionNotes
        ]);

        $changeCount = count($changes);
        $notifMsg = "Direktur Pengadaan ({$reviserName}) mengoreksi PO {$po['po_number']} ({$changeCount} perubahan). Catatan: {$revisionNotes}";
        $this->notifyUnitSarprasAndKepsek(
            (int)$po['unit_id'],
            $poId,
            "PO {$po['po_number']} Dikoreksi Direktur Pengadaan",
            $notifMsg,
            'warning',
            !empty($po['created_by_user_id']) ? (int)$po['created_by_user_id'] : null
        );
        $this->notifyDeputiPoCc(
            (int)$po['unit_id'],
            $poId,
            $po['po_number'],
            'Dikoreksi Direktur Pengadaan',
            $notifMsg,
            'warning'
        );

        $this->setFlash('success', "Koreksi PO {$po['po_number']} berhasil disimpan ({$changeCount} perubahan tercatat) dan notifikasi telah dikirim ke Sarpras, Kepala Sekolah, serta CC Deputi Pendidikan.");
        $this->redirect(Auth::baseUrl() . '/sarpras/po/detail/' . $poId);
    }

    public function poApprovePengadaan(): void {
        $this->ensurePoEnhancementSchema();
        $this->requireRole(['direktur_pengadaan', 'operator_yayasan']);
        $poId = (int)($_POST['po_id'] ?? 0);
        $notes = trim($_POST['pengadaan_notes'] ?? '');
        $actualUnitPrices = $_POST['actual_unit_price'] ?? [];

        $po = Database::fetch("SELECT * FROM purchase_orders WHERE id = ?", [$poId]);
        if (!$po) {
            $this->setFlash('danger', 'PO tidak ditemukan.');
            $this->redirect(Auth::baseUrl() . '/sarpras/po');
            return;
        }

        $items = Database::fetchAll(
            "SELECT poi.*, ri.pos_code as rapbs_item_pos_code, ri.keterangan as rapbs_keterangan,
                    ri.plan_amount as rapbs_plan_amount, ri.real_amount as rapbs_real_amount
             FROM purchase_order_items poi
             LEFT JOIN rapbs_items ri ON poi.rapbs_item_id = ri.id
             WHERE poi.po_id = ?
             ORDER BY poi.item_no ASC",
            [$poId]
        );

        $itemUpdates = [];
        $rapbsActualTotals = [];
        $splitActualUpdates = [];
        $actualGrandTotal = 0.0;
        $isSharedPo = !empty($po['is_shared_building']);
        $itemSplitsMap = $isSharedPo ? $this->getSharedPoItemSplits($poId) : [];

        foreach ($items as $it) {
            $itemId = (int)$it['id'];
            $rawPrice = $actualUnitPrices[$itemId] ?? ($it['actual_unit_price'] ?? $it['estimated_unit_price'] ?? '');
            $unitPrice = is_numeric($rawPrice) ? (float)$rawPrice : 0.0;
            if ($unitPrice <= 0) {
                $this->setFlash('danger', "Harga realistis satuan untuk item #{$it['item_no']} ({$it['description']}) wajib diisi lebih dari 0.");
                $this->redirect(Auth::baseUrl() . '/sarpras/po/detail/' . $poId);
                return;
            }
            $qty = max(1, (int)$it['quantity_ordered']);
            $actualTotal = $qty * $unitPrice;
            $actualGrandTotal += $actualTotal;

            $itemUpdates[] = [
                'id'                 => $itemId,
                'actual_unit_price'  => $unitPrice,
                'actual_total_price' => $actualTotal,
            ];

            if ($it['rapbs'] === 'YA') {
                if ($isSharedPo && !empty($itemSplitsMap[$itemId])) {
                    $splits = $itemSplitsMap[$itemId];
                    $splitUnitIds = array_map(fn($s) => (int)$s['unit_id'], $splits);
                    $shares = $this->calculateEqualShares($actualTotal, $splitUnitIds);
                    foreach ($splits as $sp) {
                        $suid = (int)$sp['unit_id'];
                        $rid = (int)$sp['rapbs_item_id'];
                        $shareAmt = (float)($shares[$suid] ?? 0);
                        $splitActualUpdates[] = ['id' => (int)$sp['id'], 'actual_share' => $shareAmt];
                        if (!isset($rapbsActualTotals[$rid])) {
                            $rapbsActualTotals[$rid] = [
                                'pos_code'   => ($sp['unit_code'] ?? '') . ' - ' . ($sp['rapbs_item_pos_code'] ?? $sp['rapbs_pos_code'] ?? '-'),
                                'keterangan' => $sp['rapbs_keterangan'] ?? '-',
                                'plan'       => (float)($sp['rapbs_plan_amount'] ?? 0),
                                'real'       => (float)($sp['rapbs_real_amount'] ?? 0),
                                'requested'  => 0.0,
                            ];
                        }
                        $rapbsActualTotals[$rid]['requested'] += $shareAmt;
                    }
                } elseif (!empty($it['rapbs_item_id'])) {
                    $rid = (int)$it['rapbs_item_id'];
                    if (!isset($rapbsActualTotals[$rid])) {
                        $rapbsActualTotals[$rid] = [
                            'pos_code'   => $it['rapbs_item_pos_code'] ?? $it['rapbs_pos_code'] ?? '-',
                            'keterangan' => $it['rapbs_keterangan'] ?? '-',
                            'plan'       => (float)($it['rapbs_plan_amount'] ?? 0),
                            'real'       => (float)($it['rapbs_real_amount'] ?? 0),
                            'requested'  => 0.0,
                        ];
                    }
                    $rapbsActualTotals[$rid]['requested'] += $actualTotal;
                }
            }
        }

        // Validasi Over-Budget saat Direktur Pengadaan menetapkan harga realistis
        foreach ($rapbsActualTotals as $rData) {
            $remaining = $rData['plan'] - $rData['real'];
            if ($rData['requested'] > $remaining + 0.01) {
                $this->setFlash(
                    'danger',
                    "OVER BUDGET! Total harga realistis Pos {$rData['pos_code']} ({$rData['keterangan']}) sebesar Rp "
                    . number_format($rData['requested'], 0, ',', '.')
                    . " melebihi sisa anggaran RAPBS unit (Rp " . number_format(max(0, $remaining), 0, ',', '.') . "). Sesuaikan harga/kuantitas atau tolak PO."
                );
                $this->redirect(Auth::baseUrl() . '/sarpras/po/detail/' . $poId);
                return;
            }
        }

        foreach ($itemUpdates as $upd) {
            Database::execute(
                "UPDATE purchase_order_items SET actual_unit_price = ?, actual_total_price = ? WHERE id = ? AND po_id = ?",
                [$upd['actual_unit_price'], $upd['actual_total_price'], $upd['id'], $poId]
            );
        }
        foreach ($splitActualUpdates as $su) {
            Database::execute(
                "UPDATE purchase_order_item_rapbs_splits SET actual_share = ? WHERE id = ?",
                [$su['actual_share'], $su['id']]
            );
        }

        $user = Auth::user();
        $emp = Database::fetch("SELECT nama FROM employees WHERE user_id = ?", [Auth::id()]);
        $name = $emp['nama'] ?? ($user['full_name'] ?? 'Direktur Pengadaan');

        // Jika butuh pengerjaan lanjutan kontraktor -> teruskan ke Direktur Sarpras!
        // Jika tidak butuh kontraktor -> langsung Disetujui (siap realisasi)
        $nextStatus = ($po['needs_contractor'] == 1) ? 'Menunggu_Direktur_Sarpras' : 'Disetujui';

        Database::execute(
            "UPDATE purchase_orders SET status = ?, actual_grand_total = ?,
             approved_pengadaan_id = ?, approved_pengadaan_name = ?, approved_pengadaan_at = NOW(), 
             pengadaan_notes = ?, updated_at = NOW() 
             WHERE id = ?",
            [$nextStatus, $actualGrandTotal, Auth::id(), $name, $notes, $poId]
        );

        AuditLog::log('APPROVE_PO_PENGADAAN', 'purchase_orders', $poId, null, [
            'approver'           => $name,
            'next_status'        => $nextStatus,
            'actual_grand_total' => $actualGrandTotal
        ]);

        if ($nextStatus === 'Menunggu_Direktur_Sarpras') {
            $this->notifyDeputiPoCc(
                (int)$po['unit_id'],
                $poId,
                $po['po_number'],
                'Disetujui Direktur Pengadaan',
                "PO {$po['po_number']} disetujui Direktur Pengadaan ({$name}) dan diteruskan ke Direktur Sarpras (kontraktor).",
                'info'
            );
            $this->setFlash('success', "PO {$po['po_number']} disetujui oleh Direktur Pengadaan. Karena butuh kontraktor/pengerjaan lanjutan, PO diteruskan ke Direktur Sarpras.");
        } else {
            $this->notifyDeputiPoCc(
                (int)$po['unit_id'],
                $poId,
                $po['po_number'],
                'Disetujui Direktur Pengadaan',
                "PO {$po['po_number']} telah disetujui penuh oleh Direktur Pengadaan ({$name}) dan siap untuk realisasi oleh Sarpras Unit.",
                'success'
            );
            $this->setFlash('success', "PO {$po['po_number']} telah disetujui penuh oleh Direktur Pengadaan dan siap untuk pengerjaan/realisasi.");
        }

        $this->redirect(Auth::baseUrl() . '/sarpras/po/detail/' . $poId);
    }

    public function poApproveSarprasDir(): void {
        $this->requireRole(['direktur_sarpras', 'operator_yayasan']);
        $poId = (int)($_POST['po_id'] ?? 0);
        $notes = trim($_POST['sarpras_dir_notes'] ?? '');

        $po = Database::fetch("SELECT * FROM purchase_orders WHERE id = ?", [$poId]);
        if (!$po) {
            $this->setFlash('danger', 'PO tidak ditemukan.');
            $this->redirect(Auth::baseUrl() . '/sarpras/po');
            return;
        }

        $user = Auth::user();
        $emp = Database::fetch("SELECT nama FROM employees WHERE user_id = ?", [Auth::id()]);
        $name = $emp['nama'] ?? ($user['name'] ?? 'Direktur Sarpras');

        Database::execute(
            "UPDATE purchase_orders SET status = 'Disetujui', 
             approved_sarpras_dir_id = ?, approved_sarpras_dir_name = ?, approved_sarpras_dir_at = NOW(), 
             sarpras_dir_notes = ?, updated_at = NOW() 
             WHERE id = ?",
            [Auth::id(), $name, $notes, $poId]
        );

        AuditLog::log('APPROVE_PO_SARPRAS_DIR', 'purchase_orders', $poId, null, ['approver' => $name]);
        $this->notifyDeputiPoCc(
            (int)$po['unit_id'],
            $poId,
            $po['po_number'],
            'Disetujui Direktur Sarpras',
            "Pengerjaan kontraktor PO {$po['po_number']} disetujui Direktur Sarpras ({$name}) dan siap direalisasikan.",
            'success'
        );
        $this->setFlash('success', "Pengerjaan kontraktor PO {$po['po_number']} telah disetujui oleh Direktur Sarpras. Pengerjaan dapat segera dilaksanakan.");
        $this->redirect(Auth::baseUrl() . '/sarpras/po/detail/' . $poId);
    }

    public function poReject(): void {
        $this->requireRole(['kepala_sekolah', 'deputi_pendidikan', 'direktur_pendidikan', 'direktur_pengadaan', 'direktur_sarpras', 'operator_yayasan']);
        $poId = (int)($_POST['po_id'] ?? 0);
        $reason = trim($_POST['rejection_reason'] ?? 'Tidak memenuhi syarat pengadaan.');

        $po = Database::fetch("SELECT * FROM purchase_orders WHERE id = ?", [$poId]);
        if ($po) {
            Database::execute(
                "UPDATE purchase_orders SET status = 'Ditolak', rejection_reason = ?, rejected_by_user_id = ?, rejected_at = NOW(), updated_at = NOW() WHERE id = ?",
                [$reason, Auth::id(), $poId]
            );
            AuditLog::log('REJECT_PO', 'purchase_orders', $poId, null, ['reason' => $reason]);
            $this->notifyDeputiPoCc(
                (int)$po['unit_id'],
                $poId,
                $po['po_number'],
                'PO Ditolak',
                "PO {$po['po_number']} ditolak dengan alasan: {$reason}",
                'danger'
            );
            $this->setFlash('warning', "PO {$po['po_number']} telah ditolak dengan catatan: {$reason}");
        }
        $this->redirect(Auth::baseUrl() . '/sarpras/po/detail/' . $poId);
    }

    // --- REALISASI & SURAT JALAN & AUTO STOCKED ---
    public function poRealize(): void {
        $this->requireRole(['sarpras', 'operator_yayasan']);
        $poId = (int)($_POST['po_id'] ?? 0);
        $workStartedAt = !empty($_POST['work_started_at']) ? trim($_POST['work_started_at']) : date('Y-m-d H:i:s');
        $completedAt = !empty($_POST['completed_at']) ? trim($_POST['completed_at']) : date('Y-m-d H:i:s');
        $notes = trim($_POST['realization_notes'] ?? '');

        $po = Database::fetch("SELECT po.*, u.code as unit_code, u.name as unit_name FROM purchase_orders po LEFT JOIN units u ON po.unit_id = u.id WHERE po.id = ?", [$poId]);
        if (!$po) {
            $this->setFlash('danger', 'PO tidak ditemukan.');
            $this->redirect(Auth::baseUrl() . '/sarpras/po');
            return;
        }

        if ($po['status'] !== 'Disetujui') {
            $this->setFlash('warning', 'PO belum disetujui atau sudah selesai diproses.');
            $this->redirect(Auth::baseUrl() . '/sarpras/po/detail/' . $poId);
            return;
        }

        // Hanya Sarpras dari unit terkait atau operator yayasan yang berwenang mengunggah bukti terima
        if (Auth::hasRole('sarpras') && !Auth::hasRole('operator_yayasan') && (int)$po['unit_id'] !== (int)Auth::unitId()) {
            $this->setFlash('danger', 'Akses ditolak: Hanya petugas Sarpras dari ' . ($po['unit_name'] ?? 'unit sekolah terkait') . ' yang berwenang mengunggah bukti terima dan menyelesaikan PO.');
            $this->redirect(Auth::baseUrl() . '/sarpras/po/detail/' . $poId);
            return;
        }

        // Upload Surat Jalan
        $deliveryLetterPath = $po['delivery_letter_file'];
        if (!empty($_FILES['delivery_letter_file']['name']) && $_FILES['delivery_letter_file']['error'] === UPLOAD_ERR_OK) {
            $up = Uploader::upload($_FILES['delivery_letter_file'], 'surat_jalan');
            if ($up['success']) {
                $deliveryLetterPath = $up['file_path'];
            }
        }

        // Upload Dokumentasi Pengerjaan / Serah Terima
        $workDocPath = $po['work_documentation_file'];
        if (!empty($_FILES['work_documentation_file']['name']) && $_FILES['work_documentation_file']['error'] === UPLOAD_ERR_OK) {
            $up = Uploader::upload($_FILES['work_documentation_file'], 'dokumentasi_realisasi');
            if ($up['success']) {
                $workDocPath = $up['file_path'];
            }
        }

        // 1. Update status PO menjadi Selesai & rekam timestamp
        Database::execute(
            "UPDATE purchase_orders SET status = 'Selesai', work_started_at = ?, completed_at = ?, 
             delivery_letter_file = ?, work_documentation_file = ?, realization_notes = ?, 
             realized_by_user_id = ?, auto_stocked_at = NOW(), updated_at = NOW() 
             WHERE id = ?",
            [$workStartedAt, $completedAt, $deliveryLetterPath, $workDocPath, $notes, Auth::id(), $poId]
        );

        // 2. OTOMATIS MASUKKAN KE SISTEM ASET & TERHITUNG SEBAGAI STOCK
        $items = Database::fetchAll("SELECT * FROM purchase_order_items WHERE po_id = ?", [$poId]);
        $uCode = $po['unit_code'] ?? 'AIS';
        $year = date('Y', strtotime($completedAt));
        $stockAdded = 0;

        $isSharedPo = !empty($po['is_shared_building']);
        $sharedUnits = $isSharedPo ? $this->getSharedPoUnits($poId) : [];
        $sharedUnitIdsCsv = $isSharedPo && !empty($sharedUnits)
            ? implode(',', array_map(fn($u) => (int)$u['id'], $sharedUnits))
            : null;
        $sharedUnitLabels = $isSharedPo && !empty($sharedUnits)
            ? implode(', ', array_map(fn($u) => $u['code'] ?? $u['name'], $sharedUnits))
            : null;
        $sharedNoteSuffix = $isSharedPo && $sharedUnitLabels ? " | Aset Bersama: {$sharedUnitLabels}" : '';

        foreach ($items as $item) {
            $isCons = (int)$item['is_consumable'];
            $qty = (int)$item['quantity_ordered'];
            $catId = $item['category_id'] ?: 1;
            $itemUnitPrice = ((float)($item['actual_unit_price'] ?? 0) > 0)
                ? (float)$item['actual_unit_price']
                : (float)($item['estimated_unit_price'] ?? 0);

            if ($isCons === 1) {
                $atkCode = "ATK/{$uCode}/{$year}/PO" . $poId . '-' . $item['item_no'];
                Database::execute(
                    "INSERT INTO assets (asset_code, name, category_id, purchase_date, unit_id, is_shared, shared_unit_ids, shared_unit_labels, condition_status, 
                     user_holder_name, location, price, photo, is_consumable, stock_status, quantity, po_id, notes, status, created_by_user_id) 
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Baik', 'Gudang Sarpras', ?, ?, ?, 1, 'Ready', ?, ?, ?, 'Aktif', ?)",
                    [$atkCode, $item['description'] . ' (' . $item['specs'] . ')', $catId, date('Y-m-d', strtotime($completedAt)), $po['unit_id'], $isSharedPo ? 1 : 0, $sharedUnitIdsCsv, $sharedUnitLabels, $po['delivery_location'], $itemUnitPrice * $qty, $item['photo'], $qty, $poId, 'Otomatis dari PO ' . $po['po_number'] . $sharedNoteSuffix, Auth::id()]
                );
                $stockAdded++;
            } else {
                for ($k = 1; $k <= $qty; $k++) {
                    $last = Database::fetch("SELECT id FROM assets ORDER BY id DESC LIMIT 1");
                    $nextSeq = sprintf("%03d", ($last['id'] ?? 0) + 1);
                    $assetCode = "AST/{$uCode}/{$year}/{$nextSeq}";

                    Database::execute(
                        "INSERT INTO assets (asset_code, name, category_id, purchase_date, unit_id, is_shared, shared_unit_ids, shared_unit_labels, condition_status, 
                         user_holder_name, location, price, photo, is_consumable, stock_status, quantity, po_id, notes, status, created_by_user_id) 
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Baik', 'Sarpras Unit', ?, ?, ?, 0, 'Aktif', 1, ?, ?, 'Aktif', ?)",
                        [$assetCode, $item['description'] . ($item['specs'] ? ' ' . $item['specs'] : ''), $catId, date('Y-m-d', strtotime($completedAt)), $po['unit_id'], $isSharedPo ? 1 : 0, $sharedUnitIdsCsv, $sharedUnitLabels, $po['delivery_location'], $itemUnitPrice, $item['photo'], $poId, 'Realisasi PO ' . $po['po_number'] . $sharedNoteSuffix, Auth::id()]
                    );
                    $stockAdded++;
                }
            }

            Database::execute("UPDATE purchase_order_items SET status = 'Terpenuhi' WHERE id = ?", [$item['id']]);
        }

        // 3. OTOMATIS KURANGI ANGGARAN RAPBS SESUAI POSNYA (HANYA SEKALI, GUARD rapbs_deducted_at)
        $totalDeductedRapbs = 0.0;
        if (empty($po['rapbs_deducted_at'])) {
            $itemSplitsMap = $isSharedPo ? $this->getSharedPoItemSplits($poId) : [];
            foreach ($items as $item) {
                if (($item['rapbs'] ?? '') === 'YA') {
                    $itemId = (int)$item['id'];
                    if ($isSharedPo && !empty($itemSplitsMap[$itemId])) {
                        $splits = $itemSplitsMap[$itemId];
                        $splitCount = count($splits);
                        foreach ($splits as $sp) {
                            $rid = (int)$sp['rapbs_item_id'];
                            $suid = (int)$sp['unit_id'];
                            $deductAmount = ((float)($sp['actual_share'] ?? 0) > 0)
                                ? (float)$sp['actual_share']
                                : (float)($sp['estimated_share'] ?? 0);
                            if ($rid > 0 && $deductAmount > 0) {
                                Database::execute(
                                    "UPDATE rapbs_items SET real_amount = COALESCE(real_amount, 0) + ? WHERE id = ?",
                                    [$deductAmount, $rid]
                                );
                                Database::execute(
                                    "INSERT INTO rapbs_po_transactions (po_id, po_item_id, rapbs_item_id, unit_id, pos_code, amount, notes, created_by_user_id, created_at)
                                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())",
                                    [
                                        $poId,
                                        $itemId,
                                        $rid,
                                        $suid,
                                        (string)($sp['rapbs_pos_code'] ?? ''),
                                        $deductAmount,
                                        "Realisasi PO Gedung Bersama (1/{$splitCount}) {$po['po_number']} - {$item['description']}",
                                        Auth::id()
                                    ]
                                );
                                $totalDeductedRapbs += $deductAmount;
                            }
                        }
                    } elseif (!empty($item['rapbs_item_id'])) {
                        $rid = (int)$item['rapbs_item_id'];
                        $deductAmount = ((float)($item['actual_total_price'] ?? 0) > 0)
                            ? (float)$item['actual_total_price']
                            : (float)($item['estimated_total_price'] ?? 0);
                        if ($deductAmount > 0) {
                            Database::execute(
                                "UPDATE rapbs_items SET real_amount = COALESCE(real_amount, 0) + ? WHERE id = ?",
                                [$deductAmount, $rid]
                            );
                            Database::execute(
                                "INSERT INTO rapbs_po_transactions (po_id, po_item_id, rapbs_item_id, unit_id, pos_code, amount, notes, created_by_user_id, created_at)
                                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())",
                                [
                                    $poId,
                                    $itemId,
                                    $rid,
                                    (int)$po['unit_id'],
                                    (string)($item['rapbs_pos_code'] ?? ''),
                                    $deductAmount,
                                    'Realisasi PO ' . $po['po_number'] . ' - ' . $item['description'],
                                    Auth::id()
                                ]
                            );
                            $totalDeductedRapbs += $deductAmount;
                        }
                    }
                }
            }
            Database::execute("UPDATE purchase_orders SET rapbs_deducted_at = NOW() WHERE id = ?", [$poId]);
        }

        AuditLog::log('REALIZE_PO_COMPLETED', 'purchase_orders', $poId, null, [
            'po_number'            => $po['po_number'],
            'assets_added'         => $stockAdded,
            'rapbs_deducted_total' => $totalDeductedRapbs
        ]);

        $rapbsInfoMsg = $totalDeductedRapbs > 0
            ? " Anggaran RAPBS unit otomatis terpotong sebesar Rp " . number_format($totalDeductedRapbs, 0, ',', '.') . "."
            : "";

        $this->notifyDeputiPoCc(
            (int)$po['unit_id'],
            $poId,
            $po['po_number'],
            'PO Selesai & Masuk Stok',
            "Realisasi PO {$po['po_number']} telah selesai oleh Sarpras ({$stockAdded} item masuk stok aset unit).{$rapbsInfoMsg}",
            'success'
        );

        $this->setFlash('success', "Pengerjaan PO {$po['po_number']} selesai dan surat jalan telah diunggah! Barang-barang telah otomatis dimasukkan ke dalam stok/inventaris sistem ({$stockAdded} item tercatat).{$rapbsInfoMsg}");
        $this->redirect(Auth::baseUrl() . '/sarpras/po/detail/' . $poId);
    }

    public function poDelete(): void {
        $this->ensurePoEnhancementSchema();
        $this->requireRole('operator_yayasan');
        if (Auth::activeRoleName() !== 'operator_yayasan') {
            $this->setFlash('danger', 'Akses ditolak: Hanya Operator Yayasan yang berwenang menghapus pengajuan PO.');
            $this->redirect(Auth::baseUrl() . '/sarpras/po');
            return;
        }

        $poId = (int)($_POST['po_id'] ?? 0);
        $po = Database::fetch("SELECT * FROM purchase_orders WHERE id = ?", [$poId]);
        if (!$po) {
            $this->setFlash('danger', 'Data Purchase Order tidak ditemukan.');
            $this->redirect(Auth::baseUrl() . '/sarpras/po');
            return;
        }

        // Rollback pemotongan RAPBS jika PO sudah pernah direalisasikan
        $trxRows = Database::fetchAll("SELECT * FROM rapbs_po_transactions WHERE po_id = ?", [$poId]);
        foreach ($trxRows as $trx) {
            $amt = (float)($trx['amount'] ?? 0);
            $rid = (int)($trx['rapbs_item_id'] ?? 0);
            if ($amt > 0 && $rid > 0) {
                Database::execute(
                    "UPDATE rapbs_items SET real_amount = GREATEST(0, COALESCE(real_amount, 0) - ?) WHERE id = ?",
                    [$amt, $rid]
                );
            }
        }
        Database::execute("DELETE FROM rapbs_po_transactions WHERE po_id = ?", [$poId]);

        // Hapus stok aset otomatis yang berasal dari PO ini jika ada
        Database::execute("DELETE FROM assets WHERE po_id = ?", [$poId]);

        // Hapus riwayat revisi, split RAPBS, shared units, item PO, dan header PO (foto galeri tetap dipertahankan)
        Database::execute("DELETE FROM purchase_order_item_rapbs_splits WHERE po_id = ?", [$poId]);
        Database::execute("DELETE FROM purchase_order_shared_units WHERE po_id = ?", [$poId]);
        Database::execute("DELETE FROM purchase_order_revisions WHERE po_id = ?", [$poId]);
        Database::execute("DELETE FROM purchase_order_items WHERE po_id = ?", [$poId]);
        Database::execute("DELETE FROM purchase_orders WHERE id = ?", [$poId]);

        AuditLog::log('DELETE_PURCHASE_ORDER', 'purchase_orders', $poId, $po, null);
        $this->setFlash('success', "Pengajuan PO {$po['po_number']} berhasil dihapus permanen (beserta rollback anggaran RAPBS & aset hasil test bila ada).");
        $this->redirect(Auth::baseUrl() . '/sarpras/po');
    }

    // --- CETAK / PRINT FORMULIR PERMINTAAN BARANG (PO) ---
    public function poPrint(int $id): void {
        $this->ensurePoEnhancementSchema();
        $access = $this->checkSarprasAccess();
        $po = Database::fetch(
            "SELECT po.*, u.name as unit_name, u.code as unit_code, u.address as unit_address, u.phone as unit_phone, u.kop_title, u.kop_subtitle, u.logo_path 
             FROM purchase_orders po 
             LEFT JOIN units u ON po.unit_id = u.id 
             WHERE po.id = ?",
            [$id]
        );

        if (!$po) {
            die('Data PO tidak ditemukan.');
        }

        $sharedUnits = !empty($po['is_shared_building']) ? $this->getSharedPoUnits($id) : [];
        $sharedUnitIds = array_map(fn($u) => (int)$u['id'], $sharedUnits);

        if ($access['activeRole'] === 'deputi_pendidikan') {
            $deputiUnitIds = array_map('intval', DeputiController::getDeputiUnitIds((int)Auth::id()));
            $hasSharedDeputiAccess = !empty($po['is_shared_building']) && (
                (int)($po['shared_deputi_user_id'] ?? 0) === (int)Auth::id()
                || count(array_intersect($sharedUnitIds, $deputiUnitIds)) > 0
            );
            if (!in_array((int)$po['unit_id'], $deputiUnitIds, true) && !$hasSharedDeputiAccess) {
                die('Akses ditolak: Anda hanya dapat mencetak PO dari unit sekolah binaan Anda.');
            }
        } elseif (!$access['isYayasan'] && (int)$po['unit_id'] !== (int)$access['unitId']) {
            if (!(!empty($po['is_shared_building']) && in_array((int)$access['unitId'], $sharedUnitIds, true))) {
                die('Akses ditolak.');
            }
        }

        $items = Database::fetchAll("SELECT poi.*, c.name as category_name,
                                            ri.pos_code as rapbs_item_pos_code,
                                            ri.keterangan as rapbs_keterangan,
                                            ri.plan_amount as rapbs_plan_amount,
                                            ri.real_amount as rapbs_real_amount
                                     FROM purchase_order_items poi 
                                     LEFT JOIN asset_categories c ON poi.category_id = c.id 
                                     LEFT JOIN rapbs_items ri ON poi.rapbs_item_id = ri.id
                                     WHERE poi.po_id = ? 
                                     ORDER BY poi.item_no ASC", [$id]);

        $revisions = Database::fetchAll(
            "SELECT * FROM purchase_order_revisions WHERE po_id = ? ORDER BY created_at DESC, id DESC",
            [$id]
        );
        foreach ($revisions as &$rev) {
            $decoded = json_decode((string)($rev['changes_json'] ?? '[]'), true);
            $rev['changes'] = is_array($decoded) ? $decoded : [];
        }
        unset($rev);

        $deputiCcList = $this->getUnitDeputis((int)$po['unit_id']);
        $kepsekCcList = !empty($po['is_shared_building']) ? $this->getKepsekCcForUnits($sharedUnitIds) : [];
        $itemRapbsSplits = !empty($po['is_shared_building']) ? $this->getSharedPoItemSplits($id) : [];

        $this->view('sarpras/po_print', [
            'pageTitle'       => 'Formulir Permintaan Barang - ' . $po['po_number'],
            'po'              => $po,
            'items'           => $items,
            'revisions'       => $revisions,
            'deputiCcList'    => $deputiCcList,
            'kepsekCcList'    => $kepsekCcList,
            'sharedUnits'     => $sharedUnits,
            'itemRapbsSplits' => $itemRapbsSplits
        ], null);
    }

    // =========================================================================
    // 4. BERITA ACARA SCRAP (PENYATAAN BARANG SCRAP - FORM F30)
    // =========================================================================
    public function scrapIndex(): void {
        $access = $this->checkSarprasAccess();
        $isYayasan = $access['isYayasan'];
        $userUnitId = $access['unitId'];

        $unitFilter = $isYayasan ? (isset($_GET['unit_id']) && $_GET['unit_id'] !== '' ? (int)$_GET['unit_id'] : null) : $userUnitId;

        $where = ["1=1"];
        $params = [];
        if ($unitFilter !== null) {
            $where[] = "sr.unit_id = ?";
            $params[] = $unitFilter;
        }

        $whereClause = implode(" AND ", $where);
        $reports = Database::fetchAll(
            "SELECT sr.*, u.name as unit_name, u.code as unit_code,
                    COUNT(sri.id) as total_items,
                    SUM(sri.quantity) as total_scrapped_qty
             FROM scrap_reports sr
             LEFT JOIN units u ON sr.unit_id = u.id
             LEFT JOIN scrap_report_items sri ON sr.id = sri.scrap_report_id
             WHERE {$whereClause}
             GROUP BY sr.id
             ORDER BY sr.id DESC",
            $params
        );

        $units = Database::fetchAll("SELECT * FROM units ORDER BY id ASC");

        $this->view('sarpras/scrap_index', [
            'pageTitle'    => 'Berita Acara Pernyataan Barang Scrap (F30)',
            'reports'      => $reports,
            'units'        => $units,
            'access'       => $access,
            'selectedUnit' => $unitFilter
        ]);
    }

    public function scrapCreate(): void {
        $access = $this->checkSarprasAccess();
        $unitId = $access['unitId'];
        $unit = Database::fetch("SELECT * FROM units WHERE id = ?", [$unitId]);
        $units = Database::fetchAll("SELECT * FROM units ORDER BY id ASC");

        // Daftar aset aktif di unit ini yang bisa di-scrap (mengambil dari data barang yang sudah masuk sistem)
        $assets = Database::fetchAll(
            "SELECT a.*, c.name as category_name, COALESCE(e.nama, a.user_holder_name) as holder_name 
             FROM assets a 
             LEFT JOIN asset_categories c ON a.category_id = c.id 
             LEFT JOIN employees e ON a.user_holder_id = e.id 
             WHERE a.unit_id = ? AND a.status = 'Aktif' 
             ORDER BY a.name ASC",
            [$unitId]
        );

        // Hari dan tanggal hari ini dalam bahasa Indonesia
        $hariIndo = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
        $dayName = $hariIndo[date('w')];
        $todayDate = date('Y-m-d');

        // Suggest Report Number: F30/BAS/{UNIT}/{YEAR}/{SEQ}
        $uCode = $unit['code'] ?? 'AIS';
        $year = date('Y');
        $last = Database::fetch("SELECT id FROM scrap_reports ORDER BY id DESC LIMIT 1");
        $nextSeq = sprintf("%03d", ($last['id'] ?? 0) + 1);
        $suggestedNum = "F30/BAS/{$uCode}/{$year}/{$nextSeq}";

        $this->view('sarpras/scrap_create', [
            'pageTitle'    => 'Buat Berita Acara Pernyataan Barang Scrap',
            'unit'         => $unit,
            'units'        => $units,
            'assets'       => $assets,
            'dayName'      => $dayName,
            'todayDate'    => $todayDate,
            'suggestedNum' => $suggestedNum,
            'access'       => $access
        ]);
    }

    public function scrapSave(): void {
        $access = $this->checkSarprasAccess();
        $unitId = $access['isYayasan'] ? (int)($_POST['unit_id'] ?? $access['unitId']) : $access['unitId'];
        
        $reportNumber = trim($_POST['report_number'] ?? '');
        $formCode = trim($_POST['form_code'] ?? 'F30');
        $reportDate = trim($_POST['report_date'] ?? date('Y-m-d'));
        $dayName = trim($_POST['day_name'] ?? 'Rabu');
        $reason = trim($_POST['reason'] ?? '');
        $takenByName = trim($_POST['taken_by_name'] ?? '');
        $takenByDate = !empty($_POST['taken_by_date']) ? trim($_POST['taken_by_date']) : null;
        $preparedByName = trim($_POST['prepared_by_name'] ?? 'Hasan Basri');
        $preparedByTitle = trim($_POST['prepared_by_title'] ?? 'Sarpras');
        $approvedByName = trim($_POST['approved_by_name'] ?? 'Yona Melinda, B.Eng');
        $approvedByTitle = trim($_POST['approved_by_title'] ?? 'Deputi Direktur AIS');

        if (empty($reportNumber) || empty($reason)) {
            $this->setFlash('danger', 'Nomor Berita Acara dan Sebab di-scrap wajib diisi.');
            $this->redirect(Auth::baseUrl() . '/sarpras/scrap/create');
            return;
        }

        // Check unique report number
        $chk = Database::fetch("SELECT id FROM scrap_reports WHERE report_number = ?", [$reportNumber]);
        if ($chk) {
            $reportNumber .= '/' . rand(10, 99);
        }

        Database::execute(
            "INSERT INTO scrap_reports (report_number, form_code, unit_id, report_date, day_name, reason, 
             status, taken_by_name, taken_by_date, prepared_by_name, prepared_by_title, approved_by_name, 
             approved_by_title, created_by_user_id) 
             VALUES (?, ?, ?, ?, ?, ?, 'Disetujui', ?, ?, ?, ?, ?, ?, ?)",
            [$reportNumber, $formCode, $unitId, $reportDate, $dayName, $reason, $takenByName, $takenByDate, $preparedByName, $preparedByTitle, $approvedByName, $approvedByTitle, Auth::id()]
        );

        $reportId = (int)Database::lastInsertId();

        // Process Scrap Items:
        // "barang yang di muat ke dalam berita acara scrap otomatis akan langsung dikeluarkan dari system dan sistem akan menghapus dari stock"
        // "sedangkan berita acara scrap hanya tinggal mengambil dari data barang yang sudah masuk ke system"
        $assetIds = $_POST['asset_id'] ?? [];
        $itemNames = $_POST['item_name'] ?? [];
        $quantities = $_POST['quantity'] ?? [];
        $respPersons = $_POST['responsible_person'] ?? [];
        $notes = $_POST['notes'] ?? [];

        $scrappedCount = 0;

        foreach ($itemNames as $i => $name) {
            $name = trim($name);
            if (empty($name)) continue;

            $assetId = !empty($assetIds[$i]) ? (int)$assetIds[$i] : null;
            $qty = max(1, (int)($quantities[$i] ?? 1));
            $resp = trim($respPersons[$i] ?? $approvedByName);
            $note = trim($notes[$i] ?? '');

            // Foto barang diambil otomatis dari data barang yang sudah ada di sistem
            $photoPath = null;
            if ($assetId > 0) {
                $existAsset = Database::fetch("SELECT photo, name FROM assets WHERE id = ?", [$assetId]);
                if ($existAsset && !empty($existAsset['photo'])) {
                    $photoPath = $existAsset['photo'];
                }
            }

            // Jika ada upload foto fisik baru saat scrap
            if (!empty($_FILES['scrap_photo']['name'][$i]) && $_FILES['scrap_photo']['error'][$i] === UPLOAD_ERR_OK) {
                $fileArr = [
                    'name'     => $_FILES['scrap_photo']['name'][$i],
                    'type'     => $_FILES['scrap_photo']['type'][$i],
                    'tmp_name' => $_FILES['scrap_photo']['tmp_name'][$i],
                    'error'    => $_FILES['scrap_photo']['error'][$i],
                    'size'     => $_FILES['scrap_photo']['size'][$i]
                ];
                $up = Uploader::upload($fileArr, 'scrap_photos');
                if ($up['success']) {
                    $photoPath = $up['file_path'];
                }
            }

            Database::execute(
                "INSERT INTO scrap_report_items (scrap_report_id, asset_id, item_name, quantity, responsible_person, photo, notes) 
                 VALUES (?, ?, ?, ?, ?, ?, ?)",
                [$reportId, $assetId, $name, $qty, $resp, $photoPath, $note]
            );

            // OTOMATIS KELUARKAN DARI SISTEM & HAPUS DARI STOK AKTIF
            if ($assetId > 0) {
                Database::execute(
                    "UPDATE assets SET status = 'Scrapped', stock_status = 'Scrapped', condition_status = 'Afkir/Scrap', 
                     notes = CONCAT(COALESCE(notes, ''), ' [Di-scrap via BA ', ? , ' tgl ', ? , ']'), updated_at = NOW() 
                     WHERE id = ?",
                    [$reportNumber, $reportDate, $assetId]
                );
                $scrappedCount++;
            }
        }

        AuditLog::log('CREATE_SCRAP_REPORT', 'scrap_reports', $reportId, null, [
            'report_number'   => $reportNumber,
            'scrapped_assets' => $scrappedCount
        ]);

        $this->setFlash('success', "Berita Acara Scrap ({$reportNumber}) berhasil diterbitkan! {$scrappedCount} barang otomatis telah dikeluarkan dan dihapus dari stok aktif sistem.");
        $this->redirect(Auth::baseUrl() . '/sarpras/scrap/detail/' . $reportId);
    }

    public function scrapDetail(int $id): void {
        $access = $this->checkSarprasAccess();
        $report = Database::fetch(
            "SELECT sr.*, u.name as unit_name, u.code as unit_code, u.address as unit_address 
             FROM scrap_reports sr 
             LEFT JOIN units u ON sr.unit_id = u.id 
             WHERE sr.id = ?",
            [$id]
        );

        if (!$report) {
            $this->setFlash('danger', 'Data Berita Acara Scrap tidak ditemukan.');
            $this->redirect(Auth::baseUrl() . '/sarpras/scrap');
            return;
        }

        $items = Database::fetchAll(
            "SELECT sri.*, a.asset_code 
             FROM scrap_report_items sri 
             LEFT JOIN assets a ON sri.asset_id = a.id 
             WHERE sri.scrap_report_id = ? 
             ORDER BY sri.id ASC",
            [$id]
        );

        $this->view('sarpras/scrap_detail', [
            'pageTitle' => 'Detail Berita Acara Scrap ' . $report['report_number'],
            'report'    => $report,
            'items'     => $items,
            'access'    => $access
        ]);
    }

    // --- CETAK / PRINT FORMULIR BERITA ACARA SCRAP (F30) ---
    public function scrapPrint(int $id): void {
        $this->checkSarprasAccess();
        $report = Database::fetch(
            "SELECT sr.*, u.name as unit_name, u.code as unit_code, u.address as unit_address, u.phone as unit_phone, u.kop_title, u.kop_subtitle, u.logo_path 
             FROM scrap_reports sr 
             LEFT JOIN units u ON sr.unit_id = u.id 
             WHERE sr.id = ?",
            [$id]
        );

        if (!$report) {
            die('Data Berita Acara Scrap tidak ditemukan.');
        }

        $items = Database::fetchAll(
            "SELECT sri.*, a.asset_code 
             FROM scrap_report_items sri 
             LEFT JOIN assets a ON sri.asset_id = a.id 
             WHERE sri.scrap_report_id = ? 
             ORDER BY sri.id ASC",
            [$id]
        );

        $this->view('sarpras/scrap_print', [
            'pageTitle' => 'Berita Acara Pernyataan Barang Scrap - ' . $report['report_number'],
            'report'    => $report,
            'items'     => $items
        ], null);
    }

    // --- VIEW / STREAM FILE UPLOADS ---
    public function viewFile(): void {
        $this->requireAuth();
        $file = $_GET['file'] ?? '';
        if (empty($file)) {
            http_response_code(400);
            die('Berkas tidak ditentukan.');
        }

        $cleanFile = ltrim(str_replace(['..', '\\'], ['', '/'], $file), '/');

        // 1. Cek storage/uploads
        $storageRel = preg_replace('#^(storage/uploads/|uploads/)#', '', $cleanFile);
        $storageBase = dirname(__DIR__, 2) . '/storage/uploads';
        $storageFull = realpath($storageBase . '/' . $storageRel);
        $realStorageBase = realpath($storageBase);

        if ($storageFull && $realStorageBase && strpos($storageFull, $realStorageBase) === 0 && is_file($storageFull)) {
            Uploader::stream($storageRel, null, false);
            return;
        }

        // 2. Cek public/uploads atau public/
        $publicRel = preg_replace('#^public/#', '', $cleanFile);
        $publicBase = dirname(__DIR__, 2) . '/public';
        $publicFull = realpath($publicBase . '/' . $publicRel);
        $realPublicBase = realpath($publicBase);

        if ($publicFull && $realPublicBase && strpos($publicFull, $realPublicBase) === 0 && is_file($publicFull)) {
            while (ob_get_level() > 0) ob_end_clean();
            $mime = mime_content_type($publicFull) ?: 'application/octet-stream';
            header('Content-Type: ' . $mime);
            header('Content-Length: ' . filesize($publicFull));
            header('Cache-Control: public, max-age=86400');
            readfile($publicFull);
            exit;
        }

        // 3. Fallback standar Uploader::stream
        Uploader::stream($cleanFile, null, false);
    }
}
