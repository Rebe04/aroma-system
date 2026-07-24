<?php

use App\Models\Perfume;
use App\Models\User;

it('generates a uuid automatically on creation', function () {
    $perfume = Perfume::factory()->create(['name' => 'Vainilla Noir']);

    expect($perfume->uuid)->not->toBeNull()->toBeString()
        ->and(strlen($perfume->uuid))->toBe(36);
});

it('gives each perfume a distinct uuid', function () {
    $a = Perfume::factory()->create();
    $b = Perfume::factory()->create();

    expect($a->uuid)->not->toBe($b->uuid);
});

it('lets superadmin and admin manage perfumes but not vendedor', function (string $ability) {
    $superadmin = User::factory()->superadmin()->create();
    $admin = User::factory()->admin()->create();
    $vendedor = User::factory()->vendedor()->create();

    expect($superadmin->can($ability, Perfume::class))->toBeTrue()
        ->and($admin->can($ability, Perfume::class))->toBeTrue()
        ->and($vendedor->can($ability, Perfume::class))->toBeFalse();
})->with(['viewAny', 'create']);
