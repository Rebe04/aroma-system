<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Todo lo vendido hasta Fase 4 se cobro en efectivo, asi que la conversion
     * es exacta y no una aproximacion.
     *
     * Es idempotente a proposito: solo toca ventas sin pagos y turnos sin
     * cash_total. Eso permite invocarla desde una prueba y la deja segura si
     * llega a correrse dos veces.
     */
    public function up(): void
    {
        $cashId = DB::table('payment_methods')->where('name', 'Efectivo')->value('id');

        if ($cashId === null) {
            return;
        }

        DB::table('sales')->where('subtotal', 0)->update(['subtotal' => DB::raw('total')]);

        $now = now();
        DB::table('sales')
            ->whereNotExists(fn ($query) => $query
                ->selectRaw('1')
                ->from('sale_payments')
                ->whereColumn('sale_payments.sale_id', 'sales.id'))
            // chunkById y no chunk: el insert de cada tanda cambia la condicion
            // del where, y paginar por offset se saltaria filas.
            ->chunkById(500, function ($sales) use ($cashId, $now): void {
                DB::table('sale_payments')->insert($sales->map(fn ($sale): array => [
                    'sale_id' => $sale->id,
                    'payment_method_id' => $cashId,
                    'amount' => $sale->total,
                    'surcharge_type' => null,
                    'surcharge_value' => null,
                    'surcharge_amount' => 0,
                    'reference' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all());
            });

        DB::table('shifts')
            ->whereNotNull('closed_at')
            ->whereNull('cash_total')
            ->update(['cash_total' => DB::raw('COALESCE(sales_total, 0)')]);
    }

    /**
     * Sin reverso: deshacer esto borraria pagos reales. Las migraciones de
     * esquema que la preceden ya eliminan las tablas al revertirse.
     */
    public function down(): void {}
};
