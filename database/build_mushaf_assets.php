<?php
/**
 * Builder Satu Kali: Dataset Mushaf Madinah 15 Baris (604 Halaman) Full Lokal
 * Sumber: Quran.com API v4 (King Fahd Complex / KFGQPC)
 * Output:
 *   - public/assets/mushaf/index.json
 *   - public/assets/mushaf/juz_01.json ... juz_30.json
 * Jalankan via CLI: php database/build_mushaf_assets.php
 */

if (php_sapi_name() !== 'cli') {
    exit("Script ini hanya boleh dijalankan melalui CLI.\n");
}

$outDir = dirname(__DIR__) . '/public/assets/mushaf';
if (!is_dir($outDir)) {
    mkdir($outDir, 0775, true);
}

function httpGetJson(string $url, int $retries = 3): ?array {
    for ($i = 0; $i < $retries; $i++) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_USERAGENT => 'MASEKO-Mushaf-Builder/1.0',
        ]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code === 200 && $body) {
            $decoded = json_decode($body, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        usleep(300000);
    }
    return null;
}

echo "1. Mengambil daftar 114 surah...\n";
$chaptersData = httpGetJson('https://api.quran.com/api/v4/chapters?language=id');
$surahs = [];
if (!empty($chaptersData['chapters'])) {
    foreach ($chaptersData['chapters'] as $ch) {
        $surahs[] = [
            'num' => (int)$ch['id'],
            'name_id' => $ch['name_simple'] ?? ('Surah ' . $ch['id']),
            'name_ar' => $ch['name_arabic'] ?? '',
            'verses' => (int)($ch['verses_count'] ?? 0),
            'start_page' => (int)($ch['pages'][0] ?? 1),
            'end_page' => (int)($ch['pages'][1] ?? 1),
        ];
    }
}
if (count($surahs) !== 114) {
    fwrite(STDERR, "Gagal mengambil daftar 114 surah dari api.quran.com.\n");
    exit(1);
}
echo "   OK: " . count($surahs) . " surah berhasil diambil.\n";

echo "2. Mengambil 604 halaman Mushaf Madinah (batch paralel)...\n";
$pagesData = [];
$pageToJuz = [];
$juzStartPage = [];
$batchSize = 12;

for ($start = 1; $start <= 604; $start += $batchSize) {
    $end = min(604, $start + $batchSize - 1);
    $pending = range($start, $end);
    $attempt = 0;

    while (!empty($pending) && $attempt < 4) {
        $attempt++;
        $mh = curl_multi_init();
        $handles = [];
        foreach ($pending as $p) {
            $url = "https://api.quran.com/api/v4/verses/by_page/{$p}?words=true&word_fields=text_uthmani,line_number&per_page=50";
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_USERAGENT => 'MASEKO-Mushaf-Builder/1.0',
            ]);
            curl_multi_add_handle($mh, $ch);
            $handles[$p] = $ch;
        }

        $running = null;
        do {
            $mrc = curl_multi_exec($mh, $running);
            if ($running > 0) {
                curl_multi_select($mh, 0.2);
            }
        } while ($running > 0 && $mrc === CURLM_OK);

        $failed = [];
        foreach ($handles as $p => $ch) {
            $body = curl_multi_getcontent($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);

            if ($code === 200 && $body) {
                $json = json_decode($body, true);
                if (!empty($json['verses']) && is_array($json['verses'])) {
                    $pagesData[$p] = $json['verses'];
                    continue;
                }
            }
            $failed[] = $p;
        }
        curl_multi_close($mh);
        $pending = $failed;
        if (!empty($pending)) {
            usleep(400000);
        }
    }

    if (!empty($pending)) {
        fwrite(STDERR, "Gagal mengambil halaman: " . implode(', ', $pending) . "\n");
        exit(1);
    }

    if ($end % 60 === 0 || $end === 604) {
        echo "   Progress: {$end} / 604 halaman\n";
    }
}

echo "3. Menyusun struktur baris (1-15) per halaman & mengelompokkan per Juz...\n";
$juzBuckets = [];
for ($j = 1; $j <= 30; $j++) {
    $juzBuckets[$j] = [];
}

for ($p = 1; $p <= 604; $p++) {
    $verses = $pagesData[$p];
    $juzNum = (int)($verses[0]['juz_number'] ?? 1);
    if ($juzNum < 1) $juzNum = 1;
    if ($juzNum > 30) $juzNum = 30;

    $pageToJuz[(string)$p] = $juzNum;
    if (!isset($juzStartPage[(string)$juzNum])) {
        $juzStartPage[(string)$juzNum] = $p;
    }

    $linesMap = [];
    foreach ($verses as $v) {
        $vKey = $v['verse_key'] ?? '1:1';
        $parts = explode(':', $vKey);
        $surahNum = (int)($parts[0] ?? 1);
        $ayahNum = (int)($parts[1] ?? 1);

        $words = $v['words'] ?? [];
        foreach ($words as $w) {
            $ln = (int)($w['line_number'] ?? 0);
            if ($ln <= 0) continue;

            $charType = (string)($w['char_type_name'] ?? 'word');
            $txt = trim((string)($w['text_uthmani'] ?? ''));

            if (!isset($linesMap[$ln])) {
                $linesMap[$ln] = [
                    'ln' => $ln,
                    'segs' => [],
                    'ns' => [],
                ];
            }

            $segKey = $surahNum . ':' . $ayahNum;
            if (!isset($linesMap[$ln]['segs'][$segKey])) {
                $linesMap[$ln]['segs'][$segKey] = [
                    's' => $surahNum,
                    'a' => $ayahNum,
                    'words' => [],
                    'end' => 0,
                ];
            }

            if ($charType === 'end') {
                $linesMap[$ln]['segs'][$segKey]['end'] = 1;
            } elseif ($txt !== '') {
                $linesMap[$ln]['segs'][$segKey]['words'][] = $txt;
            }

            // Tandai bila ayat 1 kata pertama dimulai di baris ini
            if ($ayahNum === 1 && (int)($w['position'] ?? 0) === 1) {
                if (!in_array($surahNum, $linesMap[$ln]['ns'], true)) {
                    $linesMap[$ln]['ns'][] = $surahNum;
                }
            }
        }
    }

    ksort($linesMap);
    $linesOut = [];
    foreach ($linesMap as $ln => $item) {
        $segsOut = [];
        foreach ($item['segs'] as $seg) {
            $segsOut[] = [
                's' => $seg['s'],
                'a' => $seg['a'],
                't' => implode(' ', $seg['words']),
                'end' => $seg['end'],
            ];
        }
        $row = [
            'ln' => $item['ln'],
            'segs' => $segsOut,
        ];
        if (!empty($item['ns'])) {
            $row['ns'] = $item['ns'];
        }
        $linesOut[] = $row;
    }

    if (empty($linesOut)) {
        fwrite(STDERR, "Halaman {$p} memiliki 0 baris!\n");
        exit(1);
    }

    $juzBuckets[$juzNum][(string)$p] = [
        'p' => $p,
        'j' => $juzNum,
        'lines' => $linesOut,
    ];
}

echo "4. Menulis 30 file juz_XX.json & index.json...\n";
$totalPagesWritten = 0;
foreach ($juzBuckets as $j => $pages) {
    $file = sprintf('%s/juz_%02d.json', $outDir, $j);
    $payload = [
        'juz' => $j,
        'pages' => $pages,
    ];
    file_put_contents($file, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $totalPagesWritten += count($pages);
}

$indexFile = $outDir . '/index.json';
file_put_contents($indexFile, json_encode([
    'totalPages' => 604,
    'pageToJuz' => $pageToJuz,
    'juzStartPage' => $juzStartPage,
    'surahs' => $surahs,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

echo "SELESAI! Total halaman ditulis: {$totalPagesWritten} / 604.\n";
