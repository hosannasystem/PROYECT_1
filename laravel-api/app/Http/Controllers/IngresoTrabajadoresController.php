<?php

namespace App\Http\Controllers;

use App\Models\CuentaEmpleado;
use App\Models\CuentaTrabajador;
use App\Models\Empleado;
use App\Models\EnlaceTrabajador;
use App\Models\FichaTrabajador;
use App\Models\Proyecto;
use App\Models\Trabajador;
use App\Services\AccesoTrabajadores;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Ingreso de trabajadores» (/empleado/ingreso-trabajadores y, solo ver,
 * /staff/ingreso-trabajadores): los links de registro de cada proyecto y
 * los registros que llegan (pendientes, aprobados, rechazados, inactivos).
 * Recursos Humanos (de ese proyecto o corporativo) crea links y aprueba o
 * rechaza; los administradores y el gerente solo ven (AccesoTrabajadores).
 */
class IngresoTrabajadoresController extends Controller
{
    public function index(Request $request)
    {
        $lista = AccesoTrabajadores::lista($request->user(), (int) $request->query('proyecto_id'));
        $enlaces = EnlaceTrabajador::where('proyecto_id', $lista->id)->withCount('cuentas')->orderByDesc('id')->get();
        $cuentas = CuentaTrabajador::where('empresa_id', $lista->empresa_id)->where('proyecto_id', $lista->id)
            ->with('enlace:id,nombre')
            ->orderByRaw("CASE estado WHEN 'pendiente' THEN 0 WHEN 'aprobado' THEN 1 WHEN 'inactivo' THEN 2 ELSE 3 END")
            ->orderByDesc('registrado_en')->get();

        return response()->json([
            'enlaces' => $enlaces->map(fn ($e) => $this->paraEnlace($e))->values(),
            'cuentas' => $cuentas->map(fn ($c) => $c->paraLista())->values(),
            'pendientes' => $cuentas->where('estado', 'pendiente')->count(),
            // Los de la lista que aún no tienen cuenta: les falta su link o registrarse con él.
            'faltan' => EnlaceTrabajador::faltan($lista),
            'puede_editar' => AccesoTrabajadores::de($request->user())->puedeEditar($lista),
        ]);
    }

    public function crearEnlace(Request $request)
    {
        $lista = AccesoTrabajadores::lista($request->user(), (int) $request->input('proyecto_id'), true);
        // En una transacción: dos clics seguidos no crean dos links del mismo trabajador.
        [$e, $t] = DB::transaction(function () use ($request, $lista) {
            $t = $request->filled('trabajador_id') ? $this->faltaLink($lista, $request->input('trabajador_id')) : null;
            $nombre = $this->nombreEnlace($t ? mb_substr($t->nombre_completo, 0, 100) : $request->input('nombre'));
            $regimen = $this->regimen($t?->regimen ?? $request->input('regimen'));

            return [EnlaceTrabajador::crear($lista, $nombre, $request->user(), $this->quien($request, $lista)?->nombre_completo, $regimen, $t?->id), $t];
        });

        return response()->json(['message' => $t ? "Link de {$t->nombre_completo} creado: cópialo y envíaselo." : 'Link creado: cópialo y envíalo a los trabajadores.', 'data' => $this->paraEnlace($e->loadCount('cuentas'))], 201);
    }

    public function actualizarEnlace(Request $request, EnlaceTrabajador $enlace)
    {
        $this->listaDe($request, $enlace->empresa_id, $enlace->proyecto_id);
        $request->validate(['activo' => ['sometimes', 'boolean']]);
        if ($request->has('nombre')) {
            $enlace->nombre = $this->nombreEnlace($request->input('nombre'));
        }
        if ($request->has('regimen')) {
            $enlace->regimen = $this->regimen($request->input('regimen'));
        }
        if ($request->has('activo')) {
            $enlace->activo = $request->boolean('activo');
        }
        $enlace->save();

        return response()->json(['message' => $enlace->activo ? 'Link activo.' : 'Link desactivado: ya nadie puede registrarse con él.', 'data' => $this->paraEnlace($enlace->loadCount('cuentas'))]);
    }

    public function eliminarEnlace(Request $request, EnlaceTrabajador $enlace)
    {
        $this->listaDe($request, $enlace->empresa_id, $enlace->proyecto_id);
        $enlace->delete();

        return response()->json(['message' => 'Link eliminado. Los registros que llegaron con él se quedan.']);
    }

    public function aprobar(Request $request, CuentaTrabajador $cuenta)
    {
        $lista = $this->listaDe($request, $cuenta->empresa_id, $cuenta->proyecto_id);
        $cargo = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string) $request->input('cargo'))));
        if (mb_strlen($cargo) > 100) {
            throw ValidationException::withMessages(['cargo' => ['El cargo es muy largo (hasta 100).']]);
        }
        $r = $cuenta->aprobar($lista, $cargo ?: null, $this->quien($request, $lista));
        $t = $r['trabajador'];

        return response()->json([
            'message' => 'Aprobado. '.($r['nuevo'] ? "Se agregó a la lista de {$lista->codigo} como {$t->codigo}" : "Ya estaba en la lista de {$lista->codigo} como {$t->codigo}")
                .($r['ficha_nueva'] ? ' y se creó su ficha.' : '; ya tenía ficha.'),
            'data' => $cuenta->fresh('enlace')->paraLista(),
        ]);
    }

    public function rechazar(Request $request, CuentaTrabajador $cuenta)
    {
        $lista = $this->listaDe($request, $cuenta->empresa_id, $cuenta->proyecto_id);
        $cuenta->rechazar($request->input('motivo'), $this->quien($request, $lista));

        return response()->json(['message' => 'Registro rechazado. El trabajador puede volver a registrarse con el link.', 'data' => $cuenta->fresh('enlace')->paraLista()]);
    }

    public function cambiarActivo(Request $request, CuentaTrabajador $cuenta)
    {
        $lista = $this->listaDe($request, $cuenta->empresa_id, $cuenta->proyecto_id);
        $request->validate(['activo' => ['required', 'boolean']]);
        $cuenta->cambiarActivo($request->boolean('activo'), $this->quien($request, $lista));

        return response()->json(['message' => $cuenta->estado === 'aprobado' ? 'Cuenta activa: ya puede entrar.' : 'Cuenta inactiva: ya no puede entrar.', 'data' => $cuenta->fresh('enlace')->paraLista()]);
    }

    /**
     * El trabajador olvidó su clave: Recursos Humanos le da una temporal. Se
     * muestra UNA sola vez (no se puede volver a ver); al entrar con ella,
     * el trabajador crea la suya. Se cierran sus sesiones abiertas.
     */
    public function darClave(Request $request, CuentaTrabajador $cuenta)
    {
        $lista = $this->listaDe($request, $cuenta->empresa_id, $cuenta->proyecto_id);
        $clave = $cuenta->darClaveTemporal($this->quien($request, $lista));

        return response()->json([
            'message' => 'Clave temporal creada: dásela al trabajador. Al entrar deberá crear una nueva.',
            'data' => [
                'cuenta' => $cuenta->fresh('enlace')->paraLista(),
                'numero_documento' => $cuenta->numero_documento,
                'nombre' => $cuenta->nombreCompleto(),
                'password_temporal' => $clave,
            ],
        ]);
    }

    /** El trabajador de la lista al que se le crea su link: que de verdad le falte. */
    private function faltaLink(Proyecto $lista, $id): Trabajador
    {
        $t = is_numeric($id) ? Trabajador::where('proyecto_id', $lista->id)->where('activo', true)->lockForUpdate()->find((int) $id) : null;
        $falta = $t ? EnlaceTrabajador::faltan($lista)->firstWhere('trabajador_id', $t->id)['falta'] ?? null : null;
        $error = match (true) {
            ! $t => 'Ese trabajador no está en la lista de este proyecto o está inactivo.',
            $falta === 'dni' => 'Ponle primero su DNI en «Trabajadores de obra».',
            $falta === null => "{$t->nombre_completo} ya tiene su cuenta o su registro por revisar.",
            $falta !== 'link' => "{$t->nombre_completo} ya tiene su link: cópialo y envíaselo.",
            default => null,
        };
        if ($error) {
            throw ValidationException::withMessages(['trabajador_id' => [$error]]);
        }

        return $t;
    }

    /** Lista (proyecto) de algo de la empresa del usuario, revisando que la pueda manejar. */
    private function listaDe(Request $request, int $empresaId, ?int $proyectoId): Proyecto
    {
        abort_unless($empresaId === $request->user()->empresa_id, 404);
        abort_unless($proyectoId, 422, 'Este registro no tiene proyecto.');

        return AccesoTrabajadores::lista($request->user(), $proyectoId, true);
    }

    private function nombreEnlace($nombre): ?string
    {
        $nombre = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string) $nombre)));
        if (mb_strlen($nombre) > 100) {
            throw ValidationException::withMessages(['nombre' => ['El nombre del link es muy largo (hasta 100).']]);
        }

        return $nombre ?: null;
    }

    /** Régimen del link: obligatorio (común o construcción civil). */
    private function regimen($v): string
    {
        if (! is_string($v) || ! isset(FichaTrabajador::REGIMENES[$v])) {
            throw ValidationException::withMessages(['regimen' => ['Elige el régimen de los trabajadores que entrarán con este link.']]);
        }

        return $v;
    }

    private function paraEnlace(EnlaceTrabajador $e): array
    {
        return [
            'id' => $e->id,
            'nombre' => $e->nombre,
            'url' => $e->url(),
            'activo' => $e->activo,
            'regimen' => $e->regimen,
            'regimen_texto' => $e->regimen ? FichaTrabajador::REGIMENES[$e->regimen] : null,
            'registros' => $e->cuentas_count ?? 0,
            'creado_nombre' => $e->creado_nombre,
            'created_at' => $e->created_at?->toIso8601String(),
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
