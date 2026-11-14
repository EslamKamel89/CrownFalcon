<?php

namespace IslamDev\Core\Tests\Helpers;

use Illuminate\Filesystem\Filesystem;
use JsonException;
use RuntimeException;
use Symfony\Component\Process\Process;

final class CoreRoutingProbe
{
    private string $directory;

    public function __construct()
    {
        require base_path('tests/bootstrap.php');
        $this->directory = '/work/core-routing-'.bin2hex(random_bytes(12));

        if (! mkdir($this->directory, 0700)) {
            throw new RuntimeException('Could not create private routing caches.');
        }
    }

    /**
     * @param  list<string>  $tenantIds
     * @return array<string, mixed>
     */
    public function run(string $mode, array $tenantIds = []): array
    {
        $process = new Process(
            [PHP_BINARY, base_path('plugins/islamdev/core/tests/Helpers/core-routing-boot.php'), $mode, ...$tenantIds],
            base_path(),
            [
                'APP_CONFIG_CACHE' => $this->directory.'/config.php',
                'APP_SERVICES_CACHE' => $this->directory.'/services.php',
                'APP_PACKAGES_CACHE' => $this->directory.'/packages.php',
                'APP_EVENTS_CACHE' => $this->directory.'/events.php',
                'APP_ROUTES_CACHE' => $this->directory.'/routes.php',
            ],
        );
        $process->setTimeout(90);
        $process->mustRun();
        try {
            $result = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('Routing probe returned invalid JSON: '.$process->getOutput().$process->getErrorOutput(), previous: $exception);
        }

        if (! is_array($result)) {
            throw new RuntimeException('Invalid routing probe response.');
        }

        return $result;
    }

    public function cleanup(): void
    {
        if (! (new Filesystem)->deleteDirectory($this->directory)) {
            throw new RuntimeException('Could not remove private routing caches.');
        }
    }
}
