<?php

use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;

if (! function_exists('context_lock')) {
    function context_lock(string $name, int $seconds = 60): Lock
    {
        if ($seconds < 1) {
            throw new InvalidArgumentException('A context lock requires a positive lifetime.');
        }
        $context = tenancy()->initialized
            ? 'tenant:'.tenancy()->tenant->getTenantKey()
            : 'central';

        return Cache::lock(
            'context:'.$context.':'.$name,
            $seconds,
        );
    }
}
