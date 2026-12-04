<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Última vez que la cuenta abrió la app, para las estadísticas de uso del
     * administrador. Las sesiones de práctica dicen quién practicó, pero no
     * quién entró y se fue sin practicar. La escribe TrackLastSeen con una
     * resolución de minutos, no en cada request.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('last_seen_at')->nullable()->after('is_admin');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('last_seen_at');
        });
    }
};
