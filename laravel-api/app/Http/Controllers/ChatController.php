<?php

namespace App\Http\Controllers;

use App\Services\Chats;
use Illuminate\Http\Request;

/**
 * Chat del botón flotante, igual para empleados, gerente y proveedores.
 * «desde» es el área con la que escribe y «con», la otra parte (claves de Chats).
 */
class ChatController extends Controller
{
    /** Desde qué áreas puede chatear; «logistica» es la pestaña de proveedores. */
    public function opciones(Request $request)
    {
        return response()->json(['puntos' => Chats::puntos($request->user())->map(fn ($p) => ['clave' => $p['clave'], 'nombre' => $p['nombre'], 'lugar' => $p['lugar']])->values()]);
    }

    public function sinLeer(Request $request)
    {
        return response()->json(Chats::sinLeer($request->user()));
    }

    public function contactos(Request $request)
    {
        return response()->json(['contactos' => Chats::contactos($request->user(), $request->query('desde'))]);
    }

    public function conversacion(Request $request)
    {
        return response()->json(Chats::conversacion($request->user(), $request->query('desde'), $request->query('con'), $request->query('antes'), $request->query('despues')));
    }

    public function escribir(Request $request)
    {
        return response()->json(['mensaje' => Chats::escribir($request->user(), $request->input('desde'), $request->input('con'), $request->input('texto'))], 201);
    }

    public function leer(Request $request)
    {
        Chats::leer($request->user(), $request->input('desde'), $request->input('con'), $request->input('hasta'));

        return response()->json(Chats::sinLeer($request->user()));
    }
}
