<?php

namespace App\Http\Controllers;

use App\Models\Departamento;
use App\Models\Distrito;
use App\Models\Provincia;

/**
 * Listas para los desplegables de ubicación (ubigeo INEI):
 * departamento → sus provincias → sus distritos.
 */
class UbigeoController extends Controller
{
    public function departamentos()
    {
        return response()->json(['data' => Departamento::orderBy('nombre')->get()]);
    }

    public function provincias(Departamento $departamento)
    {
        return response()->json(['data' => Provincia::where('departamento_id', $departamento->id)->orderBy('nombre')->get()]);
    }

    public function distritos(Provincia $provincia)
    {
        return response()->json(['data' => Distrito::where('provincia_id', $provincia->id)->orderBy('nombre')->get()]);
    }
}
