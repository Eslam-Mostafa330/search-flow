<?php

use App\Enums\UserRole;

it('issues a token for correct admin credentials', function () {
    makeUser(UserRole::ADMIN, ['email' => 'admin@example.com']);

    $this->postJson('/api/admin/auth/login', [
        'email' => 'admin@example.com',
        'password' => 'password',
    ])
        ->assertOk()
        ->assertJsonPath('data.user.email', 'admin@example.com')
        ->assertJsonStructure(['data' => ['token']]);
});

it('rejects a wrong password', function () {
    makeUser(UserRole::ADMIN, ['email' => 'admin@example.com']);

    $this->postJson('/api/admin/auth/login', [
        'email' => 'admin@example.com',
        'password' => 'wrong-password',
    ])->assertUnauthorized();
});

it('refuses to hand an admin token to a non-admin', function () {
    makeUser(overrides: ['email' => 'shopper@example.com']);

    $this->postJson('/api/admin/auth/login', [
        'email' => 'shopper@example.com',
        'password' => 'password',
    ])->assertUnauthorized();
});

it('gives the same answer for an unknown email, so accounts cannot be probed', function () {
    $unknown = $this->postJson('/api/admin/auth/login', [
        'email' => 'nobody@example.com',
        'password' => 'password',
    ]);

    makeUser(UserRole::ADMIN, ['email' => 'admin@example.com']);

    $wrongPassword = $this->postJson('/api/admin/auth/login', [
        'email' => 'admin@example.com',
        'password' => 'wrong-password',
    ]);

    expect($unknown->json('message'))->toBe($wrongPassword->json('message'));
});

it('validates the payload', function () {
    $this->postJson('/api/admin/auth/login', ['email' => 'not-an-email'])
        ->assertStatus(422);
});

it('accepts the issued token on the admin API', function () {
    makeUser(UserRole::ADMIN, ['email' => 'admin@example.com']);

    $token = $this->postJson('/api/admin/auth/login', [
        'email' => 'admin@example.com',
        'password' => 'password',
    ])->json('data.token');

    $this->withToken($token)
        ->getJson('/api/admin/products')
        ->assertOk();
});
