<?php

namespace App\Http\Controllers;

use App\Models\CuentaTrabajador;
use App\Models\EstadoPersonal;
use App\Models\RrhhConfiguracion;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * «Mi estado» (/trabajador/estado): el operador o conductor ve si figura
 * trabajando o parado, anota sus paradas y les pone la hora en que
 * terminaron. Cada uno ve y cambia solo lo suyo. Reglas en EstadoPersonal.
 */
class MiEstadoController extends Controller
{
    public function index(Request $request)
    {
        return response()->json($this->datos($request->user()));
    }

    public function store(Request $request)
    {
        $e = EstadoPersonal::registrar($request->user(), $request->only(['rrhh_leyenda_estado_id', 'inicio', 'fin', 'motivo', 'varios_dias']));

        return response()->json(['message' => $e->fin ? 'Parada anotada.' : "Listo: ahora figuras «{$e->estado->nombre}»."] + $this->datos($request->user()), 201);
    }

    public function finalizar(Request $request, EstadoPersonal $estado)
    {
        $estado->finalizar($request->user(), $request->input('fin'));

        return response()->json(['message' => 'Hora de fin guardada.'] + $this->datos($request->user()));
    }

    /** «Voy a estar parado varios días»: así no se cierra sola al final del turno. */
    public function variosDias(Request $request, EstadoPersonal $estado)
    {
        $request->validate(['varios_dias' => ['required', 'boolean']]);
        $estado->marcarVariosDias($request->user(), $request->boolean('varios_dias'));

        return response()->json(['message' => 'Guardado.'] + $this->datos($request->user()));
    }

    private function datos(CuentaTrabajador $cuenta): array
    {
        $operador = EstadoPersonal::operadorDe($cuenta);
        $actual = EstadoPersonal::abierta($cuenta->empresa_id, $cuenta->numero_documento);
        $leyenda = collect(RrhhConfiguracion::leyendaEstado($cuenta->empresa_id, true));
        $ahora = CarbonImmutable::now(EstadoPersonal::ZONA);
        $desde = $ahora->startOfDay()->subDays(EstadoPersonal::DIAS_ATRAS);

        return [
            // Si RRHH lo desmarcó con una parada abierta, todavía puede terminarla.
            'operador' => $operador ? EstadoPersonal::TIPOS_OPERADOR[$operador->operador_tipo] : null,
            'leyenda' => $leyenda->values(),
            'trabajando' => $leyenda->firstWhere('trabajando', true),
            'actual' => $actual?->paraLista(),
            'paradas' => EstadoPersonal::with('estado')->where('empresa_id', $cuenta->empresa_id)->where('dni', $cuenta->numero_documento)
                ->where(fn ($q) => $q->whereNull('fin')->orWhere('fin', '>=', $desde->utc()))
                ->orderByDesc('inicio')->orderByDesc('id')->get()->map(fn ($e) => $e->paraLista())->values(),
            'dias_atras' => EstadoPersonal::DIAS_ATRAS,
            'desde' => $desde->toDateString(),
            'ahora' => $ahora->format('Y-m-d H:i'),
        ];
    }
}
