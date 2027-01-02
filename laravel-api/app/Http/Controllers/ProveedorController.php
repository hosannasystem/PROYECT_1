<?php

namespace App\Http\Controllers;

use App\Models\Proveedor;
use App\Models\RubroProveedor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * «Relación de proveedores» y sus cuentas bancarias (pasos 4 y 7 de
 * Logística). Los datos los llena cada proveedor con el link.
 * - Logística: ve, descarga en Excel y cambia el estado (aprobar, pasar a
 *   inactivo, volver a pendiente).
 * - El gerente (permiso proveedores.ver) y los empleados con
 *   Administración: solo ven y descargan en Excel.
 * Cada uno solo ve los de su empresa.
 */
class ProveedorController extends Controller
{
    public const POR_PAGINA = 50;

    public const POR_PAGINA_MAXIMO = 200;

    /**
     * Lista por páginas, ordenada por razón social, con sus cuentas bancarias.
     * Filtros: `buscar` (código PRO001, RUC, razón social, correo, celular, actividad),
     * `estado` (pendiente | aprobado | inactivo | todos).
     * Trae también cuántos hay pendientes de aprobación.
     */
    public function index(Request $request)
    {
        $empresaId = $this->empresaDelUsuario($request);
        $filtros = $this->filtros($request, true);

        $pagina = $this->consulta($empresaId, $filtros)
            ->with(['cuentasBancarias.moneda:id,codigo,nombre,simbolo', 'rubros'])
            ->paginate($filtros['por_pagina'] ?? self::POR_PAGINA)
            ->withQueryString();

        return response()->json([
            'data' => collect($pagina->items())->map(fn ($p) => $this->paraLista($p)),
            'meta' => [
                'pagina' => $pagina->currentPage(),
                'por_pagina' => $pagina->perPage(),
                'total' => $pagina->total(),
                'ultima_pagina' => $pagina->lastPage(),
                'pendientes' => Proveedor::where('empresa_id', $empresaId)->where('estado', Proveedor::ESTADO_PENDIENTE)->count(),
            ],
            'rubros' => RubroProveedor::activos($empresaId),
        ]);
    }

    /**
     * Aprobar, pasar a inactivo o volver a pendiente. Al pasarlo a inactivo
     * se cierran sus sesiones abiertas.
     */
    public function cambiarEstado(Request $request, int $id)
    {
        $empresaId = $this->empresaDelUsuario($request);
        $proveedor = Proveedor::where('empresa_id', $empresaId)->find($id);
        abort_if($proveedor === null, 404, 'Este proveedor no existe o no pertenece a tu empresa.');

        $data = $request->validate([
            'estado' => ['required', 'in:'.implode(',', array_keys(Proveedor::ESTADOS))],
        ], ['estado.in' => 'Elige un estado de la lista.'], ['estado' => 'estado']);

        if ($data['estado'] === Proveedor::ESTADO_APROBADO && ! $proveedor->rubros()->exists()) {
            throw ValidationException::withMessages(['rubros' => ['Antes de aprobarlo, elige qué tipo de proveedor es.']]);
        }

        DB::transaction(function () use ($proveedor, $data) {
            $proveedor->estado = $data['estado'];
            if ($data['estado'] === Proveedor::ESTADO_APROBADO && $proveedor->aprobado_en === null) {
                $proveedor->aprobado_en = now();
            }
            $proveedor->save();
            if ($data['estado'] === Proveedor::ESTADO_INACTIVO) {
                $proveedor->tokens()->delete();
            }
        });

        $proveedor->load(['cuentasBancarias.moneda:id,codigo,nombre,simbolo', 'rubros']);

        return response()->json(['data' => $this->paraLista($proveedor)]);
    }

    /** Logística marca a qué se dedica: uno o varios rubros. */
    public function guardarRubros(Request $request, int $id)
    {
        $empresaId = $this->empresaDelUsuario($request);
        $proveedor = Proveedor::where('empresa_id', $empresaId)->find($id);
        abort_if($proveedor === null, 404, 'Este proveedor no existe o no pertenece a tu empresa.');
        $data = $request->validate(['rubros' => ['present', 'array', 'max:100'], 'rubros.*' => ['integer']]);

        $proveedor->rubros()->sync(RubroProveedor::elegidos($empresaId, $data['rubros'], $proveedor->rubros()->pluck('rubros_proveedor.id')->all()));
        $proveedor->load(['cuentasBancarias.moneda:id,codigo,nombre,simbolo', 'rubros']);

        return response()->json(['data' => $this->paraLista($proveedor)]);
    }

    /**
     * La relación en Excel (.xlsx), con los mismos filtros pero sin páginas:
     * hoja «Proveedores» (datos generales) y hoja «Cuentas bancarias».
     */
    public function excel(Request $request)
    {
        $empresaId = $this->empresaDelUsuario($request);
        $filtros = $this->filtros($request, false);

        $libro = new Spreadsheet;
        $hojaP = $libro->getActiveSheet();
        $hojaP->setTitle('Proveedores');
        $hojaC = $libro->createSheet();
        $hojaC->setTitle('Cuentas bancarias');

        $this->encabezado($hojaP, [
            'ITEM', 'CÓDIGO', 'RUC', 'RAZÓN SOCIAL', 'DIRECCIÓN', 'DISTRITO', 'PROVINCIA', 'DEPARTAMENTO', 'CELULAR', 'CORREO',
            'FECHA DE INICIO DE ACTIVIDAD', 'ACTIVIDAD 1', 'CIIU 1', 'ACTIVIDAD 2', 'CIIU 2', 'ACTIVIDAD 3', 'CIIU 3',
            'COMENTARIO', 'ESTADO', 'FECHA DE CREACIÓN', 'RUBROS',
        ]);
        $this->encabezado($hojaC, ['ITEM', 'CÓDIGO', 'RUC', 'RAZÓN SOCIAL', 'BANCO', 'NOMENCLATURA', 'NÚMERO DE CUENTA', 'CCI', 'MONEDA']);

        $filaP = 2;
        $filaC = 2;
        $this->consulta($empresaId, $filtros)
            ->with(['cuentasBancarias.moneda:id,codigo', 'rubros'])
            ->chunk(300, function ($proveedores) use ($hojaP, $hojaC, &$filaP, &$filaC) {
                foreach ($proveedores as $p) {
                    $hojaP->fromArray([
                        $filaP - 1, $p->codigo_texto, null, $p->razon_social, $p->direccion, $p->distrito, $p->provincia, $p->departamento,
                        null, $p->correo, $p->fecha_inicio_actividad?->format('d/m/Y'),
                        $p->actividad_1, null, $p->actividad_2, null, $p->actividad_3, null,
                        $p->comentario, mb_strtoupper(Proveedor::ESTADOS[$p->estado]), $p->created_at?->format('d/m/Y'), $p->rubros->pluck('nombre')->implode(', '),
                    ], null, "A{$filaP}");
                    // Números como texto: el RUC, el celular y el CIIU no deben perder ceros.
                    foreach (['C' => $p->ruc, 'I' => $p->celular, 'M' => $p->ciiu_1, 'O' => $p->ciiu_2, 'Q' => $p->ciiu_3] as $col => $valor) {
                        if ($valor !== null) {
                            $hojaP->getCell("{$col}{$filaP}")->setValueExplicit($valor, DataType::TYPE_STRING);
                        }
                    }
                    $filaP++;

                    foreach ($p->cuentasBancarias as $c) {
                        $hojaC->fromArray([$filaC - 1, $p->codigo_texto, null, $p->razon_social, $c->banco, $c->nomenclatura, null, null, $c->moneda?->codigo], null, "A{$filaC}");
                        foreach (['C' => $p->ruc, 'G' => $c->numero_cuenta, 'H' => $c->cci] as $col => $valor) {
                            if ($valor !== null) {
                                $hojaC->getCell("{$col}{$filaC}")->setValueExplicit($valor, DataType::TYPE_STRING);
                            }
                        }
                        $filaC++;
                    }
                }
            });

        $this->terminar($hojaP, 'U', $filaP);
        $this->terminar($hojaC, 'I', $filaC);
        $libro->setActiveSheetIndex(0);

        return response()->streamDownload(function () use ($libro) {
            (new Xlsx($libro))->save('php://output');
        }, 'relacion-proveedores.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    // ---------- Ayudas ----------

    private function filtros(Request $request, bool $conPaginas): array
    {
        return $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'estado' => ['nullable', 'in:pendiente,aprobado,inactivo,todos'],
            'rubro_id' => ['nullable', 'integer'], // 0: sin rubro
            ...($conPaginas ? [
                'page' => ['nullable', 'integer', 'min:1'],
                'por_pagina' => ['nullable', 'integer', 'min:1', 'max:'.self::POR_PAGINA_MAXIMO],
            ] : []),
        ]);
    }

    private function consulta(int $empresaId, array $filtros)
    {
        $consulta = Proveedor::where('empresa_id', $empresaId);

        if ($texto = trim($filtros['buscar'] ?? '')) {
            // Cada palabra debe aparecer en algún dato (textos en mayúsculas; correo en minúsculas).
            foreach (preg_split('/\s+/u', $texto) as $palabra) {
                $mayus = '%'.addcslashes(mb_strtoupper($palabra), '%_\\').'%';
                $minus = '%'.addcslashes(mb_strtolower($palabra), '%_\\').'%';
                // «PRO001», «pro1» o «001»: también busca por código.
                $codigo = preg_match('/^(?:PRO)?0*(\d{1,9})$/i', $palabra, $m) ? (int) $m[1] : null;
                $consulta->where(fn ($q) => $q->where('ruc', 'like', $mayus)
                    ->when($codigo !== null, fn ($q) => $q->orWhere('codigo', $codigo))
                    ->orWhere('razon_social', 'like', $mayus)
                    ->orWhere('celular', 'like', $mayus)
                    ->orWhere('correo', 'like', $minus)
                    ->orWhere('actividad_1', 'like', $mayus)
                    ->orWhere('actividad_2', 'like', $mayus)
                    ->orWhere('actividad_3', 'like', $mayus));
            }
        }
        $estado = $filtros['estado'] ?? 'todos';
        if ($estado !== 'todos') {
            $consulta->where('estado', $estado);
        }

        if (($rubro = $filtros['rubro_id'] ?? null) !== null) {
            (int) $rubro === 0 ? $consulta->whereDoesntHave('rubros') : $consulta->whereHas('rubros', fn ($q) => $q->whereKey((int) $rubro));
        }

        return $consulta->orderBy('razon_social')->orderBy('id');
    }

    private function paraLista(Proveedor $p): array
    {
        return [
            'id' => $p->id,
            'codigo' => $p->codigo_texto,
            'ruc' => $p->ruc,
            'razon_social' => $p->razon_social,
            'direccion' => $p->direccion,
            'distrito' => $p->distrito,
            'provincia' => $p->provincia,
            'departamento' => $p->departamento,
            'celular' => $p->celular,
            'correo' => $p->correo,
            'fecha_inicio_actividad' => $p->fecha_inicio_actividad?->format('Y-m-d'),
            'actividades' => collect([1, 2, 3])
                ->filter(fn ($n) => $p->{"actividad_{$n}"} !== null)
                ->map(fn ($n) => ['actividad' => $p->{"actividad_{$n}"}, 'ciiu' => $p->{"ciiu_{$n}"}])
                ->values(),
            'comentario' => $p->comentario,
            'rubros' => $p->rubros->map->only(['id', 'nombre'])->values(),
            'estado' => $p->estado,
            'estado_texto' => Proveedor::ESTADOS[$p->estado] ?? $p->estado,
            'aprobado_en' => $p->aprobado_en?->toIso8601String(),
            'cuentas_cambiadas_en' => $p->cuentas_cambiadas_en?->toIso8601String(),
            'created_at' => $p->created_at?->toIso8601String(),
            'cuentas_bancarias' => $p->cuentasBancarias->map(fn ($c) => [
                'id' => $c->id,
                'banco' => $c->banco,
                'nomenclatura' => $c->nomenclatura,
                'numero_cuenta' => $c->numero_cuenta,
                'cci' => $c->cci,
                'moneda' => $c->moneda?->only(['id', 'codigo', 'nombre', 'simbolo']),
            ])->values(),
        ];
    }

    private function encabezado(Worksheet $hoja, array $titulos): void
    {
        $hoja->fromArray($titulos, null, 'A1');
        $ultima = $hoja->getHighestColumn();
        $hoja->getStyle("A1:{$ultima}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '002060']],
        ]);
    }

    private function terminar(Worksheet $hoja, string $ultimaColumna, int $siguienteFila): void
    {
        $hoja->getStyle('A1:'.$ultimaColumna.max(1, $siguienteFila - 1))->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        foreach (range('A', $ultimaColumna) as $col) {
            $hoja->getColumnDimension($col)->setAutoSize(true);
        }
        $hoja->freezePane('A2');
    }

    private function empresaDelUsuario(Request $request): int
    {
        $empresaId = $request->user()->empresa_id;
        abort_if($empresaId === null, 403, 'Solo los usuarios de una empresa pueden ver sus proveedores.');

        return $empresaId;
    }
}
