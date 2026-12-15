<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tareas', function (Blueprint $table) {
            $table->string('clase_servicio', 20)->default('estandar');
            $table->string('motivo_bloqueo', 255)->nullable();
            $table->timestamp('finalizada_en')->nullable();
            $table->boolean('archivada')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('tareas', function (Blueprint $table) {
            $table->dropColumn(['clase_servicio', 'motivo_bloqueo', 'finalizada_en', 'archivada']);
        });
    }
};
