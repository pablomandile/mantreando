<?php

namespace App\Http\Middleware;

use App\Enums\TextSize;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resuelve el tamaño de letra antes de renderizar, para que el atributo ya
 * viaje en el HTML de arranque.
 *
 * A diferencia del modo oscuro NO hace falta script inline: no hay opción
 * "según el sistema", así que el servidor sabe la respuesta y la escribe
 * directo en `<html>`. Cero parpadeo, cero JavaScript.
 *
 * Va antes de HandleInertiaRequests, que lee lo que este comparte.
 */
class HandleTextSize
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        View::share('textSize', $this->resolve($request));

        return $next($request);
    }

    /**
     * Manda la cuenta, después la cookie, después el default. La cuenta es
     * la que viaja entre dispositivos; la cookie cubre a quien no inició
     * sesión.
     */
    private function resolve(Request $request): TextSize
    {
        $user = $request->user();

        if ($user !== null) {
            return $user->text_size;
        }

        // Una cookie mandada con corchetes llega como array.
        $cookie = $request->cookie('text_size');

        return TextSize::fromInput(is_string($cookie) ? $cookie : null);
    }
}
