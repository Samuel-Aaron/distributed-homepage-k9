<?php
/**
 * app/index.php — Dashboard Utama Aplikasi Bersama (Penghitung Kunjungan Terdistribusi)
 *
 * Fitur terintegrasi:
 * - T-01: Pure .env & PDO fail-safe
 * - T-02: Pencatatan kunjungan otomatis
 * - T-03: Form Check-in (tulis) dengan token CSRF & validasi ganda (JS + PHP)
 * - T-04: Daftar Riwayat Kunjungan (baca) & paginasi 10 data/halaman
 * - T-07: Banner status server & failover
 * - T-08: Offline buffer & auto-synchronize
 */

require_once __DIR__ . '/lib/env.php';

// Tetapkan identitas server fisik dari .env jika belum ada
if (!defined('MEMBER_ROUTE')) {
    define('MEMBER_ROUTE', env('MEMBER_ROUTE', 'm0'));
    define('MEMBER_NAMA',  env('MEMBER_NAMA', 'Samuel Aaron'));
    define('MEMBER_NIM',   env('MEMBER_NIM', '103012580024'));
}

require_once __DIR__ . '/lib/kunjungan.php';

// Izinkan embed iframe hanya dari origin yang sama (melindungi dari clickjacking pihak ketiga)
if (!headers_sent()) {
    header('X-Frame-Options: SAMEORIGIN');
}

// Pastikan sesi & token CSRF aktif sebelum output apa pun (untuk PRG flash & CSRF)
$csrfToken = csrf_token();

$pdo         = db();
$dbConnected = ($pdo !== null);
$serverRoute = defined('MEMBER_ROUTE') ? MEMBER_ROUTE : 'm0';

// Mode embed iframe (?embed=1) agar pas disematkan di personal page tanpa banner ganda
$isEmbed = (is_scalar($_GET['embed'] ?? null) && (string) $_GET['embed'] === '1')
    || (is_scalar($_POST['embed'] ?? null) && (string) $_POST['embed'] === '1');

// State form check-in (T-03)
$formErrors = [];
$rawFrom    = is_string($_GET['from'] ?? null)
    ? $_GET['from']
    : (is_string($_POST['from'] ?? null) ? $_POST['from'] : '');
$embedFrom  = in_array($rawFrom, daftar_target_valid(), true) ? $rawFrom : '';
$oldInput   = [
    'nama'          => '',
    'pesan'         => '',
    'target_member' => $embedFrom !== '' ? $embedFrom : $serverRoute,
];

// Proses pengiriman Form Check-in (POST -> Redirect -> GET)
$postAction = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $postAction === 'checkin') {
    $submittedToken = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : null;

    if (!csrf_verify($submittedToken)) {
        http_response_code(403);
        $formErrors['csrf'] = 'Token keamanan (CSRF) tidak valid atau sesi telah kedaluwarsa. Muat ulang halaman lalu kirim ulang.';
        $rawTarget = is_string($_POST['target_member'] ?? null) ? $_POST['target_member'] : '';
        $oldInput = [
            'nama'          => is_string($_POST['nama'] ?? null) ? trim($_POST['nama']) : '',
            'pesan'         => is_string($_POST['pesan'] ?? null) ? trim($_POST['pesan']) : '',
            'target_member' => in_array($rawTarget, daftar_target_valid(), true)
                ? $rawTarget
                : $serverRoute,
        ];
    } else {
        $validation = validasi_checkin($_POST);
        $oldInput   = $validation['data'];

        if (!$validation['valid']) {
            http_response_code(422);
            $formErrors = $validation['errors'];
        } else {
            $result = simpan_checkin(
                $pdo,
                $validation['data']['nama'],
                $validation['data']['pesan'],
                $validation['data']['target_member']
            );

            if ($result['ok']) {
                $_SESSION['flash'] = [
                    'type'    => $result['mode'] === 'offline' ? 'warning' : 'success',
                    'message' => $result['message'],
                ];
                $redirectParams = ['tab' => 'checkin'];
                if ($isEmbed) {
                    $redirectParams['embed'] = '1';
                }
                if ($embedFrom !== '') {
                    $redirectParams['from'] = $embedFrom;
                }
                header('Location: index.php?' . http_build_query($redirectParams) . '#riwayat', true, 303);
                exit;
            }

            http_response_code(500);
            $formErrors['general'] = $result['message'];
        }
    }
}

// T-02 + T-08: catat kunjungan otomatis pada GET penuh (lewati saat embed iframe agar tidak ganda)
if (!$isEmbed) {
    catat_kunjungan($pdo, 'app');
}

// Ambil flash message hasil redirect PRG jika ada
$flash = null;
if (!empty($_SESSION['flash']) && is_array($_SESSION['flash'])) {
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
}

// Parameter tab & paginasi (T-04)
$allowedTabs = ['all', 'checkin', 'auto'];
$rawTab      = is_string($_GET['tab'] ?? null) ? $_GET['tab'] : 'all';
$activeTab   = in_array($rawTab, $allowedTabs, true) ? $rawTab : 'all';
$currentPage = max(1, (int) (is_scalar($_GET['page'] ?? null) ? $_GET['page'] : 1));
$perPage     = 10;

// Ambil data dashboard & riwayat
$anggotaMap   = ambil_daftar_anggota($pdo);
$stats        = ambil_statistik_kunjungan($pdo);
$pendingCount = jumlah_antrean_offline();
$riwayat      = ambil_riwayat_kunjungan($pdo, $currentPage, $perPage, $activeTab);

/**
 * Buat URL relatif untuk navigasi tab/paginasi (mempertahankan mode embed bila aktif).
 */
function build_app_url(array $params = [], string $hash = '#riwayat', bool $isEmbed = false, string $embedFrom = ''): string
{
    if ($isEmbed) {
        $params = array_merge(['embed' => '1'], $params);
    }
    if ($embedFrom !== '') {
        $params = array_merge(['from' => $embedFrom], $params);
    }
    $query = http_build_query(array_filter($params, static fn($v) => $v !== null && $v !== ''));
    return 'index.php' . ($query !== '' ? '?' . $query : '') . $hash;
}

/**
 * Hitung deret nomor halaman ringkas dengan elipsis.
 *
 * @return array<int, int|string>
 */
function build_page_window(int $current, int $total): array
{
    if ($total <= 7) {
        return range(1, $total);
    }

    $pages = [1];
    $start = max(2, $current - 1);
    $end   = min($total - 1, $current + 1);

    if ($start > 2) {
        $pages[] = '...';
    }
    for ($i = $start; $i <= $end; $i++) {
        $pages[] = $i;
    }
    if ($end < $total - 1) {
        $pages[] = '...';
    }
    $pages[] = $total;

    return $pages;
}

/**
 * Format timestamp SQL ke format lokal yang mudah dibaca.
 */
function fmt_waktu(?string $datetime): string
{
    if (empty($datetime)) {
        return '–';
    }
    $ts = strtotime($datetime);
    if ($ts === false) {
        return $datetime;
    }
    $bulan = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
        7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];
    return date('d', $ts) . ' ' . $bulan[(int) date('n', $ts)] . ' ' . date('Y, H:i:s', $ts);
}

$targetOptions = [
    'app' => 'Dashboard Umum (app)',
];
foreach ($anggotaMap as $routeId => $info) {
    $targetOptions[$routeId] = strtoupper($routeId) . ' · ' . $info['nama'];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Kunjungan Terdistribusi — Kelompok 9</title>
    <link rel="stylesheet" href="assets/app.css">
</head>
<body class="<?= $isEmbed ? 'is-embed' : '' ?>">
    <?php
    if (!$isEmbed) {
        $activeMember = 'app';
        include __DIR__ . '/partials/served_by.php';
    }
    ?>

    <main class="container">
        <header class="page-header card">
            <div class="header-top">
                <div>
                    <h1 class="page-title">📊 Dashboard Penghitung Kunjungan Terdistribusi</h1>
                    <p class="page-subtitle">
                        Aplikasi bersama Kelompok 9 untuk mencatat kunjungan, buku tamu check-in lintas server, dan monitoring failover.
                    </p>
                </div>
                <div class="status-group">
                    <?php if ($dbConnected): ?>
                        <span class="pill pill-ok">● Database Terhubung</span>
                    <?php else: ?>
                        <span class="pill pill-err">○ Database Terputus (Mode Buffer)</span>
                    <?php endif; ?>

                    <?php if ($pendingCount > 0): ?>
                        <span class="pill pill-warn" title="Data akan otomatis dikirim ke DB pusat saat koneksi pulih">
                            ⏳ <?= e(fmt_angka($pendingCount)) ?> Antrean Offline
                        </span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="header-actions">
                <?php if ($isEmbed): ?>
                    <a href="<?= e(build_app_url([], '', false, $embedFrom)) ?>" class="btn-link" target="_top">↗ Buka Layar Penuh</a>
                <?php else: ?>
                    <a href="../" class="btn-link">← Kembali ke Halaman Personal</a>
                <?php endif; ?>
                <a href="#checkin" class="btn-link">✍️ Isi Check-in</a>
                <a href="#riwayat" class="btn-link">📜 Lihat Riwayat</a>
            </div>
        </header>

        <?php if ($flash !== null): ?>
            <div class="alert alert-<?= e($flash['type'] ?? 'success') ?>" role="status">
                <?= e($flash['message'] ?? '') ?>
            </div>
        <?php endif; ?>

        <section class="stats-grid" aria-label="Ringkasan statistik kunjungan">
            <article class="card stat-card">
                <h2 class="stat-label">Total Kunjungan</h2>
                <p class="stat-value"><?= e(fmt_angka($stats['total'])) ?></p>
                <span class="stat-hint">Akumulasi seluruh server</span>
            </article>
            <article class="card stat-card">
                <h2 class="stat-label">Kunjungan Hari Ini</h2>
                <p class="stat-value"><?= e(fmt_angka($stats['today'])) ?></p>
                <span class="stat-hint">Tercatat hari ini</span>
            </article>
            <article class="card stat-card">
                <h2 class="stat-label">Total Check-in</h2>
                <p class="stat-value"><?= e(fmt_angka($stats['checkin_count'])) ?></p>
                <span class="stat-hint">Pesan buku tamu pengunjung</span>
            </article>
            <article class="card stat-card">
                <h2 class="stat-label">Penyelamatan Failover</h2>
                <p class="stat-value"><?= e(fmt_angka($stats['failover_count'])) ?></p>
                <span class="stat-hint">Dilayani server cadangan</span>
            </article>
        </section>

        <section id="checkin" class="card section-card" aria-labelledby="checkin-heading">
            <div class="section-head">
                <div>
                    <h2 id="checkin-heading" class="section-title">✍️ Form Check-in Pengunjung</h2>
                    <p class="section-desc">
                        Tinggalkan nama dan pesan Anda. Data otomatis mencatat server penerima
                        <strong><?= e(strtoupper($serverRoute)) ?></strong> (<?= e(MEMBER_NAMA) ?>) serta aman jika database sedang offline.
                    </p>
                </div>
            </div>

            <?php if (!empty($formErrors['csrf']) || !empty($formErrors['general'])): ?>
                <div class="alert alert-danger" role="alert">
                    <?= e($formErrors['csrf'] ?? $formErrors['general']) ?>
                </div>
            <?php endif; ?>

            <form id="checkin-form" method="post" action="<?= e(build_app_url([], '#checkin', $isEmbed, $embedFrom)) ?>" class="checkin-form" novalidate>
                <input type="hidden" name="action" value="checkin">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <?php if ($isEmbed): ?>
                    <input type="hidden" name="embed" value="1">
                <?php endif; ?>
                <?php if ($embedFrom !== ''): ?>
                    <input type="hidden" name="from" value="<?= e($embedFrom) ?>">
                <?php endif; ?>

                <div class="form-row-2">
                    <div class="form-group <?= isset($formErrors['nama']) ? 'has-error' : '' ?>">
                        <div class="label-row">
                            <label for="checkin-nama">Nama Pengunjung <span class="req">*</span></label>
                            <span id="nama-counter" class="char-counter"><?= mb_strlen($oldInput['nama'], 'UTF-8') ?>/100</span>
                        </div>
                        <input
                            type="text"
                            id="checkin-nama"
                            name="nama"
                            value="<?= e($oldInput['nama']) ?>"
                            placeholder="Contoh: Budi Santoso"
                            minlength="2"
                            maxlength="100"
                            required
                            autocomplete="name"
                            aria-describedby="err-nama"
                            <?= isset($formErrors['nama']) ? 'aria-invalid="true"' : '' ?>
                        >
                        <p id="err-nama" class="field-error" role="alert"><?= e($formErrors['nama'] ?? '') ?></p>
                    </div>

                    <div class="form-group <?= isset($formErrors['target_member']) ? 'has-error' : '' ?>">
                        <div class="label-row">
                            <label for="checkin-target">Laman Tujuan</label>
                        </div>
                        <select
                            id="checkin-target"
                            name="target_member"
                            aria-describedby="err-target"
                            <?= isset($formErrors['target_member']) ? 'aria-invalid="true"' : '' ?>
                        >
                            <?php foreach ($targetOptions as $routeKey => $label): ?>
                                <option value="<?= e($routeKey) ?>" <?= $oldInput['target_member'] === $routeKey ? 'selected' : '' ?>>
                                    <?= e($label) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <p id="err-target" class="field-error" role="alert"><?= e($formErrors['target_member'] ?? '') ?></p>
                    </div>
                </div>

                <div class="form-group <?= isset($formErrors['pesan']) ? 'has-error' : '' ?>">
                    <div class="label-row">
                        <label for="checkin-pesan">Pesan / Kesan Kunjungan <span class="req">*</span></label>
                        <span id="pesan-counter" class="char-counter"><?= mb_strlen($oldInput['pesan'], 'UTF-8') ?>/255</span>
                    </div>
                    <textarea
                        id="checkin-pesan"
                        name="pesan"
                        rows="3"
                        placeholder="Tulis sapaan, kesan, atau catatan uji coba server terdistribusi..."
                        minlength="3"
                        maxlength="255"
                        required
                        aria-describedby="err-pesan"
                        <?= isset($formErrors['pesan']) ? 'aria-invalid="true"' : '' ?>
                    ><?= e($oldInput['pesan']) ?></textarea>
                    <p id="err-pesan" class="field-error" role="alert"><?= e($formErrors['pesan'] ?? '') ?></p>
                </div>

                <div class="form-footer">
                    <span class="form-note">Dilindungi CSRF token, validasi ganda (JS + PHP), PDO prepared statements, dan sanitasi XSS.</span>
                    <button type="submit" id="checkin-submit" class="btn-primary">Kirim Check-in</button>
                </div>
            </form>
        </section>

        <section id="riwayat" class="card section-card" aria-labelledby="riwayat-heading">
            <div class="section-head section-head-wrap">
                <div>
                    <h2 id="riwayat-heading" class="section-title">📜 Riwayat Kunjungan &amp; Check-in</h2>
                    <p class="section-desc">
                        <?php if ($dbConnected && $riwayat['total'] > 0): ?>
                            Menampilkan <strong><?= e(fmt_angka($riwayat['from'])) ?>–<?= e(fmt_angka($riwayat['to'])) ?></strong>
                            dari <strong><?= e(fmt_angka($riwayat['total'])) ?></strong> entri
                            (Halaman <?= e((string) $riwayat['page']) ?> dari <?= e((string) $riwayat['total_pages']) ?>).
                        <?php elseif ($dbConnected): ?>
                            Belum ada data pada kategori ini.
                        <?php else: ?>
                            Database sedang terputus — riwayat tidak dapat dibaca sementara waktu.
                        <?php endif; ?>
                    </p>
                </div>

                <div class="tab-group" role="tablist" aria-label="Filter jenis riwayat">
                    <a href="<?= e(build_app_url(['tab' => 'all', 'page' => 1], '#riwayat', $isEmbed, $embedFrom)) ?>"
                       class="tab-btn <?= $activeTab === 'all' ? 'is-active' : '' ?>"
                       role="tab"
                       aria-selected="<?= $activeTab === 'all' ? 'true' : 'false' ?>">
                        Semua
                    </a>
                    <a href="<?= e(build_app_url(['tab' => 'checkin', 'page' => 1], '#riwayat', $isEmbed, $embedFrom)) ?>"
                       class="tab-btn <?= $activeTab === 'checkin' ? 'is-active' : '' ?>"
                       role="tab"
                       aria-selected="<?= $activeTab === 'checkin' ? 'true' : 'false' ?>">
                        Check-in (<?= e(fmt_angka($stats['checkin_count'])) ?>)
                    </a>
                    <a href="<?= e(build_app_url(['tab' => 'auto', 'page' => 1], '#riwayat', $isEmbed, $embedFrom)) ?>"
                       class="tab-btn <?= $activeTab === 'auto' ? 'is-active' : '' ?>"
                       role="tab"
                       aria-selected="<?= $activeTab === 'auto' ? 'true' : 'false' ?>">
                        Otomatis
                    </a>
                </div>
            </div>

            <?php if (!$dbConnected): ?>
                <div class="empty-state">
                    <p><strong>Database pusat sedang tidak dapat dihubungi.</strong></p>
                    <p>Anda tetap dapat mengisi Form Check-in di atas — data akan disimpan ke antrean offline dan otomatis masuk ke tabel ini saat database kembali aktif.</p>
                </div>
            <?php elseif ($riwayat['error'] !== null): ?>
                <div class="alert alert-danger" role="alert"><?= e($riwayat['error']) ?></div>
            <?php elseif (empty($riwayat['items'])): ?>
                <div class="empty-state">
                    <p>Belum ada catatan <?= $activeTab === 'checkin' ? 'check-in pengunjung' : 'kunjungan' ?>.</p>
                    <p>Jadilah yang pertama mengisi form check-in di atas!</p>
                </div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>#ID &amp; Waktu</th>
                                <th>Jenis</th>
                                <th>Server Asal</th>
                                <th>Laman Tujuan</th>
                                <th>Pengunjung &amp; Detail</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($riwayat['items'] as $row): ?>
                                <?php
                                $isCheckin  = ($row['jenis'] ?? '') === 'checkin';
                                $isFailover = (int) ($row['is_failover'] ?? 0) === 1;
                                $rowId      = (int) ($row['id'] ?? 0);
                                $eventId    = (string) ($row['event_id'] ?? '');
                                $ipHash     = (string) ($row['ip_hash'] ?? '');
                                $ipShort    = $ipHash !== '' ? substr($ipHash, 0, 8) : '–';
                                $uaInfo     = ringkas_user_agent($row['user_agent'] ?? null);
                                $routeLabel = strtoupper((string) ($row['route_id'] ?? '-'));
                                $serverNama = (string) ($row['server_nama'] ?? '');
                                $targetCode = (string) ($row['target_member'] ?? 'app');
                                $targetLabel = $targetCode === 'app'
                                    ? 'Dashboard (app)'
                                    : strtoupper($targetCode) . (isset($anggotaMap[$targetCode]) ? ' · ' . $anggotaMap[$targetCode]['nama'] : '');
                                ?>
                                <tr class="<?= $isCheckin ? 'row-checkin' : '' ?>">
                                    <td class="col-time">
                                        <div class="time-top">
                                            <span class="row-id-tag">#<?= e((string) $rowId) ?></span>
                                            <?php if ($eventId !== ''): ?>
                                                <span class="event-tag" title="Event ID unik (deduplikasi T-08): <?= e($eventId) ?>">
                                                    ev:<?= e(substr($eventId, 0, 8)) ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="time-val"><?= e(fmt_waktu($row['created_at'] ?? null)) ?></div>
                                    </td>
                                    <td>
                                        <?php if ($isCheckin): ?>
                                            <span class="badge badge-checkin">Check-in</span>
                                        <?php else: ?>
                                            <span class="badge badge-auto">Auto</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="server-tag"><?= e($routeLabel) ?></span>
                                        <?php if ($serverNama !== ''): ?>
                                            <span class="sub-text"><?= e($serverNama) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= e($targetLabel) ?></td>
                                    <td class="col-message">
                                        <?php if ($isCheckin): ?>
                                            <div class="visitor-name"><?= e($row['nama'] ?? '–') ?></div>
                                            <div class="visitor-msg"><?= e($row['pesan'] ?? '–') ?></div>
                                        <?php else: ?>
                                            <span class="muted">Kunjungan halaman otomatis</span>
                                        <?php endif; ?>
                                        <div class="meta-line">
                                            <span class="meta-chip" title="<?= e($uaInfo['raw'] !== '' ? 'User-Agent: ' . $uaInfo['raw'] : 'Perangkat pengunjung') ?>">
                                                <?= e($uaInfo['icon'] . ' ' . $uaInfo['label']) ?>
                                            </span>
                                            <span class="meta-chip meta-mono" title="SHA-256 IP Hash (privasi terjaga, IP asli tidak disimpan): <?= e($ipHash) ?>">
                                                🔑 <?= e($ipShort) ?>…
                                            </span>
                                        </div>
                                    </td>
                                    <td>
                                        <?php if ($isFailover): ?>
                                            <span class="badge badge-failover">⚠️ Failover</span>
                                        <?php else: ?>
                                            <span class="badge badge-normal">Normal</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($riwayat['total_pages'] > 1): ?>
                    <?php $pageWindow = build_page_window($riwayat['page'], $riwayat['total_pages']); ?>
                    <nav class="pagination" aria-label="Paginasi riwayat kunjungan">
                        <?php if ($riwayat['page'] > 1): ?>
                            <a class="page-btn" href="<?= e(build_app_url(['tab' => $activeTab, 'page' => $riwayat['page'] - 1], '#riwayat', $isEmbed, $embedFrom)) ?>">
                                « Sebelumnya
                            </a>
                        <?php else: ?>
                            <span class="page-btn is-disabled" aria-disabled="true">« Sebelumnya</span>
                        <?php endif; ?>

                        <div class="page-numbers">
                            <?php foreach ($pageWindow as $item): ?>
                                <?php if ($item === '...'): ?>
                                    <span class="page-ellipsis" aria-hidden="true">…</span>
                                <?php elseif ((int) $item === $riwayat['page']): ?>
                                    <span class="page-btn is-current" aria-current="page"><?= e((string) $item) ?></span>
                                <?php else: ?>
                                    <a class="page-btn" href="<?= e(build_app_url(['tab' => $activeTab, 'page' => (int) $item], '#riwayat', $isEmbed, $embedFrom)) ?>">
                                        <?= e((string) $item) ?>
                                    </a>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>

                        <?php if ($riwayat['page'] < $riwayat['total_pages']): ?>
                            <a class="page-btn" href="<?= e(build_app_url(['tab' => $activeTab, 'page' => $riwayat['page'] + 1], '#riwayat', $isEmbed, $embedFrom)) ?>">
                                Berikutnya »
                            </a>
                        <?php else: ?>
                            <span class="page-btn is-disabled" aria-disabled="true">Berikutnya »</span>
                        <?php endif; ?>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    </main>

    <script src="assets/app.js" defer></script>
</body>
</html>
