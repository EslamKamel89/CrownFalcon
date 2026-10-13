<?php

namespace IslamDev\Core\Tests\Helpers;

use Illuminate\Filesystem\Filesystem;
use RuntimeException;
use Symfony\Component\Process\Process;

class CoreLoaderProbe {
    private string $directory;

    public function __construct() {
        $this->directory = '/work/core-loader-' . bin2hex(random_bytes(12));

        if (! mkdir($this->directory, 0700)) {
            throw new RuntimeException('Could not create the private Core loader cache directory.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function run(string $mode): array {
        $process = new Process(
            [PHP_BINARY, base_path('plugins/islamdev/core/tests/Helpers/core-loader-boot.php'), $mode],
            base_path(),
            [
                'APP_CONFIG_CACHE' => $this->directory . '/config.php',
                'APP_SERVICES_CACHE' => $this->directory . '/services.php',
                'APP_PACKAGES_CACHE' => $this->directory . '/packages.php',
                'APP_ROUTES_CACHE' => $this->directory . '/routes.php',
                'APP_EVENTS_CACHE' => $this->directory . '/events.php',
            ],
        );
        $process->setTimeout(30);
        $process->mustRun();

        $result = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);

        if (! is_array($result)) {
            throw new RuntimeException('The Core loader probe did not return a JSON object.');
        }

        return $result;
    }

    public function cleanup(): void {
        if (! (new Filesystem)->deleteDirectory($this->directory)) {
            throw new RuntimeException('Could not remove the private Core loader cache directory.');
        }
    }
}
