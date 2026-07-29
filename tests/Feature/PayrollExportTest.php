<?php

use App\Enums\Role;
use App\Exports\PayrollReportExport;
use App\Models\PayrollPayment;
use App\Models\User;
use Maatwebsite\Excel\Facades\Excel;

beforeEach(function (): void {
    $this->admin = User::factory()->create(['role' => Role::Admin]);
    $this->ana = User::factory()->create(['role' => Role::Vendedor, 'name' => 'Ana']);
});

it('downloads an xlsx file', function () {
    PayrollPayment::factory()->create(['user_id' => $this->ana->id]);

    Excel::fake();

    $this->actingAs($this->admin)->get(route('payroll-payments.export'))->assertOk();

    Excel::assertDownloaded('nomina.xlsx', fn (PayrollReportExport $export): bool => count($export->sheets()) === 2);
});

it('names the file after the filtered range', function () {
    Excel::fake();

    $this->actingAs($this->admin)
        ->get(route('payroll-payments.export', ['from' => '2026-01', 'to' => '2026-07']))
        ->assertOk();

    Excel::assertDownloaded('nomina-2026-01_2026-07.xlsx');
});

it('respects the filters of the history screen', function () {
    $juan = User::factory()->create(['role' => Role::Vendedor, 'name' => 'Juan']);
    PayrollPayment::factory()->create(['user_id' => $this->ana->id, 'cycle' => '2026-07']);
    PayrollPayment::factory()->create(['user_id' => $juan->id, 'cycle' => '2026-07']);

    $export = new PayrollReportExport(
        PayrollPayment::query()->live()->where('user_id', $this->ana->id)->with('user', 'paidBy')->get(),
        ['range' => 'Todos los ciclos', 'generatedBy' => 'Admin', 'generatedAt' => '28/07/2026'],
    );

    // La hoja Detalle lleva un encabezado antes de las filas: una sola fila
    // de datos significa una fila mas que el encabezado.
    $detail = $export->sheets()[1]->array();

    expect(collect($detail)->filter(fn (array $row): bool => ($row[1] ?? null) === 'Ana'))->toHaveCount(1)
        ->and(collect($detail)->filter(fn (array $row): bool => ($row[1] ?? null) === 'Juan'))->toHaveCount(0);
});

it('understands the voided flag however the browser serialises it', function () {
    PayrollPayment::factory()->create(['user_id' => $this->ana->id]);
    PayrollPayment::factory()->voided()->create(['user_id' => $this->ana->id]);

    Excel::fake();

    // El enlace de exportar arrastra los mismos filtros de la pantalla, asi
    // que tiene que aguantar la misma forma del booleano.
    $this->actingAs($this->admin)->get(route('payroll-payments.export', ['voided' => 'true']))->assertOk();

    // Dos pagos mas la fila de encabezado de la hoja Detalle.
    Excel::assertDownloaded('nomina.xlsx', fn (PayrollReportExport $export): bool => count($export->sheets()[1]->array()) === 3);
});

it('forbids a seller from exporting', function () {
    $this->actingAs($this->ana)->get(route('payroll-payments.export'))->assertForbidden();
});
