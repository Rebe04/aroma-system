<?php

use App\Models\Sale;
use App\Models\Shift;
use App\Models\User;
use App\Support\WorkTrail;

beforeEach(function (): void {
    $this->travelTo('2026-08-05 15:00:00');
});

it('spans from the first sale to the last', function () {
    $seller = User::factory()->create();
    workedIn($seller, '2026-03');
    workedIn($seller, '2026-06');

    expect(WorkTrail::spans(collect([$seller]))->get($seller->id))
        ->toBe(['first' => '2026-03', 'last' => '2026-06']);
});

it('counts a shift with no sales as work', function () {
    $seller = User::factory()->create();
    Shift::factory()->closed()->for($seller)->create(['opened_at' => '2026-04-10 15:00:00']);

    expect(WorkTrail::spans(collect([$seller]))->get($seller->id))
        ->toBe(['first' => '2026-04', 'last' => '2026-04']);
});

it('takes the outer edges of sales and shifts together', function () {
    $seller = User::factory()->create();
    Shift::factory()->closed()->for($seller)->create(['opened_at' => '2026-02-10 15:00:00']);
    workedIn($seller, '2026-05');
    Shift::factory()->closed()->for($seller)->create(['opened_at' => '2026-07-10 15:00:00']);

    expect(WorkTrail::spans(collect([$seller]))->get($seller->id))
        ->toBe(['first' => '2026-02', 'last' => '2026-07']);
});

it('leaves out a seller who never worked', function () {
    $seller = User::factory()->create();

    expect(WorkTrail::spans(collect([$seller]))->has($seller->id))->toBeFalse();
});

it('keeps each seller trail separate', function () {
    $ana = User::factory()->create();
    $beto = User::factory()->create();
    workedIn($ana, '2026-03');
    workedIn($beto, '2026-06');

    $spans = WorkTrail::spans(collect([$ana, $beto]));

    expect($spans->get($ana->id))->toBe(['first' => '2026-03', 'last' => '2026-03'])
        ->and($spans->get($beto->id))->toBe(['first' => '2026-06', 'last' => '2026-06']);
});

it('reads the edges in Bogota time, not UTC', function () {
    // Las 11:50 p.m. del 31 de julio en Bogota se guardan como 2026-08-01
    // 04:50 UTC. Ese rastro es de julio, no de agosto.
    $seller = User::factory()->create();
    workedIn($seller, '2026-06');
    Sale::factory()->create([
        'user_id' => $seller->id,
        'shift_id' => Shift::factory()->closed()->for($seller)->state(['opened_at' => '2026-08-01 04:50:00']),
        'created_at' => '2026-08-01 04:50:00',
    ]);

    expect(WorkTrail::spans(collect([$seller]))->get($seller->id))
        ->toBe(['first' => '2026-06', 'last' => '2026-07']);
});

it('finds the first cycle the business has any trail in', function () {
    $ana = User::factory()->create();
    $beto = User::factory()->create();
    workedIn($ana, '2026-05');
    Shift::factory()->closed()->for($beto)->create(['opened_at' => '2026-01-10 15:00:00']);

    expect(WorkTrail::firstCycle())->toBe('2026-01');
});

it('has no first cycle when nothing was ever recorded', function () {
    expect(WorkTrail::firstCycle())->toBeNull();
});
