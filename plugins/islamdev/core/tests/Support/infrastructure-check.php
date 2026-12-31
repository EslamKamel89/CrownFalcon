<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Queue\Factory;
use Illuminate\Foundation\Application;
use Illuminate\Queue\CallQueuedClosure;
use IslamDev\Core\CoreServiceProvider;

function verify(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
}

function connectDatabase(string $host, string $password): PDO
{
    return new PDO("pgsql:host=$host;dbname=crownfalcon_test;connect_timeout=3", 'test_app', $password);
}

function checkHttp(string $path, int $status, string $host = 'localhost', string $method = 'GET'): void
{
    $options = ['method' => $method, 'ignore_errors' => true, 'follow_location' => 0, 'header' => "Host: $host"];
    $body = file_get_contents('http://nginx'.$path, false, stream_context_create(['http' => $options]));
    verify(is_string($body) && str_contains($http_response_header[0], " $status "), "Unexpected response for $method $host$path: ".($http_response_header[0] ?? 'no response'));
}

function verifyWorkers(string $phase): void
{
    require 'vendor/autoload.php';
    $app = require 'bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    restore_exception_handler();
    $update = '/'.$app['router']->getRoutes()->getByName('default-livewire.update')->uri();
    checkHttp($update, 403, 'localhost', 'POST');
    checkHttp($update, 404, 'a.localhost', 'POST');
    checkHttp('/trial', 404, 'a.localhost');
    checkHttp('/trial', 404);
    echo "[PASS] Nginx rejects Livewire updates and exposes no trial screen\n";
    $queue = $app->make(Factory::class)->connection('redis');
    foreach (['platform', 'tenant'] as $name) {
        $marker = $app->storagePath("framework/$phase-$name");
        $queue->pushOn($name, CallQueuedClosure::create(static function () use ($marker): void {
            file_put_contents($marker, gethostname());
        }));
        for ($i = 0; $i < 100 && ! is_file($marker); $i++) {
            usleep(100000);
        }
        verify(is_file($marker), "No response from $name worker");
        $workers[$name] = file_get_contents($marker);
    }
    verify($workers['tenant'] !== $workers['platform'], 'Expected separate workers');
    echo "[PASS] Separate platform and tenant workers ($phase)\n";
}

function checkStorage(PDO $db, string $label): void
{
    verify($db->query("select extname from pg_extension where extname='vector'")->fetchColumn() === 'vector', "Missing pgvector on $label");
    verify($db->query('select label from stack_marker')->fetchAll(PDO::FETCH_COLUMN) === [$label], "Shared or lost storage on $label");
}

/**
 * Verify cached Core boot before the runner migrates the disposable primary.
 *
 * @param  PDO  $primary  Independent connection for inspecting the empty schema.
 * @return void Reports success after checking the route, provider and storage.
 *
 * @throws RuntimeException If the cached application fails an isolation check.
 */
function verifyCachedCore(PDO $primary): void
{
    $emptySchemaSql = "select not exists (select 1 from pg_tables where schemaname = 'public')";
    verify($primary->query($emptySchemaSql)->fetchColumn() === true, 'Expected an empty central schema');

    require 'vendor/autoload.php';
    /** @var Application $app */
    $app = require 'bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    restore_exception_handler();

    verify($app->configurationIsCached() && $app->routesAreCached(), 'Missing rebuilt caches');
    verify($app['router']->has('platform.home'), 'Missing cached platform route');
    verify(count($app->getProviders(CoreServiceProvider::class)) === 1, 'Expected one cached Core provider');
    verify($app['db']->getConnections() === [], 'Cached boot opened a database');
    verify($primary->query($emptySchemaSql)->fetchColumn() === true, 'Core boot created tables');
    echo "[PASS] Cached configuration, platform route and mandatory Core on an empty schema\n";
}

function prepare(PDO $primary, PDO $secondary, Redis $redis, string $primaryPassword): void
{
    try {
        connectDatabase('postgres-secondary', $primaryPassword);
        throw new RuntimeException('Secondary accepted primary credentials');
    } catch (PDOException) {
        echo "[PASS] Separate database credentials\n";
    }
    checkHttp('/admin/login', 403, 'localhost', 'POST');
    foreach (['/admin', '/admin/users', '/admin/login'] as $path) {
        checkHttp($path, 403);
    }
    checkHttp('/', 404, 'tenant.localhost');
    checkHttp('/admin/login', 404, 'tenant.localhost');
    $manifest = json_decode(file_get_contents('public/build/manifest.json'), true, flags: JSON_THROW_ON_ERROR);
    checkHttp('/build/'.$manifest['resources/css/app.css']['file'], 200, 'tenant.localhost');
    $id = $primary->query('select id from sessions limit 1')->fetchColumn();
    verify(is_string($id), 'Missing database session');
    $redis->set('session-marker', $id);

    foreach (['primary' => $primary, 'secondary' => $secondary] as $label => $db) {
        $db->exec('create table stack_marker (label text)');
        $db->prepare('insert into stack_marker values (?)')->execute([$label]);
        checkStorage($db, $label);
    }
    echo "[PASS] HTTP boundaries, assets, database sessions and independent pgvector storage\n";
    verifyWorkers('prepare');
}

function outage(PDO $primary, string $secondaryPassword): void
{
    try {
        $target = connectDatabase('postgres-secondary', $secondaryPassword);
        $target->exec("insert into stack_marker values ('unexpected-outage-write')");
        throw new RuntimeException('Secondary still accessible');
    } catch (PDOException) {
        checkStorage($primary, 'primary');
        echo "[PASS] Secondary write failed, primary unchanged and HTTP healthy\n";
    }
}

function recovery(PDO $primary, PDO $secondary, Redis $redis): void
{
    checkStorage($primary, 'primary');
    checkStorage($secondary, 'secondary');
    $query = $primary->prepare('select count(*) from sessions where id = ?');
    $query->execute([$redis->get('session-marker')]);
    verify($query->fetchColumn() === 1, 'Redis or database session lost');

    echo "[PASS] Both databases, session and Redis survived container replacement\n";
    verifyWorkers('recovery');
}

$phase = $argv[1] ?? '';
$primaryPassword = getenv('DB_PASSWORD');
$secondaryPassword = getenv('SECONDARY_PASSWORD');
$primary = connectDatabase('postgres', $primaryPassword);
if ($phase === 'core') {
    verifyCachedCore($primary);
    exit;
}

checkHttp('/', 200);
if ($phase === 'outage') {
    outage($primary, $secondaryPassword);
    exit;
}

$secondary = connectDatabase('postgres-secondary', $secondaryPassword);
$redis = new Redis;
$redis->connect('redis');
match ($phase) {
    'prepare' => prepare($primary, $secondary, $redis, $primaryPassword),
    'recovery' => recovery($primary, $secondary, $redis),
    default => throw new InvalidArgumentException('Unknown infrastructure check'),
};
