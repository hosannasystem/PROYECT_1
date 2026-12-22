<?php

namespace App\Http\Controllers;

use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\FichaTrabajador;
use App\Models\Proyecto;
use App\Models\RrhhRequisito;
use App\Models\Trabajador;
use App\Services\AccesoTrabajadores;
use App\Services\FichaTrabajadorPdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Ficha del trabajador vista desde «Trabajadores de obra»
 * (/empleado/trabajadores/{t}/ficha y /staff/trabajadores/{t}/ficha).
 * La ficha se busca por el DNI del trabajador: es la misma desde cualquier
 * proyecto donde esté. Recursos Humanos la llena y corrige; los
 * administradores y el gerente solo la ven. La remuneración solo la ven
 * Recursos Humanos corporativo (que la edita) y el gerente.
 * Los formatos en PDF se arman al momento y NO se guardan en el servidor.
 */
class FichaTrabajadorController extends Controller
{
    public function ver(Request $request, Trabajador $trabajador)
    {
        abort_unless($trabajador->empresa_id === $request->user()->empresa_id, 404);
        $lista = AccesoTrabajadores::lista($request->user(), $trabajador->proyecto_id);

        return response()->json($this->respuesta($request, $trabajador, $lista));
    }

    public function guardar(Request $request, Trabajador $trabajador)
    {
        abort_unless($trabajador->empresa_id === $request->user()->empresa_id, 404);
        $lista = AccesoTrabajadores::lista($request->user(), $trabajador->proyecto_id, true);
        abort_unless($trabajador->dni, 422, 'Este trabajador no tiene DNI en la lista: pónselo primero (con «Corregir») para poder llenar su ficha.');
        $acceso = AccesoTrabajadores::de($request->user());
        $ficha = FichaTrabajador::deDocumento($trabajador->empresa_id, $trabajador->dni);

        $datos = $request->all();
        // El documento es el DNI de la lista (así la ficha queda unida a él).
        $datos['tipo_documento'] = 'dni';
        $datos['numero_documento'] = $trabajador->dni;
        // La remuneración solo la cambia Recursos Humanos corporativo.
        if (! $acceso->editaRemuneracion) {
            $datos['remuneracion'] = $ficha?->remuneracion;
        }
        $nueva = ! $ficha;
        DB::transaction(fn () => FichaTrabajador::guardar($ficha, $trabajador->empresa_id, $datos, true, $this->quien($request, $lista)));

        return response()->json($this->respuesta($request, $trabajador, $lista) + [
            'message' => $nueva ? 'Ficha creada.' : 'Ficha guardada.',
        ]);
    }

    /**
     * Un formato de ingreso en PDF, ya llenado (o los 5 juntos con tipo «todos»).
     * Lo puede pedir quien ve la ficha; la remuneración sale solo para quien puede verla.
     */
    public function pdf(Request $request, Trabajador $trabajador, string $tipo, FichaTrabajadorPdf $pdf)
    {
        abort_unless($trabajador->empresa_id === $request->user()->empresa_id, 404);
        AccesoTrabajadores::lista($request->user(), $trabajador->proyecto_id);
        abort_unless($trabajador->dni, 422, 'Este trabajador no tiene DNI en la lista: no tiene ficha.');
        $ficha = FichaTrabajador::deDocumento($trabajador->empresa_id, $trabajador->dni);
        abort_unless($ficha, 422, 'Todavía no tiene ficha: llénala primero para descargar sus formatos.');
        $trabajador->loadMissing('proyecto:id,codigo,nombre');

        return $pdf->generar($ficha, $trabajador, $tipo, AccesoTrabajadores::de($request->user())->veRemuneracion);
    }

    // ── Requisitos y conformidad (fase 8) ──
    // Recursos Humanos marca los requisitos entregados en físico, observa la
    // ficha, da la conformidad (ficha completa + todos los requisitos activos)
    // o la quita con un motivo. Administradores y gerente solo ven.

    public function requisitos(Request $request, Trabajador $trabajador)
    {
        [$ficha, $lista] = $this->fichaDe($request, $trabajador, false);

        return response()->json($this->revisionRespuesta($request, $ficha, $lista));
    }

    public function marcarRequisito(Request $request, Trabajador $trabajador, RrhhRequisito $requisito)
    {
        [$ficha, $lista] = $this->fichaDe($request, $trabajador, true);
        $request->validate(['recibido' => ['required', 'boolean']]);
        $ficha->marcarRequisito($requisito, $request->boolean('recibido'), $this->quien($request, $lista));

        return response()->json($this->revisionRespuesta($request, $ficha->fresh(), $lista) + [
            'message' => $request->boolean('recibido') ? "«{$requisito->nombre}» recibido." : "«{$requisito->nombre}» quedó como no entregado.",
        ]);
    }

    public function observar(Request $request, Trabajador $trabajador)
    {
        [$ficha, $lista] = $this->fichaDe($request, $trabajador, true);
        $ficha->observar($request->input('observacion'), $this->quien($request, $lista));

        return response()->json($this->revisionRespuesta($request, $ficha->fresh(), $lista) + ['message' => 'Ficha observada: el trabajador verá lo que debe corregir.']);
    }

    public function darConformidad(Request $request, Trabajador $trabajador)
    {
        [$ficha, $lista] = $this->fichaDe($request, $trabajador, true);
        $ficha->darConformidad($this->quien($request, $lista));

        return response()->json($this->revisionRespuesta($request, $ficha->fresh(), $lista) + ['message' => 'Conformidad dada. El trabajador ya no puede cambiar su ficha.']);
    }

    public function quitarConformidad(Request $request, Trabajador $trabajador)
    {
        [$ficha, $lista] = $this->fichaDe($request, $trabajador, true);
        $ficha->quitarConformidad($request->input('motivo'), $this->quien($request, $lista));

        return response()->json($this->revisionRespuesta($request, $ficha->fresh(), $lista) + ['message' => 'Conformidad quitada. El trabajador puede volver a corregir su ficha y verá el motivo.']);
    }

    // ── Inducción con fechas (fase 9) ──
    // Recursos Humanos pone la fecha de cada área (una por área); las firmas
    // van a mano en el PDF. Es aparte de la conformidad: se llena antes o
    // después. Administradores y gerente solo ven.

    public function induccion(Request $request, Trabajador $trabajador)
    {
        [$ficha, $lista] = $this->fichaDe($request, $trabajador, false);

        return response()->json($this->induccionRespuesta($request, $ficha, $lista));
    }

    public function guardarInduccion(Request $request, Trabajador $trabajador)
    {
        [$ficha, $lista] = $this->fichaDe($request, $trabajador, true);
        $request->validate(['fechas' => ['required', 'array']]);
        $ficha->guardarInduccion($request->input('fechas'), $this->quien($request, $lista));

        return response()->json($this->induccionRespuesta($request, $ficha, $lista) + ['message' => 'Fechas de inducción guardadas.']);
    }

    private function induccionRespuesta(Request $request, FichaTrabajador $ficha, Proyecto $lista): array
    {
        return [
            'induccion' => $ficha->induccion(),
            'avance' => $ficha->avanceInduccion(),
            'puede_editar' => AccesoTrabajadores::de($request->user())->puedeEditar($lista),
        ];
    }

    /** @return array{0: FichaTrabajador, 1: Proyecto} */
    private function fichaDe(Request $request, Trabajador $t, bool $editar): array
    {
        abort_unless($t->empresa_id === $request->user()->empresa_id, 404);
        $lista = AccesoTrabajadores::lista($request->user(), $t->proyecto_id, $editar);
        abort_unless($t->dni, 422, 'Este trabajador no tiene DNI en la lista: no tiene ficha.');
        $ficha = FichaTrabajador::deDocumento($t->empresa_id, $t->dni);
        abort_unless($ficha, 422, 'Todavía no tiene ficha: créala primero.');

        return [$ficha, $lista];
    }

    private function revisionRespuesta(Request $request, FichaTrabajador $ficha, Proyecto $lista): array
    {
        $falta = $ficha->faltaParaConformidad();

        return [
            'revision' => $ficha->revision(),
            'requisitos' => $ficha->requisitos(),
            'falta' => $falta,
            'ficha_estado' => FichaTrabajador::estadoDe($ficha),
            'puede_editar' => AccesoTrabajadores::de($request->user())->puedeEditar($lista),
            'puede_conformidad' => $falta === [] && $ficha->revision_estado !== 'conforme',
        ];
    }

    private function respuesta(Request $request, Trabajador $t, Proyecto $lista): array
    {
        $acceso = AccesoTrabajadores::de($request->user());
        $ficha = $t->dni ? FichaTrabajador::deDocumento($t->empresa_id, $t->dni) : null;
        $datos = $ficha?->paraFicha();
        if ($datos && ! $acceso->veRemuneracion) {
            unset($datos['remuneracion']);
        }

        return [
            'trabajador' => [
                'id' => $t->id,
                'codigo' => $t->codigo,
                'nombre_completo' => $t->nombre_completo,
                'dni' => $t->dni,
                'cargo' => $t->cargo,
                'proyecto' => $lista->codigo,
            ],
            'ficha' => $datos,
            'estado' => FichaTrabajador::estadoDe($ficha, (bool) $t->dni),
            'revision' => $ficha?->revision(),
            'puede_editar' => $acceso->puedeEditar($lista),
            've_remuneracion' => $acceso->veRemuneracion,
            'edita_remuneracion' => $acceso->editaRemuneracion,
            'opciones' => FichaTrabajador::opciones(),
        ];
    }

    /** Con qué lugar de Recursos Humanos lo hizo (el de ese proyecto o el corporativo). */
    private function quien(Request $request, Proyecto $lista): ?Empleado
    {
        $cuenta = $request->user();
        if (! $cuenta instanceof CuentaEmpleado) {
            return null;
        }
        $lugares = $cuenta->empleadosActivos()->whereHas('area', fn ($q) => $q->whereJsonContains('modulos', Trabajador::MODULO))->get();
        $adicionales = Proyecto::where('proyecto_padre_id', $lista->id)->pluck('id');

        return $lugares->first(fn ($e) => $e->proyecto_id === $lista->id)
            ?? $lugares->first(fn ($e) => $adicionales->contains($e->proyecto_id))
            ?? $lugares->first();
    }
}
