<?php

namespace App\Http\Controllers;

use App\Models\Empleado;
use App\Models\Proyecto;
use App\Models\Rooster;
use App\Models\RrhhConfiguracion;
use App\Models\Tareo;
use App\Models\Trabajador;
use App\Services\RoosterDocumento;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * «Rooster» de Recursos Humanos (/empleado/roosters): RRHH crea el rooster
 * de un proyecto, régimen y rango DESDE-HASTA, lo llena (a mano o con el
 * ciclo 14X7, 5X2…) y lo envía a las áreas del proyecto. Solo el RRHH que
 * maneja la lista de trabajadores de ese proyecto (el de la obra o el
 * corporativo).
 */
class RoosterController extends Controller
{
    public function opciones(Request $request)
    {
        $proyectos = Trabajador::proyectosDe($request->user());
        abort_if($proyectos->isEmpty(), 403, 'El rooster es de Recursos Humanos: no manejas la lista de trabajadores de ningún proyecto.');
        $empresa = $request->user()->empresa_id;

        return response()->json([
            'proyectos' => $proyectos->map(fn (Proyecto $p) => ['id' => $p->id, 'codigo' => $p->codigo, 'nombre' => $p->nombre])->values(),
            'regimenes' => collect(Rooster::REGIMENES)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values(),
            'leyenda' => RrhhConfiguracion::leyendaRooster($empresa),
            'ciclos' => RrhhConfiguracion::roosters($empresa, true),
            'max_dias' => Rooster::MAX_DIAS,
            'hoy' => Tareo::hoy()->toDateString(),
        ]);
    }

    /** Los roosters de un proyecto y régimen (los más nuevos primero). */
    public function lista(Request $request)
    {
        $p = $this->proyecto($request, (int) $request->query('proyecto_id'));
        $regimen = (string) $request->query('regimen');
        abort_unless(isset(Rooster::REGIMENES[$regimen]), 422, 'Elige el régimen.');

        return response()->json(['roosters' => self::listaDe($p, $regimen)]);
    }

    /** {proyecto_id, regimen, desde, hasta} */
    public function crear(Request $request)
    {
        $p = $this->proyecto($request, (int) $request->input('proyecto_id'));
        $r = Rooster::crear($p, $request->input('regimen'), $request->input('desde'), $request->input('hasta'), $this->quien($request, $p));

        return response()->json($this->respuesta($r->fresh()) + ['message' => 'Rooster creado: llénalo y envíalo a las áreas.'], 201);
    }

    public function ver(Request $request, Rooster $rooster)
    {
        $this->revisar($request, $rooster);
        $rooster->sincronizar();

        return response()->json($this->respuesta($rooster));
    }

    /** cambios: [{rooster_trabajador_id, fecha, leyenda_id (null = vaciar)}] — todo o nada. */
    public function guardar(Request $request, Rooster $rooster)
    {
        $p = $this->revisar($request, $rooster);
        $n = $rooster->cambiar($request->input('cambios'), $this->quien($request, $p));
        $r = $rooster->fresh();

        return response()->json($this->respuesta($r) + [
            'message' => $n === 0 ? 'No había nada que cambiar.' : ($r->modificado && $r->estado === 'revision' ? 'Rooster guardado: queda modificado hasta que el residente lo apruebe.' : 'Rooster guardado.'),
        ]);
    }

    /** «Llenar con el ciclo»: ver Rooster::llenarConCiclo. */
    public function ciclo(Request $request, Rooster $rooster)
    {
        $p = $this->revisar($request, $rooster);
        $r = $rooster->llenarConCiclo($request->all(), $this->quien($request, $p));
        $partes = [$r['casillas'] ? "Se llenaron {$r['casillas']} casilla(s) vacía(s) con el ciclo." : 'No había casillas vacías por llenar con el ciclo.'];
        if ($r['sin_ciclo']) {
            $partes[] = "{$r['sin_ciclo']} trabajador(es) no tienen ciclo o día de inicio en su ficha: quedaron sin llenar.";
        }

        return response()->json($this->respuesta($rooster->fresh()) + ['message' => implode(' ', $partes), 'llenado' => $r]);
    }

    public function enviar(Request $request, Rooster $rooster)
    {
        $p = $this->revisar($request, $rooster);
        $rooster->enviar($this->quien($request, $p));

        return response()->json($this->respuesta($rooster->fresh()) + ['message' => 'Rooster enviado a las áreas del proyecto.']);
    }

    /** RRHH lo cierra (aprobado): ya nadie lo cambia y el tareo usa sus días libres. */
    public function cerrar(Request $request, Rooster $rooster)
    {
        $p = $this->revisar($request, $rooster);
        $rooster->cerrar($this->quien($request, $p));
        $faltan = collect($rooster->aceptaciones())->where('aceptado', false)->pluck('area')->all();

        return response()->json($this->respuesta($rooster->fresh()) + [
            'message' => 'Rooster cerrado: ya no se puede cambiar.'.($faltan ? ' No lo aceptaron: '.implode(', ', $faltan).'.' : ''),
        ]);
    }

    /** «Bajar Excel»: el rooster como la hoja modelo (sirve para llenarlo y subirlo). */
    public function excel(Request $request, Rooster $rooster, RoosterDocumento $documento)
    {
        $this->revisar($request, $rooster);

        return $documento->excel($rooster);
    }

    /**
     * «Subir Excel» lleno. Sin guardar devuelve la revisión (filas, errores,
     * cuántas casillas cambian); con guardar=1 cambia las casillas (todo o
     * nada). Las casillas vacías del Excel no cambian nada.
     */
    public function importar(Request $request, Rooster $rooster, RoosterDocumento $documento)
    {
        $p = $this->revisar($request, $rooster);
        $request->validate([
            'archivo' => ['required', 'file', 'mimes:xlsx,xls', 'max:5120'],
            'guardar' => ['nullable', 'boolean'],
        ], ['archivo.required' => 'Elige el archivo Excel.', 'archivo.mimes' => 'El archivo debe ser Excel (.xlsx o .xls).']);
        abort_unless($rooster->editable(), 422, 'El rooster ya está cerrado: no se puede cambiar.');
        $rooster->sincronizar();

        $leidas = $documento->leer($request->file('archivo')->getRealPath(), $rooster->fechas());
        $resumen = $rooster->resumen();
        $porCodigo = collect($resumen['trabajadores'])->keyBy(fn ($f) => mb_strtoupper($f['codigo']));
        $porDni = collect($resumen['trabajadores'])->filter(fn ($f) => $f['dni'])->keyBy('dni');
        $leyenda = collect($resumen['leyenda'])->keyBy(fn ($l) => mb_strtoupper($l['abreviatura']));
        $errores = [];
        $cambios = [];
        $filas = [];
        $iguales = 0;
        $vistos = [];
        foreach ($leidas as $l) {
            $pre = "Fila {$l['fila']}";
            $f = $porCodigo->get(mb_strtoupper($l['codigo'])) ?? ($l['dni'] !== '' ? $porDni->get($l['dni']) : null);
            if (! $f) {
                $errores[] = "$pre: el trabajador {$l['codigo']} no está en este rooster.";

                continue;
            }
            if (isset($vistos[$f['id']])) {
                $errores[] = "$pre: {$f['codigo']} ya está en la fila {$vistos[$f['id']]}.";

                continue;
            }
            $vistos[$f['id']] = $l['fila'];
            $n = 0;
            foreach ($l['dias'] as $fecha => $valor) {
                $donde = "$pre ({$f['codigo']}), día ".(int) substr($fecha, 8, 2);
                $letra = $leyenda->get($valor);
                $actual = $f['dias'][$fecha] ?? null;
                if (! $letra) {
                    $errores[] = "$donde: «{$valor}» no está en la leyenda del rooster.";
                } elseif (! $letra['activo']) {
                    $errores[] = "$donde: «{$letra['descripcion']}» está desactivado en la leyenda.";
                } elseif ($actual && $actual['leyenda_id'] === $letra['id']) {
                    $iguales++;
                } else {
                    $cambios[] = ['rooster_trabajador_id' => $f['id'], 'fecha' => $fecha, 'leyenda_id' => $letra['id']];
                    $n++;
                }
            }
            $filas[] = ['fila' => $l['fila'], 'codigo' => $f['codigo'], 'nombre_completo' => $f['nombre_completo'], 'cambios' => $n];
        }
        $revision = [
            'filas' => $filas,
            'errores' => array_slice($errores, 0, 100),
            'total_errores' => count($errores),
            'cambios' => count($cambios),
            'iguales' => $iguales,
            // En revisión, subir cambios lo deja «modificado» hasta que el residente apruebe.
            'quedara_modificado' => $rooster->estado === 'revision' && $cambios !== [],
        ];
        if (! $request->boolean('guardar')) {
            return response()->json($revision);
        }
        if ($errores) {
            throw ValidationException::withMessages(['archivo' => array_slice($errores, 0, 100)]);
        }
        if ($cambios) {
            $rooster->cambiar($cambios, $this->quien($request, $p));
        }
        $r = $rooster->fresh();

        return response()->json($this->respuesta($r) + [
            'importado' => $revision,
            'message' => $cambios ? "Listo: {$revision['cambios']} casilla(s) cambiada(s)".($r->modificado && $r->estado === 'revision' ? '; el rooster queda modificado hasta que el residente lo apruebe.' : '.') : 'No había nada que cambiar.',
        ]);
    }

    public function eliminar(Request $request, Rooster $rooster)
    {
        $p = $this->revisar($request, $rooster);
        $regimen = $rooster->regimen;
        $rooster->eliminar();

        return response()->json(['message' => 'Rooster eliminado.', 'roosters' => self::listaDe($p, $regimen)]);
    }

    // ── Ayudas ──

    public static function listaDe(Proyecto $p, string $regimen): array
    {
        return Rooster::where('proyecto_id', $p->id)->where('regimen', $regimen)->orderByDesc('desde')->withCount('trabajadores')->get()
            ->map(fn (Rooster $r) => [
                'id' => $r->id,
                'desde' => $r->desdeTexto(),
                'hasta' => $r->hastaTexto(),
                'estado' => $r->estado,
                'estado_texto' => $r->estadoTexto(),
                'modificado' => $r->modificado,
                'trabajadores' => $r->trabajadores_count,
            ])->all();
    }

    private function respuesta(Rooster $r): array
    {
        $p = Proyecto::find($r->proyecto_id);

        return $r->resumen() + [
            'proyecto' => ['id' => $p->id, 'codigo' => $p->codigo, 'nombre' => $p->nombre],
            'aceptaciones' => $r->estado === 'borrador' ? [] : $r->aceptaciones(),
            'historial' => $r->historial(),
            'puede_editar' => $r->editable(),
            'hoy' => Tareo::hoy()->toDateString(),
            // Trabajadores activos de la lista sin régimen: no salen en ningún rooster (para avisar).
            'sin_regimen' => Trabajador::where('proyecto_id', $r->proyecto_id)->where('activo', true)->whereNull('regimen')->count(),
        ];
    }

    private function proyecto(Request $request, int $id): Proyecto
    {
        $p = Proyecto::where('empresa_id', $request->user()->empresa_id)->find($id);
        abort_unless($p, 404, 'Elige el proyecto.');
        abort_unless(Trabajador::maneja($request->user(), $p), 403, 'No manejas la lista de trabajadores de ese proyecto.');

        return Trabajador::proyectoDeLista($p);
    }

    private function revisar(Request $request, Rooster $rooster): Proyecto
    {
        abort_unless($rooster->empresa_id === $request->user()->empresa_id, 404);

        return $this->proyecto($request, $rooster->proyecto_id);
    }

    /** Su lugar de Recursos Humanos para ese proyecto (el de la obra o el corporativo). */
    private function quien(Request $request, Proyecto $p): ?Empleado
    {
        $lugares = $request->user()->empleadosActivos()->with('area')->whereHas('area', fn ($q) => $q->whereJsonContains('modulos', Trabajador::MODULO))->get();

        return $lugares->firstWhere('proyecto_id', $p->id) ?? $lugares->firstWhere('proyecto_id', null) ?? $lugares->first();
    }
}
