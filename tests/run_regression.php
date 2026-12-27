<?php

declare(strict_types=1);

/**
 * SiamFilm End-to-End Regression & Security Test Suite (Modular Monolith MVC).
 * Usage: php tests/run_regression.php [baseUrl]
 * If baseUrl is omitted, starts a temporary PHP built-in server on 127.0.0.1:8095.
 */

$baseUrl = $argv[1] ?? 'http://127.0.0.1:8095';
$autoServer = !isset($argv[1]);
$serverPid = null;

if ($autoServer) {
    $phpBin = PHP_BINARY;
    $projectRoot = dirname(__DIR__);
    $docRoot = $projectRoot . DIRECTORY_SEPARATOR . 'public';
    $router = $docRoot . DIRECTORY_SEPARATOR . 'router.php';

    if (DIRECTORY_SEPARATOR === '\\') {
        $cmd = sprintf(
            'powershell -NoProfile -Command "$p = Start-Process -FilePath \'%s\' -ArgumentList \'-S\',\'127.0.0.1:8095\',\'-t\',\'%s\',\'%s\' -PassThru -WindowStyle Hidden; Write-Output $p.Id"',
            str_replace("'", "''", $phpBin),
            str_replace("'", "''", $docRoot),
            str_replace("'", "''", $router)
        );
        $serverPid = (int) trim((string) shell_exec($cmd));
    } else {
        $cmd = sprintf('%s -S 127.0.0.1:8095 -t %s %s >/dev/null 2>&1 & echo $!', escapeshellarg($phpBin), escapeshellarg($docRoot), escapeshellarg($router));
        $serverPid = (int) trim((string) shell_exec($cmd));
    }
    usleep(800000);
}

$dbHost = getenv('DB_HOST') ?: '127.0.0.1';
$dbPort = getenv('DB_PORT') ?: '3306';
$dbName = getenv('DB_NAME') ?: 'siamfilm';
$dbUser = getenv('DB_USER') ?: 'root';
$dbPass = getenv('DB_PASS') !== false ? (string) getenv('DB_PASS') : '';

$pdo = new PDO("mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4", $dbUser, $dbPass, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$pdo->exec("SET time_zone = '+07:00'");

final class RegressionClient
{
    private string $cookie = '';

    public function __construct(private readonly string $baseUrl)
    {
    }

    public function req(string $method, string $path, array $data = []): array
    {
        $headers = ['Accept: text/html,application/json'];
        if ($this->cookie !== '') {
            $headers[] = "Cookie: {$this->cookie}";
        }
        $content = '';
        if ($method === 'POST') {
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
            $content = http_build_query($data);
        }

        $ctx = stream_context_create([
            'http' => [
                'method'          => $method,
                'ignore_errors'   => true,
                'follow_location' => 0,
                'header'          => implode("\r\n", $headers) . "\r\n",
                'content'         => $content,
            ],
        ]);
        $body = @file_get_contents($this->baseUrl . $path, false, $ctx);
        $status = 0;
        $location = '';
        foreach (($http_response_header ?? []) as $h) {
            if (preg_match('/^HTTP\/\S+\s+(\d{3})/', $h, $m)) {
                $status = (int) $m[1];
            }
            if (stripos($h, 'Set-Cookie:') === 0 && preg_match('/Set-Cookie:\s*([^;]+)/i', $h, $m)) {
                $this->cookie = $m[1];
            }
            if (stripos($h, 'Location:') === 0) {
                $location = trim(substr($h, 9));
            }
        }
        return ['status' => $status, 'location' => $location, 'body' => (string) $body];
    }

    public function csrf(string $html): string
    {
        if (preg_match('/name="csrf_token"\s+value="([^"]+)"/', $html, $m)) {
            return $m[1];
        }
        if (preg_match('/data-csrf-token="([^"]+)"/', $html, $m)) {
            return $m[1];
        }
        return '';
    }

    public function login(string $lang, string $email, string $password): bool
    {
        $r = $this->req('GET', "/{$lang}/login");
        return $this->req('POST', "/{$lang}/login", [
            'csrf_token' => $this->csrf($r['body']),
            'email'      => $email,
            'password'   => $password,
        ])['status'] === 302;
    }
}

$testEmail = 'reg_mvc_' . time() . '@example.com';
$cleanupMovieId = 0;
$cleanupShowtimes = [];
$cleanupBookings = [];
$results = [];

try {
    $guest = new RegressionClient($baseUrl);

    // 1. Bilingual routing & static assets
    $rRoot = $guest->req('GET', '/');
    $rCss = $guest->req('GET', '/assets/css/style.css');
    $results['route_root_and_static'] = ($rRoot['status'] === 302 && $rRoot['location'] === '/th/' && $rCss['status'] === 200);

    // 2. Support & Terms pages in TH & EN
    $rSupTh = $guest->req('GET', '/th/support');
    $rSupEn = $guest->req('GET', '/en/support');
    $rTrmTh = $guest->req('GET', '/th/terms');
    $rTrmEn = $guest->req('GET', '/en/terms');
    $results['pages_support_and_terms'] = (
        $rSupTh['status'] === 200 && str_contains($rSupTh['body'], 'mailto:contact@siamfilm.com')
        && $rSupEn['status'] === 200 && str_contains($rSupEn['body'], 'Frequently Asked Questions')
        && $rTrmTh['status'] === 200 && $rTrmEn['status'] === 200
    );

    // 3. Registration Terms gate + password_hash + wrong login (AC-01, AC-02, AC-23)
    $rRegPage = $guest->req('GET', '/en/register');
    $regCsrf = $guest->csrf($rRegPage['body']);
    $rNoTerms = $guest->req('POST', '/en/register', [
        'csrf_token' => $regCsrf, 'name' => 'MVC User', 'email' => $testEmail,
        'password' => 'secret123', 'confirm_password' => 'secret123',
    ]);
    $rRegOk = $guest->req('POST', '/en/register', [
        'csrf_token' => $regCsrf, 'name' => 'MVC User', 'email' => $testEmail,
        'password' => 'secret123', 'confirm_password' => 'secret123',
        'terms_scrolled' => '1', 'terms_accepted' => '1',
    ]);
    $uRow = $pdo->prepare('SELECT password_hash, terms_accepted_at FROM users WHERE email = ?');
    $uRow->execute([$testEmail]);
    $uData = $uRow->fetch();
    $loginOk = $guest->login('en', $testEmail, 'secret123');

    $bad = new RegressionClient($baseUrl);
    $rBadLogin = $bad->req('POST', '/en/login', [
        'csrf_token' => $bad->csrf($bad->req('GET', '/en/login')['body']),
        'email' => $testEmail, 'password' => 'wrongpass',
    ]);
    $results['auth_register_terms_login'] = (
        $rNoTerms['status'] === 400 && $rRegOk['status'] === 302
        && str_starts_with((string) ($uData['password_hash'] ?? ''), '$2y$')
        && !empty($uData['terms_accepted_at'])
        && $loginOk
        && str_contains($rBadLogin['body'], 'Invalid email or password')
    );

    // 4. RBAC & CSRF (AC-03, AC-16)
    $results['rbac_and_csrf'] = (
        $guest->req('GET', '/th/admin')['status'] === 403
        && $guest->req('GET', '/en/scan')['status'] === 403
        && $guest->req('POST', '/th/book', ['showtime_id' => 3, 'seat_ids' => [1]])['status'] === 403
    );

    // 5. Admin Movie CRUD + Showtime CRUD + Overlap Check + IUltra Sofa + 4DXS Standard-only (AC-15, AC-19, AC-25)
    $admin = new RegressionClient($baseUrl);
    $admin->login('en', 'admin@siamfilm.local', 'password');
    $admCsrf = $admin->csrf($admin->req('GET', '/en/admin')['body']);

    $admin->req('POST', '/en/admin', [
        'csrf_token' => $admCsrf, 'action' => 'add_movie',
        'title' => 'MVC Test Film', 'duration_min' => 120, 'poster_url' => '',
    ]);
    $cleanupMovieId = (int) $pdo->query("SELECT id FROM movies WHERE title = 'MVC Test Film' ORDER BY id DESC LIMIT 1")->fetchColumn();

    // IUltra showtime (Standard 250, VIP 380, Sofa 900)
    $rAddIU = $admin->req('POST', '/en/admin', [
        'csrf_token' => $admCsrf, 'action' => 'add_showtime',
        'movie_id' => $cleanupMovieId, 'hall_id' => 5,
        'start_date' => '2029-06-15', 'start_hour' => '13', 'start_minute' => '00',
        'price_standard' => 250, 'price_vip' => 380, 'price_sofa' => 900,
    ]);
    $stIU = (int) $pdo->query("SELECT id FROM showtimes WHERE movie_id = {$cleanupMovieId} AND hall_id = 5 ORDER BY id DESC LIMIT 1")->fetchColumn();
    if ($stIU > 0) $cleanupShowtimes[] = $stIU;

    // Overlap in IUltra at 14:00 -> 409
    $rOverlap = $admin->req('POST', '/en/admin', [
        'csrf_token' => $admCsrf, 'action' => 'add_showtime',
        'movie_id' => $cleanupMovieId, 'hall_id' => 5,
        'start_date' => '2029-06-15', 'start_hour' => '14', 'start_minute' => '00',
        'price_standard' => 250, 'price_vip' => 380, 'price_sofa' => 900,
    ]);

    // 4DXS Standard-only showtime (VIP=0, Sofa=0) -> 302
    $rAdd4D = $admin->req('POST', '/th/admin', [
        'csrf_token' => $admCsrf, 'action' => 'add_showtime',
        'movie_id' => $cleanupMovieId, 'hall_id' => 6,
        'start_date' => '2029-06-15', 'start_hour' => '13', 'start_minute' => '00',
        'price_standard' => 360,
    ]);
    $st4D = (int) $pdo->query("SELECT id FROM showtimes WHERE movie_id = {$cleanupMovieId} AND hall_id = 6 ORDER BY id DESC LIMIT 1")->fetchColumn();
    if ($st4D > 0) $cleanupShowtimes[] = $st4D;

    $results['admin_crud_overlap_and_halls'] = (
        $cleanupMovieId > 0 && $rAddIU['status'] === 302 && $stIU > 0
        && $rOverlap['status'] === 409
        && $rAdd4D['status'] === 302 && $st4D > 0
    );

    // 6. Past showtime hidden & blocked (AC-04), IUltra & 4DXS seat maps + live API (AC-05, AC-27)
    $rPast = $guest->req('GET', '/th/seats?showtime_id=1');
    $rIUMap = $guest->req('GET', "/en/seats?showtime_id={$stIU}");
    $r4DMap = $guest->req('GET', "/en/seats?showtime_id={$st4D}");
    $rApiIU = $guest->req('GET', "/en/api/seats?showtime_id={$stIU}");
    $apiIU = json_decode($rApiIU['body'], true);
    $results['showtimes_seats_and_api'] = (
        str_contains($rPast['body'], 'เริ่มฉายแล้ว')
        && str_contains($rIUMap['body'], 'sf-hall-iultra') && str_contains($rIUMap['body'], 'sf-center-aisle')
        && str_contains($r4DMap['body'], 'sf-hall-4dxs') && !str_contains($r4DMap['body'], 'sf-seat-vip')
        && ($apiIU['ok'] ?? false) === true && count($apiIU['rows']['P'] ?? []) === 13
    );

    // 7. Booking 0/7 rejection, price tamper protection, double-booking conflict, Coupons, Checkout agreement, Demo Payment, QR Ticket, Ownership, Scanner (AC-06..AC-14, AC-20, AC-22, AC-26)
    $iuStd = (int) $pdo->query("SELECT id FROM seats WHERE hall_id = 5 AND seat_type = 'standard' LIMIT 1")->fetchColumn();
    $iuSofa = (int) $pdo->query("SELECT id FROM seats WHERE hall_id = 5 AND seat_type = 'sofa' LIMIT 1")->fetchColumn();
    $iuSeven = $pdo->query("SELECT id FROM seats WHERE hall_id = 5 LIMIT 7")->fetchAll(PDO::FETCH_COLUMN);
    $seatCsrf = $guest->csrf($rIUMap['body']);

    $rZero = $guest->req('POST', '/en/book', ['csrf_token' => $seatCsrf, 'showtime_id' => $stIU]);
    $rSeven = $guest->req('POST', '/en/book', ['csrf_token' => $seatCsrf, 'showtime_id' => $stIU, 'seat_ids' => $iuSeven]);

    // Book 1 Standard (250) + 1 Sofa (900) = 1150, with tampered total=1
    $rBook = $guest->req('POST', '/en/book', [
        'csrf_token' => $seatCsrf, 'showtime_id' => $stIU, 'seat_ids' => [$iuStd, $iuSofa], 'total' => 1,
    ]);
    preg_match('/booking_id=(\d+)/', $rBook['location'], $bm);
    $bid = (int) ($bm[1] ?? 0);
    if ($bid > 0) $cleanupBookings[] = $bid;

    // Double booking by staff -> 409
    $staff = new RegressionClient($baseUrl);
    $staff->login('th', 'staff@siamfilm.local', 'password');
    $stfCsrf = $staff->csrf($staff->req('GET', "/th/seats?showtime_id={$stIU}")['body']);
    $rDup = $staff->req('POST', '/th/book', ['csrf_token' => $stfCsrf, 'showtime_id' => $stIU, 'seat_ids' => [$iuStd]]);

    // Bypass checkout -> blocked (302 on GET, 400 on POST)
    $rBypGet = $guest->req('GET', "/en/payment?booking_id={$bid}");
    $rBypPost = $guest->req('POST', "/en/payment?booking_id={$bid}", ['csrf_token' => $seatCsrf, 'booking_id' => $bid, 'outcome' => 'success']);

    // Coupon WELCOME10 (10% off 1150 = 115 -> 1035) then BANKPROMO (25% off 1150 = 287.50 -> 862.50)
    $chkCsrf = $guest->csrf($guest->req('GET', "/en/checkout?booking_id={$bid}")['body']);
    $guest->req('POST', "/en/checkout?booking_id={$bid}", ['csrf_token' => $chkCsrf, 'booking_id' => $bid, 'action' => 'apply_coupon', 'coupon_code' => 'WELCOME10']);
    $tW10 = (float) $pdo->query("SELECT total FROM bookings WHERE id = {$bid}")->fetchColumn();
    $guest->req('POST', "/en/checkout?booking_id={$bid}", ['csrf_token' => $chkCsrf, 'booking_id' => $bid, 'action' => 'apply_coupon', 'coupon_code' => 'BANKPROMO']);
    $tBank = (float) $pdo->query("SELECT total FROM bookings WHERE id = {$bid}")->fetchColumn();

    // Agree checkout -> Demo fail -> Demo success -> Re-pay blocked -> Other user blocked -> Staff scan 1st valid, 2nd already_used
    $rChkOk = $guest->req('POST', "/en/checkout?booking_id={$bid}", ['csrf_token' => $chkCsrf, 'booking_id' => $bid, 'action' => 'agree', 'agree_no_refund' => '1']);
    $rPayFail = $guest->req('POST', "/en/payment?booking_id={$bid}", ['csrf_token' => $chkCsrf, 'booking_id' => $bid, 'outcome' => 'fail']);
    $stAfterFail = $pdo->query("SELECT status FROM bookings WHERE id = {$bid}")->fetchColumn();
    $rPayOk = $guest->req('POST', "/en/payment?booking_id={$bid}", ['csrf_token' => $chkCsrf, 'booking_id' => $bid, 'outcome' => 'success']);
    $rPayAgain = $guest->req('POST', "/en/payment?booking_id={$bid}", ['csrf_token' => $chkCsrf, 'booking_id' => $bid, 'outcome' => 'success']);
    $tCode = (string) $pdo->query("SELECT ticket_code FROM bookings WHERE id = {$bid}")->fetchColumn();

    $rOwnTkt = $guest->req('GET', "/en/ticket?id={$bid}");
    $rOtherTkt = $staff->req('GET', "/th/ticket?id={$bid}");

    $scanCsrf = $staff->csrf($staff->req('GET', '/th/scan')['body']);
    $s1 = json_decode($staff->req('POST', '/th/api/scan', ['csrf_token' => $scanCsrf, 'ticket_code' => $tCode])['body'], true);
    $s2 = json_decode($staff->req('POST', '/th/api/scan', ['csrf_token' => $scanCsrf, 'ticket_code' => $tCode])['body'], true);

    $results['booking_coupon_payment_ticket_scan'] = (
        $rZero['status'] === 400 && $rSeven['status'] === 400
        && $rDup['status'] === 409
        && $rBypGet['status'] === 302 && $rBypPost['status'] === 400
        && abs($tW10 - 1035.0) < 0.01 && abs($tBank - 862.5) < 0.01
        && $rChkOk['status'] === 302
        && $stAfterFail === 'pending'
        && $rPayOk['status'] === 302 && $rPayAgain['status'] === 409
        && strlen($tCode) === 32 && str_contains($rOwnTkt['body'], $tCode)
        && $rOtherTkt['status'] === 403
        && ($s1['ok'] ?? false) === true && ($s2['state'] ?? '') === 'already_used'
    );

    // 8. Expired seat hold releases seat (AC-08, AC-11)
    $iuStd2 = (int) $pdo->query("SELECT id FROM seats WHERE hall_id = 5 AND seat_type = 'standard' AND id <> {$iuStd} LIMIT 1")->fetchColumn();
    $rExpBook = $guest->req('POST', '/th/book', ['csrf_token' => $seatCsrf, 'showtime_id' => $stIU, 'seat_ids' => [$iuStd2]]);
    preg_match('/booking_id=(\d+)/', $rExpBook['location'], $bm2);
    $bid2 = (int) ($bm2[1] ?? 0);
    if ($bid2 > 0) $cleanupBookings[] = $bid2;
    $pdo->prepare("UPDATE bookings SET expires_at = DATE_SUB(NOW(), INTERVAL 6 MINUTE) WHERE id = ?")->execute([$bid2]);
    $rExpPay = $guest->req('POST', "/th/checkout?booking_id={$bid2}", ['csrf_token' => $chkCsrf, 'booking_id' => $bid2, 'action' => 'agree', 'agree_no_refund' => '1']);
    $expStatus = $pdo->query("SELECT status FROM bookings WHERE id = {$bid2}")->fetchColumn();
    $results['expired_hold_release'] = ($rExpPay['status'] === 409 && $expStatus === 'expired');

    $failed = 0;
    foreach ($results as $name => $ok) {
        echo sprintf("[%-34s] %s\n", $name, $ok ? 'PASS' : 'FAIL');
        if (!$ok) {
            $failed++;
        }
    }
    echo "TOTAL: " . (count($results) - $failed) . '/' . count($results) . " PASSED\n";
    $exitCode = ($failed === 0 ? 0 : 1);
} finally {
    foreach ($cleanupBookings as $b) {
        $pdo->prepare('DELETE FROM booking_seats WHERE booking_id = ?')->execute([$b]);
        $pdo->prepare('DELETE FROM bookings WHERE id = ?')->execute([$b]);
    }
    foreach ($cleanupShowtimes as $s) {
        $pdo->prepare('DELETE FROM showtimes WHERE id = ?')->execute([$s]);
    }
    if ($cleanupMovieId > 0) {
        $pdo->prepare('DELETE FROM movies WHERE id = ?')->execute([$cleanupMovieId]);
    }
    $pdo->prepare('DELETE FROM users WHERE email = ?')->execute([$testEmail]);

    if ($autoServer && $serverPid > 0) {
        if (DIRECTORY_SEPARATOR === '\\') {
            shell_exec("powershell -NoProfile -Command \"Stop-Process -Id {$serverPid} -Force -ErrorAction SilentlyContinue\"");
        } else {
            shell_exec("kill {$serverPid} >/dev/null 2>&1");
        }
    }
}

exit($exitCode ?? 1);
