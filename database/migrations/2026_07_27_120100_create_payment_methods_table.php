<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Esta tabla no lleva deleted_at a proposito. Un soft delete junto al
        // indice unico de `name` haria imposible volver a crear un medio con
        // el nombre de uno borrado: la validacion pasaria y el insert chocaria
        // contra una fila invisible. La capa de aplicacion bloquea el borrado
        // en cuanto el medio tiene pagos, asi que un borrado fisico solo puede
        // alcanzar una fila que nunca se uso, y ahi no hay historia que
        // preservar.
        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->boolean('is_active')->default(true);
            $table->boolean('counts_as_cash')->default(false);
            $table->boolean('collects_reference')->default(false);
            $table->boolean('reference_required')->default(false);
            $table->string('surcharge_type')->nullable();
            $table->decimal('surcharge_value', 12, 2)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // Los tres medios base. Valores literales y no App\Enums\SurchargeType:
        // una migracion describe la historia de la base y no puede cambiar de
        // significado porque el codigo se refactorice manana.
        $now = now();
        $method = fn (array $attributes): array => array_merge([
            'is_active' => true,
            'counts_as_cash' => false,
            'collects_reference' => false,
            'reference_required' => false,
            'surcharge_type' => null,
            'surcharge_value' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ], $attributes);

        DB::table('payment_methods')->insert([
            $method(['name' => 'Efectivo', 'sort_order' => 1, 'counts_as_cash' => true]),
            $method(['name' => 'Transferencia', 'sort_order' => 2]),
            $method([
                'name' => 'Datáfono',
                'sort_order' => 3,
                'collects_reference' => true,
                'reference_required' => true,
                'surcharge_type' => 'porcentual',
                'surcharge_value' => 3.00,
            ]),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_methods');
    }
};
