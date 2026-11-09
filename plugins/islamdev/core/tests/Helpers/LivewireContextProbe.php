<?php

namespace IslamDev\Core\Tests\Helpers;

use Illuminate\Support\Facades\DB;
use Livewire\Component;

class LivewireContextProbe extends Component
{
    public string $tenantId = '';

    public string $databaseName = '';

    public int $count = 0;

    public function mount(): void
    {
        $this->captureContext();
    }

    public function increment(): void
    {
        $this->captureContext();
        $this->count++;
    }

    private function captureContext(): void
    {
        $this->tenantId = tenancy()->initialized ? (string) tenant()->getTenantKey() : 'central';
        $this->databaseName = DB::selectOne('SELECT current_database() AS name')->name;
    }

    public function render(): string
    {
        return '<div>'.e($this->tenantId).'|'.e($this->databaseName).'|'.$this->count.'</div>';
    }
}
