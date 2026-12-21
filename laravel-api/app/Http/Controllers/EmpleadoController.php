<?php

namespace App\Http\Controllers;

use App\Models\Area;
use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\Proyecto;
use App\Models\User;
use App\Services\ReporteListadoPdf;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Empleados de la empresa del usuario (permiso empleados.administrar):
 * - corporativos (oficina central): sin proyecto_id;
 * - de un proyecto o adicional: con proyecto_id.
 * Pantallas tipo Excel: se guardan por lote (todo o nada). No hay
 * borrar: quien sale queda Inactivo y guarda su historia.
 *
 * El gerente aparece en corporativo como «Gerente general»: su fila se
 * crea marcándola `es_gerente` (queda unida a su usuario).
 */
class EmpleadoController extends Controller
{
    private const RELACIONES = ['area:id,nombre,tipo,activo,del_sistema', 'cuenta:id,email,debe_cambiar_password'];

    /** ?proyecto=ID → empleados de ese proyecto/adicional; sin él → corporativos. */
    public function index(Request $request)
    {
        $empresaId = $this->empresaDelUsuario($request);
        $proyectoId = $this->proyectoElegido($request, $request->query('proyecto'));

        $respuesta = ['data' => $this->lista($empresaId, $proyectoId)];

        if ($proyectoId === null) {
            $gerente = $this->gerenteDeLaEmpresa($empresaId);
            $respuesta['gerente'] = $gerente ? [
                'nombre' => $gerente->name,
                'email' => $gerente->email,
                'registrado' => Empleado::where('user_id', $gerente->id)->exists(),
            ] : null;
        }

        return response()->json($respuesta);
    }

    /** PDF del personal: corporativo (sin ?proyecto) o de un proyecto/adicional. */
    public function pdf(Request $request, ReporteListadoPdf $reporte)
    {
        $empresaId = $this->empresaDelUsuario($request);
        $proyectoId = $this->proyectoElegido($request, $request->query('proyecto'));
        $empresa = $request->user()->empresa;
        $proyecto = $proyectoId ? Proyecto::with('padre:id,codigo')->find($proyectoId) : null;

        if (! $proyecto) {
            [$titulo, $subtitulo, $archivo] = ['Empleados corporativos', 'Oficina central', "empleados corporativos {$empresa->razon_social}"];
        } else {
            $titulo = $proyecto->esAdicional() ? 'Empleados del adicional' : 'Empleados del proyecto';
            $subtitulo = "{$proyecto->codigo} — {$proyecto->nombre}".($proyecto->esAdicional() ? " (adicional de {$proyecto->padre->codigo})" : '');
            $archivo = "empleados {$proyecto->codigo}";
        }

        $columnas = [
            ['titulo' => 'Ítem', 'ancho' => '4%'],
            ['titulo' => 'Área', 'ancho' => '13%'],
            ['titulo' => 'Código', 'ancho' => '7%'],
            ['titulo' => 'Nombres y apellidos', 'ancho' => '18%'],
            ['titulo' => 'DNI', 'ancho' => '7%'],
            ['titulo' => 'Profesión', 'ancho' => '12%'],
            ['titulo' => 'Fecha de ingreso', 'ancho' => '7%'],
            ['titulo' => 'Fecha de salida', 'ancho' => '7%'],
            ['titulo' => 'Estado', 'ancho' => '6%'],
            ['titulo' => 'Correo', 'ancho' => '19%'],
        ];

        $filas = $this->lista($empresaId, $proyectoId)->values()->map(fn (Empleado $e, int $i) => [
            'atenuada' => ! $e->activo,
            'celdas' => [
                $i + 1,
                $e->area?->nombre,
                $e->codigo,
                $e->nombre_completo,
                $e->dni,
                $e->profesion,
                $e->fecha_ingreso?->format('d/m/Y'),
                $e->fecha_salida?->format('d/m/Y'),
                $e->activo ? 'Activo' : 'Inactivo',
                $e->email,
            ],
        ])->all();

        return $reporte->generar($empresa, $titulo, $subtitulo, $columnas, $filas, $archivo);
    }

    /**
     * Lugares donde se puede cargar personal: los proyectos de la empresa,
     * cada uno con sus adicionales. Va aparte de /staff/proyectos para que
     * baste el permiso de empleados.
     */
    public function lugares(Request $request)
    {
        $this->empresaDelUsuario($request);

        $proyectos = Proyecto::visiblesPara($request->user())
            ->whereNull('proyecto_padre_id')
            ->with(['adicionales' => fn ($q) => $q->select('id', 'proyecto_padre_id', 'codigo', 'nombre', 'estado')->orderBy('id')])
            ->withCount(['empleados' => fn ($q) => $q->where('activo', true)])
            ->orderBy('id')
            ->get(['id', 'codigo', 'nombre', 'estado']);

        // Cantidad de activos de cada adicional (una sola consulta).
        $activosPorAdicional = Empleado::where('activo', true)
            ->whereIn('proyecto_id', $proyectos->flatMap->adicionales->pluck('id'))
            ->selectRaw('proyecto_id, count(*) as total')
            ->groupBy('proyecto_id')
            ->pluck('total', 'proyecto_id');

        $proyectos->each(fn ($p) => $p->adicionales->each(
            fn ($a) => $a->setAttribute('empleados_count', (int) ($activosPorAdicional[$a->id] ?? 0))
        ));

        return response()->json(['data' => $proyectos]);
    }

    /**
     * Guarda de una vez las filas nuevas (sin `id`) y las corregidas (con
     * `id`) de un lugar: corporativo (`proyecto_id` vacío) o un proyecto.
     */
    public function guardarLote(Request $request)
    {
        $empresaId = $this->empresaDelUsuario($request);
        $data = $this->validarLote($request);
        $proyectoId = $this->proyectoElegido($request, $data['proyecto_id'] ?? null);

        $filas = collect($data['filas'])->map(fn ($f) => $this->normalizar($f));
        $existentes = $this->verificarFilas($empresaId, $proyectoId, $filas);

        try {
            DB::transaction(function () use ($filas, $existentes, $empresaId, $proyectoId) {
                // Primero las ya guardadas que se desactivan: así un DNI
                // que sale y vuelve a entrar en el mismo lote no choca
                // consigo mismo. El resto, en el orden en que se cargó
                // (las nuevas reciben su número de ítem en ese orden).
                $ordenadas = $filas->sortBy(fn ($f) => isset($f['id']) && ! $f['activo'] ? 0 : 1);

                foreach ($ordenadas as $fila) {
                    $empleado = isset($fila['id']) ? $existentes->get($fila['id']) : new Empleado;
                    $empleado->fill(collect($fila)->except(['id', 'es_gerente'])->all());
                    $empleado->empresa_id = $empresaId;
                    $empleado->proyecto_id = $proyectoId;
                    if (! empty($fila['es_gerente'])) {
                        $empleado->user_id = $this->gerenteDeLaEmpresa($empresaId)->id;
                    }
                    $empleado->save();
                    // Si ya entra al sistema por otro lugar, este se une solo.
                    CuentaEmpleado::unirSiYaTieneCuenta($empleado);
                }
            });
        } catch (QueryException $e) {
            // Choque de último momento con otro guardado simultáneo.
            if (str_contains($e->getMessage(), 'empleados_activo_')) {
                throw ValidationException::withMessages(['filas' => ['Un DNI quedó repetido entre los empleados activos. Vuelve a cargar la lista e inténtalo de nuevo.']]);
            }
            throw $e;
        }

        return response()->json(['data' => $this->lista($empresaId, $proyectoId)]);
    }

    private function lista(int $empresaId, ?int $proyectoId): Collection
    {
        return Empleado::with(self::RELACIONES)
            ->where('empresa_id', $empresaId)
            ->where('proyecto_id', $proyectoId)
            ->orderByRaw('user_id IS NULL') // el gerente primero
            ->orderBy('id')
            ->get();
    }

    private function empresaDelUsuario(Request $request): int
    {
        $empresaId = $request->user()->empresa_id;
        abort_if($empresaId === null, 403, 'Solo los usuarios de una empresa pueden registrar empleados.');

        return $empresaId;
    }

    /** null = corporativo. Un proyecto de otra empresa se trata como inexistente. */
    private function proyectoElegido(Request $request, $proyectoId): ?int
    {
        if ($proyectoId === null || $proyectoId === '') {
            return null;
        }
        $proyecto = Proyecto::visiblesPara($request->user())->find((int) $proyectoId);
        if (! $proyecto) {
            throw ValidationException::withMessages(['proyecto_id' => ['El proyecto elegido no existe.']]);
        }

        return $proyecto->id;
    }

    private function gerenteDeLaEmpresa(int $empresaId): ?User
    {
        return User::where('empresa_id', $empresaId)->role(User::ROL_GERENTE)->first();
    }

    private function validarLote(Request $request): array
    {
        return $request->validate([
            'proyecto_id' => ['nullable', 'integer'],
            'filas' => ['required', 'array', 'min:1', 'max:300'],
            'filas.*.id' => ['nullable', 'integer'],
            'filas.*.es_gerente' => ['sometimes', 'boolean'],
            'filas.*.area_id' => ['required', 'integer'],
            // DNI: 8 dígitos. Carné de extranjería u otro: 9 a 12 letras/números.
            'filas.*.dni' => ['required', 'string', 'regex:/^(\d{8}|[A-Za-z0-9]{9,12})$/'],
            'filas.*.nombre_completo' => ['required', 'string', 'max:200'],
            'filas.*.profesion' => ['nullable', 'string', 'max:150'],
            'filas.*.fecha_ingreso' => ['required', 'date'],
            'filas.*.fecha_salida' => ['nullable', 'date'],
            'filas.*.activo' => ['required', 'boolean'],
            // DIGITADOR: solo guarda requerimientos y vales; los envía el jefe de su área.
            'filas.*.digitador' => ['sometimes', 'boolean'],
            'filas.*.email' => ['nullable', 'email', 'max:150'],
        ], [
            'filas.required' => 'Agrega al menos un ítem antes de guardar.',
            'filas.*.dni.regex' => 'El DNI debe tener 8 dígitos (o de 9 a 12 letras y números si es carné de extranjería).',
        ], [
            'filas.*.area_id' => 'área',
            'filas.*.dni' => 'DNI',
            'filas.*.nombre_completo' => 'nombres y apellidos',
            'filas.*.profesion' => 'profesión',
            'filas.*.fecha_ingreso' => 'fecha de ingreso',
            'filas.*.fecha_salida' => 'fecha de salida',
            'filas.*.activo' => 'estado',
            'filas.*.email' => 'correo',
        ]);
    }

    private function normalizar(array $fila): array
    {
        $fila['dni'] = mb_strtoupper(trim($fila['dni']));
        $fila['nombre_completo'] = preg_replace('/\s+/u', ' ', trim($fila['nombre_completo']));
        if (! empty($fila['email'])) {
            $fila['email'] = mb_strtolower(trim($fila['email']));
        }

        return $fila;
    }

    /**
     * Reglas que miran la base de datos o comparan campos. Devuelve los
     * empleados ya guardados que se van a corregir, por id.
     */
    private function verificarFilas(int $empresaId, ?int $proyectoId, Collection $filas): Collection
    {
        $errores = [];
        $tipoArea = $proyectoId === null ? Area::TIPO_CORPORATIVO : Area::TIPO_PROYECTO;
        $areas = Area::where('empresa_id', $empresaId)->get()->keyBy('id');
        $idsDelLote = $filas->pluck('id')->filter()->all();
        $existentes = Empleado::where('empresa_id', $empresaId)->whereIn('id', $idsDelLote)->get()->keyBy('id');
        $gerente = $this->gerenteDeLaEmpresa($empresaId);

        // DNIs ya activos en este mismo lugar, sin contar las filas del lote.
        $dnisActivos = Empleado::where('empresa_id', $empresaId)
            ->where('proyecto_id', $proyectoId)
            ->where('activo', true)
            ->whereNotIn('id', $idsDelLote)
            ->pluck('dni')
            ->all();
        $dnisActivosEnLote = [];

        foreach ($filas as $i => $fila) {
            $actual = isset($fila['id']) ? $existentes->get($fila['id']) : null;
            $esGerente = ($actual && $actual->user_id !== null) || ! empty($fila['es_gerente']);

            if (isset($fila['id']) && (! $actual || $actual->proyecto_id !== $proyectoId)) {
                $errores["filas.$i.id"] = ['Este ítem no existe o no pertenece a esta lista.'];

                continue;
            }

            // Área: de esta empresa, de la lista que corresponde, y activa
            // (salvo que la fila ya la tuviera).
            $area = $areas->get($fila['area_id']);
            if (! $area || $area->tipo !== $tipoArea) {
                $errores["filas.$i.area_id"] = [$proyectoId === null ? 'Elige un área corporativa.' : 'Elige un área de proyecto.'];
            } elseif (! $area->activo && (! $actual || $actual->area_id !== $area->id)) {
                $errores["filas.$i.area_id"] = ["El área «{$area->nombre}» está desactivada."];
            } elseif ($area->del_sistema !== $esGerente) {
                $errores["filas.$i.area_id"] = [$esGerente
                    ? 'El gerente va siempre en el área «'.Area::GERENTE_GENERAL.'».'
                    : 'El área «'.Area::GERENTE_GENERAL.'» es solo para el gerente de la empresa.'];
            }

            // Fila del gerente: solo en corporativo, una sola, y siempre activa.
            if (! empty($fila['es_gerente']) && ! $actual) {
                if ($proyectoId !== null || ! $gerente || Empleado::where('user_id', $gerente->id)->exists()) {
                    $errores["filas.$i.es_gerente"] = ['El gerente ya está registrado o no corresponde a esta lista.'];
                }
            }
            // Con acceso al sistema, el correo es su usuario: no se cambia aquí.
            if ($actual && $actual->cuenta_empleado_id !== null && ($fila['email'] ?? null) !== $actual->email) {
                $errores["filas.$i.email"] = ['Este empleado entra al sistema con este correo. Para cambiarlo, primero quítale el acceso.'];
            }

            if ($esGerente && ! $fila['activo']) {
                $errores["filas.$i.activo"] = ['El gerente no se puede marcar como inactivo.'];
            }
            if ($esGerente && ! empty($fila['digitador'])) {
                $errores["filas.$i.digitador"] = ['El gerente no puede ser digitador.'];
            }

            if ($fila['activo']) {
                if (in_array($fila['dni'], $dnisActivos, true)) {
                    $errores["filas.$i.dni"] = ["Ya hay un empleado activo con el DNI {$fila['dni']} en esta lista."];
                } elseif (in_array($fila['dni'], $dnisActivosEnLote, true)) {
                    $errores["filas.$i.dni"] = ['Este DNI está repetido entre los activos de la lista.'];
                }
                $dnisActivosEnLote[] = $fila['dni'];
            }

            if (! empty($fila['fecha_salida']) && strtotime($fila['fecha_salida']) < strtotime($fila['fecha_ingreso'])) {
                $errores["filas.$i.fecha_salida"] = ['La fecha de salida no puede ser anterior a la de ingreso.'];
            }
        }

        if ($errores) {
            throw ValidationException::withMessages($errores);
        }

        return $existentes;
    }
}
