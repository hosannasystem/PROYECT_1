<?php

namespace App\Http\Controllers;

use App\Models\Proyecto;
use App\Services\ReporteListadoPdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Proyectos y adicionales de la empresa del usuario (permiso
 * proyectos.administrar). Cada uno solo ve y toca los de SU empresa.
 *
 * Las pantallas son tipo Excel: se agregan/corrigen varias filas y se
 * guardan juntas con `guardarLote` (todo o nada). No hay borrar.
 */
class ProyectoController extends Controller
{
    private const RELACIONES = ['distrito.provincia.departamento'];

    public function modalidades()
    {
        $lista = collect(Proyecto::MODALIDADES)
            ->map(fn ($texto, $valor) => ['valor' => $valor, 'texto' => $texto])
            ->values();

        return response()->json(['data' => $lista]);
    }

    public function estados()
    {
        $lista = collect(Proyecto::ESTADOS)
            ->map(fn ($texto, $valor) => ['valor' => $valor, 'texto' => $texto])
            ->values();

        return response()->json(['data' => $lista]);
    }

    /** Proyectos principales de la empresa, con cuántos adicionales tiene cada uno. */
    public function index(Request $request)
    {
        return response()->json(['data' => $this->lista($request, null)]);
    }

    /** Adicionales de un proyecto. */
    public function adicionales(Request $request, Proyecto $proyecto)
    {
        $this->verificarProyectoPrincipal($request, $proyecto);

        return response()->json(['data' => $this->lista($request, $proyecto->id)]);
    }

    /**
     * Guarda de una vez las filas nuevas (sin `id`) y las corregidas (con
     * `id`). Si `proyecto_padre_id` viene, todas son adicionales de ese
     * proyecto; si no, son proyectos principales. Devuelve la lista al día.
     */
    public function guardarLote(Request $request)
    {
        $empresaId = $this->empresaDelUsuario($request);
        $data = $this->validarLote($request);

        $padreId = $data['proyecto_padre_id'] ?? null;
        if ($padreId !== null) {
            $padre = Proyecto::visiblesPara($request->user())->find($padreId);
            if (! $padre || $padre->esAdicional()) {
                throw ValidationException::withMessages(['proyecto_padre_id' => ['El proyecto elegido no existe.']]);
            }
        }

        $filas = collect($data['filas'])->map(fn ($fila) => $this->normalizar($fila));
        $this->verificarFilas($request, $empresaId, $padreId, $filas);

        DB::transaction(function () use ($filas, $empresaId, $padreId) {
            foreach ($filas as $fila) {
                $proyecto = isset($fila['id']) ? Proyecto::findOrFail($fila['id']) : new Proyecto;
                $proyecto->fill($fila);
                $proyecto->empresa_id = $empresaId;
                $proyecto->proyecto_padre_id = $padreId;
                $proyecto->save();
            }
        });

        return response()->json(['data' => $this->lista($request, $padreId)]);
    }

    /** PDF de los proyectos de la empresa. */
    public function pdf(Request $request, ReporteListadoPdf $reporte)
    {
        $this->empresaDelUsuario($request);
        $empresa = $request->user()->empresa;

        return $reporte->generar(
            $empresa,
            'Proyectos',
            null,
            $this->columnasPdf(true),
            $this->filasPdf($this->lista($request, null), true),
            "proyectos {$empresa->razon_social}"
        );
    }

    /** PDF de los adicionales de un proyecto. */
    public function adicionalesPdf(Request $request, Proyecto $proyecto, ReporteListadoPdf $reporte)
    {
        $this->verificarProyectoPrincipal($request, $proyecto);
        $empresa = $request->user()->empresa;

        return $reporte->generar(
            $empresa,
            'Adicionales de proyecto',
            "Proyecto {$proyecto->codigo} — {$proyecto->nombre}",
            $this->columnasPdf(false),
            $this->filasPdf($this->lista($request, $proyecto->id), false),
            "adicionales {$proyecto->codigo}"
        );
    }

    private function columnasPdf(bool $esProyecto): array
    {
        $columnas = [
            ['titulo' => 'Ítem', 'ancho' => '3%'],
            ['titulo' => $esProyecto ? 'Nombre del proyecto' : 'Nombre del adicional', 'ancho' => '14%'],
            ['titulo' => 'Código', 'ancho' => '6%'],
            ['titulo' => 'N.º contrato / orden', 'ancho' => '7%'],
            ['titulo' => 'Modalidad', 'ancho' => '8%'],
            ['titulo' => 'Inicio', 'ancho' => '6%'],
            ['titulo' => 'Fin', 'ancho' => '6%'],
            ['titulo' => 'Estado', 'ancho' => '6%'],
            ['titulo' => 'Dirección', 'ancho' => '9%'],
            ['titulo' => 'Departamento', 'ancho' => '7%'],
            ['titulo' => 'Provincia', 'ancho' => '6%'],
            ['titulo' => 'Distrito', 'ancho' => '6%'],
            ['titulo' => 'Tipo de establecimiento', 'ancho' => '7%'],
            ['titulo' => 'Actividad económica', 'ancho' => $esProyecto ? '6%' : '9%'],
        ];
        if ($esProyecto) {
            $columnas[] = ['titulo' => 'Adicio-nales', 'ancho' => '3%'];
        }

        return $columnas;
    }

    private function filasPdf($proyectos, bool $esProyecto): array
    {
        return $proyectos->values()->map(function (Proyecto $p, int $i) use ($esProyecto) {
            $prov = $p->distrito?->provincia;
            $celdas = [
                $i + 1,
                $p->nombre,
                $p->codigo,
                $p->numero_contrato,
                $p->modalidad_texto,
                $p->fecha_inicio?->format('d/m/Y'),
                $p->fecha_fin?->format('d/m/Y'),
                $p->estado_texto,
                $p->direccion,
                $prov?->departamento?->nombre,
                $prov?->nombre,
                $p->distrito?->nombre,
                $p->tipo_establecimiento,
                $p->actividad_economica,
            ];
            if ($esProyecto) {
                $celdas[] = $p->adicionales_count;
            }

            return ['celdas' => $celdas];
        })->all();
    }

    private function lista(Request $request, ?int $padreId)
    {
        $query = Proyecto::visiblesPara($request->user())
            ->with(self::RELACIONES)
            ->where('proyecto_padre_id', $padreId)
            ->orderBy('id');

        if ($padreId === null) {
            $query->withCount('adicionales');
        }

        return $query->get();
    }

    private function empresaDelUsuario(Request $request): int
    {
        $empresaId = $request->user()->empresa_id;
        abort_if($empresaId === null, 403, 'Solo los usuarios de una empresa pueden registrar proyectos.');

        return $empresaId;
    }

    private function verificarProyectoPrincipal(Request $request, Proyecto $proyecto): void
    {
        abort_unless($proyecto->esVisiblePara($request->user()) && ! $proyecto->esAdicional(), 404);
    }

    private function validarLote(Request $request): array
    {
        return $request->validate([
            'proyecto_padre_id' => ['nullable', 'integer'],
            'filas' => ['required', 'array', 'min:1', 'max:200'],
            'filas.*.id' => ['nullable', 'integer'],
            'filas.*.nombre' => ['required', 'string', 'max:300'],
            'filas.*.codigo' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9._\/-]+$/', 'distinct:ignore_case'],
            'filas.*.numero_contrato' => ['nullable', 'string', 'max:100'],
            'filas.*.modalidad' => ['required', Rule::in(array_keys(Proyecto::MODALIDADES))],
            'filas.*.modalidad_otro' => ['nullable', 'required_if:filas.*.modalidad,otros', 'string', 'max:100'],
            'filas.*.estado' => ['nullable', Rule::in(array_keys(Proyecto::ESTADOS))],
            'filas.*.direccion' => ['nullable', 'string', 'max:200'],
            'filas.*.distrito_id' => ['nullable', 'string', 'size:6', 'exists:distritos,id'],
            'filas.*.tipo_establecimiento' => ['nullable', 'string', 'max:100'],
            'filas.*.actividad_economica' => ['nullable', 'string', 'max:150'],
            'filas.*.fecha_inicio' => ['nullable', 'date'],
            'filas.*.fecha_fin' => ['nullable', 'date'],
        ], [
            'filas.required' => 'Agrega al menos un ítem antes de guardar.',
            'filas.*.codigo.regex' => 'El código solo puede tener letras, números y los signos - _ . /',
            'filas.*.codigo.distinct' => 'Este código está repetido en la lista.',
            'filas.*.modalidad_otro.required_if' => 'Escribe cuál es la modalidad.',
        ], [
            'filas.*.nombre' => 'nombre',
            'filas.*.codigo' => 'código',
            'filas.*.numero_contrato' => 'número de contrato u orden',
            'filas.*.modalidad' => 'modalidad',
            'filas.*.modalidad_otro' => 'modalidad',
            'filas.*.estado' => 'estado',
            'filas.*.direccion' => 'dirección',
            'filas.*.distrito_id' => 'distrito',
            'filas.*.tipo_establecimiento' => 'tipo de establecimiento',
            'filas.*.actividad_economica' => 'actividad económica',
            'filas.*.fecha_inicio' => 'fecha de inicio',
            'filas.*.fecha_fin' => 'fecha de fin',
        ]);
    }

    /**
     * Código en mayúsculas y sin espacios; "otra modalidad" solo si eligió
     * Otros. Sin estado: no se toca (uno nuevo queda «En ejecución»; uno
     * corregido conserva el que tenía).
     */
    private function normalizar(array $fila): array
    {
        $fila['codigo'] = mb_strtoupper(trim($fila['codigo']));
        if ($fila['modalidad'] !== 'otros') {
            $fila['modalidad_otro'] = null;
        }
        if (empty($fila['estado'])) {
            unset($fila['estado']);
        }

        return $fila;
    }

    /**
     * Reglas que necesitan mirar la base de datos o comparar campos:
     * las filas corregidas deben ser de esta empresa y de este mismo
     * proyecto/adicional; el código no puede usarlo otro registro de la
     * empresa; la fecha de fin no puede ser anterior a la de inicio.
     */
    private function verificarFilas(Request $request, int $empresaId, ?int $padreId, $filas): void
    {
        $errores = [];
        $idsDelLote = $filas->pluck('id')->filter()->all();

        $existentes = Proyecto::visiblesPara($request->user())->whereIn('id', $idsDelLote)->get()->keyBy('id');

        $codigosOcupados = Proyecto::where('empresa_id', $empresaId)
            ->whereNotIn('id', $idsDelLote)
            ->pluck('codigo')
            ->map(fn ($c) => mb_strtoupper($c))
            ->all();

        foreach ($filas as $i => $fila) {
            if (isset($fila['id'])) {
                $actual = $existentes->get($fila['id']);
                if (! $actual || $actual->proyecto_padre_id !== $padreId) {
                    $errores["filas.$i.id"] = ['Este ítem no existe o no pertenece a esta lista.'];
                }
            }

            if (in_array($fila['codigo'], $codigosOcupados, true)) {
                $errores["filas.$i.codigo"] = ["El código {$fila['codigo']} ya lo usa otro proyecto o adicional de la empresa."];
            }

            if (! empty($fila['fecha_inicio']) && ! empty($fila['fecha_fin'])
                && strtotime($fila['fecha_fin']) < strtotime($fila['fecha_inicio'])) {
                $errores["filas.$i.fecha_fin"] = ['La fecha de fin no puede ser anterior a la de inicio.'];
            }
        }

        if ($errores) {
            throw ValidationException::withMessages($errores);
        }
    }
}
