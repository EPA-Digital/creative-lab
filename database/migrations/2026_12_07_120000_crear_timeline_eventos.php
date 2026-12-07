<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Timeline por país (2026-12-07, pedido explícito): lo que pasó afuera o
 * adentro (feriados, ley seca, clima, promos, cambios de presupuesto) para
 * explicar por qué se movieron los números. Solo agrega una tabla.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('timeline_eventos', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('cuenta_id');
            $table->unsignedInteger('pais_id');
            $table->string('region', 120)->nullable();
            $table->date('desde');
            $table->date('hasta');
            $table->string('titulo', 160);
            $table->text('descripcion')->nullable();
            $table->string('categoria', 20);
            $table->string('impacto', 10)->default('sin');
            $table->json('plataformas')->nullable();
            $table->boolean('visible_cliente')->default(true);
            $table->string('origen', 12)->default('manual'); // manual | feriados | detectado | ia | importado
            $table->string('estado', 12)->default('confirmado'); // confirmado | sugerido | descartado
            $table->string('fuente_url', 500)->nullable();
            // Para las alertas de pausas (segunda entrega).
            $table->unsignedBigInteger('deteccion_id')->nullable();
            $table->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('actualizado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('creado_en')->nullable();
            $table->timestamp('actualizado_en')->nullable();
            $table->timestamp('borrado_en')->nullable();

            $table->index(['cuenta_id', 'pais_id', 'desde'], 'timeline_cuenta_pais_desde');
            // Reimportar feriados no duplica.
            $table->unique(['cuenta_id', 'pais_id', 'origen', 'desde', 'titulo'], 'timeline_unico');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('timeline_eventos');
    }
};
