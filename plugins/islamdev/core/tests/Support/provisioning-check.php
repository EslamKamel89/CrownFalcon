<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use IslamDev\Core\Tenancy\TenantConnections;
use IslamDev\Core\Tenancy\TenantDatabase;
use IslamDev\Core\Tenancy\TenantProvisioner;
use IslamDev\Core\Tenancy\TenantRegistry;
use IslamDev\Core\Tenancy\TenantServers;
use PgSql\Connection;

require 'tests/bootstrap.php';

/** Interrupt a selected statement or simulate a failure after PostgreSQL enables login. */
final class InterruptedProvisioner extends TenantProvisioner
{
    public bool $interrupted = false;

    /**
     * @param  TenantServers  $servers  Disposable endpoints.
     * @param  string  $stop  Statement prefix to interrupt, or "after login" to fail after activation.
     * @param  ?string  $cleanupStop  Optional second interruption during cleanup.
     */
    public function __construct(TenantServers $servers, private readonly string $stop, private readonly ?string $cleanupStop = null)
    {
        parent::__construct($servers);
    }

    /**
     * @param  Connection  $connection  Active operator session.
     * @param  string  $sql  Administrative statement.
     * @return void Runs the real DDL until the requested failure.
     *
     * @throws RuntimeException For the injected interruption.
     */
    protected function execute(Connection $connection, string $sql): void
    {
        if ($this->interrupted && $this->cleanupStop !== null && str_starts_with($sql, $this->cleanupStop)) {
            throw new RuntimeException('Private cleanup diagnostic');
        }
        if (str_starts_with($sql, $this->stop)) {
            $this->interrupted = true;
            throw new RuntimeException('Private driver diagnostic');
        }

        parent::execute($connection, $sql);
        if ($this->stop === 'after login' && str_starts_with($sql, 'ALTER ROLE ') && str_ends_with($sql, ' LOGIN')) {
            $this->interrupted = true;
            throw new RuntimeException('Private activation diagnostic');
        }
    }
}

$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
restore_exception_handler();
$check = static function (bool $result, string $message): void {
    if (! $result) {
        throw new LogicException($message);
    }
};
$servers = new TenantServers($app['config']->get('tenant_servers'));
$provisioner = $app->make(TenantProvisioner::class);
$registry = $app->make(TenantRegistry::class);
$connections = $app->make(TenantConnections::class);
$central = $app['db']->connection('central');
$secrets = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
foreach (['primary', 'secondary'] as $server) {
    $logins[$server] = ['username' => 'postgres', 'password' => $secrets[$server]];
    $host = $servers->endpoint($server)['host'];
    $admins[$server] = new PDO("pgsql:host=$host;dbname=postgres", 'postgres', $secrets[$server]);
}

$inventory = static function (PDO $admin): array {
    return $admin->query('SELECT oid, datname FROM pg_database UNION ALL SELECT oid, rolname FROM pg_roles ORDER BY 1, 2')
        ->fetchAll(PDO::FETCH_NUM);
};

$id = '00000000-0000-4000-8000-000000000009';
$primary = $admins['primary'];
$before = $inventory($primary);
$secondaryBefore = $inventory($admins['secondary']);
$interruptions = [
    'CREATE DATABASE', 'REVOKE ALL ON DATABASE', 'ALTER DATABASE', 'REVOKE ALL ON SCHEMA',
    'CREATE EXTENSION', 'GRANT USAGE', 'GRANT CONNECT', 'ALTER ROLE', 'after login',
];
foreach ($interruptions as $stop) {
    $attempt = new InterruptedProvisioner($servers, $stop);
    try {
        $attempt->provision($id, 'fixture', 'primary', $logins);
        throw new LogicException("Expected interruption at $stop");
    } catch (RuntimeException $error) {
        $check($error->getMessage() === 'Tenant provisioning failed.' && $error->getPrevious() === null, "Redaction failed at $stop");
    }
    $check($attempt->interrupted, "Setup failed before reaching $stop");
    $check($inventory($primary) === $before, "Unexpected resources after $stop");
    $check($inventory($admins['secondary']) === $secondaryBefore, "Secondary inventory changed after $stop");
    $check(! $central->table('tenants')->where('id', $id)->exists(), "Unexpected registration after $stop");
}

$database = 'cf_t_'.str_replace('-', '', $id);
$role = 'cf_u_'.str_replace('-', '', $id);
$attempt = new InterruptedProvisioner($servers, 'ALTER ROLE', 'DROP DATABASE');
try {
    $attempt->provision($id, 'interrupted-cleanup', 'primary', $logins);
    throw new LogicException('Failed cleanup reported success');
} catch (RuntimeException $error) {
    $check($attempt->interrupted && $error->getPrevious() === null, 'Unexpected cleanup failure');
    $check($error->getMessage() === 'Tenant provisioning failed. Inspect remaining resources before retrying.', 'Unsafe cleanup diagnostic');
    $canLogin = $primary->query("SELECT rolcanlogin::int FROM pg_roles WHERE rolname = '$role'")->fetchColumn();
    $check($canLogin === 0, 'Incomplete setup enabled a login');
}
$primary->exec("DROP DATABASE $database");
$primary->exec("DROP ROLE $role");
$check($inventory($primary) === $before, 'Manual cleanup left resources');

$badLogins = $logins;
$badLogins['primary']['password'] = bin2hex(random_bytes(24));
try {
    $provisioner->provision($id, 'bad-login', 'primary', $badLogins);
    throw new LogicException('Invalid operator authenticated');
} catch (RuntimeException $error) {
    $check($error->getMessage() === 'Provisioning server unavailable.' && $error->getPrevious() === null, 'Unsafe operator error');
    $check(! str_contains((string) $error, $badLogins['primary']['password']), 'Operator secret exposed');
}

$primary->exec('CREATE DATABASE shared_fixture');
$shared = $inventory($primary);
try {
    $provisioner->provision($id, 'unsafe-shared', 'primary', $logins);
    throw new LogicException('Shared foreign database accepted');
} catch (RuntimeException $error) {
    $check($inventory($primary) === $shared, 'Unsafe server retained a new role');
} finally {
    $primary->exec('DROP DATABASE shared_fixture');
}

$primary->exec("CREATE DATABASE $database ALLOW_CONNECTIONS false");
$withCollision = $inventory($primary);
try {
    $provisioner->provision($id, 'collision', 'primary', $logins);
    throw new LogicException('Existing database adopted');
} catch (RuntimeException $error) {
    $check($inventory($primary) === $withCollision, 'Database collision changed existing resources');
}
$primary->exec("DROP DATABASE $database");

foreach (['primary' => '1', 'secondary' => '2'] as $server => $digit) {
    $id = '00000000-0000-4000-8000-00000000000'.$digit;
    $suffix = str_replace('-', '', $id);
    $other = $admins[$server === 'primary' ? 'secondary' : 'primary'];
    $original = $inventory($other);
    $receipt = $provisioner->provision($id, " Trial-$digit ", $server, $logins);
    $check($receipt->label === "trial-$digit" && $receipt->serverId === $server && $receipt->id === $id, 'Wrong receipt');
    $check($inventory($other) === $original, 'Wrong cluster changed');
    $check(! str_contains(json_encode($receipt), $receipt->password->getValue()), 'Password exposed');
    $check(! $central->table('tenants')->where('id', $id)->exists(), 'Unexpected registration');
    $central->beginTransaction();
    try {
        $registry->register($id, $receipt->label, $server, $receipt->password->getValue());
        $connections->run($id, static function (TenantDatabase $scope) use ($check): void {
            $pdo = $scope->connection->getPdo();
            $check($pdo->query("SELECT vector_dims('[1,2]'::vector)")->fetchColumn() === 2, 'Vector unavailable');
            $pdo->exec('CREATE TABLE trial_migration (id integer PRIMARY KEY)');
            $pdo->exec('DROP TABLE trial_migration');
            foreach (['CREATE ROLE forbidden', 'CREATE DATABASE forbidden', 'CREATE SCHEMA forbidden'] as $ddl) {
                try {
                    $pdo->exec($ddl);
                    throw new LogicException('Administrative SQL unexpectedly succeeded');
                } catch (PDOException $error) {
                    $check($error->getCode() === '42501', 'Wrong privilege denial');
                }
            }
        });
    } finally {
        $central->rollBack();
    }
    $host = $servers->endpoint($server)['host'];
    foreach (['postgres', 'crownfalcon_test', 'cf_t_0000000000004000800000000000000'.($digit === '1' ? 'a' : 'b')] as $target) {
        try {
            new PDO("pgsql:host=$host;dbname=$target", 'cf_u_'.$suffix, $receipt->password->getValue());
            throw new LogicException('Foreign database accessible');
        } catch (PDOException $error) {
            $check(str_contains($error->getMessage(), 'permission denied for database'), 'Wrong connection denial');
        }
    }
    $existing = $inventory($admins[$server]);
    try {
        $provisioner->provision($id, 'duplicate', $server, $logins);
        throw new LogicException('Duplicate login adopted');
    } catch (RuntimeException $error) {
        $check($existing === $inventory($admins[$server]), 'Duplicate replaced an existing resource');
    }
}
echo "Provisioning checks passed\n";
