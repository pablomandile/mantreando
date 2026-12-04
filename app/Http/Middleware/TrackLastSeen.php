<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Anota cuándo fue la última vez que la cuenta usó la app. Lo leen solo las
 * estadísticas de uso del administrador.
 *
 * Escribe como mucho una vez cada INTERVAL por cuenta: el dato importa con
 * resolución de minutos, y un UPDATE por request (la isla de práctica hace
 * varios por minuto) sería carga gratis. Va por query builder y no por el
 * modelo para no tocar updated_at, que dice cuándo cambió el perfil.
 */
class TrackLastSeen
{
    private const INTERVAL_MINUTES = 5;

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null) {
            $lastSeen = $user->last_seen_at;

            if ($lastSeen === null || $lastSeen->lt(now()->subMinutes(self::INTERVAL_MINUTES))) {
                $now = now();
                $user->newQuery()->whereKey($user->getKey())->toBase()->update(['last_seen_at' => $now]);
                $user->forceFill(['last_seen_at' => $now])->syncOriginalAttribute('last_seen_at');
            }
        }

        return $next($request);
    }
}
