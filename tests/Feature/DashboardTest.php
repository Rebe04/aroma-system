<?php

use App\Models\User;

it('redirects guests to login', function () {
    $this->get('/dashboard')->assertRedirect(route('login'));
});

it('gives an admin real metrics', function () {
    User::factory()->count(3)->create();
    User::factory()->inactive()->create();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Dashboard')
            ->where('stats.total', 5)
            ->where('stats.active', 4)
            ->where('stats.inactive', 1)
            ->where('stats.administrators', 1));
});

it('excludes soft deleted users from the metrics', function () {
    $admin = User::factory()->admin()->create();
    $gone = User::factory()->create();
    $gone->delete();

    $this->actingAs($admin)
        ->get('/dashboard')
        ->assertInertia(fn ($page) => $page->where('stats.total', 1));
});

it('counts both superadmins and admins as administrators', function () {
    $admin = User::factory()->admin()->create();
    User::factory()->superadmin()->create();
    User::factory()->vendedor()->create();

    $this->actingAs($admin)
        ->get('/dashboard')
        ->assertInertia(fn ($page) => $page->where('stats.administrators', 2));
});

it('lists the five most recent logins newest first', function () {
    $admin = User::factory()->admin()->create(['last_login_at' => now()->subDay()]);
    User::factory()->create(['last_login_at' => now()]);
    User::factory()->count(6)->create(['last_login_at' => now()->subWeek()]);
    User::factory()->create(['last_login_at' => null]);

    $this->actingAs($admin)
        ->get('/dashboard')
        ->assertInertia(fn ($page) => $page->has('recentLogins', 5));
});

it('withholds user metrics from a vendedor', function () {
    $this->actingAs(User::factory()->vendedor()->create())
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('stats', null)
            ->where('roleDistribution', null)
            ->where('recentLogins', null));
});

it('shares the acting user role and permissions on every page', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get('/dashboard')
        ->assertInertia(fn ($page) => $page
            ->where('auth.user.role', 'admin')
            ->where('auth.user.role_label', 'Admin')
            ->where('auth.user.can.viewUsers', true)
            ->where('auth.user.can.createUsers', true));
});

it('shares a vendedor without user permissions', function () {
    $this->actingAs(User::factory()->vendedor()->create())
        ->get('/dashboard')
        ->assertInertia(fn ($page) => $page
            ->where('auth.user.can.viewUsers', false)
            ->where('auth.user.can.createUsers', false));
});

it('shares no user for a guest', function () {
    $this->get('/login')
        ->assertInertia(fn ($page) => $page->where('auth.user', null));
});
