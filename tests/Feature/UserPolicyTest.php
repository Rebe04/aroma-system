<?php

use App\Models\User;

beforeEach(function () {
    $this->superadmin = User::factory()->superadmin()->create();
    $this->admin = User::factory()->admin()->create();
    $this->vendedor = User::factory()->vendedor()->create();
});

it('lets superadmin and admin list users but not vendedor', function () {
    expect($this->superadmin->can('viewAny', User::class))->toBeTrue()
        ->and($this->admin->can('viewAny', User::class))->toBeTrue()
        ->and($this->vendedor->can('viewAny', User::class))->toBeFalse();
});

it('lets superadmin and admin create users but not vendedor', function () {
    expect($this->superadmin->can('create', User::class))->toBeTrue()
        ->and($this->admin->can('create', User::class))->toBeTrue()
        ->and($this->vendedor->can('create', User::class))->toBeFalse();
});

it('stops an admin from updating a superadmin', function () {
    expect($this->admin->can('update', $this->superadmin))->toBeFalse();
});

it('lets an admin update another admin and a vendedor', function () {
    $otherAdmin = User::factory()->admin()->create();

    expect($this->admin->can('update', $otherAdmin))->toBeTrue()
        ->and($this->admin->can('update', $this->vendedor))->toBeTrue();
});

it('lets a superadmin update anyone including another superadmin', function () {
    $otherSuperadmin = User::factory()->superadmin()->create();

    expect($this->superadmin->can('update', $otherSuperadmin))->toBeTrue()
        ->and($this->superadmin->can('update', $this->admin))->toBeTrue()
        ->and($this->superadmin->can('update', $this->vendedor))->toBeTrue();
});

it('lets every role update itself', function () {
    expect($this->superadmin->can('update', $this->superadmin))->toBeTrue()
        ->and($this->admin->can('update', $this->admin))->toBeTrue()
        ->and($this->vendedor->can('update', $this->vendedor))->toBeTrue();
});

it('stops a vendedor from updating anyone else', function () {
    expect($this->vendedor->can('update', $this->admin))->toBeFalse()
        ->and($this->vendedor->can('update', User::factory()->vendedor()->create()))->toBeFalse();
});

it('refuses every destructive action against oneself', function (string $ability) {
    expect($this->superadmin->can($ability, $this->superadmin))->toBeFalse()
        ->and($this->admin->can($ability, $this->admin))->toBeFalse()
        ->and($this->vendedor->can($ability, $this->vendedor))->toBeFalse();
})->with(['delete', 'restore', 'toggleStatus', 'resetPassword']);

it('stops an admin from acting destructively on a superadmin', function (string $ability) {
    expect($this->admin->can($ability, $this->superadmin))->toBeFalse();
})->with(['delete', 'restore', 'toggleStatus', 'resetPassword']);

it('lets an admin act destructively on admins and vendedores', function (string $ability) {
    $otherAdmin = User::factory()->admin()->create();

    expect($this->admin->can($ability, $otherAdmin))->toBeTrue()
        ->and($this->admin->can($ability, $this->vendedor))->toBeTrue();
})->with(['delete', 'restore', 'toggleStatus', 'resetPassword']);

it('lets a superadmin act destructively on admins and vendedores', function (string $ability) {
    expect($this->superadmin->can($ability, $this->admin))->toBeTrue()
        ->and($this->superadmin->can($ability, $this->vendedor))->toBeTrue();
})->with(['delete', 'restore', 'toggleStatus', 'resetPassword']);

it('stops a vendedor from acting destructively on anyone', function (string $ability) {
    expect($this->vendedor->can($ability, $this->admin))->toBeFalse()
        ->and($this->vendedor->can($ability, User::factory()->vendedor()->create()))->toBeFalse();
})->with(['delete', 'restore', 'toggleStatus', 'resetPassword']);

it('lets a user view their own record even as a vendedor', function () {
    expect($this->vendedor->can('view', $this->vendedor))->toBeTrue()
        ->and($this->vendedor->can('view', $this->admin))->toBeFalse();
});
