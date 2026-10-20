<?php

namespace IslamDev\Core\Tests\Helpers;

use Illuminate\Filesystem\Filesystem;
use RuntimeException;
use Symfony\Component\Process\Process;

final class LocalizationProbe {
    private string $directory;
    public function __construct() {
        $this->directory = '/work/core-localization-' . bin2hex(random_bytes(12));

        if (! mkdir($this->directory, 0700)) {
            throw new RuntimeException('Could not create private localization caches.');
        }
    }
    /** @param array<string, string> $environment */
    public function run(string $mode, array $environment = []): Process {
        $process = new Process(
            [PHP_BINARY, base_path('plugins/islamdev/core/tests/Helpers/localization-boot.php'), $mode],
            base_path(),
            array_replace([
                'APP_LOCALE' => 'ar',
                'APP_FALLBACK_LOCALE' => 'ar',
            ], $environment, [
                'APP_CONFIG_CACHE' => $this->directory . '/config.php',
                'APP_SERVICES_CACHE' => $this->directory . '/services.php',
                'APP_PACKAGES_CACHE' => $this->directory . '/packages.php',
                'APP_ROUTES_CACHE' => $this->directory . '/routes.php',
                'APP_EVENTS_CACHE' => $this->directory . '/events.php',
            ]),
        );
        $process->setTimeout(30);

        return $process;
    }
    public function cleanup(): void {
        if (! (new Filesystem)->deleteDirectory($this->directory)) {
            throw new RuntimeException('Could not remove private localization caches.');
        }
    }
}
