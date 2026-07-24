<?php

use App\Models\User;

it('exposes the new capability gates to a superadmin', function () {
    $this->actingAs(User::factory()->superadmin()->create())
        ->get('/dashboard')
        ->assertInertia(fn ($page) => $page
            ->where('auth.user.can.viewBranches', true)
            ->where('auth.user.can.viewPerfumes', true)
            ->where('auth.user.can.viewStock', true)
            ->where('auth.user.can.viewInventoryLogs', true)
            ->where('auth.user.can.viewExpenses', true));
});

it('hides management gates from a vendedor but keeps stock', function () {
    $this->actingAs(User::factory()->vendedor()->create())
        ->get('/dashboard')
        ->assertInertia(fn ($page) => $page
            ->where('auth.user.can.viewBranches', false)
            ->where('auth.user.can.viewInventoryLogs', false)
            ->where('auth.user.can.viewStock', true));
});
