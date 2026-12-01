<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\TextSizeUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cookie;
use Inertia\Inertia;

class TextSizeController extends Controller
{
    /**
     * Guarda el tamaño de letra en LOS DOS LADOS: la cookie evita el salto de
     * tamaño en la próxima carga (el servidor la lee antes de renderizar), y
     * la columna hace que la preferencia siga a la persona a otro
     * dispositivo.
     *
     * NO pide sesión: quien no llega a leer la pantalla de ingreso es quien
     * más necesita agrandar la letra. Sin sesión queda solo la cookie.
     */
    public function __invoke(TextSizeUpdateRequest $request): RedirectResponse
    {
        $size = $request->textSize();

        $request->user()?->forceFill(['text_size' => $size])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Tamaño de letra actualizado.')]);

        return back()->withCookie(Cookie::forever('text_size', $size->value));
    }
}
