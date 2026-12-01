<?php

use App\Enums\TextSize;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * El tamaño de letra vive también en la cuenta, no solo en la cookie: la
     * cookie evita el salto de tamaño al cargar, la columna hace que la
     * preferencia siga a la persona a otro dispositivo.
     *
     * `string` y no ENUM de MySQL: sumar un tamaño sería un cambio de tipo, y
     * el enum de PHP ya valida la entrada.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('text_size', 20)->default(TextSize::DEFAULT)->after('theme');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('text_size');
        });
    }
};
