<?php

namespace Tests\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Response;
use RuntimeException;

final class NginxProbe
{
    public static function request(
        string $host,
        string $path = '/',
        string $method = 'GET'
    ): Response {
        return (new Factory)
            ->connectTimeout(2)
            ->timeout(10)
            ->withOptions([
                'allow_redirects' => false,
                'proxy' => '',
            ])
            ->withHeaders(['Host' => $host])
            ->send($method, url: 'http://nginx'.$path);
    }

    public static function ready(): void
    {
        $deadline = microtime(true) + 30;
        do {
            try {
                if (self::request(config('domains.platform'), '/up')->ok()) {
                    return;
                }
            } catch (ConnectionException) {
                // Nginx can start before its upstream is ready.
            }
            usleep(100000);
        } while (microtime(true) < $deadline);
        throw new RuntimeException('Nginx did not serve the platform health route within 30 seconds.');
    }
}
