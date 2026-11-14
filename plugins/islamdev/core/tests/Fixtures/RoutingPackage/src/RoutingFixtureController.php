<?php

namespace IslamDev\Core\Tests\Fixtures\RoutingPackage\src;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use IslamDev\Core\Tenancy\Models\Tenant;
use Stancl\Tenancy\Database\Models\Domain;

final class RoutingFixtureController
{
    public function __invoke(Request $request): JsonResponse
    {
        config(['step20.controller_entered' => true]);

        return response()->json([
            'route' => $request->route()->getName(),
            'tenant' => tenancy()->initialized ? (string) tenant()->getTenantKey() : null,
            'database' => DB::selectOne('SELECT current_database() AS name')->name,
            'registry_connection' => (new Tenant)->getConnection()->getName(),
            'domain_connection' => (new Domain)->getConnection()->getName(),
            'registry_count' => Tenant::query()->count(),
        ]);
    }
}
