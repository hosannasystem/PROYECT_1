<?php

namespace App\Http\Controllers;

use App\Models\GrupoMaterial;
use App\Models\Material;
use App\Models\UnidadMedida;
use App\Services\ReglasMateriales;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Catálogo de materiales de la empresa (hoja «1.1 Crear catálogo»).
 * - Lo administran los empleados con el módulo Logística: guardar por lote
 *   (todo o nada) y eliminar mientras no se haya usado.
 * - El gerente (permiso materiales.ver) y los empleados con Administración
 *   solo lo ven.
 * Puede tener cientos de filas: la lista va por páginas, con buscador.
 * Cada uno solo ve y toca los de su empresa.
 */
class MaterialController extends Controller
{
    public function __construct(private ReglasMateriales $reglas) {}

    public const POR_PAGINA = 50;

    public const POR_PAGINA_MAXIMO = 200;

    /**
     * Lista por páginas, ordenada por código y subcódigo.
     * Filtros: `buscar` (código, subcódigo, descripciones o marca),
     * `grupo_material_id`, `estado` (activos | inactivos | todos).
     * Con `listas=1` añade las unidades, los grupos y las marcas ya usadas
     * (para los desplegables y sugerencias de la pantalla).
     */
    public function index(Request $request)
    {
        $empresaId = $this->empresaDelUsuario($request);

        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'grupo_material_id' => ['nullable', 'integer'],
            'estado' => ['nullable', 'in:activos,inactivos,todos'],
            'page' => ['nullable', 'integer', 'min:1'],
            'por_pagina' => ['nullable', 'integer', 'min:1', 'max:'.self::POR_PAGINA_MAXIMO],
            'listas' => ['nullable', 'boolean'],
        ]);

        $pagina = $this->consulta($empresaId, $filtros)
            ->paginate($filtros['por_pagina'] ?? self::POR_PAGINA)
            ->withQueryString();

        $respuesta = [
            'data' => collect($pagina->items())->map(fn ($m) => $this->paraLista($m)),
            'meta' => [
                'pagina' => $pagina->currentPage(),
                'por_pagina' => $pagina->perPage(),
                'total' => $pagina->total(),
                'ultima_pagina' => $pagina->lastPage(),
            ],
        ];

        if ($request->boolean('listas')) {
            $respuesta += $this->listas($empresaId);
        }

        return response()->json($respuesta);
    }

    /**
     * Guarda de una vez las filas nuevas (sin `id`) y las corregidas (con
     * `id`). Devuelve las filas guardadas, al día.
     */
    public function guardarLote(Request $request)
    {
        $empresaId = $this->empresaDelUsuario($request);

        $data = $request->validate([
            'filas' => ['required', 'array', 'min:1', 'max:'.self::POR_PAGINA_MAXIMO],
            'filas.*.id' => ['nullable', 'integer'],
            'filas.*.codigo' => ['required', 'string', 'max:20'],
            'filas.*.descripcion' => ['required', 'string', 'max:200'],
            'filas.*.subcodigo' => ['nullable', 'string', 'max:20'],
            'filas.*.descripcion_especifica' => ['nullable', 'string', 'max:200'],
            'filas.*.unidad_medida_id' => ['required', 'integer'],
            'filas.*.marca' => ['nullable', 'string', 'max:100'],
            'filas.*.grupo_material_id' => ['required', 'integer'],
            'filas.*.activo' => ['nullable', 'boolean'],
        ], [
            'filas.required' => 'Agrega al menos un ítem antes de guardar.',
            'filas.*.unidad_medida_id.required' => 'Elige la unidad de medida.',
            'filas.*.unidad_medida_id.integer' => 'Elige la unidad de medida.',
            'filas.*.grupo_material_id.required' => 'Elige el grupo de material.',
            'filas.*.grupo_material_id.integer' => 'Elige el grupo de material.',
        ], [
            'filas.*.codigo' => 'código',
            'filas.*.descripcion' => 'descripción principal',
            'filas.*.subcodigo' => 'subcódigo',
            'filas.*.descripcion_especifica' => 'descripción específica',
            'filas.*.marca' => 'marca',
            'filas.*.activo' => 'estado',
        ]);

        $filas = collect($data['filas'])->map(fn ($f) => ReglasMateriales::normalizar($f))->values();
        $existentes = $this->reglas->existentes($empresaId, $filas);
        if ($errores = $this->reglas->errores($empresaId, $filas, $existentes)) {
            throw ValidationException::withMessages(collect($errores)->mapWithKeys(fn ($m, $k) => ["filas.$k" => [$m]])->all());
        }
        $guardados = $this->reglas->guardar($empresaId, $filas, $existentes);

        $materiales = Material::with(['unidadMedida', 'grupoMaterial'])->whereIn('id', $guardados)->get()->keyBy('id');

        return response()->json(['data' => $guardados->map(fn ($id) => $this->paraLista($materiales->get($id)))->values()]);
    }

    /**
     * El catálogo en Excel (.xlsx), con los mismos filtros de la lista pero
     * sin páginas: todo lo que coincide. Mismas columnas que la hoja
     * «1.1 Crear catálogo», más el estado.
     */
    public function excel(Request $request)
    {
        $empresaId = $this->empresaDelUsuario($request);

        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'grupo_material_id' => ['nullable', 'integer'],
            'estado' => ['nullable', 'in:activos,inactivos,todos'],
        ]);

        $libro = new Spreadsheet;
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('Catálogo de materiales');

        $titulos = ['ITEM', 'CÓDIGO', 'DESCRIPCIÓN PRINCIPAL', 'SUBCÓDIGO', 'DESCRIPCIÓN ESPECÍFICA', 'UNIDAD DE MEDIDA', 'MARCA', 'GRUPO DE MATERIAL', 'ESTADO'];
        $hoja->fromArray($titulos, null, 'A1');
        $ultimaColumna = 'I';
        $hoja->getStyle("A1:{$ultimaColumna}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '002060']],
        ]);

        $fila = 2;
        $this->consulta($empresaId, $filtros)->chunk(500, function ($materiales) use ($hoja, &$fila) {
            foreach ($materiales as $m) {
                $hoja->fromArray([
                    $fila - 1,
                    $m->codigo,
                    $m->descripcion,
                    $m->subcodigo,
                    $m->descripcion_especifica,
                    $m->unidadMedida?->nombre,
                    $m->marca,
                    $m->grupoMaterial?->nombre,
                    $m->activo ? 'ACTIVO' : 'INACTIVO',
                ], null, "A{$fila}");
                // Códigos como texto: «001» no debe volverse 1.
                foreach (['B', 'D'] as $col) {
                    $hoja->getCell("{$col}{$fila}")->setValueExplicit((string) $hoja->getCell("{$col}{$fila}")->getValue(), DataType::TYPE_STRING);
                }
                $fila++;
            }
        });

        $hoja->getStyle('A1:'.$ultimaColumna.max(1, $fila - 1))->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        foreach (range('A', $ultimaColumna) as $col) {
            $hoja->getColumnDimension($col)->setAutoSize(true);
        }
        $hoja->freezePane('A2');

        return response()->streamDownload(function () use ($libro) {
            (new Xlsx($libro))->save('php://output');
        }, 'catalogo-materiales.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /** Borra un material que todavía no se ha usado. Si ya se usó, solo se puede desactivar. */
    public function eliminar(Request $request, int $id)
    {
        $empresaId = $this->empresaDelUsuario($request);
        $material = Material::where('empresa_id', $empresaId)->find($id);
        abort_if($material === null, 404, 'Este material no existe o no pertenece a tu empresa.');

        if ($material->enUso()) {
            throw ValidationException::withMessages(['material' => ['Este material ya se usó: no se puede eliminar. Pásalo a «Inactivo».']]);
        }

        $material->delete();

        return response()->json(['message' => 'Material eliminado.']);
    }

    // ---------- Lista ----------

    private function consulta(int $empresaId, array $filtros)
    {
        $consulta = Material::with(['unidadMedida', 'grupoMaterial'])->where('empresa_id', $empresaId);

        if ($texto = trim($filtros['buscar'] ?? '')) {
            // Se guarda en mayúsculas: se busca en mayúsculas (cada palabra debe aparecer).
            foreach (preg_split('/\s+/u', mb_strtoupper($texto)) as $palabra) {
                $como = '%'.addcslashes($palabra, '%_\\').'%';
                $consulta->where(fn ($q) => $q->where('codigo', 'like', $como)
                    ->orWhere('subcodigo', 'like', $como)
                    ->orWhere('descripcion', 'like', $como)
                    ->orWhere('descripcion_especifica', 'like', $como)
                    ->orWhere('marca', 'like', $como));
            }
        }
        if (! empty($filtros['grupo_material_id'])) {
            $consulta->where('grupo_material_id', $filtros['grupo_material_id']);
        }
        match ($filtros['estado'] ?? 'todos') {
            'activos' => $consulta->where('activo', true),
            'inactivos' => $consulta->where('activo', false),
            default => null,
        };

        return $consulta->orderBy('codigo')->orderByRaw('subcodigo NULLS FIRST')->orderBy('id');
    }

    private function paraLista(Material $m): array
    {
        return [
            'id' => $m->id,
            'codigo' => $m->codigo,
            'descripcion' => $m->descripcion,
            'subcodigo' => $m->subcodigo,
            'descripcion_especifica' => $m->descripcion_especifica,
            'unidad_medida_id' => $m->unidad_medida_id,
            'unidad_medida' => $m->unidadMedida?->only(['id', 'nombre', 'abreviatura', 'activo']),
            'marca' => $m->marca,
            'grupo_material_id' => $m->grupo_material_id,
            'grupo_material' => $m->grupoMaterial?->only(['id', 'nombre', 'activo']),
            'activo' => $m->activo,
        ];
    }

    /** Unidades y grupos (todos, con su estado) y las marcas ya usadas. */
    private function listas(int $empresaId): array
    {
        return [
            'unidades' => UnidadMedida::where('empresa_id', $empresaId)->orderBy('nombre')->get(['id', 'nombre', 'abreviatura', 'activo']),
            'grupos' => GrupoMaterial::where('empresa_id', $empresaId)->orderBy('nombre')->get(['id', 'nombre', 'activo']),
            'marcas' => Material::where('empresa_id', $empresaId)->whereNotNull('marca')->distinct()->orderBy('marca')->pluck('marca'),
        ];
    }

    private function empresaDelUsuario(Request $request): int
    {
        $empresaId = $request->user()->empresa_id;
        abort_if($empresaId === null, 403, 'Solo los usuarios de una empresa pueden ver el catálogo de materiales.');

        return $empresaId;
    }
}
