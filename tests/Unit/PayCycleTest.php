<?php

use App\Support\PayCycle;
use Tests\TestCase;

uses(TestCase::class);

it('bounds a cycle with the UTC instants of that month in Bogota', function () {
    [$from, $to] = PayCycle::bounds('2026-07');

    // Bogota es UTC-5: julio arranca a las 05:00 UTC del dia 1 y termina
    // cinco horas despues de la medianoche local del 31.
    expect($from->toDateTimeString())->toBe('2026-07-01 05:00:00')
        ->and($to->toDateTimeString())->toBe('2026-08-01 04:59:59');
});

it('reports the current cycle in the business timezone, not UTC', function () {
    // 2026-08-01 02:00 UTC sigue siendo 31 de julio en Bogota.
    $this->travelTo('2026-08-01 02:00:00');

    expect(PayCycle::current())->toBe('2026-07');
});

it('reports the last closed cycle', function () {
    $this->travelTo('2026-08-05 15:00:00');

    expect(PayCycle::lastClosed())->toBe('2026-07');
});

it('does not skip a month when today has no equivalent in the previous one', function () {
    // Sin normalizar al primero del mes, restarle un mes al 31 de marzo cae
    // en el 3 de marzo y lastClosed devolveria marzo en vez de febrero.
    $this->travelTo('2026-03-31 15:00:00');

    expect(PayCycle::lastClosed())->toBe('2026-02');
});

it('knows which cycles are closed', function () {
    $this->travelTo('2026-08-05 15:00:00');

    expect(PayCycle::isClosed('2026-07'))->toBeTrue()
        ->and(PayCycle::isClosed('2026-08'))->toBeFalse()
        ->and(PayCycle::isClosed('2026-09'))->toBeFalse();
});

it('labels a cycle in Spanish with a capital initial', function () {
    expect(PayCycle::label('2026-07'))->toBe('Julio 2026')
        ->and(PayCycle::label('2026-12'))->toBe('Diciembre 2026');
});

it('shifts a cycle by whole months across a year boundary', function () {
    expect(PayCycle::shift('2026-01', -1))->toBe('2025-12')
        ->and(PayCycle::shift('2026-07', -11))->toBe('2025-08')
        ->and(PayCycle::shift('2026-11', 2))->toBe('2027-01');
});

it('lists every cycle in an inclusive range', function () {
    expect(PayCycle::range('2026-05', '2026-07'))->toBe(['2026-05', '2026-06', '2026-07'])
        ->and(PayCycle::range('2026-07', '2026-07'))->toBe(['2026-07'])
        ->and(PayCycle::range('2026-08', '2026-07'))->toBe([]);
});
