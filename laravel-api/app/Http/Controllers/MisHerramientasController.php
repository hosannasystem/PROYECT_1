<?php

namespace App\Http\Controllers;

use App\Services\MisHerramientas;
use Illuminate\Http\Request;

/**
 * «Mis herramientas» (/trabajador/herramientas y /empleado/mis-herramientas):
 * cada uno ve solo lo suyo. Ver MisHerramientas.
 */
class MisHerramientasController extends Controller
{
    public function index(Request $request)
    {
        return response()->json(MisHerramientas::de($request->user()));
    }
}
