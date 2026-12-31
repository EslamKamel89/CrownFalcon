<?php

declare(strict_types=1);

use Illuminate\Database\Connection;
use Illuminate\Database\Events\QueryExecuted;
use IslamDev\Core\Tenancy\TenantConnections;
use IslamDev\Core\Tenancy\TenantDatabase;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Trial\RecordOperations;
use Tests\Trial\RecordRepository;
use Tests\Trial\TrialAccess;
use Tests\Trial\TrialRecord;

require_once __DIR__.'/../../Fixtures/Tenancy/bootstrap.php';

beforeEach(function (): void {
    $this->tenants = $this->app->make(TenantConnections::class);
    $this->actor = new TrialAccess(TrialAccess::A, 7, 'fixture');
});

test('local CRUD carries detached dates nulls and exact decimals across disconnects', function (): void {
    $sql = new ArrayObject;
    $this->app['events']->listen(QueryExecuted::class, function (QueryExecuted $query) use ($sql): void {
        if (str_contains($query->sql, 'trial_')) {
            $sql[] = $query->connection->getPdo()->query('select current_database()')->fetchColumn();
        }
    });
    $record = $this->tenants->run(TrialAccess::A, function (TenantDatabase $scope): TrialRecord {
        $records = new RecordOperations($scope, $this->actor, new RecordRepository);
        $records->save(new TrialRecord(55, 'A Sample', '0.0100', null, 1), true);
        expect($records->read(55)->due)->toBeNull();
        $records->save(new TrialRecord(55, 'A Changed', '90000000000000.1234', new DateTimeImmutable('2026-12-30'), 2));
        $result = $records->read(55);
        $records->delete(55);
        expect(fn () => $records->read(55))->toThrow(NotFoundHttpException::class);
        expect($scope->connection->table('trial_links')->where('record_id', 55)->exists())->toBeFalse();

        return $result;
    });
    $count = count($sql);
    expect($record->amount)->toBe('90000000000000.1234')->and($record->due->format('Y-m-d'))->toBe('2026-12-30')
        ->and($record->title)->toBe('A Changed')->and($record->choiceId)->toBe(2);
    expect($sql)->toHaveCount($count);
    expect(array_unique($sql->getArrayCopy()))->toBe(['cf_t_'.str_replace('-', '', TrialAccess::A)]);
});

test('a failure after both writes rolls back on the same handle and leaves all controls unchanged', function (): void {
    $this->app['events']->listen(QueryExecuted::class, function (QueryExecuted $query) use (&$handle): void {
        if (str_starts_with($query->sql, 'update "trial_links"')) {
            $handle = $query->connection;
            expect($handle->transactionLevel())->toBe(1);
            throw new LogicException('after association');
        }
    });
    $write = function (TenantDatabase $scope): void {
        $operation = new RecordOperations($scope, $this->actor, new RecordRepository);
        $operation->save(new TrialRecord(42, 'Failed edit', '1.1000', null, 2));
    };
    expect(fn () => $this->tenants->run(TrialAccess::A, $write))->toThrow(LogicException::class, 'after association');
    expect($handle->getRawPdo())->toBeNull()->and($handle->transactionLevel())->toBe(0);
    $read = fn (Connection $db) => $db->table('trial_records')
        ->join('trial_links', 'record_id', '=', 'id')->where('id', 42)->first(['title', 'choice_id']);
    foreach ([TrialAccess::A => 'A', TrialAccess::B => 'B'] as $id => $label) {
        $row = $this->tenants->run($id, fn (TenantDatabase $scope) => $read($scope->connection));
        expect([$row->title, $row->choice_id])->toBe([$label.' Atlas', 1]);
    }
    $central = $read($this->app['db']->connection('central'));
    expect([$central->title, $central->choice_id])->toBe(['Central Atlas', 1]);
});

test('scope mismatches and missing actors fail before a record lookup', function (): void {
    $this->tenants->run(TrialAccess::B, function (TenantDatabase $scope): void {
        $scope->connection->beforeExecuting(function (string $sql): void {
            expect($sql)->not->toContain('trial_records');
        });
        foreach ([$this->actor, new TrialAccess(TrialAccess::B, 99, 'missing')] as $actor) {
            $operation = new RecordOperations($scope, $actor, new RecordRepository);
            expect(fn () => $operation->read(42))->toThrow(AccessDeniedHttpException::class);
        }
    });
});
