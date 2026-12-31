<?php

declare(strict_types=1);

namespace Tests\Trial;

use Closure;
use DateTimeImmutable;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use IslamDev\Core\Tenancy\TenantConnections;
use IslamDev\Core\Tenancy\TenantDatabase;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/** Test-only list and editor. Hydration rechecks identity before any protected lookup. */
final class TenantScreen extends Component
{
    #[Locked]
    public string $binding;

    #[Locked]
    public int $target = 42;

    public string $title = '';

    public int $choice = 1;

    public string $amount = '';

    public ?string $due = null;

    public string $search = '';

    public int $filter = 0;

    public string $sort = 'title';

    public int $page = 1;

    private TrialAccess $actor;

    private TenantConnections $tenants;

    /**
     * @param  Request  $request  Current request, including on signed updates.
     * @param  TenantConnections  $tenants  Per-operation connection owner.
     * @return void Rebuilds non-public dependencies for every request.
     *
     * @throws AccessDeniedHttpException For a missing or wrong session.
     */
    public function boot(Request $request, TenantConnections $tenants): void
    {
        $this->actor = TrialAccess::resolve($request);
        $this->tenants = $tenants;
    }

    /** @return void Bind the initial form to its session and record. */
    public function mount(): void
    {
        $this->binding = $this->actor->binding;
        $this->select($this->target);
    }

    /**
     * @return void Reject replay before handling updates or calls.
     *
     * @throws AccessDeniedHttpException When host, session or actor changed.
     */
    public function hydrate(): void
    {
        if ($this->binding !== $this->actor->binding) {
            throw new AccessDeniedHttpException;
        }
    }

    /**
     * @param  int  $id  Local row requested by the user.
     * @return void Loads only display fields after read authorization.
     */
    public function select(int $id): void
    {
        $this->resetValidation();
        $record = $this->run(fn (RecordOperations $records) => $records->read($id));
        $this->target = $record->id;
        $this->title = $record->title;
        $this->amount = $record->amount;
        $this->due = $record->due?->format('Y-m-d');
        $this->choice = $record->choiceId;
    }

    /** @return void Validate input and change the signed target through the operation. */
    public function save(): void
    {
        $this->validate([
            'title' => 'required|string|max:60',
            'amount' => ['required', 'regex:/^\d{1,14}\.\d{4}$/D'],
            'due' => 'nullable|date_format:Y-m-d',
            'choice' => 'required|integer|min:1',
        ]);
        $record = new TrialRecord($this->target, $this->title, $this->amount,
            $this->due ? new DateTimeImmutable($this->due) : null, $this->choice);
        try {
            $this->run(fn (RecordOperations $records) => $records->save($record));
        } catch (DomainException $error) {
            $this->addError('choice', $error->getMessage());
        }
    }

    /**
     * @param  string  $property  Updated client field.
     * @return void Return to the first page when the result set changes.
     */
    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'filter', 'sort'], true)) {
            $this->page = 1;
        }
    }

    /** @return View Server-rendered local results without storing rows in component state. */
    public function render(): View
    {
        $values = $this->run(fn (RecordOperations $records) => $records->listing(
            $this->search, $this->filter, $this->sort, $this->page
        ));

        return view()->file(__DIR__.'/tenant-screen.blade.php', $values);
    }

    /**
     * @template T
     *
     * @param  Closure(RecordOperations): T  $action  One read or write with a verified actor.
     * @return T Materialized result after cleanup.
     */
    private function run(Closure $action): mixed
    {
        return $this->tenants->run($this->actor->tenantId, function (TenantDatabase $scope) use ($action): mixed {
            $operations = new RecordOperations($scope, $this->actor, new RecordRepository);

            return $action($operations);
        });
    }
}
