<?php

declare(strict_types=1);

/**
 * Focused regression & bounded concurrency tests for booking expiration and locking fixes.
 * Runs ONLY against an isolated test database (defaults to DB_NAME=siamfilm_test).
 *
 * Usage:
 *   DB_NAME=siamfilm_test php tests/test_booking_concurrency_expiration.php
 */

$projectRoot = dirname(__DIR__);
require_once $projectRoot . '/app/Core/Autoloader.php';
App\Core\Autoloader::register($projectRoot . '/app');
require_once $projectRoot . '/app/Core/Helpers.php';
date_default_timezone_set('Asia/Bangkok');

use App\Core\Lang;
use App\Modules\Bookings\Models\BookingModel;
use App\Modules\Bookings\Models\CouponModel;
use App\Modules\Bookings\Services\BookingService;
use App\Modules\Seats\Models\SeatModel;
use App\Modules\Seats\Services\SeatService;
use App\Modules\Showtimes\Models\ShowtimeModel;

Lang::set('en');

function makeTestPdo(): PDO
{
    $host = getenv('DB_HOST') ?: '127.0.0.1';
    $port = getenv('DB_PORT') ?: '3306';
    $name = getenv('DB_NAME') ?: 'siamfilm_test';
    $user = getenv('DB_USER') ?: 'root';
    $pass = getenv('DB_PASS') !== false ? (string) getenv('DB_PASS') : '';

    if ($name === 'siamfilm') {
        fwrite(STDERR, "Refusing to run concurrency tests against 'siamfilm'. Use an isolated test DB (e.g. DB_NAME=siamfilm_test).\n");
        exit(2);
    }

    $pdo = new PDO("mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    $pdo->exec("SET time_zone = '+07:00'");
    return $pdo;
}

/**
 * @return array{0: SeatService, 1: BookingService, 2: BookingModel}
 */
function makeServices(PDO $pdo): array
{
    $bookingModel = new BookingModel($pdo);
    $showtimeModel = new ShowtimeModel($pdo);
    $seatModel = new SeatModel($pdo);
    $couponModel = new CouponModel($pdo);
    $seatService = new SeatService($pdo, $showtimeModel, $seatModel, $bookingModel);
    $bookingService = new BookingService($pdo, $bookingModel, $showtimeModel, $seatModel, $couponModel, $seatService);
    return [$seatService, $bookingService, $bookingModel];
}

// Worker subprocess mode for bounded concurrency tests
if (($argv[1] ?? '') === '--worker') {
    $action = $argv[2] ?? '';
    $showtimeId = (int) ($argv[3] ?? 0);
    $userId = (int) ($argv[4] ?? 3);
    $seatCsv = (string) ($argv[5] ?? '');
    $startAtUs = (int) ($argv[6] ?? 0);

    $pdo = makeTestPdo();
    [$seatService, $bookingService] = makeServices($pdo);

    // Synchronize start across workers so requests actually overlap
    $nowUs = (int) (microtime(true) * 1_000_000);
    if ($startAtUs > $nowUs) {
        usleep($startAtUs - $nowUs);
    }

    try {
        if ($action === 'poll') {
            $map = $seatService->getSeatMap($showtimeId);
            echo json_encode(['ok' => $map !== null, 'http_code' => 200]) . "\n";
            exit(0);
        }

        $seatIds = array_map('intval', array_filter(explode(',', $seatCsv), static fn ($v) => $v !== ''));
        $res = $bookingService->createBooking($userId, $showtimeId, $seatIds);
        echo json_encode($res) . "\n";
        exit(0);
    } catch (Throwable $e) {
        echo json_encode([
            'ok'        => false,
            'http_code' => 500,
            'exception' => get_class($e) . ': ' . $e->getMessage(),
        ]) . "\n";
        exit(0);
    }
}

/**
 * Spawn bounded concurrent PHP worker processes and collect their JSON outputs.
 *
 * @param array<int, array{action: string, showtime_id: int, user_id: int, seats: int[]}> $specs
 * @return array<int, array<string, mixed>>
 */
function runConcurrentWorkers(array $specs): array
{
    $script = __FILE__;
    $phpBin = PHP_BINARY;
    $startAtUs = (int) (microtime(true) * 1_000_000) + 300_000; // +300ms barrier
    $procs = [];
    $pipesList = [];

    foreach ($specs as $i => $spec) {
        $seatCsv = implode(',', $spec['seats']);
        $cmd = [
            $phpBin,
            $script,
            '--worker',
            $spec['action'],
            (string) $spec['showtime_id'],
            (string) $spec['user_id'],
            $seatCsv,
            (string) $startAtUs,
        ];
        $proc = proc_open($cmd, [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes);
        if (!is_resource($proc)) {
            throw new RuntimeException("Failed to spawn worker {$i}");
        }
        fclose($pipes[0]);
        $procs[$i] = $proc;
        $pipesList[$i] = $pipes;
    }

    $outputs = [];
    foreach ($procs as $i => $proc) {
        $stdout = trim((string) stream_get_contents($pipesList[$i][1]));
        $stderr = trim((string) stream_get_contents($pipesList[$i][2]));
        fclose($pipesList[$i][1]);
        fclose($pipesList[$i][2]);
        proc_close($proc);

        $decoded = json_decode($stdout, true);
        $outputs[$i] = is_array($decoded)
            ? $decoded
            : ['ok' => false, 'http_code' => 500, 'raw' => $stdout, 'stderr' => $stderr];
    }

    return $outputs;
}

function findSeatStatus(array $seatMap, int $seatId): ?string
{
    foreach ($seatMap['rows'] as $rowSeats) {
        foreach ($rowSeats as $seat) {
            if ((int) $seat['id'] === $seatId) {
                return (string) $seat['status'];
            }
        }
    }
    return null;
}

$pdo = makeTestPdo();
[$seatService, $bookingService, $bookingModel] = makeServices($pdo);

$cleanupShowtimeId = 0;
$results = [];

try {
    // Create an isolated future showtime in Hall 1 for all tests in this file
    $pdo->exec(
        "INSERT INTO showtimes (movie_id, hall_id, starts_at, ends_at, price_standard, price_vip, price_sofa)
         VALUES (1, 1, DATE_ADD(NOW(), INTERVAL 5 DAY), DATE_ADD(DATE_ADD(NOW(), INTERVAL 5 DAY), INTERVAL 125 MINUTE), 180.00, 280.00, 560.00)"
    );
    $cleanupShowtimeId = (int) $pdo->lastInsertId();
    $seats = array_map(
        'intval',
        $pdo->query('SELECT id FROM seats WHERE hall_id = 1 ORDER BY id ASC LIMIT 20')->fetchAll(PDO::FETCH_COLUMN)
    );

    // 1. Read-only seat polling shows expired pending seat as available without writing to DB
    $r1 = $bookingService->createBooking(3, $cleanupShowtimeId, [$seats[0]]);
    $b1 = (int) ($r1['booking_id'] ?? 0);
    $pdo->prepare('UPDATE bookings SET expires_at = DATE_SUB(NOW(), INTERVAL 2 MINUTE) WHERE id = ?')->execute([$b1]);
    $map1 = $seatService->getSeatMap($cleanupShowtimeId);
    $statusAfterPoll = (string) $pdo->query("SELECT status FROM bookings WHERE id = {$b1}")->fetchColumn();
    $seatRowsAfterPoll = (int) $pdo->query("SELECT COUNT(*) FROM booking_seats WHERE booking_id = {$b1}")->fetchColumn();
    $results['readonly_seat_polling'] = (
        $r1['ok'] === true
        && $map1 !== null
        && findSeatStatus($map1, $seats[0]) === 'available'
        && $statusAfterPoll === 'pending'
        && $seatRowsAfterPoll === 1
    );

    // 2. Expired seat becomes available and can be rebooked; old booking transitions cleanly to expired with 0 seats
    $r2 = $bookingService->createBooking(2, $cleanupShowtimeId, [$seats[0]]);
    $b2 = (int) ($r2['booking_id'] ?? 0);
    $b1Status = (string) $pdo->query("SELECT status FROM bookings WHERE id = {$b1}")->fetchColumn();
    $b1Seats = (int) $pdo->query("SELECT COUNT(*) FROM booking_seats WHERE booking_id = {$b1}")->fetchColumn();
    $results['expired_seat_rebookable'] = (
        $r2['ok'] === true && $b2 > 0
        && $b1Status === 'expired'
        && $b1Seats === 0
    );

    // 3. Previously orphaned expired booking (status='expired' with lingering booking_seats) is safely recovered
    $pdo->prepare(
        "INSERT INTO bookings (user_id, showtime_id, status, subtotal, discount_amount, total, expires_at)
         VALUES (3, ?, 'expired', 180.00, 0.00, 180.00, DATE_SUB(NOW(), INTERVAL 10 MINUTE))"
    )->execute([$cleanupShowtimeId]);
    $orphanBookingId = (int) $pdo->lastInsertId();
    $pdo->prepare('INSERT INTO booking_seats (booking_id, showtime_id, seat_id, price) VALUES (?, ?, ?, 180.00)')
        ->execute([$orphanBookingId, $cleanupShowtimeId, $seats[1]]);
    $mapOrphan = $seatService->getSeatMap($cleanupShowtimeId);
    $rRecover = $bookingService->createBooking(2, $cleanupShowtimeId, [$seats[1]]);
    $orphanSeatsLeft = (int) $pdo->query("SELECT COUNT(*) FROM booking_seats WHERE booking_id = {$orphanBookingId}")->fetchColumn();
    $results['orphaned_expired_seat_recovery'] = (
        $mapOrphan !== null
        && findSeatStatus($mapOrphan, $seats[1]) === 'available'
        && $rRecover['ok'] === true
        && $orphanSeatsLeft === 0
    );

    // 4. Paid booking never expires or loses its seat even if expires_at is in the past
    $rPaid = $bookingService->createBooking(3, $cleanupShowtimeId, [$seats[2]]);
    $paidId = (int) ($rPaid['booking_id'] ?? 0);
    $bookingService->confirmCheckoutAgreement($paidId, 3, true);
    $payRes = $bookingService->processSimulatedPayment($paidId, 3, 'success');
    $pdo->prepare('UPDATE bookings SET expires_at = DATE_SUB(NOW(), INTERVAL 1 HOUR) WHERE id = ?')->execute([$paidId]);
    $seatService->releaseExpiredBookings();
    $mapPaid = $seatService->getSeatMap($cleanupShowtimeId);
    $rStealPaid = $bookingService->createBooking(2, $cleanupShowtimeId, [$seats[2]]);
    $paidStatusNow = (string) $pdo->query("SELECT status FROM bookings WHERE id = {$paidId}")->fetchColumn();
    $paidSeatsNow = (int) $pdo->query("SELECT COUNT(*) FROM booking_seats WHERE booking_id = {$paidId}")->fetchColumn();
    $results['paid_reservation_intact'] = (
        $payRes['ok'] === true
        && $mapPaid !== null
        && findSeatStatus($mapPaid, $seats[2]) === 'sold'
        && $rStealPaid['ok'] === false && $rStealPaid['http_code'] === 409
        && $paidStatusNow === 'paid'
        && $paidSeatsNow === 1
    );

    // 5. Cleanup transaction does not block unrelated active bookings or new inserts
    $rActive = $bookingService->createBooking(3, $cleanupShowtimeId, [$seats[3]]);
    $activeId = (int) ($rActive['booking_id'] ?? 0);
    $rExp = $bookingService->createBooking(3, $cleanupShowtimeId, [$seats[4]]);
    $expId = (int) ($rExp['booking_id'] ?? 0);
    $pdo->prepare('UPDATE bookings SET expires_at = DATE_SUB(NOW(), INTERVAL 5 MINUTE) WHERE id = ?')->execute([$expId]);

    $pdoA = makeTestPdo();
    $pdoB = makeTestPdo();
    $pdoB->exec('SET SESSION innodb_lock_wait_timeout = 2');
    $bmA = new BookingModel($pdoA);

    $pdoA->beginTransaction();
    $cutoff = $bmA->currentTimestamp();
    $bmA->releaseExpiredBookingsByIds([$expId], $cutoff);

    $unrelatedOk = true;
    try {
        $pdoB->beginTransaction();
        $row = $pdoB->query("SELECT id FROM bookings WHERE id = {$activeId} FOR UPDATE")->fetch();
        $unrelatedOk = ($row !== false && (int) $row['id'] === $activeId);
        $pdoB->rollBack();

        [, $bsB] = makeServices($pdoB);
        $rOther = $bsB->createBooking(2, $cleanupShowtimeId, [$seats[5]]);
        $unrelatedOk = $unrelatedOk && ($rOther['ok'] === true);
    } catch (Throwable $e) {
        $unrelatedOk = false;
        if ($pdoB->inTransaction()) {
            $pdoB->rollBack();
        }
    }
    $pdoA->commit();
    $results['cleanup_non_blocking_unrelated'] = $unrelatedOk;

    // 6. Bounded concurrency: 4 users booking DIFFERENT seats + 1 concurrent poller all succeed
    $diffResults = runConcurrentWorkers([
        ['action' => 'book', 'showtime_id' => $cleanupShowtimeId, 'user_id' => 3, 'seats' => [$seats[6], $seats[7]]],
        ['action' => 'book', 'showtime_id' => $cleanupShowtimeId, 'user_id' => 2, 'seats' => [$seats[8], $seats[9]]],
        ['action' => 'book', 'showtime_id' => $cleanupShowtimeId, 'user_id' => 1, 'seats' => [$seats[10], $seats[11]]],
        ['action' => 'book', 'showtime_id' => $cleanupShowtimeId, 'user_id' => 3, 'seats' => [$seats[12], $seats[13]]],
        ['action' => 'poll', 'showtime_id' => $cleanupShowtimeId, 'user_id' => 3, 'seats' => []],
    ]);
    $diffSuccess = count(array_filter($diffResults, static fn (array $r): bool => ($r['ok'] ?? false) === true));
    $results['concurrent_different_seats'] = ($diffSuccess === 5);

    // 7. Bounded concurrency: 4 users competing for the SAME seat (and opposite seat order) -> exactly 1 succeeds, 3 get 409
    $sameResults = runConcurrentWorkers([
        ['action' => 'book', 'showtime_id' => $cleanupShowtimeId, 'user_id' => 3, 'seats' => [$seats[14], $seats[15]]],
        ['action' => 'book', 'showtime_id' => $cleanupShowtimeId, 'user_id' => 2, 'seats' => [$seats[15], $seats[14]]],
        ['action' => 'book', 'showtime_id' => $cleanupShowtimeId, 'user_id' => 1, 'seats' => [$seats[14]]],
        ['action' => 'book', 'showtime_id' => $cleanupShowtimeId, 'user_id' => 3, 'seats' => [$seats[15]]],
    ]);
    $sameOk = count(array_filter($sameResults, static fn (array $r): bool => ($r['ok'] ?? false) === true));
    $sameConflict = count(array_filter($sameResults, static fn (array $r): bool => ($r['http_code'] ?? 0) === 409));
    $sameErr = count(array_filter($sameResults, static fn (array $r): bool => ($r['http_code'] ?? 0) >= 500));
    $seat14Count = (int) $pdo->query("SELECT COUNT(*) FROM booking_seats WHERE showtime_id = {$cleanupShowtimeId} AND seat_id = {$seats[14]}")->fetchColumn();
    $seat15Count = (int) $pdo->query("SELECT COUNT(*) FROM booking_seats WHERE showtime_id = {$cleanupShowtimeId} AND seat_id = {$seats[15]}")->fetchColumn();
    // Note: if worker 3 ([14]) and worker 4 ([15]) both won disjointly, total ok could be 2;
    // to assert strictly 1 winner on the exact same seat, we check each seat has <= 1 reservation and at least 1 booking won with 0 500s,
    // plus a dedicated single-seat 4-way contention check below.
    $singleSameResults = runConcurrentWorkers([
        ['action' => 'book', 'showtime_id' => $cleanupShowtimeId, 'user_id' => 3, 'seats' => [$seats[16]]],
        ['action' => 'book', 'showtime_id' => $cleanupShowtimeId, 'user_id' => 2, 'seats' => [$seats[16]]],
        ['action' => 'book', 'showtime_id' => $cleanupShowtimeId, 'user_id' => 1, 'seats' => [$seats[16]]],
        ['action' => 'book', 'showtime_id' => $cleanupShowtimeId, 'user_id' => 3, 'seats' => [$seats[16]]],
    ]);
    $singleOk = count(array_filter($singleSameResults, static fn (array $r): bool => ($r['ok'] ?? false) === true));
    $singleConflict = count(array_filter($singleSameResults, static fn (array $r): bool => ($r['http_code'] ?? 0) === 409));
    $seat16Count = (int) $pdo->query("SELECT COUNT(*) FROM booking_seats WHERE showtime_id = {$cleanupShowtimeId} AND seat_id = {$seats[16]}")->fetchColumn();

    $results['concurrent_same_seat_no_duplicates'] = (
        $sameErr === 0
        && $sameOk >= 1 && ($sameOk + $sameConflict) === 4
        && $seat14Count === 1 && $seat15Count === 1
        && $singleOk === 1 && $singleConflict === 3 && $seat16Count === 1
    );

    $failed = 0;
    foreach ($results as $name => $ok) {
        echo sprintf("[%-36s] %s\n", $name, $ok ? 'PASS' : 'FAIL');
        if (!$ok) {
            $failed++;
        }
    }
    echo 'TOTAL: ' . (count($results) - $failed) . '/' . count($results) . " PASSED\n";
    $exitCode = ($failed === 0 ? 0 : 1);
} finally {
    if ($cleanupShowtimeId > 0) {
        $pdo->prepare('DELETE bs FROM booking_seats bs JOIN bookings b ON b.id = bs.booking_id WHERE b.showtime_id = ?')
            ->execute([$cleanupShowtimeId]);
        $pdo->prepare('DELETE FROM bookings WHERE showtime_id = ?')->execute([$cleanupShowtimeId]);
        $pdo->prepare('DELETE FROM showtimes WHERE id = ?')->execute([$cleanupShowtimeId]);
    }
}

exit($exitCode ?? 1);
