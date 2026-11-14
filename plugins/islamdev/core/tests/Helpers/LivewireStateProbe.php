<?php

namespace IslamDev\Core\Tests\Helpers;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;

final class LivewireStateProbe extends Component
{
    public string $run = '';

    public ?string $cacheValue = null;

    public ?string $sessionValue = null;

    public ?string $fileValue = null;

    public ?string $tenantId = null;

    public string $databaseName = '';

    public function mount(string $run): void
    {
        $this->run = $run;
        $this->readState();
    }

    public function writeState(string $value): void
    {
        $this->assertTestScope();
        config(['step22.action_entered' => true]);
        Cache::put($this->run, $value, 600);
        session()->put('step10_value', $value);
        Storage::disk('local')->put($this->run.'/same.txt', $value);
        $this->readState();
    }

    public function readState(): void
    {
        $this->assertTestScope();
        $this->cacheValue = Cache::get($this->run);
        $this->sessionValue = session()->get('step10_value');
        $path = $this->run.'/same.txt';
        $this->fileValue = Storage::disk('local')->exists($path)
            ? Storage::disk('local')->get($path)
            : null;
        $this->tenantId = tenancy()->initialized ? (string) tenant()->getTenantKey() : null;
        $this->databaseName = DB::selectOne('SELECT current_database() AS name')->name;
    }

    public function render(): string
    {
        return '<div>'.e($this->tenantId ?? 'central').'</div>';
    }

    private function assertTestScope(): void
    {
        abort_unless(
            app()->environment('testing')
            && preg_match('/\Astep10_[a-f0-9]{12}\z/', $this->run) === 1,
            403,
        );
    }
}
