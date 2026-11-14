<?php

use Illuminate\Support\Facades\Storage;
use IslamDev\Core\Tests\Helpers\StateProbe;

it('isolates the same private filename while leaving public files shared', function () {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $probe = new StateProbe([$a, $b]);
    $paths = [];
    $publicPath = Storage::disk('public')->path($probe->file);
    try {
        Storage::disk('public')->put($probe->file, 'shared');
        foreach ([[null, 'central'], [$a, 'A'], [$b, 'B']] as [$tenant, $value]) {
            $probe->within($tenant, function () use ($probe, $value, &$paths, $publicPath): void {
                expect(Storage::disk('local')->exists($probe->file))->toBeFalse();
                Storage::disk('local')->put($probe->file, $value);
                expect(Storage::disk('local')->getVisibility($probe->file))->toBe('private');
                $paths[] = Storage::disk('local')->path($probe->file);
                expect(Storage::disk('public')->path($probe->file))->toBe($publicPath);
                expect(Storage::disk('public')->get($probe->file))->toBe('shared');
            });
        }
        expect(array_unique($paths))->toHaveCount(3);
        foreach ($paths as $path) {
            expect(str_starts_with($path, public_path().DIRECTORY_SEPARATOR))->toBeFalse();
        }
        $probe->within($a, fn () => Storage::disk('local')->put($probe->file, 'A changed'));
        foreach ([[null, 'central'], [$a, 'A changed'], [$b, 'B']] as [$tenant, $value]) {
            $probe->within($tenant, function () use ($probe, $value): void {
                expect(Storage::disk('local')->get($probe->file))->toBe($value);
            });
            foreach (['/storage/', '/tenancy/assets/'] as $prefix) {
                $probe->visit($this, $tenant, $prefix.$probe->file)->assertNotFound();
            }
        }
        $probe->within($a, fn () => Storage::disk('local')->delete($probe->file));
        $probe->within($b, function () use ($probe): void {
            expect(Storage::disk('local')->get($probe->file))->toBe('B');
        });
        expect(Storage::disk('local')->get($probe->file))->toBe('central');
        $probe->assertRestored();
    } finally {
        $probe->cleanup();
    }
});
