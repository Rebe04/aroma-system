<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;

it('has no public registration route registered', function () {
    expect(Route::has('register'))->toBeFalse();
});

it('has no password reset routes registered', function () {
    expect(Route::has('password.request'))->toBeFalse()
        ->and(Route::has('password.email'))->toBeFalse()
        ->and(Route::has('password.reset'))->toBeFalse()
        ->and(Route::has('password.store'))->toBeFalse();
});

it('has no email verification routes registered', function () {
    expect(Route::has('verification.notice'))->toBeFalse()
        ->and(Route::has('verification.verify'))->toBeFalse()
        ->and(Route::has('verification.send'))->toBeFalse();
});

it('returns 404 for the removed guest endpoints', function (string $method, string $uri) {
    $this->call($method, $uri)->assertNotFound();
})->with([
    ['get', '/register'],
    ['post', '/register'],
    ['get', '/forgot-password'],
    ['post', '/forgot-password'],
    ['get', '/reset-password/some-token'],
    ['post', '/reset-password'],
    ['get', '/verify-email'],
]);

it('keeps the login, logout and password routes', function () {
    expect(Route::has('login'))->toBeTrue()
        ->and(Route::has('logout'))->toBeTrue()
        ->and(Route::has('password.confirm'))->toBeTrue()
        ->and(Route::has('password.update'))->toBeTrue();
});

it('sends guests at the root to the login screen', function () {
    $this->get('/')->assertRedirect(route('login'));
});

it('sends authenticated users at the root to the dashboard', function () {
    $this->actingAs(User::factory()->create())
        ->get('/')
        ->assertRedirect(route('dashboard'));
});

it('no longer lets a user delete their own account', function () {
    $user = User::factory()->create();

    // /perfil still resolves for GET and PATCH, so Laravel's router reports
    // 405 (method not allowed) rather than 404 for the missing DELETE verb.
    $this->actingAs($user)->delete('/perfil')->assertMethodNotAllowed();

    expect(User::withTrashed()->find($user->id))->not->toBeNull();
});
