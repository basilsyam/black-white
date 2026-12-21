<?php

use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

if (getenv('BW_BENCH_MODE') !== 'isolated') {
    http_response_code(404);
    exit(1);
}

$root = getenv('BW_BENCH_ROOT');
$database = getenv('BW_BENCH_DB_NAME');
$port = getenv('BW_BENCH_DB_PORT');

if (
    ! is_string($root)
    || ! is_string($database)
    || ! is_string($port)
    || ! str_starts_with($database, 'bw_loadtest_')
    || (int) $port !== 33317
) {
    http_response_code(503);
    exit(1);
}

require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(ConsoleKernel::class)->bootstrap();

$connection = DB::connection();
if (
    ! $app->environment('loadtest')
    || $connection->getDatabaseName() !== $database
    || $connection->getConfig('host') !== '127.0.0.1'
    || (int) $connection->getConfig('port') !== (int) $port
) {
    http_response_code(503);
    exit(1);
}

$request = Request::capture();
if ($request->path() === '__bench_metrics') {
    header('Content-Type: application/json');
    echo json_encode(DB::select("
        SHOW GLOBAL STATUS WHERE Variable_name IN (
            'Innodb_row_lock_waits',
            'Innodb_row_lock_time',
            'Innodb_buffer_pool_reads',
            'Innodb_buffer_pool_read_requests',
            'Threads_running',
            'Max_used_connections',
            'Questions'
        )
    "), JSON_THROW_ON_ERROR);
    exit;
}

$queries = 0;
$sqlMs = 0.0;
DB::listen(static function (QueryExecuted $query) use (&$queries, &$sqlMs): void {
    $queries++;
    $sqlMs += $query->time;
});

$start = hrtime(true);
$kernel = $app->make(Kernel::class);
$response = $kernel->handle($request);
$response->headers->set(
    'Server-Timing',
    sprintf(
        'app;dur=%.3f, sql;dur=%.3f, queries;dur=%d',
        (hrtime(true) - $start) / 1e6,
        $sqlMs,
        $queries,
    ),
);
$response->send();
$kernel->terminate($request, $response);
