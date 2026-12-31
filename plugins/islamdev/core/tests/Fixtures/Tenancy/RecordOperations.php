<?php

declare(strict_types=1);

namespace Tests\Trial;

use Illuminate\Database\Connection;
use IslamDev\Core\Tenancy\TenantDatabase;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Authorize a fixture actor against fresh local rows before touching protected data. */
final readonly class RecordOperations
{
    /**
     * @param  TenantDatabase  $scope  Live verified storage.
     * @param  TrialAccess  $actor  Identity resolved at the entry point.
     * @param  RecordRepository  $records  Fixture persistence.
     */
    public function __construct(private TenantDatabase $scope, private TrialAccess $actor, private RecordRepository $records) {}

    /**
     * @param  bool  $edit  Require the current write grant.
     * @return Connection Authorized local storage for this operation.
     *
     * @throws AccessDeniedHttpException When scope, membership or grant is missing.
     */
    private function authorize(bool $edit): Connection
    {
        $db = $this->scope->connection;
        if ($this->scope->id !== $this->actor->tenantId
            || ! $db->table('trial_actors')->where('id', $this->actor->actorId)->exists()
            || ($edit && ! $db->table('trial_editors')->where('actor_id', $this->actor->actorId)->exists())) {
            throw new AccessDeniedHttpException;
        }

        return $db;
    }

    /**
     * @param  int  $id  Requested local key.
     * @return TrialRecord Detached record.
     *
     * @throws NotFoundHttpException For an unknown key.
     * @throws AccessDeniedHttpException For a denied read.
     */
    public function read(int $id): TrialRecord
    {
        $row = $this->records->rows($this->authorize(false))->where('id', $id)->first();
        if ($row === null) {
            throw new NotFoundHttpException;
        }

        return $this->records->map($row);
    }

    /**
     * @param  string  $search  Title fragment.
     * @param  int  $filter  Region or zero.
     * @param  string  $sort  Ordering key.
     * @param  int  $page  Requested page.
     * @return array{rows:list<TrialRecord>, choices:array<int,string>, editable:bool} Screen values.
     *
     * @throws AccessDeniedHttpException For a denied read.
     */
    public function listing(string $search, int $filter, string $sort, int $page): array
    {
        $db = $this->authorize(false);

        return [
            'rows' => (new RecordList($this->records))->page($db, $search, $filter, $sort, $page),
            'choices' => $db->table('trial_choices')->orderBy('id')->pluck('label', 'id')->all(),
            'editable' => $db->table('trial_editors')->where('actor_id', $this->actor->actorId)->exists(),
        ];
    }

    /**
     * @param  TrialRecord  $record  Validated values for a local write.
     * @param  bool  $create  Require a new row instead of locking an existing one.
     * @return void Commits the pair or rolls back both writes on failure.
     *
     * @throws AccessDeniedHttpException For a denied change.
     */
    public function save(TrialRecord $record, bool $create = false): void
    {
        $this->scope->connection->transaction(function () use ($record, $create): void {
            $db = $this->authorize(true);
            if (! $create) {
                $this->records->lock($db, $record->id);
            }
            $this->records->write($db, $record, $create);
        });
    }

    /**
     * @param  int  $id  Local target.
     * @return void Removes the locked pair in one transaction.
     *
     * @throws AccessDeniedHttpException For a denied deletion.
     */
    public function delete(int $id): void
    {
        $this->scope->connection->transaction(function () use ($id): void {
            $db = $this->authorize(true);
            $this->records->lock($db, $id);
            $this->records->delete($db, $id);
        });
    }
}
