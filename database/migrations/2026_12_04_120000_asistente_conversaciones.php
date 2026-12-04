<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Asistente (chat con IA, 2026-12-04): conversaciones por usuario y cuenta.
 * Solo se guarda lo que se ve (pregunta y respuesta) más qué consultas usó
 * la IA para responder -- sirve para retomar una conversación y para
 * auditar qué preguntan los clientes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asistente_conversaciones', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('cuenta_id');
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('pais_id')->nullable();
            $table->string('titulo', 120);
            $table->timestamp('creado_en')->nullable();
            $table->timestamp('actualizado_en')->nullable();

            $table->index(['cuenta_id', 'user_id', 'actualizado_en'], 'asistente_conv_usuario');
        });

        Schema::create('asistente_mensajes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversacion_id')->constrained('asistente_conversaciones')->cascadeOnDelete();
            $table->string('rol', 10); // user | assistant
            $table->mediumText('contenido');
            $table->json('consultas')->nullable();
            // IDs de los creativos que menciona la respuesta (se muestran
            // con su imagen debajo del texto).
            $table->json('creativos')->nullable();
            $table->json('uso')->nullable();
            $table->timestamp('creado_en')->nullable();

            $table->index(['conversacion_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asistente_mensajes');
        Schema::dropIfExists('asistente_conversaciones');
    }
};
