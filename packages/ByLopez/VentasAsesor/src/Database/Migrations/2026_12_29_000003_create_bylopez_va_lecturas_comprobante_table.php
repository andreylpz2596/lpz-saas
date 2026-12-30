<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Doc. 38: lo que el lector extrajo del DESTINO de un comprobante, por la huella (sha256) del archivo. Permite asignar la cuenta al
 * guardar el pago sin volver a leer la imagen. No guarda la imagen ni el texto completo: solo los datos del destino.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bylopez_va_lecturas_comprobante', function (Blueprint $table) {
            $table->id();
            $table->char('sha256', 64)->unique('bvalc_sha_unique');
            $table->string('destino_numero', 40)->nullable();
            $table->char('destino_ultimos4', 4)->nullable();
            $table->string('destino_llave', 80)->nullable();
            $table->string('banco_destino', 80)->nullable();
            $table->string('destinatario', 160)->nullable();
            $table->string('version_lector', 20)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bylopez_va_lecturas_comprobante');
    }
};
