<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commission_tiers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('compensation_profile_id')->constrained()->cascadeOnDelete();
            $table->decimal('threshold_amount', 14, 2);
            // Porcentaje si el perfil es de topes porcentuales, pesos si es de
            // topes fijos. El perfil manda: dos columnas separadas dejarian
            // una siempre nula y no impedirian llenar la equivocada.
            $table->decimal('reward_value', 12, 2);
            $table->timestamps();

            $table->index('compensation_profile_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commission_tiers');
    }
};
