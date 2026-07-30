<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * is_active dice si el vendedor puede entrar hoy, pero no desde cuando, y
     * la nomina necesita la fecha: sin ella, volver a habilitar a alguien que
     * estuvo un ano afuera le reclama ese ano entero, porque el piso de la
     * mora sigue siendo su primer rastro de trabajo historico.
     *
     * Sin indice a proposito: no se filtra ni se ordena por estas columnas, se
     * leen del modelo que la nomina ya trajo.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('deactivated_at')->nullable()->after('is_active');
            $table->timestamp('reactivated_at')->nullable()->after('deactivated_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['deactivated_at', 'reactivated_at']);
        });
    }
};
