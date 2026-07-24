<?php

use App\Models\Branch;
use App\Models\User;

beforeEach(function () {
    $this->superadmin = User::factory()->superadmin()->create();
    $this->admin = User::factory()->admin()->create();
    $this->vendedor = User::factory()->vendedor()->create();
});

it('lets superadmin and admin manage branches but not vendedor', function (string $ability) {
    expect($this->superadmin->can($ability, Branch::class))->toBeTrue()
        ->and($this->admin->can($ability, Branch::class))->toBeTrue()
        ->and($this->vendedor->can($ability, Branch::class))->toBeFalse();
})->with(['viewAny', 'create']);

it('lets superadmin and admin update or delete a branch but not vendedor', function (string $ability) {
    $branch = Branch::factory()->create();

    expect($this->superadmin->can($ability, $branch))->toBeTrue()
        ->and($this->admin->can($ability, $branch))->toBeTrue()
        ->and($this->vendedor->can($ability, $branch))->toBeFalse();
})->with(['update', 'delete']);
