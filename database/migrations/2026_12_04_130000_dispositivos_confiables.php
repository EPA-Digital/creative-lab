<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Confiar en este navegador" (2026-12-04, pedido explícito): después de
 * poner el código de 2FA, el navegador puede quedar como de confianza por
 * 30 días y no se vuelve a pedir el código ahí (sí la contraseña o Google).
 *
 * Solo se guarda el hash del token (el token vive en una cookie cifrada) y
 * una huella de las credenciales: si la persona cambia su contraseña o su
 * 2FA, todos sus navegadores dejan de ser de confianza.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dispositivos_confiables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->char('huella', 64);
            $table->string('nombre', 120);
            $table->string('ip', 45)->nullable();
            $table->timestamp('creado_en')->nullable();
            $table->timestamp('ultimo_uso_en')->nullable();
            $table->timestamp('expira_en');

            $table->index(['user_id', 'expira_en']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dispositivos_confiables');
    }
};
