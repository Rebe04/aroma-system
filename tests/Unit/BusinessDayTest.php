<?php

use App\Support\BusinessDay;
use Tests\TestCase;

uses(TestCase::class);

it('converts a Bogota day into the UTC instants that bound it', function () {
    [$from, $to] = BusinessDay::range('2026-07-27', '2026-07-27');

    // Bogota es UTC-5: el dia arranca a las 05:00 UTC y termina 5 horas
    // despues de la medianoche local.
    expect($from->toDateTimeString())->toBe('2026-07-27 05:00:00')
        ->and($to->toDateTimeString())->toBe('2026-07-28 04:59:59');
});

it('returns null for a missing or blank bound', function () {
    expect(BusinessDay::range(null, null))->toBe([null, null])
        ->and(BusinessDay::range('', '  '))->toBe([null, null]);
});

it('leaves the open end open when only one bound is given', function () {
    [$from, $to] = BusinessDay::range('2026-07-27', null);

    expect($from->toDateTimeString())->toBe('2026-07-27 05:00:00')
        ->and($to)->toBeNull();
});

it('reports today in the business timezone, not UTC', function () {
    // 2026-07-28 02:00 UTC sigue siendo 27 de julio en Bogota.
    $this->travelTo('2026-07-28 02:00:00');

    expect(BusinessDay::today())->toBe('2026-07-27');
});
