<?php

namespace IslamDev\Core\Tenancy\Listeners;

use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Events\MigrationStarted;
use Illuminate\Database\Migrations\Migrator;
use IslamDev\Core\CoreServiceProvider;
use LogicException;
use ReflectionClass;

final class EnsureCentralMigrationConnection {
    public function __construct(
        private DatabaseManager $database,
        private Migrator $migrator,
    ) {
    }

    public function handle(MigrationStarted $event): void {
        $file = (new ReflectionClass($event->migration))->getFileName();
        $centralPath = realpath(CoreServiceProvider::centralMigrationPath());

        if ($file === false || $centralPath === false || ! str_starts_with($file, $centralPath . DIRECTORY_SEPARATOR)) {
            return;
        }

        $centralConnection = config('tenancy.database.central_connection');
        $repositoryConnection = $this->migrator->getConnection() ?? $this->database->getDefaultConnection();
        $migrationConnection = $event->migration->getConnection() ?? $repositoryConnection;

        if (
            ! is_string($centralConnection) || $centralConnection === ''
            || $repositoryConnection !== $centralConnection
            || $migrationConnection !== $centralConnection
        ) {
            throw new LogicException('Core central migrations require the central connection for both schema execution and migration history.');
        }
    }
}
