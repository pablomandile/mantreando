<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Una deidad puede tener varios retiros por usuario: los guardados en el
     * historial quedan fijos y el siguiente arranca en una fila nueva.
     *
     * Antes había una sola fila por (usuario, deidad), así que volver a elegir
     * una deidad archivada reusaba esa fila y la sacaba del historial: se
     * perdía de vista lo guardado. Ahora la regla es "a lo sumo uno SIN
     * archivar por deidad", y la hace cumplir el controlador: un unique
     * parcial (WHERE archived_on IS NULL) no existe en MySQL.
     *
     * El índice común queda para las búsquedas por (usuario, deidad). Se crea
     * antes de borrar el unique para que la FK de user_id nunca se quede sin
     * un índice que la respalde.
     */
    public function up(): void
    {
        Schema::table('retreats', function (Blueprint $table) {
            $table->index(['user_id', 'retreat_deity_id']);
        });

        Schema::table('retreats', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'retreat_deity_id']);
        });
    }

    public function down(): void
    {
        // Falla si ya hay retiros repetidos por deidad: es lo esperable, volver
        // atrás implicaría borrar historial.
        Schema::table('retreats', function (Blueprint $table) {
            $table->unique(['user_id', 'retreat_deity_id']);
        });

        Schema::table('retreats', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'retreat_deity_id']);
        });
    }
};
