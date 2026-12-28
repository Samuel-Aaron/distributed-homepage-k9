<?php
/**
 * app/lib/kunjungan.php — Pencatatan kunjungan, form check-in, dan riwayat (T-02/T-03/T-04/T-08).
 *
 * Setiap kali halaman dibuka atau pengunjung mengisi check-in, satu baris disimpan
 * ke tabel `kunjungan` (didahului antrean lokal agar aman saat database mati):
 *   - route_id       : server fisik yang melayani request (MEMBER_ROUTE dari .env)
 *   - target_member  : profil/halaman yang dilihat (m0..m2, atau 'app' untuk dashboard)
 *   - is_failover    : 1 jika server ini melayani profil milik anggota lain
 *   - jenis          : 'auto' (kunjungan halaman) atau 'checkin' (form buku tamu)
 *   - nama, pesan    : diisi pada jenis 'checkin'
 *   - ip_hash        : SHA-256 dari IP (IP asli tidak pernah disimpan)
 */

require_once __DIR__ . '/env.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helper.php';
require_once __DIR__ . '/offline_queue.php';

/**
 * Lokasi file antrean offline kunjungan lokal.
 */
function kunjungan_queue_path(): string
{
    return dirname(__DIR__) . '/storage/pending_sync.json';
}

/**
 * Daftar rute anggota yang valid pada kelompok ini.
 */
function daftar_target_valid(): array
{
    return ['app', 'm0', 'm1', 'm2'];
}

/**
 * Ambil jumlah data yang masih menunggu sinkronisasi di antrean lokal.
 */
function jumlah_antrean_offline(): int
{
    return (new OfflineVisitQueue(kunjungan_queue_path()))->pendingCount();
}

/**
 * Catat satu kunjungan otomatis (jenis 'auto').
 *
 * @param PDO|null $pdo           Koneksi dari db(); null = database mati.
 * @param string   $targetMember  Halaman yang dilihat: m0..m2 atau 'app'.
 * @return bool                   true jika tersimpan di antrean/DB, false jika dilewati/gagal.
 */
function catat_kunjungan(?PDO $pdo, string $targetMember): bool
{
    // Hanya catat pemuatan halaman biasa, bukan HEAD/POST/dll.
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        return false;
    }

    // Cegah pencatatan ganda dalam satu request.
    static $sudahDicatat = false;
    if ($sudahDicatat) {
        return false;
    }

    $serverRoute = defined('MEMBER_ROUTE') ? MEMBER_ROUTE : (string) env('MEMBER_ROUTE', 'm0');
    $isFailover  = preg_match('/^m[0-2]$/', $targetMember) === 1 && $targetMember !== $serverRoute;
    $userAgent   = mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);

    try {
        $queue = new OfflineVisitQueue(kunjungan_queue_path());
        $accepted = $queue->record($pdo, [
            'event_id'      => bin2hex(random_bytes(16)),
            'route_id'      => $serverRoute,
            'target_member' => $targetMember,
            'is_failover'   => $isFailover ? 1 : 0,
            'jenis'         => 'auto',
            'ip_hash'       => get_ip_hash(),
            'user_agent'    => $userAgent,
            'occurred_at'   => time(),
        ]);
        $sudahDicatat = $accepted;
        return $accepted;
    } catch (Throwable $e) {
        error_log('[Kunjungan] Gagal mencatat kunjungan: ' . $e->getMessage());
        return false;
    }
}

/**
 * Validasi input Form Check-in di sisi server (T-03).
 *
 * Catatan keamanan: karakter seperti `<script>` atau tanda petik tidak ditolak
 * agar input tetap tersimpan apa adanya, aman dari SQL Injection lewat prepared
 * statement dan aman dari XSS lewat escaping `e()` saat ditampilkan.
 *
 * @param array $input Data mentah (mis. $_POST).
 * @return array{valid:bool, errors:array<string,string>, data:array{nama:string, pesan:string, target_member:string}}
 */
function validasi_checkin(array $input): array
{
    $nama   = is_string($input['nama'] ?? null) ? trim($input['nama']) : '';
    $pesan  = is_string($input['pesan'] ?? null) ? trim($input['pesan']) : '';
    $target = is_string($input['target_member'] ?? null) ? trim($input['target_member']) : 'app';

    $errors = [];

    if ($nama === '') {
        $errors['nama'] = 'Nama pengunjung wajib diisi.';
    } elseif (mb_strlen($nama, 'UTF-8') < 2) {
        $errors['nama'] = 'Nama pengunjung minimal 2 karakter.';
    } elseif (mb_strlen($nama, 'UTF-8') > 100) {
        $errors['nama'] = 'Nama pengunjung maksimal 100 karakter.';
    }

    if ($pesan === '') {
        $errors['pesan'] = 'Pesan check-in wajib diisi.';
    } elseif (mb_strlen($pesan, 'UTF-8') < 3) {
        $errors['pesan'] = 'Pesan check-in minimal 3 karakter.';
    } elseif (mb_strlen($pesan, 'UTF-8') > 255) {
        $errors['pesan'] = 'Pesan check-in maksimal 255 karakter.';
    }

    $validTargets = daftar_target_valid();
    if (!in_array($target, $validTargets, true)) {
        $errors['target_member'] = 'Pilihan laman tujuan tidak valid.';
        $target = 'app';
    }

    return [
        'valid'  => empty($errors),
        'errors' => $errors,
        'data'   => [
            'nama'          => $nama,
            'pesan'         => $pesan,
            'target_member' => $target,
        ],
    ];
}

/**
 * Simpan satu entri Check-in pengunjung (jenis 'checkin') melalui antrean T-08 (T-03).
 *
 * @param PDO|null $pdo
 * @param string   $nama
 * @param string   $pesan
 * @param string   $targetMember
 * @return array{ok:bool, mode:string, message:string}
 */
function simpan_checkin(?PDO $pdo, string $nama, string $pesan, string $targetMember = 'app'): array
{
    $serverRoute = defined('MEMBER_ROUTE') ? MEMBER_ROUTE : (string) env('MEMBER_ROUTE', 'm0');
    $isFailover  = preg_match('/^m[0-2]$/', $targetMember) === 1 && $targetMember !== $serverRoute;
    $userAgent   = mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);

    try {
        $queue = new OfflineVisitQueue(kunjungan_queue_path());
        $accepted = $queue->record($pdo, [
            'event_id'      => bin2hex(random_bytes(16)),
            'route_id'      => $serverRoute,
            'target_member' => $targetMember,
            'is_failover'   => $isFailover ? 1 : 0,
            'jenis'         => 'checkin',
            'nama'          => $nama,
            'pesan'         => $pesan,
            'ip_hash'       => get_ip_hash(),
            'user_agent'    => $userAgent,
            'occurred_at'   => time(),
        ]);

        if (!$accepted) {
            return [
                'ok'      => false,
                'mode'    => 'error',
                'message' => 'Gagal menyimpan check-in ke penyimpanan lokal. Silakan coba lagi.',
            ];
        }

        if ($pdo !== null && $queue->wasLastRecordSynced()) {
            return [
                'ok'      => true,
                'mode'    => 'db',
                'message' => 'Terima kasih! Check-in Anda berhasil tercatat di server ' . strtoupper($serverRoute) . '.',
            ];
        }

        return [
            'ok'      => true,
            'mode'    => 'offline',
            'message' => 'Database pusat sedang tidak terjangkau — check-in Anda tetap aman di antrean lokal dan akan otomatis tersinkronisasi saat database pulih.',
        ];
    } catch (Throwable $e) {
        error_log('[Check-in] Gagal menyimpan check-in: ' . $e->getMessage());
        return [
            'ok'      => false,
            'mode'    => 'error',
            'message' => 'Terjadi kesalahan saat memproses check-in.',
        ];
    }
}

/**
 * Ambil peta anggota dari database (dengan fallback statis jika DB mati).
 *
 * @return array<string, array{nama:string, nim:string}>
 */
function ambil_daftar_anggota(?PDO $pdo): array
{
    $fallback = [
        'm0' => ['nama' => 'Samuel Aaron', 'nim' => '103012580024'],
        'm1' => ['nama' => 'Marthin Tambunan', 'nim' => '103012580055'],
        'm2' => ['nama' => 'Akbar Saputra Hardian', 'nim' => '103012400193'],
    ];

    if ($pdo === null) {
        return $fallback;
    }

    try {
        $stmt = $pdo->query('SELECT route_id, nama, nim FROM anggota ORDER BY route_id ASC');
        $result = [];
        foreach ($stmt->fetchAll() as $row) {
            $result[$row['route_id']] = [
                'nama' => (string) $row['nama'],
                'nim'  => (string) $row['nim'],
            ];
        }
        return !empty($result) ? $result : $fallback;
    } catch (Throwable $e) {
        error_log('[Kunjungan] Gagal memuat daftar anggota: ' . $e->getMessage());
        return $fallback;
    }
}

/**
 * Ambil statistik ringkas dashboard (T-04).
 *
 * @return array{total:int, today:int, checkin_count:int, failover_count:int}
 */
function ambil_statistik_kunjungan(?PDO $pdo): array
{
    $stats = [
        'total'          => 0,
        'today'          => 0,
        'checkin_count'  => 0,
        'failover_count' => 0,
    ];

    if ($pdo === null) {
        return $stats;
    }

    try {
        $stmt = $pdo->query(
            "SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN DATE(created_at) = CURRENT_DATE THEN 1 ELSE 0 END) AS today,
                SUM(CASE WHEN jenis = 'checkin' THEN 1 ELSE 0 END) AS checkin_count,
                SUM(CASE WHEN is_failover = 1 THEN 1 ELSE 0 END) AS failover_count
             FROM kunjungan"
        );
        $row = $stmt->fetch();
        if ($row) {
            $stats['total']          = (int) ($row['total'] ?? 0);
            $stats['today']          = (int) ($row['today'] ?? 0);
            $stats['checkin_count']  = (int) ($row['checkin_count'] ?? 0);
            $stats['failover_count'] = (int) ($row['failover_count'] ?? 0);
        }
    } catch (Throwable $e) {
        error_log('[Dashboard] Gagal memuat statistik: ' . $e->getMessage());
    }

    return $stats;
}

/**
 * Ringkas string User-Agent mentah menjadi label perangkat, browser, dan OS yang rapi.
 *
 * @return array{icon:string, label:string, raw:string}
 */
function ringkas_user_agent(?string $ua): array
{
    $raw = trim((string) ($ua ?? ''));
    if ($raw === '') {
        return ['icon' => '🌐', 'label' => 'Perangkat tidak diketahui', 'raw' => ''];
    }

    $lower = strtolower($raw);

    // Deteksi klien CLI / bot pengujian
    if (str_contains($lower, 'curl/') || str_contains($lower, 'wget/') || str_contains($lower, 'powershell')) {
        $tool = str_contains($lower, 'curl/') ? 'cURL' : (str_contains($lower, 'powershell') ? 'PowerShell' : 'Wget');
        return ['icon' => '🤖', 'label' => $tool . ' · CLI', 'raw' => $raw];
    }
    if (str_contains($lower, 'bot') || str_contains($lower, 'crawler') || str_contains($lower, 'spider')) {
        return ['icon' => '🤖', 'label' => 'Bot / Crawler', 'raw' => $raw];
    }

    // Deteksi jenis perangkat
    $isMobile = str_contains($lower, 'mobile') || str_contains($lower, 'iphone') || (str_contains($lower, 'android') && !str_contains($lower, 'tablet'));
    $isTablet = str_contains($lower, 'ipad') || str_contains($lower, 'tablet');
    $icon     = $isTablet ? '📱' : ($isMobile ? '📱' : '💻');

    // Deteksi OS
    if (str_contains($lower, 'windows')) {
        $os = 'Windows';
    } elseif (str_contains($lower, 'iphone') || str_contains($lower, 'ipad') || str_contains($lower, 'ios')) {
        $os = 'iOS';
    } elseif (str_contains($lower, 'android')) {
        $os = 'Android';
    } elseif (str_contains($lower, 'mac os x') || str_contains($lower, 'macintosh')) {
        $os = 'macOS';
    } elseif (str_contains($lower, 'linux')) {
        $os = 'Linux';
    } else {
        $os = 'OS Lain';
    }

    // Deteksi browser (urutan penting karena Edge/Opera/Chrome saling memuat token lain)
    if (str_contains($lower, 'edg/') || str_contains($lower, 'edge/')) {
        $browser = 'Edge';
    } elseif (str_contains($lower, 'opr/') || str_contains($lower, 'opera')) {
        $browser = 'Opera';
    } elseif (str_contains($lower, 'firefox/')) {
        $browser = 'Firefox';
    } elseif (str_contains($lower, 'chrome/') || str_contains($lower, 'crios/')) {
        $browser = 'Chrome';
    } elseif (str_contains($lower, 'safari/')) {
        $browser = 'Safari';
    } else {
        $browser = 'Browser';
    }

    return [
        'icon'  => $icon,
        'label' => $browser . ' · ' . $os,
        'raw'   => $raw,
    ];
}

/**
 * Ambil riwayat kunjungan terbaru dengan paginasi (T-04).
 *
 * @param PDO|null $pdo
 * @param int      $page    Nomor halaman (mulai 1).
 * @param int      $perPage Jumlah baris per halaman (default 10).
 * @param string   $jenis   Filter tampilan cepat: 'all', 'checkin', atau 'auto'.
 * @return array{items:array, total:int, page:int, per_page:int, total_pages:int, from:int, to:int, error:?string}
 */
function ambil_riwayat_kunjungan(?PDO $pdo, int $page = 1, int $perPage = 10, string $jenis = 'all'): array
{
    $perPage = max(1, min(50, $perPage));
    $page    = max(1, $page);
    $jenis   = in_array($jenis, ['all', 'checkin', 'auto'], true) ? $jenis : 'all';

    $empty = [
        'items'       => [],
        'total'       => 0,
        'page'        => 1,
        'per_page'    => $perPage,
        'total_pages' => 1,
        'from'        => 0,
        'to'          => 0,
        'error'       => null,
    ];

    if ($pdo === null) {
        return $empty;
    }

    try {
        $whereSql = '';
        if ($jenis !== 'all') {
            $whereSql = 'WHERE k.jenis = :jenis';
        }

        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM kunjungan k {$whereSql}");
        if ($jenis !== 'all') {
            $countStmt->bindValue(':jenis', $jenis, PDO::PARAM_STR);
        }
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();

        $totalPages = max(1, (int) ceil($total / $perPage));
        $page       = min($page, $totalPages);
        $offset     = ($page - 1) * $perPage;

        $dataSql = "
            SELECT
                k.id,
                k.event_id,
                k.route_id,
                a.nama AS server_nama,
                k.target_member,
                k.is_failover,
                k.jenis,
                k.nama,
                k.pesan,
                k.ip_hash,
                k.user_agent,
                k.created_at
            FROM kunjungan k
            LEFT JOIN anggota a ON a.route_id = k.route_id
            {$whereSql}
            ORDER BY k.created_at DESC, k.id DESC
            LIMIT :limit OFFSET :offset
        ";

        $stmt = $pdo->prepare($dataSql);
        if ($jenis !== 'all') {
            $stmt->bindValue(':jenis', $jenis, PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $items = $stmt->fetchAll();
        $from  = $total > 0 ? ($offset + 1) : 0;
        $to    = $total > 0 ? min($offset + count($items), $total) : 0;

        return [
            'items'       => $items,
            'total'       => $total,
            'page'        => $page,
            'per_page'    => $perPage,
            'total_pages' => $totalPages,
            'from'        => $from,
            'to'          => $to,
            'error'       => null,
        ];
    } catch (Throwable $e) {
        error_log('[Dashboard] Gagal memuat riwayat kunjungan: ' . $e->getMessage());
        $empty['error'] = 'Riwayat kunjungan gagal dimuat dari database.';
        return $empty;
    }
}
