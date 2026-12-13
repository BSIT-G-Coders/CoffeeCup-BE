<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

it('registers a user', function () {
    $response = $this->postJson('/api/auth/register', [
        'name' => 'Barista Jane',
        'email' => 'jane@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $response->assertCreated()
        ->assertJsonStructure(['access_token', 'token_type']);

    $user = User::where('email', 'jane@example.com')->firstOrFail();

    expect($user->password)->not->toBe('password123')
        ->and(Hash::check('password123', $user->password))->toBeTrue();
});

it('logs in a user without creating a session', function () {
    $user = User::factory()->create([
        'password' => 'secret-pass',
    ]);

    $this->postJson('/api/auth/login', [
        'email' => $user->email,
        'password' => 'secret-pass',
    ])
        ->assertOk()
        ->assertJsonStructure(['access_token', 'token_type']);

    expect(DB::table('sessions')->count())->toBe(0);
});

it('rejects invalid login credentials', function () {
    $user = User::factory()->create([
        'password' => 'secret-pass',
    ]);

    $this->postJson('/api/auth/login', [
        'email' => $user->email,
        'password' => 'wrong-pass',
    ])->assertUnauthorized();
});

it('logs out and revokes the token', function () {
    $user = User::factory()->create();
    $token = $user->createToken('auth_token')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/logout')
        ->assertNoContent();

    expect($user->tokens()->count())->toBe(0);
});

it('returns the logged-in user on /api/me', function () {
    $this->getJson('/api/me')->assertUnauthorized();

    $user = actingAsUser();

    $this->getJson('/api/me')
        ->assertOk()
        ->assertJsonPath('email', $user->email);
});

it('rate limits login attempts', function () {
    $user = User::factory()->create([
        'password' => 'secret-pass',
    ]);

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'wrong-pass',
        ])->assertUnauthorized();
    }

    $this->postJson('/api/auth/login', [
        'email' => $user->email,
        'password' => 'wrong-pass',
    ])->assertTooManyRequests();
});
