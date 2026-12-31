<?php

declare(strict_types=1);

namespace Tests\Trial;

use DateTimeImmutable;
use DomainException;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use stdClass;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Read and persist trial records and their one local association. */
final class RecordRepository
{
    /**
     * @param  Connection  $db  Verified tenant handle.
     * @return Builder Joined rows for a single query within this scope.
     */
    public function rows(Connection $db): Builder
    {
        return $db->table('trial_records')->join('trial_links', 'record_id', '=', 'id')
            ->select(['id', 'title', 'amount', 'due', 'choice_id']);
    }

    /**
     * @param  stdClass  $row  Joined PostgreSQL result.
     * @return TrialRecord Detached values with an optional calendar date.
     */
    public function map(stdClass $row): TrialRecord
    {
        return new TrialRecord($row->id, $row->title, $row->amount,
            $row->due === null ? null : new DateTimeImmutable($row->due), $row->choice_id);
    }

    /**
     * @param  Connection  $db  Verified tenant handle.
     * @param  int  $id  Local key to lock before changing either table.
     * @return void Locks both rows until the caller ends the transaction.
     *
     * @throws NotFoundHttpException For an unknown record.
     */
    public function lock(Connection $db, int $id): void
    {
        if ($this->rows($db)->where('id', $id)->lockForUpdate()->first() === null) {
            throw new NotFoundHttpException;
        }
    }

    /**
     * @param  Connection  $db  Verified tenant handle inside the operation's transaction.
     * @param  TrialRecord  $record  Validated local values.
     * @param  bool  $create  Insert a new pair, otherwise update the locked pair.
     * @return void Writes both rows.
     *
     * @throws DomainException For an unavailable local association.
     */
    public function write(Connection $db, TrialRecord $record, bool $create): void
    {
        if (! $db->table('trial_choices')->where('id', $record->choiceId)->exists()) {
            throw new DomainException('Choose an available region.');
        }

        $values = ['title' => $record->title, 'amount' => $record->amount, 'due' => $record->due?->format('Y-m-d')];
        if ($create) {
            $db->table('trial_records')->insert(['id' => $record->id] + $values);
            $db->table('trial_links')->insert(['record_id' => $record->id, 'choice_id' => $record->choiceId]);

            return;
        }
        $db->table('trial_records')->where('id', $record->id)->update($values);
        $db->table('trial_links')->where('record_id', $record->id)->update(['choice_id' => $record->choiceId]);
    }

    /**
     * @param  Connection  $db  Verified tenant handle in the owning transaction.
     * @param  int  $id  Locked local key.
     * @return void Removes the association first, then its parent.
     */
    public function delete(Connection $db, int $id): void
    {
        $db->table('trial_links')->where('record_id', $id)->delete();
        $db->table('trial_records')->where('id', $id)->delete();
    }
}
