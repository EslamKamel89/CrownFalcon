<?php

declare(strict_types=1);

namespace Tests\Trial;

use Illuminate\Database\Connection;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/** Bounded, deterministic listing with local choices and no deferred SQL. */
final readonly class RecordList
{
    /**
     * @param  RecordRepository  $records  Shared projection and DTO mapping.
     */
    public function __construct(private RecordRepository $records) {}

    /**
     * @param  Connection  $db  Verified connection after read authorization.
     * @param  string  $search  Title fragment.
     * @param  int  $filter  Local region, or zero for all.
     * @param  string  $sort  Allowed ordering.
     * @param  int  $page  One-based page of two records.
     * @return list<TrialRecord> Current page.
     *
     * @throws BadRequestHttpException For unsupported query options.
     */
    public function page(Connection $db, string $search, int $filter, string $sort, int $page): array
    {
        self::validateOptions($search, $filter, $sort, $page);
        $query = $this->records->rows($db);
        if ($search !== '') {
            $query->where('title', 'ilike', '%'.$search.'%');
        }
        if ($filter !== 0) {
            $query->where('choice_id', $filter);
        }

        return $query->orderBy($sort)->orderBy('id')->forPage($page, 2)->get()
            ->map($this->records->map(...))->all();
    }

    /**
     * @param  string  $search  Untrusted title fragment.
     * @param  int  $filter  Region key or zero.
     * @param  string  $sort  Requested column.
     * @param  int  $page  Requested page.
     * @return void Accept only bounded searches and known sort keys.
     *
     * @throws BadRequestHttpException For unsupported options.
     */
    private static function validateOptions(string $search, int $filter, string $sort, int $page): void
    {
        if (! in_array($sort, ['title', 'amount'], true) || $page < 1 || $page > 100
            || $filter < 0 || mb_strlen($search) > 60) {
            throw new BadRequestHttpException;
        }
    }
}
