<?php

declare(strict_types=1);

namespace IslamDev\Core\Tests\Helpers;

use Illuminate\Bus\Batchable;
use Illuminate\Support\Facades\DB;
use IslamDev\Core\Localization\Services\LocaleContext;

final class CrossServerQueueProbeJob extends LocaleLifecycleProbeJob
{
    use Batchable;

    public function handle(LocaleContext $locales): void
    {
        require base_path('tests/bootstrap.php');

        if (tenancy()->initialized) {
            DB::connection('tenant::read')->selectOne('SELECT 1');
            DB::connection('tenant::write')->selectOne('SELECT 1');
        }

        parent::handle($locales);

        $identity = DB::selectOne('SELECT current_database() AS database_name, current_user AS username');

        DB::table($this->run)->insert([
            'id' => $this->sequence,
            'database_name' => $identity->database_name,
            'username' => $identity->username,
        ]);
    }
}
