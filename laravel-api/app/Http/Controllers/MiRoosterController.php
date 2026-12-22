<?php

namespace App\Http\Controllers;

use App\Models\CuentaTrabajador;
use App\Models\Proyecto;
use App\Models\Rooster;
use App\Models\RoosterTrabajador;
use App\Models\Tareo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * «Mi rooster» del trabajador que entró con su DNI (/trabajador/rooster):
 * ve SU fila de cada rooster donde aparece (sus días de guardia y libres,
 * con los colores de la leyenda) en cualquier estado, con el estado a la
 * vista. Solo ver: no cambia nada.
 */
class MiRoosterController extends Controller
{
    /** Los roosters donde aparece, del más reciente al más antiguo. */
    public function index(Request $request)
    {
        $filas = $this->misFilas($request->user())->with('rooster')->get()
            ->sortByDesc(fn ($rt) => $rt->rooster->desdeTexto().$rt->rooster->regimen)->values();
        $proyectos = Proyecto::whereIn('id', $filas->pluck('rooster.proyecto_id'))->get()->keyBy('id');

        return response()->json([
            'roosters' => $filas->map(fn ($rt) => [
                'rooster_id' => $rt->rooster->id,
                'desde' => $rt->rooster->desdeTexto(),
                'hasta' => $rt->rooster->hastaTexto(),
                'regimen_texto' => Rooster::REGIMENES[$rt->rooster->regimen],
                'estado' => $rt->rooster->estado,
                'estado_texto' => $rt->rooster->estadoTexto(),
                'proyecto' => ($p = $proyectos->get($rt->rooster->proyecto_id)) ? "{$p->codigo} — {$p->nombre}" : '',
            ])->all(),
            'hoy' => Tareo::hoy()->toDateString(),
        ]);
    }

    public function ver(Request $request, Rooster $rooster)
    {
        $rt = $this->misFilas($request->user())->where('rooster_id', $rooster->id)->first();
        abort_unless($rt, 404, 'No apareces en ese rooster.');
        $r = $rooster->resumen();
        $fila = collect($r['trabajadores'])->firstWhere('id', $rt->id);
        $leyenda = collect($r['leyenda'])->keyBy('id');
        $p = Proyecto::find($rooster->proyecto_id);
        $dias = [];
        foreach ($fila['dias'] as $fecha => $d) {
            $l = $leyenda->get($d['leyenda_id']);
            $dias[$fecha] = ['abreviatura' => $l['abreviatura'] ?? '', 'descripcion' => $l['descripcion'] ?? '', 'color' => $l['color'] ?? null, 'cuenta' => $l['cuenta'] ?? 'nada'];
        }
        $usadas = collect($dias)->pluck('abreviatura')->unique()->all();

        return response()->json([
            'rooster_id' => $rooster->id,
            'desde' => $r['desde'],
            'hasta' => $r['hasta'],
            'fechas' => $r['fechas'],
            'regimen_texto' => $r['regimen_texto'],
            'estado' => $r['estado'],
            'estado_texto' => $r['estado_texto'],
            'proyecto' => "{$p->codigo} — {$p->nombre}",
            'trabajador' => ['codigo' => $fila['codigo'], 'nombre_completo' => $fila['nombre_completo'], 'cargo' => $fila['cargo']],
            'dias' => (object) $dias,
            'conteo' => $fila['conteo'],
            // Leyenda: las letras activas y las que aparecen en su fila.
            'leyenda' => collect($r['leyenda'])->filter(fn ($l) => $l['activo'] || in_array($l['abreviatura'], $usadas, true))
                ->map(fn ($l) => ['abreviatura' => $l['abreviatura'], 'descripcion' => $l['descripcion'], 'color' => $l['color'], 'cuenta' => $l['cuenta']])->values()->all(),
            'hoy' => Tareo::hoy()->toDateString(),
        ]);
    }

    /** Sus filas en los roosters de su empresa: por su DNI. */
    private function misFilas(CuentaTrabajador $cuenta): Builder
    {
        $dni = $cuenta->numero_documento;

        return RoosterTrabajador::whereHas('rooster', fn ($q) => $q->where('empresa_id', $cuenta->empresa_id))
            ->where(fn ($q) => $q->where('dni', $dni)->orWhereHas('trabajador', fn ($w) => $w->where('dni', $dni)));
    }
}
