<?php

declare(strict_types=1);

use App\Models\User as LegacyUser;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use IslamDev\Core\Database\Factories\UserFactory;
use IslamDev\Core\Security\Models\User;

uses(DatabaseTransactions::class);

test('the legacy name and both factory entry points use the same Core user', function (): void {
    expect((new LegacyUser)::class)->toBe(User::class);
    expect(User::factory())->toBeInstanceOf(UserFactory::class);

    $user = UserFactory::new()->unverified()->make();
    expect($user)->toBeInstanceOf(LegacyUser::class);
    expect($user->email_verified_at)->toBeNull();
    expect($user->getMorphClass())->toBe(LegacyUser::class);
    expect($user->toArray())->not->toHaveKeys(['password', 'remember_token']);
    expect(Hash::check('password', $user->password))->toBeTrue();
});

test('the web guard reads a legacy factory account from central storage', function (): void {
    expect($this->app['db']->getDefaultConnection())->toBe('central');
    $user = LegacyUser::factory()->connection('central')->create();
    expect($user->email_verified_at)->not->toBeNull();

    $guard = $this->app['auth']->guard('web');
    expect($guard->once(['email' => $user->email, 'password' => 'wrong']))->toBeFalse();
    expect($guard->guest())->toBeTrue();

    expect($guard->once(['email' => $user->email, 'password' => 'password']))->toBeTrue();
    $authenticatedUser = $guard->user();
    expect($authenticatedUser::class)->toBe(User::class);
    expect($authenticatedUser->getConnection()->getName())->toBe('central');
    expect($guard->id())->toBe($user->getKey());
});
