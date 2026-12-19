<?php

namespace App\Http\Controllers;

use App\Models\Almacen;
use App\Models\Empleado;
use App\Models\InventarioFinal;
use App\Models\ResponsableAlmacen;
use App\Models\Proyecto;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Almacenes de la empresa del usuario (permiso almacenes.administrar):
 * de proyecto (obra), de sede central y de tránsito. Cada uno solo ve y
 * toca los de SU empresa.
 *
 * Pantallas tipo Excel: se agregan/corrigen varias filas de un tipo y se
 * guardan juntas con `guardarLote` (todo o nada). No hay borrar: un
 * almacén que ya no se usa se pasa a «Cerrado».
 *
 * Responsable (opcional, uno por almacén): un empleado ACTIVO cuya área
 * usa el módulo Almacén, del personal de ese proyecto/adicional (almacén
 * de obra) o corporativo (sede central y tránsito).
 *
 * Historial de responsables (inventario final, paso 7 de Almacén): al
 * cambiar o quitar al responsable, o al cerrar un almacén que tenía uno, el
 * gerente escribe el motivo (RENUNCIA…). Si el almacén tiene un inventario
 * final en revisión no se puede cambiar; uno en borrador se anula.
 */
class AlmacenController extends Controller
{
    private const RELACIONES = [
        'distrito.provincia.departamento',
        'responsable:id,nombre_completo,dni,activo,proyecto_id,area_id,cuenta_empleado_id',
        'responsable.area:id,nombre,modulos',
        'proyecto:id,codigo,nombre,estado,proyecto_padre_id',
        'proyecto.padre:id,codigo,nombre',
    ];

    /** Las de obra traen además su proyecto. */
    private const RELACIONES_SIN_PROYECTO = [
        'distrito.provincia.departamento',
        'responsable:id,nombre_completo,dni,activo,proyecto_id,area_id,cuenta_empleado_id',
        'responsable.area:id,nombre,modulos',
    ];

    public function estados()
    {
        $lista = collect(Almacen::ESTADOS)
            ->map(fn ($texto, $valor) => ['valor' => $valor, 'texto' => $texto])
            ->values();

        return response()->json(['data' => $lista]);
    }

    /**
     * Proyectos y adicionales que se pueden asignar a un almacén de obra:
     * todos los de la empresa, cada proyecto seguido de sus adicionales.
     */
    public function proyectos(Request $request)
    {
        $this->empresaDelUsuario($request);

        $principales = Proyecto::visiblesPara($request->user())
            ->whereNull('proyecto_padre_id')
            ->with(['adicionales' => fn ($q) => $q->orderBy('id')])
            ->orderBy('id')
            ->get();

        $lista = [];
        foreach ($principales as $p) {
            $lista[] = $this->opcionProyecto($p, null);
            foreach ($p->adicionales as $a) {
                $lista[] = $this->opcionProyecto($a, $p);
            }
        }

        return response()->json(['data' => $lista]);
    }

    /**
     * Quiénes pueden ser responsables en almacenes de un tipo: empleados
     * activos cuya área usa el módulo Almacén. De obra: personal de
     * proyectos (cada fila elige entre los de SU proyecto, por
     * `proyecto_id`); sede central y tránsito: personal corporativo.
     */
    public function responsables(Request $request)
    {
        $empresaId = $this->empresaDelUsuario($request);
        $tipo = $this->validarTipo($request);

        $lista = $this->candidatos($empresaId, $tipo)
            ->map(fn (Empleado $e) => [
                'id' => $e->id,
                'nombre_completo' => $e->nombre_completo,
                'dni' => $e->dni,
                'proyecto_id' => $e->proyecto_id,
                'area' => $e->area?->nombre,
                'tiene_acceso' => $e->cuenta_empleado_id !== null,
            ])
            ->values();

        return response()->json(['data' => $lista]);
    }

    /** Almacenes de un tipo (?tipo=proyecto|sede_central|transito). */
    public function index(Request $request)
    {
        $tipo = $this->validarTipo($request);

        return response()->json(['data' => $this->lista($request, $tipo)]);
    }

    /** Historial de responsables de un almacén (del más antiguo al actual). */
    public function historialResponsables(Request $request, Almacen $almacen)
    {
        abort_unless($almacen->esVisiblePara($request->user()), 404);

        return response()->json(['data' => $almacen->responsables()->get()->map(fn (ResponsableAlmacen $r) => [
            'id' => $r->id,
            'empleado_nombre' => $r->empleado_nombre,
            'fecha_inicio' => $r->fecha_inicio?->toDateString(),
            'fecha_fin' => $r->fecha_fin?->toDateString(),
            'motivo' => $r->motivo,
        ])->values()]);
    }

    /**
     * Guarda de una vez las filas nuevas (sin `id`) y las corregidas (con
     * `id`), todas del `tipo` indicado. Devuelve la lista al día.
     */
    public function guardarLote(Request $request)
    {
        $empresaId = $this->empresaDelUsuario($request);
        $tipo = $this->validarTipo($request);
        $data = $this->validarLote($request, $tipo);

        $filas = collect($data['filas'])->map(fn ($fila) => $this->normalizar($fila, $tipo));
        $this->verificarFilas($request, $empresaId, $tipo, $filas);

        DB::transaction(function () use ($filas, $empresaId, $tipo, $request) {
            foreach ($filas as $fila) {
                $almacen = isset($fila['id']) ? Almacen::whereKey($fila['id'])->lockForUpdate()->firstOrFail() : new Almacen;
                $motivo = $fila['motivo_responsable'] ?? null;
                unset($fila['motivo_responsable']);
                $almacen->fill($fila);
                $almacen->empresa_id = $empresaId;
                $almacen->tipo = $tipo;
                $almacen->proyecto_id = $fila['proyecto_id'];
                // Sin la clave `responsable_id` en la fila: se conserva el que tenía.
                if (array_key_exists('responsable_id', $fila)) {
                    $almacen->responsable_id = $fila['responsable_id'];
                }
                // Correo al que el logístico manda las guías (Bloque F); sin la clave, se conserva.
                if (array_key_exists('correo_guias', $fila)) {
                    $almacen->correo_guias = $fila['correo_guias'];
                }
                if ($almacen->exists && $this->dejaResponsable($almacen->getOriginal('responsable_id'), $almacen->getOriginal('estado'), $almacen->responsable_id, $almacen->estado)) {
                    $this->anularInventarioEnBorrador($almacen, $request);
                    $almacen->motivoResponsable = $motivo;
                }
                $almacen->save();
            }
        });

        return response()->json(['data' => $this->lista($request, $tipo)]);
    }

    private function opcionProyecto(Proyecto $p, ?Proyecto $padre): array
    {
        return [
            'id' => $p->id,
            'codigo' => $p->codigo,
            'nombre' => $p->nombre,
            'estado' => $p->estado,
            'estado_texto' => $p->estado_texto,
            'es_adicional' => $padre !== null,
            'padre_codigo' => $padre?->codigo,
        ];
    }

    private function lista(Request $request, string $tipo)
    {
        return Almacen::visiblesPara($request->user())
            ->with($tipo === 'proyecto' ? self::RELACIONES : self::RELACIONES_SIN_PROYECTO)
            ->where('tipo', $tipo)
            ->orderBy('id')
            ->get();
    }

    private function empresaDelUsuario(Request $request): int
    {
        $empresaId = $request->user()->empresa_id;
        abort_if($empresaId === null, 403, 'Solo los usuarios de una empresa pueden registrar almacenes.');

        return $empresaId;
    }

    private function validarTipo(Request $request): string
    {
        $request->validate(
            ['tipo' => ['required', Rule::in(array_keys(Almacen::TIPOS))]],
            ['tipo.in' => 'El tipo de almacén no es válido.']
        );

        return $request->input('tipo');
    }

    private function validarLote(Request $request, string $tipo): array
    {
        $proyecto = $tipo === 'proyecto'
            ? ['required', 'integer']
            : ['prohibited'];

        return $request->validate([
            'filas' => ['required', 'array', 'min:1', 'max:200'],
            'filas.*.id' => ['nullable', 'integer'],
            'filas.*.proyecto_id' => $proyecto,
            'filas.*.responsable_id' => ['nullable', 'integer'],
            'filas.*.motivo_responsable' => ['nullable', 'string', 'max:200'],
            'filas.*.correo_guias' => ['nullable', 'string', 'max:150', 'email'],
            'filas.*.nombre' => ['required', 'string', 'max:200'],
            'filas.*.codigo' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9._\/-]+$/', 'distinct:ignore_case'],
            'filas.*.direccion' => ['nullable', 'string', 'max:200'],
            'filas.*.distrito_id' => ['nullable', 'string', 'size:6', 'exists:distritos,id'],
            'filas.*.referencia' => ['nullable', 'string', 'max:200'],
            'filas.*.codigo_establecimiento' => ['nullable', 'string', 'max:30'],
            'filas.*.tipo_establecimiento' => ['nullable', 'string', 'max:100'],
            'filas.*.actividad_economica' => ['nullable', 'string', 'max:150'],
            'filas.*.estado' => ['nullable', Rule::in(array_keys(Almacen::ESTADOS))],
        ], [
            'filas.required' => 'Agrega al menos un ítem antes de guardar.',
            'filas.*.proyecto_id.required' => 'Elige el proyecto del almacén.',
            'filas.*.proyecto_id.prohibited' => 'Este almacén no corresponde a ningún proyecto.',
            'filas.*.codigo.regex' => 'El código solo puede tener letras, números y los signos - _ . /',
            'filas.*.codigo.distinct' => 'Este código está repetido en la lista.',
        ], [
            'filas.*.proyecto_id' => 'proyecto',
            'filas.*.responsable_id' => 'responsable',
            'filas.*.motivo_responsable' => 'motivo del cambio',
            'filas.*.correo_guias' => 'correo de guías',
            'filas.*.nombre' => 'nombre del almacén',
            'filas.*.codigo' => 'código de almacén',
            'filas.*.direccion' => 'ubicación',
            'filas.*.distrito_id' => 'distrito',
            'filas.*.referencia' => 'referencia',
            'filas.*.codigo_establecimiento' => 'código',
            'filas.*.tipo_establecimiento' => 'tipo de establecimiento',
            'filas.*.actividad_economica' => 'actividad económica',
            'filas.*.estado' => 'estado',
        ]);
    }

    /**
     * Código del almacén en mayúsculas y sin espacios. Proyecto solo en
     * los de obra. Sin estado: no se toca (uno nuevo queda «Activo»; uno
     * corregido conserva el que tenía).
     */
    private function normalizar(array $fila, string $tipo): array
    {
        $fila['codigo'] = mb_strtoupper(trim($fila['codigo']));
        $fila['proyecto_id'] = $tipo === 'proyecto' ? (int) $fila['proyecto_id'] : null;
        if (array_key_exists('responsable_id', $fila)) {
            $fila['responsable_id'] = empty($fila['responsable_id']) ? null : (int) $fila['responsable_id'];
        }
        if (array_key_exists('correo_guias', $fila)) {
            $correo = mb_strtolower(trim((string) $fila['correo_guias']));
            $fila['correo_guias'] = $correo === '' ? null : $correo;
        }
        if (empty($fila['estado'])) {
            unset($fila['estado']);
        }
        $motivo = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string) ($fila['motivo_responsable'] ?? ''))));
        $fila['motivo_responsable'] = $motivo === '' ? null : $motivo;

        return $fila;
    }

    /**
     * Reglas que necesitan mirar la base de datos: las filas corregidas
     * deben ser de esta empresa y de este mismo tipo; el proyecto debe
     * ser de la empresa; el código no puede usarlo otro almacén de la
     * empresa (de cualquier tipo).
     */
    private function verificarFilas(Request $request, int $empresaId, string $tipo, $filas): void
    {
        $errores = [];
        $idsDelLote = $filas->pluck('id')->filter()->all();

        $existentes = Almacen::visiblesPara($request->user())->whereIn('id', $idsDelLote)->get()->keyBy('id');

        $proyectosValidos = Proyecto::where('empresa_id', $empresaId)
            ->whereIn('id', $filas->pluck('proyecto_id')->filter()->all())
            ->pluck('id')
            ->all();

        // Responsables elegidos: cualquiera de la empresa (se revisa cada regla abajo).
        $responsables = Empleado::with('area:id,modulos')
            ->where('empresa_id', $empresaId)
            ->whereIn('id', [
                ...$filas->pluck('responsable_id')->filter()->all(),
                ...Almacen::whereIn('id', $idsDelLote)->pluck('responsable_id')->filter()->all(),
            ])
            ->get()
            ->keyBy('id');

        $codigosOcupados = Almacen::where('empresa_id', $empresaId)
            ->whereNotIn('id', $idsDelLote)
            ->pluck('codigo')
            ->map(fn ($c) => mb_strtoupper($c))
            ->all();

        foreach ($filas as $i => $fila) {
            if (isset($fila['id'])) {
                $actual = $existentes->get($fila['id']);
                if (! $actual || $actual->tipo !== $tipo) {
                    $errores["filas.$i.id"] = ['Este ítem no existe o no pertenece a esta lista.'];
                }
            }

            if ($tipo === 'proyecto' && ! in_array($fila['proyecto_id'], $proyectosValidos, true)) {
                $errores["filas.$i.proyecto_id"] = ['El proyecto elegido no existe.'];
            }

            $actual = isset($fila['id']) ? $existentes->get($fila['id']) : null;
            // El que queda a cargo: el enviado o, si no se envió, el que ya tenía.
            $responsableId = array_key_exists('responsable_id', $fila) ? $fila['responsable_id'] : $actual?->responsable_id;
            if ($responsableId !== null) {
                $sinCambio = $actual && $actual->responsable_id === $responsableId
                    && $actual->proyecto_id === $fila['proyecto_id'];
                $motivo = Almacen::motivoResponsableInvalido($responsables->get($responsableId), $tipo, $fila['proyecto_id']);
                // Si ya estaba así guardado (p. ej. luego pasó a Inactivo), se
                // puede corregir el resto de la fila sin tocar al responsable.
                if ($motivo && ! $sinCambio) {
                    $errores["filas.$i.responsable_id"] = [$motivo];
                }
            }

            // El responsable que tenía deja el almacén (cambio, quitado o cierre): motivo obligatorio
            // y no se puede si hay un inventario final en revisión.
            if ($actual && $this->dejaResponsable($actual->responsable_id, $actual->estado,
                array_key_exists('responsable_id', $fila) ? $fila['responsable_id'] : $actual->responsable_id, $fila['estado'] ?? $actual->estado)) {
                if (InventarioFinal::bloquea($actual->id)) {
                    $errores["filas.$i.responsable_id"] = ['El almacén tiene un inventario final en revisión: espera a que se reciba o se devuelva.'];
                } elseif ($fila['motivo_responsable'] === null) {
                    $errores["filas.$i.motivo_responsable"] = ['Escribe el motivo del cambio (por ejemplo, RENUNCIA).'];
                }
            }

            if (in_array($fila['codigo'], $codigosOcupados, true)) {
                $errores["filas.$i.codigo"] = ["El código {$fila['codigo']} ya lo usa otro almacén de la empresa."];
            }
        }

        if ($errores) {
            throw ValidationException::withMessages($errores);
        }
    }

    /** ¿El responsable que tenía deja el almacén? (lo cambian, lo quitan o se cierra el almacén). */
    private function dejaResponsable(?int $antes, ?string $estadoAntes, ?int $despues, ?string $estadoDespues): bool
    {
        if ($antes === null || $estadoAntes === 'cerrado') {
            return false;
        }

        return $despues !== $antes || $estadoDespues === 'cerrado';
    }

    /** Un inventario final en borrador u observado ya no sirve si cambia el responsable: se anula. */
    private function anularInventarioEnBorrador(Almacen $almacen, Request $request): void
    {
        $inv = InventarioFinal::where('almacen_id', $almacen->id)->whereIn('estado', InventarioFinal::EDITABLES)->first();
        $inv?->anularPorGerente($request->user());
    }

    /** Empleados que pueden estar a cargo de almacenes de un tipo. */
    private function candidatos(int $empresaId, string $tipo)
    {
        return Empleado::with('area:id,nombre,modulos')
            ->where('empresa_id', $empresaId)
            ->where('activo', true)
            ->whereNull('user_id') // el gerente no
            ->when($tipo === 'proyecto', fn ($q) => $q->whereNotNull('proyecto_id'), fn ($q) => $q->whereNull('proyecto_id'))
            ->whereHas('area', fn ($q) => $q->whereJsonContains('modulos', 'almacen'))
            ->orderBy('nombre_completo')
            // Desempate fijo: la misma persona en varios proyectos sale siempre igual.
            ->orderBy('proyecto_id')
            ->orderBy('id')
            ->get();
    }
}
