<?php

use App\Models\Shift;

it('assigns a uuid and reports open state', function () {
    $shift = Shift::factory()->create();
    expect($shift->uuid)->not->toBeNull()
        ->and($shift->isOpen())->toBeTrue()
        ->and(Shift::open()->count())->toBe(1);
});

it('reports a closed shift as not open', function () {
    $shift = Shift::factory()->closed()->create();
    expect($shift->isOpen())->toBeFalse()
        ->and(Shift::open()->count())->toBe(0);
});
