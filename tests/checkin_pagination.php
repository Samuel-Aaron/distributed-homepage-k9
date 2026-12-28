<?php
// Integration test for T-03 (Check-in validation & offline persistence) and T-04 (History & pagination).
// Creates and drops its own random database, never modifies kelompok_db.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/lib/kunjungan.php';

function assertTrue(bool $cond, string $msg): void
{
    if (!$cond) {
        throw new RuntimeException($msg);
    }
}

function connectServer(): PDO
{
    $dsn = getenv('T08_TEST_DSN') ?: 'mysql:host=127.0.0.1;port=3306;charset=utf8mb4';
    assertTrue(stripos($dsn, 'dbname=') === false, 'Use a server DSN without dbname.');
    return new PDO($dsn, getenv('T08_TEST_USER') ?: 'root', getenv('T08_TEST_PASS') ?: '', [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
}

// 1. Unit tests: validasi_checkin()
$badEmpty = validasi_checkin(['nama' => '   ', 'pesan' => '', 'target_member' => 'm9']);
assertTrue(!$badEmpty['valid'] && isset($badEmpty['errors']['nama'], $badEmpty['errors']['pesan'], $badEmpty['errors']['target_member']),
    'Empty inputs and invalid target must fail validation.');

$badShort = validasi_checkin(['nama' => 'A', 'pesan' => 'Hi', 'target_member' => 'm0']);
assertTrue(!$badShort['valid'] && isset($badShort['errors']['nama'], $badShort['errors']['pesan']),
    'Too-short inputs must fail validation.');

$badLong = validasi_checkin([
    'nama'          => str_repeat('a', 101),
    'pesan'         => str_repeat('b', 256),
    'target_member' => 'm1',
]);
assertTrue(!$badLong['valid'] && isset($badLong['errors']['nama'], $badLong['errors']['pesan']),
    'Over-length inputs must fail validation.');

$secInput = validasi_checkin([
    'nama'          => "<script>alert(1)</script>",
    'pesan'         => "' OR '1'='1 -- uji keamanan",
    'target_member' => 'm2',
]);
assertTrue($secInput['valid'] && $secInput['data']['nama'] === '<script>alert(1)</script>'
    && $secInput['data']['pesan'] === "' OR '1'='1 -- uji keamanan",
    'Security test payloads must pass length validation and stay verbatim.');

// 1b. Unit tests: ringkas_user_agent()
$uaWinChrome = ringkas_user_agent('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0.0.0 Safari/537.36');
assertTrue($uaWinChrome['label'] === 'Chrome · Windows' && $uaWinChrome['icon'] === '💻', 'Expected Chrome · Windows.');
$uaWinEdge = ringkas_user_agent('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0.0.0 Safari/537.36 Edg/120.0.0.0');
assertTrue($uaWinEdge['label'] === 'Edge · Windows', 'Expected Edge · Windows.');
$uaIosSafari = ringkas_user_agent('Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Version/17.0 Mobile/15E148 Safari/604.1');
assertTrue($uaIosSafari['label'] === 'Safari · iOS' && $uaIosSafari['icon'] === '📱', 'Expected Safari · iOS mobile.');
$uaCurl = ringkas_user_agent('curl/8.4.0');
assertTrue($uaCurl['label'] === 'cURL · CLI' && $uaCurl['icon'] === '🤖', 'Expected cURL · CLI.');
$uaEmpty = ringkas_user_agent('');
assertTrue($uaEmpty['label'] === 'Perangkat tidak diketahui', 'Expected empty UA fallback.');
echo "PASS T-03 server-side validation rules & User-Agent parser\n";

// 2. Integration tests against temporary database
$pdo      = connectServer();
$database = 't03_t04_test_' . bin2hex(random_bytes(6));
$dir      = sys_get_temp_dir() . '/t03-t04-' . bin2hex(random_bytes(6));
mkdir($dir);
$queuePath = $dir . '/pending_sync.json';
$root      = dirname(__DIR__);

try {
    $schema = str_replace('kelompok_db', $database, file_get_contents($root . '/app/sql/schema.sql'));
    $pdo->exec($schema);
    $pdo->exec('USE `' . $database . '`');

    $queue = new OfflineVisitQueue($queuePath);

    // Offline check-in with XSS & SQLi payloads -> sync on recovery
    $xssName = '<script>alert(1)</script>';
    $sqliMsg = "' OR '1'='1; DROP TABLE kunjungan; --";
    $okOffline = $queue->record(null, [
        'event_id'      => bin2hex(random_bytes(16)),
        'route_id'      => 'm0',
        'target_member' => 'm1',
        'is_failover'   => 1,
        'jenis'         => 'checkin',
        'nama'          => $xssName,
        'pesan'         => $sqliMsg,
        'ip_hash'       => hash('sha256', '127.0.0.1'),
        'user_agent'    => 'T03-Test',
        'occurred_at'   => 1700000100,
    ]);
    assertTrue($okOffline && !$queue->wasLastRecordSynced() && $queue->pendingCount() === 1,
        'Offline check-in must buffer cleanly and report pendingCount=1.');

    // Online check-in triggers recovery sync of offline check-in
    $okOnline = $queue->record($pdo, [
        'event_id'      => bin2hex(random_bytes(16)),
        'route_id'      => 'm1',
        'target_member' => 'm1',
        'is_failover'   => 0,
        'jenis'         => 'checkin',
        'nama'          => 'Budi Santoso',
        'pesan'         => 'Halo dari server m1!',
        'ip_hash'       => hash('sha256', '127.0.0.2'),
        'user_agent'    => 'T03-Test',
        'occurred_at'   => 1700000200,
    ]);
    assertTrue($okOnline && $queue->wasLastRecordSynced() && $queue->pendingCount() === 0,
        'Online check-in must flush queue and report wasLastRecordSynced=true.');

    // Verify XSS/SQLi stored verbatim and escaped safely by e()
    $pageCheckin = ambil_riwayat_kunjungan($pdo, 1, 10, 'checkin');
    assertTrue($pageCheckin['total'] === 2 && count($pageCheckin['items']) === 2,
        'Check-in tab must show both synced rows.');
    $storedSec = $pageCheckin['items'][1];
    assertTrue($storedSec['nama'] === $xssName && $storedSec['pesan'] === $sqliMsg,
        'XSS/SQLi payloads must be stored verbatim without SQL error.');
    assertTrue(!empty($storedSec['event_id']) && strlen($storedSec['ip_hash']) === 64 && $storedSec['user_agent'] === 'T03-Test',
        'History query must include event_id, ip_hash, and user_agent metadata.');
    assertTrue(strpos(e($storedSec['nama']), '<script>') === false && strpos(e($storedSec['nama']), '&lt;script&gt;') !== false,
        'Escaping helper e() must neutralize script tags.');
    echo "PASS T-03 offline check-in buffer, sync, and XSS/SQLi safety\n";

    // Seed 23 auto visits (total 25 rows: 2 checkin + 23 auto) to verify T-04 pagination
    for ($i = 1; $i <= 23; $i++) {
        $queue->record($pdo, [
            'event_id'      => bin2hex(random_bytes(16)),
            'route_id'      => 'm' . ($i % 3),
            'target_member' => 'm0',
            'is_failover'   => ($i % 3) === 0 ? 0 : 1,
            'jenis'         => 'auto',
            'ip_hash'       => hash('sha256', 'ip-' . $i),
            'user_agent'    => 'T04-Test',
            'occurred_at'   => 1700000200 + $i,
        ]);
    }

    $stats = ambil_statistik_kunjungan($pdo);
    assertTrue($stats['total'] === 25 && $stats['checkin_count'] === 2,
        'Stats must report total=25 and checkin_count=2.');

    $p1 = ambil_riwayat_kunjungan($pdo, 1, 10, 'all');
    $p2 = ambil_riwayat_kunjungan($pdo, 2, 10, 'all');
    $p3 = ambil_riwayat_kunjungan($pdo, 3, 10, 'all');
    $p99 = ambil_riwayat_kunjungan($pdo, 99, 10, 'all');

    assertTrue($p1['total'] === 25 && $p1['total_pages'] === 3 && count($p1['items']) === 10 && $p1['from'] === 1 && $p1['to'] === 10,
        'Page 1 must contain items 1-10 of 25.');
    assertTrue($p2['page'] === 2 && count($p2['items']) === 10 && $p2['from'] === 11 && $p2['to'] === 20,
        'Page 2 must contain items 11-20 of 25.');
    assertTrue($p3['page'] === 3 && count($p3['items']) === 5 && $p3['from'] === 21 && $p3['to'] === 25,
        'Page 3 must contain items 21-25 of 25.');
    assertTrue($p99['page'] === 3 && count($p99['items']) === 5,
        'Out-of-bounds page must clamp to last page.');

    $offlineHist = ambil_riwayat_kunjungan(null, 1, 10, 'all');
    assertTrue($offlineHist['items'] === [] && $offlineHist['total'] === 0 && $offlineHist['error'] === null,
        'Offline history read must degrade gracefully without error.');
    echo "PASS T-04 pagination (10/page), tab filters, stats, and offline fallback\n";
} finally {
    $pdo->exec('DROP DATABASE IF EXISTS `' . $database . '`');
    foreach (glob($dir . '/*') as $file) {
        unlink($file);
    }
    rmdir($dir);
}
