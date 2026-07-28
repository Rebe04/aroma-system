<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('compensation_profiles', function (Blueprint $table): void {
            $table->id();
            // Unica: un vendedor tiene a lo sumo un esquema vigente. No tener
            // ninguno es un estado valido y visible ("Sin configurar").
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->decimal('base_salary', 12, 2)->default(0);
            $table->decimal('commission_rate', 5, 2)->nullable();
            $table->string('tier_type')->nullable();
            $table->boolean('shows_widget')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('compensation_profiles');
    }
};
