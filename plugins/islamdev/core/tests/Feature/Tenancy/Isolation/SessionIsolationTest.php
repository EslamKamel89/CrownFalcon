<?php

use IslamDev\Core\Security\Models\User;
use IslamDev\Core\Tests\Helpers\StateProbe;

it('keeps identical session IDs separate and prevents cookie replay across hosts', function () {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $probe = new StateProbe([$a, $b]);
    try {
        $response = $probe->visit($this, $a, '/__step10/write', method: 'POST', data: ['value' => 'A']);
        $response->assertOk();
        $cookies = $probe->cookies($response);
        $id = $response->json('session_id');

        $probe->visit($this, $b, cookies: $cookies)->assertOk()->assertJsonPath('session', null);
        $probe->visit($this, cookies: $cookies)->assertOk()->assertJsonPath('session', null);
        $probe->seedSession($b, $id, ['step10_value' => 'B', '_tenant_id' => $b->id]);
        $probe->seedSession(null, $id, ['step10_value' => 'central']);

        foreach ([[$a, 'A'], [$b, 'B'], [null, 'central'], [$a, 'A']] as [$tenant, $value]) {
            $probe->visit($this, $tenant, cookies: $cookies)->assertOk()
                ->assertJsonPath('session_id', $id)->assertJsonPath('session', $value);
        }
        $probe->visit($this, $a)->assertOk()->assertJsonPath('session', null);
    } finally {
        $probe->cleanup();
    }
});

it('rejects a foreign session owner on the actual tenant route with 403', function () {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $probe = new StateProbe([$a, $b]);
    try {
        $response = $probe->visit($this, $a);
        $response->assertOk();
        $cookies = $probe->cookies($response);
        $id = $response->json('session_id');
        $probe->seedSession($a, $id, ['_tenant_id' => $b->id]);

        $probe->visit($this, $a, '/', $cookies)->assertForbidden();

        $probe->seedSession($a, $id, ['_tenant_id' => $a->id]);
        $probe->visit($this, $a, '/', $cookies)->assertOk();
    } finally {
        $probe->cleanup();
    }
});

it('persists platform login without leaking authentication and invalidates it on panel logout', function () {
    $a = $this->tenantFixtures->create();
    $probe = new StateProbe([$a]);
    $user = User::factory()->create(['password' => 'step10-password']);
    $originalEnvironment = config('app.env');
    try {
        $guest = $probe->visit($this);
        $guest->assertOk()->assertJsonPath('user', null);
        $guestCookies = $probe->cookies($guest);
        $credentials = ['email' => $user->email, 'password' => 'step10-password'];
        $probe->visit(
            $this,
            path: '/__step10/login',
            cookies: $guestCookies,
            method: 'POST',
            data: ['email' => $user->email, 'password' => 'wrong']
        )->assertUnprocessable();
        $login = $probe->visit($this, path: '/__step10/login', cookies: $guestCookies, method: 'POST', data: $credentials);
        $login->assertOk()->assertJsonPath('user', $user->id);
        expect($login->json('session_id'))->not->toBe($guest->json('session_id'));
        $cookies = $probe->cookies($login);

        $probe->visit($this, cookies: $cookies)->assertOk()->assertJsonPath('user', $user->id);
        $probe->visit($this, $a, cookies: $cookies)->assertOk()->assertJsonPath('user', null);
        $probe->visit($this)->assertOk()->assertJsonPath('user', null);
        $probe->visit($this, cookies: $guestCookies)->assertOk()->assertJsonPath('user', null);

        // The current User has no FilamentUser contract; the panel permits it only in local mode.
        config(['app.env' => 'local']);
        $this->actingAs($user);
        $probe->visit($this, path: '/admin', cookies: $cookies)->assertOk();
        $logout = $probe->visit($this, path: '/admin/logout', cookies: $cookies, method: 'POST');
        $logout->assertRedirect();
        config(['app.env' => $originalEnvironment]);

        $probe->visit($this, cookies: $cookies)->assertOk()->assertJsonPath('user', null);
        $probe->visit($this, cookies: $probe->cookies($logout))->assertOk()->assertJsonPath('user', null);
    } finally {
        config(['app.env' => $originalEnvironment]);
        $probe->cleanup();
        $user->delete();
    }
});
