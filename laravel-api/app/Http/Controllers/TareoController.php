<?php

namespace App\Http\Controllers;

use App\Models\Empleado;
use App\Models\Proyecto;
use App\Models\RrhhConfiguracion;
use App\Models\RrhhTurno;
use App\Models\Tareo;
use App\Models\TareoTrabajador;
use App\Models\Trabajador;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Tareo» de Recursos Humanos (/empleado/tareos): RRHH abre el tareo del
 * mes de un proyecto y régimen, marca las casillas con la leyenda (una o
 * varios días seguidos), cambia horas y motivos y pone los días libres del
 * rooster. Solo el RRHH que maneja la lista de ese proyecto (el de la obra o
 * el corporativo).
 */
class TareoController extends Controller
{
    public function opciones(Request $request)
    {
        $proyectos = Trabajador::proyectosDe($request->user());
        abort_if($proyectos->isEmpty(), 403, 'El tareo es de Recursos Humanos: no manejas la lista de trabajadores de ningún proyecto.');
        $empresa = $request->user()->empresa_id;

        return response()->json([
            'proyectos' => $proyectos->map(fn (Proyecto $p) => ['id' => $p->id, 'codigo' => $p->codigo, 'nombre' => $p->nombre])->values(),
            'regimenes' => collect(Tareo::REGIMENES)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values(),
            'leyenda' => RrhhConfiguracion::leyenda($empresa),
            'hoy' => Tareo::hoy()->toDateString(),
        ]);
    }

    /** Abre (o trae, si ya existe) el tareo de un proyecto, mes y régimen. */
    public function abrir(Request $request)
    {
        $p = $this->proyecto($request, (int) $request->input('proyecto_id'));
        $t = Tareo::abrir($p, $request->input('anio'), $request->input('mes'), $request->input('regimen'), $this->quien($request, $p));

        return response()->json($this->respuesta($t->fresh()));
    }

    public function ver(Request $request, Tareo $tareo)
    {
        $this->revisar($request, $tareo);
        $tareo->sincronizar();

        return response()->json($this->respuesta($tareo));
    }

    /**
     * Guarda varias casillas de una vez (todo o nada).
     * cambios: [{tareo_trabajador_id, fecha, dias?, leyenda_id (null = vaciar), motivo?, hora_entrada?, hora_salida?, horas?}]
     * Los errores llegan como cambios.N.campo con el trabajador y el día.
     */
    public function guardar(Request $request, Tareo $tareo)
    {
        $p = $this->revisar($request, $tareo);
        $cambios = $request->input('cambios');
        if (! is_array($cambios) || ! $cambios) {
            throw ValidationException::withMessages(['cambios' => 'No hay cambios para guardar.']);
        }
        abort_if(count($cambios) > 5000, 422, 'Son demasiados cambios de una vez.');
        $quien = $this->quien($request, $p);
        $filas = TareoTrabajador::where('tareo_id', $tareo->id)->with('trabajador')->get()->keyBy('id');

        DB::transaction(function () use ($cambios, $tareo, $filas, $quien) {
            foreach (array_values($cambios) as $i => $c) {
                $c = is_array($c) ? $c : [];
                $tt = $filas->get((int) ($c['tareo_trabajador_id'] ?? 0));
                if (! $tt) {
                    throw ValidationException::withMessages(["cambios.$i.tareo_trabajador_id" => 'Ese trabajador ya no está en el tareo (recarga la página).']);
                }
                $f = (string) ($c['fecha'] ?? '');
                $donde = $tt->codigo.' '.$tt->nombre_completo.(preg_match('/^\d{4}-\d{2}-\d{2}$/', $f) ? ', día '.(int) substr($f, 8, 2) : '');
                try {
                    if (array_key_exists('leyenda_id', $c) && ($c['leyenda_id'] === null || $c['leyenda_id'] === '')) {
                        $tareo->vaciar($tt, $f);
                    } else {
                        $tareo->marcar($tt, $c, $quien);
                    }
                } catch (ValidationException $e) {
                    $err = [];
                    foreach ($e->errors() as $campo => $msgs) {
                        $err["cambios.$i.$campo"] = "$donde: ".(is_array($msgs) ? $msgs[0] : $msgs);
                    }
                    throw ValidationException::withMessages($err);
                }
            }
        });

        return response()->json($this->respuesta($tareo->fresh()) + ['message' => 'Tareo guardado.']);
    }

    /** Pone la letra de día libre en las casillas vacías que el rooster marca como libres. */
    public function rooster(Request $request, Tareo $tareo)
    {
        $p = $this->revisar($request, $tareo);
        $n = $tareo->aplicarRooster($request->input('leyenda_id'), $this->quien($request, $p));

        return response()->json($this->respuesta($tareo->fresh()) + [
            'message' => $n ? "Se pusieron $n día(s) libre(s) según el rooster." : 'No había días libres del rooster por poner (revisa el rooster y el primer día del ciclo de cada trabajador).',
        ]);
    }

    // ── Ayudas ──

    private function respuesta(Tareo $t): array
    {
        $p = Proyecto::find($t->proyecto_id);
        $r = $t->resumen();
        // El turno de cada trabajador: la pantalla calcula con él las horas entre la entrada y la salida.
        $turnoDe = Trabajador::whereIn('id', collect($r['trabajadores'])->pluck('trabajador_id')->filter())->whereNotNull('rrhh_turno_id')->pluck('rrhh_turno_id', 'id');
        $turnos = RrhhTurno::whereIn('id', $turnoDe->unique())->get()->keyBy('id');
        foreach ($r['trabajadores'] as &$fila) {
            $turno = $turnos->get($turnoDe->get($fila['trabajador_id']));
            $fila['turno'] = $turno?->paraLista();
        }
        unset($fila);

        return $r + [
            'proyecto' => ['id' => $p->id, 'codigo' => $p->codigo, 'nombre' => $p->nombre],
            'hoy' => Tareo::hoy()->toDateString(),
            // Trabajadores activos de la lista que aún no tienen régimen (no salen en ningún tareo): para avisar.
            'sin_regimen' => Trabajador::where('proyecto_id', $t->proyecto_id)->where('activo', true)->whereNull('regimen')->count(),
            'puede_editar' => $t->editable(),
        ];
    }

    /** El proyecto (principal) que maneja el RRHH que pide. */
    private function proyecto(Request $request, int $id): Proyecto
    {
        $p = Proyecto::where('empresa_id', $request->user()->empresa_id)->find($id);
        abort_unless($p, 404, 'Elige el proyecto.');
        abort_unless(Trabajador::maneja($request->user(), $p), 403, 'No manejas la lista de trabajadores de ese proyecto.');

        return Trabajador::proyectoDeLista($p);
    }

    private function revisar(Request $request, Tareo $tareo): Proyecto
    {
        abort_unless($tareo->empresa_id === $request->user()->empresa_id, 404);

        return $this->proyecto($request, $tareo->proyecto_id);
    }

    /** Su lugar de Recursos Humanos para ese proyecto (el de la obra o el corporativo). */
    private function quien(Request $request, Proyecto $p): ?Empleado
    {
        $lugares = $request->user()->empleadosActivos()->whereHas('area', fn ($q) => $q->whereJsonContains('modulos', Trabajador::MODULO))->get();

        return $lugares->firstWhere('proyecto_id', $p->id) ?? $lugares->firstWhere('proyecto_id', null) ?? $lugares->first();
    }
}
