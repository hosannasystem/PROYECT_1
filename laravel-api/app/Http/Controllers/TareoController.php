<?php

namespace App\Http\Controllers;

use App\Models\Empleado;
use App\Models\Proyecto;
use App\Models\RrhhConfiguracion;
use App\Models\RrhhTurno;
use App\Models\Tareo;
use App\Models\TareoDia;
use App\Models\TareoJustificacion;
use App\Models\TareoTrabajador;
use App\Models\Trabajador;
use App\Services\AccesoTareo;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Throwable;

/**
 * «Tareo» de Recursos Humanos (/empleado/tareos): RRHH abre el tareo del
 * mes de un proyecto y régimen, marca las casillas con la leyenda (una o
 * varios días seguidos), cambia horas y motivos y pone los días libres del
 * rooster. Solo el RRHH que maneja la lista de ese proyecto (el de la obra o
 * el corporativo).
 * El tareo CORPORATIVO (oficina central, corporativo=1) usa las mismas
 * acciones, pero solo del administrador corporativo, que además lo cierra.
 */
class TareoController extends Controller
{
    public function opciones(Request $request)
    {
        $corporativo = $request->boolean('corporativo');
        $proyectos = $corporativo ? collect() : Trabajador::proyectosDe($request->user());
        $corporativo ? $this->administrador($request) : abort_if($proyectos->isEmpty(), 403, 'El tareo es de Recursos Humanos: no manejas la lista de trabajadores de ningún proyecto.');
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
        if ($request->boolean('corporativo')) {
            $quien = $this->administrador($request);
            $t = Tareo::abrirCorporativo($quien->empresa_id, $request->input('anio'), $request->input('mes'), $quien);

            return response()->json($this->respuesta($t->fresh()));
        }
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

    /** Pone la letra de día libre en las casillas vacías que los roosters CERRADOS marcan como libres. */
    public function rooster(Request $request, Tareo $tareo)
    {
        $p = $this->revisar($request, $tareo);
        $n = $tareo->aplicarRooster($request->input('leyenda_id'), $this->quien($request, $p));

        return response()->json($this->respuesta($tareo->fresh()) + [
            'message' => $n ? "Se pusieron $n día(s) libre(s) según el rooster." : 'No había días libres del rooster por poner: no hay un rooster cerrado de este proyecto y régimen con días libres en el mes (hasta hoy), o esas casillas ya están marcadas.',
        ]);
    }

    /** Las justificaciones de faltas de los trabajadores de este tareo (las por responder primero). */
    public function justificaciones(Request $request, Tareo $tareo)
    {
        $this->revisar($request, $tareo);

        return response()->json(['justificaciones' => $this->listaJustificaciones($tareo)]);
    }

    /**
     * Responde una justificación: {accion: mensaje | aceptar | improcedente, texto}.
     * Aceptada: luego se cambia la letra a mano. Improcedente: la casilla queda bloqueada.
     */
    public function responder(Request $request, Tareo $tareo, TareoJustificacion $justificacion)
    {
        $p = $this->revisar($request, $tareo);
        abort_unless(TareoTrabajador::whereKey(TareoDia::whereKey($justificacion->tareo_dia_id)->value('tareo_trabajador_id'))->value('tareo_id') === $tareo->id, 404);
        $accion = (string) $request->input('accion');
        DB::transaction(fn () => TareoJustificacion::lockForUpdate()->findOrFail($justificacion->id)->responder($accion, $request->input('texto'), $this->quien($request, $p)));
        $mensaje = ['mensaje' => 'Mensaje enviado al trabajador.', 'aceptar' => 'Justificación aceptada: cámbiale la letra a ese día si corresponde.', 'improcedente' => 'Falta declarada improcedente: la casilla queda bloqueada.'][$accion];

        return response()->json($this->respuesta($tareo->fresh()) + ['justificaciones' => $this->listaJustificaciones($tareo), 'message' => $mensaje]);
    }

    private function listaJustificaciones(Tareo $tareo): array
    {
        $filas = TareoTrabajador::where('tareo_id', $tareo->id)->get()->keyBy('id');

        return TareoJustificacion::whereHas('dia', fn ($q) => $q->whereIn('tareo_trabajador_id', $filas->keys()))->with(['dia', 'mensajes'])->get()
            ->map(fn ($j) => $j->paraLista() + ['codigo' => $filas[$j->dia->tareo_trabajador_id]->codigo, 'nombre_completo' => $filas[$j->dia->tareo_trabajador_id]->nombre_completo])
            ->sortBy(fn ($j) => [$j['estado'] === 'abierta' ? 0 : 1, $j['fecha'], $j['codigo']])->values()->all();
    }

    /** Lo envía al Residente de obra para que lo apruebe (queda firmado como «Elaborado por»). */
    public function enviar(Request $request, Tareo $tareo)
    {
        $p = $this->revisar($request, $tareo);
        $quien = $this->quien($request, $p);
        DB::transaction(fn () => Tareo::lockForUpdate()->findOrFail($tareo->id)->enviar($quien));

        return response()->json($this->respuesta($tareo->fresh()) + ['message' => 'Tareo enviado al residente de obra.']);
    }

    /** «Cerrar mes» del tareo corporativo: queda firmado y ya no se cambia. */
    public function cerrar(Request $request, Tareo $tareo)
    {
        $this->revisar($request, $tareo);
        abort_unless($tareo->esCorporativo(), 422, 'El tareo de un proyecto lo aprueba y cierra el Residente de obra.');
        $quien = $this->administrador($request);
        DB::transaction(fn () => Tareo::lockForUpdate()->findOrFail($tareo->id)->cerrarCorporativo($quien));

        return response()->json($this->respuesta($tareo->fresh()) + ['message' => 'Tareo del mes cerrado.']);
    }

    /**
     * «Importar Excel»: el mismo Excel que se descarga (o uno con las mismas
     * columnas). Se leen el CÓDIGO (o el DNI) y las columnas cuyo título es
     * el número del día; en cada casilla, la abreviatura de la leyenda. Una
     * casilla vacía no cambia nada; las horas salen de la leyenda. Sin
     * guardar=1 solo devuelve la revisión; con errores no guarda nada.
     */
    public function importar(Request $request, Tareo $tareo)
    {
        $p = $this->revisar($request, $tareo);
        $request->validate([
            'archivo' => ['required', 'file', 'mimes:xlsx,xls', 'max:5120'],
            'guardar' => ['nullable', 'boolean'],
        ], ['archivo.required' => 'Elige el archivo Excel.', 'archivo.mimes' => 'El archivo debe ser Excel (.xlsx o .xls).']);
        abort_unless($tareo->editable(), 422, 'El tareo está '.mb_strtolower($tareo->estadoTexto()).': ya no se cambia.');
        $tareo->sincronizar();

        $leidas = $this->leerExcel($request->file('archivo')->getRealPath(), $tareo->ultimoDia()->day);
        $resumen = $tareo->resumen();
        $porCodigo = collect($resumen['trabajadores'])->keyBy(fn ($f) => mb_strtoupper($f['codigo']));
        $porDni = collect($resumen['trabajadores'])->filter(fn ($f) => $f['dni'])->keyBy('dni');
        $leyenda = collect($resumen['leyenda'])->keyBy(fn ($l) => mb_strtoupper($l['abreviatura']));
        $hoy = Tareo::hoy()->toDateString();
        $errores = [];
        $cambios = [];
        $filas = [];
        $iguales = 0;
        $vistos = [];
        foreach ($leidas as $l) {
            $pre = "Fila {$l['fila']}";
            $f = $porCodigo->get(mb_strtoupper($l['codigo'])) ?? ($l['dni'] !== '' ? $porDni->get($l['dni']) : null);
            if (! $f) {
                $errores[] = "$pre: el trabajador {$l['codigo']} no está en este tareo.";

                continue;
            }
            if (isset($vistos[$f['id']])) {
                $errores[] = "$pre: {$f['codigo']} ya está en la fila {$vistos[$f['id']]}.";

                continue;
            }
            $vistos[$f['id']] = $l['fila'];
            $n = 0;
            foreach ($l['dias'] as $dia => $valor) {
                $fecha = CarbonImmutable::create($tareo->anio, $tareo->mes, $dia)->toDateString();
                $donde = "$pre ({$f['codigo']}), día $dia";
                $letra = $leyenda->get($valor);
                $actual = $f['dias'][$fecha] ?? null;
                if (! $letra) {
                    $errores[] = "$donde: «{$valor}» no está en la leyenda.";
                } elseif (! $letra['activo']) {
                    $errores[] = "$donde: «{$letra['descripcion']}» está desactivado en la leyenda.";
                } elseif ($fecha > $hoy) {
                    $errores[] = "$donde: ese día todavía no pasa.";
                } elseif ($actual && $actual['leyenda_id'] === $letra['id']) {
                    $iguales++;
                } elseif ($actual && $actual['bloqueado']) {
                    $errores[] = "$donde: tiene una falta declarada improcedente; esa casilla ya no se cambia.";
                } else {
                    $cambios[] = ['tareo_trabajador_id' => $f['id'], 'fecha' => $fecha, 'leyenda_id' => $letra['id']];
                    $n++;
                }
            }
            $filas[] = ['fila' => $l['fila'], 'codigo' => $f['codigo'], 'nombre_completo' => $f['nombre_completo'], 'cambios' => $n];
        }
        $respuesta = [
            'filas' => $filas,
            'errores' => array_slice($errores, 0, 100),
            'total_errores' => count($errores),
            'cambios' => count($cambios),
            'iguales' => $iguales,
        ];
        if (! $request->boolean('guardar')) {
            return response()->json($respuesta);
        }
        if ($errores) {
            throw ValidationException::withMessages(['archivo' => array_slice($errores, 0, 100)]);
        }
        $quien = $this->quien($request, $p);
        $tts = TareoTrabajador::where('tareo_id', $tareo->id)->with('trabajador')->get()->keyBy('id');
        DB::transaction(function () use ($cambios, $tareo, $tts, $quien) {
            foreach ($cambios as $c) {
                $tareo->marcar($tts->get($c['tareo_trabajador_id']), $c, $quien);
            }
        });

        return response()->json($this->respuesta($tareo->fresh()) + ['importado' => $respuesta, 'message' => "Listo: {$respuesta['cambios']} casilla(s) cambiada(s)."]);
    }

    /** @return array<int, array{fila: int, codigo: string, dni: string, dias: array<int, string>}> */
    private function leerExcel(string $ruta, int $diasMes): array
    {
        try {
            $hoja = IOFactory::load($ruta)->getSheet(0);
        } catch (Throwable) {
            throw ValidationException::withMessages(['archivo' => ['No se pudo leer el archivo. ¿Es un Excel válido?']]);
        }
        $ultimaFila = min($hoja->getHighestDataRow(), 2000);
        $ultimaColumna = min(Coordinate::columnIndexFromString($hoja->getHighestDataColumn()), 80);
        $texto = fn ($c, $f) => trim(preg_replace('/\s+/u', ' ', (string) $hoja->getCell(Coordinate::stringFromColumnIndex($c).$f)->getFormattedValue()));

        // La fila de títulos: la que tiene CÓDIGO y los números de los días.
        $colCodigo = $colDni = $filaTitulos = null;
        $colDias = [];
        for ($f = 1; $f <= min(20, $ultimaFila) && $filaTitulos === null; $f++) {
            $codigo = $dni = null;
            $dias = [];
            for ($i = 1; $i <= $ultimaColumna; $i++) {
                $t = mb_strtoupper(Str::ascii($texto($i, $f)));
                if (str_starts_with($t, 'COD')) {
                    $codigo ??= $i;
                } elseif ($t === 'DNI') {
                    $dni ??= $i;
                } elseif (preg_match('/^\d{1,2}$/', $t) && (int) $t >= 1 && (int) $t <= $diasMes) {
                    $dias[(int) $t] ??= $i;
                }
            }
            if ($codigo && $dias) {
                [$colCodigo, $colDni, $colDias, $filaTitulos] = [$codigo, $dni, $dias, $f];
            }
        }
        if ($filaTitulos === null) {
            throw ValidationException::withMessages(['archivo' => ['No encontré la fila de títulos: debe tener la columna CÓDIGO y los días del mes (1, 2, 3…). Usa el Excel que se descarga del tareo.']]);
        }

        $leidas = [];
        for ($f = $filaTitulos + 1; $f <= $ultimaFila; $f++) {
            $codigo = str_replace(' ', '', $texto($colCodigo, $f));
            $dni = $colDni ? $texto($colDni, $f) : '';
            if ($codigo === '' && $dni === '') {
                continue;
            }
            $dias = [];
            foreach ($colDias as $dia => $c) {
                $v = mb_strtoupper(str_replace(' ', '', $texto($c, $f)));
                if ($v !== '') {
                    $dias[$dia] = $v;
                }
            }
            $leidas[] = ['fila' => $f, 'codigo' => $codigo, 'dni' => $dni, 'dias' => $dias];
        }
        if (! $leidas) {
            throw ValidationException::withMessages(['archivo' => ['El Excel no tiene trabajadores debajo de los títulos.']]);
        }

        return $leidas;
    }

    // ── Ayudas ──

    private function respuesta(Tareo $t): array
    {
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
            'proyecto' => $t->lugar(),
            'hoy' => Tareo::hoy()->toDateString(),
            // Trabajadores activos sin régimen, que no salen en ningún tareo (salvo si son del staff): para avisar.
            'sin_regimen' => $t->esCorporativo() ? 0 : Trabajador::where('proyecto_id', $t->proyecto_id)->where('activo', true)->whereNull('regimen')
                ->where(fn ($q) => $q->whereNull('dni')->orWhereNotIn('dni', Tareo::staffDe($t->proyecto_id, $t->ultimoDia())->pluck('dni')))->count(),
            'puede_editar' => $t->editable(),
            // Justificaciones de faltas que esperan respuesta de RRHH.
            'justificaciones_abiertas' => TareoJustificacion::where('estado', 'abierta')
                ->whereHas('dia.tareoTrabajador', fn ($q) => $q->where('tareo_id', $t->id))->with('mensajes')->get()
                ->filter(fn ($j) => $j->mensajes->last()?->autor !== 'rrhh')->count(),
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

    /** Su proyecto, o null si es el de la oficina central. */
    private function revisar(Request $request, Tareo $tareo): ?Proyecto
    {
        abort_unless($tareo->empresa_id === $request->user()->empresa_id, 404);
        if ($tareo->esCorporativo()) {
            $this->administrador($request);

            return null;
        }

        return $this->proyecto($request, $tareo->proyecto_id);
    }

    private function administrador(Request $request): Empleado
    {
        $e = AccesoTareo::llenaCorporativo($request->user());
        abort_unless($e, 403, 'El tareo de la oficina central es del administrador corporativo.');

        return $e;
    }

    /**
     * Quién lo hace: su lugar de Recursos Humanos para ese proyecto (el de la
     * obra o el corporativo); sin proyecto, el administrador corporativo.
     */
    private function quien(Request $request, ?Proyecto $p): ?Empleado
    {
        if (! $p) {
            return $this->administrador($request);
        }
        $lugares = $request->user()->empleadosActivos()->whereHas('area', fn ($q) => $q->whereJsonContains('modulos', Trabajador::MODULO))->get();

        return $lugares->firstWhere('proyecto_id', $p->id) ?? $lugares->firstWhere('proyecto_id', null) ?? $lugares->first();
    }
}
