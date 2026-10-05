<?php

use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\NginxProbe as Web;

beforeEach(function (): void {
    Web::ready();
});

it('serves the platform and dynamically registered tenants through Nginx', function (): void {
    $platform = config('domains.platform');
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();

    expect(Web::request($platform)->status())->toBe(200);
    expect(Web::request($platform, '/admin/login')->status())->toBe(200);
    foreach ([$a, $b] as $tenant) {
        $host = $tenant->domains()->value('domain').'.'.$platform;
        $ping = Web::request($host, '/test/ping');
        expect($ping->status())->toBe(200);
        expect($ping->body())->toBe('pong');

        $response = Web::request($host, '/test/context');
        expect($response->status())->toBe(200);
        expect($response->json('tenant_id'))->toBe($tenant->id);
        expect($response->json('database'))->toBe($tenant->tenancy_db_name);
        foreach (['/admin', '/admin/login', '/up'] as $path) {
            expect(Web::request($host, $path)->status())->toBe(404);
        }
        expect(Web::request($host, '/admin/login', 'POST')->status())->toBe(404);
    }
});

it('rejects unknown and invalid hosts through Nginx', function (): void {
    $platform = config('domains.platform');
    foreach (
        [
            'unknown-'.bin2hex(random_bytes(6)).'.'.$platform,
            'a.b.'.$platform,
            '-bad.'.$platform,
            'bad-.'.$platform,
            str_repeat('a', 64).'.'.$platform,
            'unrelated.invalid',
            '127.0.0.1',
        ] as $host
    ) {
        expect(Web::request($host, '/test/context')->status())->toBe(404, $host);
    }
});

it('executes tenant and platform Livewire updates through Nginx', function (): void {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();

    foreach ([$a, $b, null] as $tenant) {
        $host = ($tenant === null ? '' : $tenant->domains()->value('domain').'.').config('domains.platform');
        $script = Web::request($host, route('tenant-aware.livewire.script', [], false));
        expect($script->status())->toBe(200);
        expect($script->header('Content-Type'))->toContain('javascript');

        $client = (new Factory)->connectTimeout(2)->timeout(10)
            ->withOptions(['allow_redirects' => false, 'proxy' => '', 'cookies' => new CookieJar])
            ->withHeaders(['Host' => $host]);
        $initial = $client->get('http://nginx/test/livewire');
        expect($initial->status())->toBe(200);
        expect(preg_match('/wire:snapshot="([^"]+)"/', $initial->json('html'), $matches))->toBe(1);

        $response = $client->withHeaders(['X-Livewire' => 'true'])->post('http://nginx'.Livewire::getUpdateUri(), [
            '_token' => $initial->json('csrf_token'),
            'components' => [[
                'snapshot' => html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'updates' => [],
                'calls' => [['path' => '', 'method' => 'increment', 'params' => []]],
            ]],
        ]);

        expect($response->status())->toBe(200);
        $snapshot = json_decode($response->json('components.0.snapshot'), true, flags: JSON_THROW_ON_ERROR);
        expect($snapshot['data']['tenantId'])->toBe($tenant?->id ?? 'central');
        expect($snapshot['data']['databaseName'])->toBe($tenant?->tenancy_db_name ?? config('database.connections.central.database'));
        expect($snapshot['data']['count'])->toBe(1);
    }
});

it('protects existing dotfiles project files private storage and other PHP files', function (): void {
    $platform = config('domains.platform');
    $tenant = $this->tenantFixtures->create();
    $name = 'step12-'.bin2hex(random_bytes(6));
    $secret = 'private-'.$name;
    $files = [
        public_path('.'.$name) => $secret,
        public_path($name.'.php') => '<?php echo "executed-'.$name.'";',
        base_path($name.'.txt') => $secret,
    ];
    $privateRoot = null;

    try {
        foreach ($files as $path => $content) {
            expect(file_put_contents($path, $content))->not->toBeFalse();
        }
        try {
            tenancy()->initialize($tenant);
            Storage::disk('local')->put($name.'.txt', $secret);
            $privateRoot = Storage::disk('local')->path($name.'.txt');
        } finally {
            tenancy()->end();
        }
        $privateUrl = '/'.ltrim(substr($privateRoot, strlen(base_path())), '/');
        foreach ([$platform, $tenant->domains()->value('domain').'.'.$platform] as $host) {
            foreach (
                [
                    '/.'.$name => 403,
                    '/.env' => 403,
                    '/'.$name.'.php' => 404,
                    '/'.$name.'.txt' => 404,
                    '/composer.json' => 404,
                    '/storage/'.$name.'.txt' => 404,
                    $privateUrl => 404,
                ] as $path => $status
            ) {
                $response = Web::request($host, $path);
                expect($response->status())->toBe($status, $host.$path);
                expect($response->body())->not->toContain($secret)->not->toContain('executed-'.$name);
            }
        }
        expect(Web::request($platform, '/index.php')->status())->toBe(200);
    } finally {
        foreach (array_keys($files) as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        if ($privateRoot !== null && is_file($privateRoot)) {
            unlink($privateRoot);
        }
    }
});

it('serves identical compiled assets on platform registered and unknown tenant hosts', function (): void {
    $platform = config('domains.platform');
    $tenant = $this->tenantFixtures->create();
    expect(is_file(public_path('hot')))->toBeFalse();
    expect(is_file(public_path('build/manifest.json')))->toBeTrue('Run npm run build before starting the testing app.');
    $manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true, flags: JSON_THROW_ON_ERROR);
    $tenantHost = $tenant->domains()->value('domain').'.'.$platform;

    foreach (['resources/css/app.css', 'resources/js/app.js'] as $entry) {
        $file = $manifest[$entry]['file'] ?? null;
        expect($file)->toBeString();
        $path = '/build/'.$file;
        $expected = hash_file('sha256', public_path('build/'.$file));
        foreach ([$platform, $tenantHost, 'unknown-'.bin2hex(random_bytes(6)).'.'.$platform] as $host) {
            $response = Web::request($host, $path);
            expect($response->status())->toBe(200);
            expect(hash('sha256', $response->body()))->toBe($expected);
        }
        expect(Web::request('unrelated.invalid', $path)->status())->toBe(404);
    }
});
