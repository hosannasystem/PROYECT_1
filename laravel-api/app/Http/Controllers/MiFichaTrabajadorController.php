<?php

namespace App\Http\Controllers;

use App\Models\CuentaTrabajador;
use App\Models\FichaTrabajador;
use App\Models\RrhhConfiguracion;
use App\Models\Trabajador;
use App\Services\FichaTrabajadorPdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * «Mi ficha» del trabajador que entró con su DNI (/trabajador/ficha).
 * Es la MISMA ficha que ve Recursos Humanos (una por empresa y DNI).
 * - El trabajador no ve ni toca lo que solo pone RRHH (código, régimen,
 *   fecha de inicio y remuneración).
 * - La cambia hasta que RRHH le dé la conformidad (fase 8); después queda
 *   cerrada para él.
 * - Descarga sus 5 formatos en PDF solo con la ficha COMPLETA; la
 *   remuneración nunca sale en sus formatos. Se arman al momento y no se
 *   guardan en el servidor.
 */
class MiFichaTrabajadorController extends Controller
{
    public function ver(Request $request)
    {
        return response()->json($this->respuesta($request->user()));
    }

    public function guardar(Request $request)
    {
        $cuenta = $request->user();
        $ficha = $this->ficha($cuenta);
        abort_if($ficha?->cerradaParaTrabajador(), 422, 'Recursos Humanos ya revisó tu ficha y te dio la conformidad: ya no puedes cambiarla. Si hay que corregir algo, comunícate con Recursos Humanos.');

        $datos = $request->except(FichaTrabajador::SOLO_RRHH);
        // El documento es siempre su DNI (así la ficha queda unida a su cuenta).
        $datos['tipo_documento'] = 'dni';
        $datos['numero_documento'] = $cuenta->numero_documento;
        $nueva = ! $ficha;
        DB::transaction(function () use ($ficha, $cuenta, $datos) {
            // Sin $rrhh: lo que solo pone Recursos Humanos se queda como estaba.
            $f = FichaTrabajador::guardar($ficha, $cuenta->empresa_id, $datos, false);
            $f->actualizado_nombre = $f->nombreCompleto().' (trabajador)';
            // Si RRHH la había observado, al corregirla vuelve a «pendiente» de revisión.
            $f->corregidaPorTrabajador();
            $f->save();
        });

        $r = $this->respuesta($cuenta);
        $r['message'] = $r['estado'] === 'completa'
            ? '¡Listo! Tu ficha está completa: ya puedes descargar tus formatos.'
            : ($nueva ? 'Ficha creada.' : 'Ficha guardada.').' Aún te falta llenar algunos datos.';

        return response()->json($r);
    }

    public function pdf(Request $request, string $tipo, FichaTrabajadorPdf $pdf)
    {
        $cuenta = $request->user();
        $ficha = $this->ficha($cuenta);
        abort_unless($ficha, 422, 'Todavía no tienes ficha: llénala primero.');
        $falta = $ficha->faltantes();
        abort_if($falta !== [], 422, 'Completa tu ficha para descargar tus formatos. Te falta: '.implode(', ', $falta).'.');

        // Nunca con la remuneración: esa la ve solo Recursos Humanos.
        return $pdf->generar($ficha, $this->enLista($cuenta), $tipo, false);
    }

    /**
     * «Mis requisitos»: qué requisitos ya entregó en físico (los marca RRHH)
     * y cómo va su revisión (pendiente, observado con lo que debe corregir,
     * o conforme).
     */
    public function requisitos(Request $request)
    {
        $cuenta = $request->user();
        $ficha = $this->ficha($cuenta);
        // Sin ficha todavía: los requisitos activos, ninguno entregado.
        $requisitos = $ficha ? $ficha->requisitos() : collect(RrhhConfiguracion::requisitos($cuenta->empresa_id, true))
            ->map(fn ($r) => $r + ['recibido' => false, 'recibido_nombre' => null, 'recibido_en' => null])->all();

        return response()->json(['data' => [
            'requisitos' => collect($requisitos)->map(fn ($r) => collect($r)->except('recibido_nombre')->all())->values(),
            'revision' => $ficha?->revision() ?? ['estado' => 'pendiente', 'estado_texto' => 'Pendiente', 'observacion' => null, 'revisado_nombre' => null, 'revisado_en' => null],
            'ficha_estado' => FichaTrabajador::estadoDe($ficha),
            // Su inducción (fechas por área), sin quién las registró.
            'induccion' => collect($ficha ? $ficha->induccion() : (new FichaTrabajador)->induccion())->map(fn ($a) => collect($a)->except('registrado_nombre', 'registrado_en')->all())->all(),
        ]]);
    }

    private function ficha(CuentaTrabajador $cuenta): ?FichaTrabajador
    {
        return FichaTrabajador::deDocumento($cuenta->empresa_id, $cuenta->numero_documento);
    }

    /** Su registro en «Trabajadores de obra»: el del proyecto de su cuenta (si no, otro con su DNI). */
    private function enLista(CuentaTrabajador $cuenta): ?Trabajador
    {
        return Trabajador::where('empresa_id', $cuenta->empresa_id)->where('dni', $cuenta->numero_documento)
            ->with('proyecto:id,codigo,nombre')
            ->orderByRaw('CASE WHEN proyecto_id = ? THEN 0 ELSE 1 END', [$cuenta->proyecto_id])
            ->orderByDesc('activo')->orderBy('id')->first();
    }

    /** Misma forma que la ficha de RRHH (la pantalla es la misma), sin lo que solo es de RRHH. */
    private function respuesta(CuentaTrabajador $cuenta): array
    {
        $ficha = $this->ficha($cuenta);
        $t = $this->enLista($cuenta);
        $datos = $ficha?->paraFicha();
        if ($datos) {
            foreach (FichaTrabajador::SOLO_RRHH as $campo) {
                unset($datos[$campo]);
            }
            // A él solo le interesa su proyecto, no la lista de todos sus registros.
            unset($datos['proyectos']);
        }
        $estado = FichaTrabajador::estadoDe($ficha);
        $cerrada = (bool) $ficha?->cerradaParaTrabajador();

        return [
            'trabajador' => [
                'id' => $t?->id,
                'codigo' => $t?->codigo,
                'nombre_completo' => $ficha?->nombreCompleto() ?? $cuenta->nombreCompleto(),
                'dni' => $cuenta->numero_documento,
                'cargo' => $t?->cargo,
                'proyecto' => $t?->proyecto?->codigo ?? $cuenta->proyecto?->codigo,
            ],
            'ficha' => $datos,
            'estado' => $estado,
            'cerrada' => $cerrada,
            'revision' => $ficha?->revision(),
            'puede_editar' => ! $cerrada,
            'puede_descargar' => $estado === 'completa',
            've_remuneracion' => false,
            'edita_remuneracion' => false,
            'opciones' => FichaTrabajador::opciones(),
        ];
    }
}
