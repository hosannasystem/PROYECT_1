<?php

namespace App\Http\Controllers;

use App\Models\Area;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Áreas de la empresa del usuario: dos listas (corporativo / proyecto).
 * Ver la lista: areas.administrar o empleados.administrar (para elegir
 * el área de un empleado). Crear, renombrar, activar/desactivar y marcar
 * sus módulos: solo areas.administrar. No hay borrar.
 */
class AreaController extends Controller
{
    public function index(Request $request)
    {
        $areas = Area::visiblesPara($request->user())
            ->orderByDesc('del_sistema')
            ->orderBy('codigo')
            ->get();

        $modulos = collect(Area::MODULOS)
            ->map(fn ($texto, $valor) => ['valor' => $valor, 'texto' => $texto])
            ->values();

        return response()->json(['data' => $areas, 'modulos' => $modulos, 'modulos_solo_proyecto' => Area::MODULOS_SOLO_PROYECTO, 'modulos_solo_corporativo' => Area::MODULOS_SOLO_CORPORATIVO]);
    }

    public function store(Request $request)
    {
        $empresaId = $request->user()->empresa_id;
        abort_if($empresaId === null, 403, 'Solo los usuarios de una empresa pueden crear áreas.');

        $data = $request->validate([
            'tipo' => ['required', Rule::in(Area::TIPOS)],
            'nombre' => ['required', 'string', 'max:100'],
        ]);
        $nombre = $this->limpiar($data['nombre']);
        $this->verificarNombreLibre($empresaId, $data['tipo'], $nombre);

        $area = new Area(['nombre' => $nombre, 'activo' => true]);
        $area->empresa_id = $empresaId;
        $area->tipo = $data['tipo'];
        $area->del_sistema = false;
        $area->save();

        return response()->json(['data' => $area], 201);
    }

    public function update(Request $request, Area $area)
    {
        $this->verificarPropia($request, $area);
        abort_if($area->del_sistema, 409, 'El área «'.Area::GERENTE_GENERAL.'» es del sistema y no se puede renombrar.');

        $data = $request->validate(['nombre' => ['required', 'string', 'max:100']]);
        $nombre = $this->limpiar($data['nombre']);
        $this->verificarNombreLibre($area->empresa_id, $area->tipo, $nombre, $area->id);

        $area->update(['nombre' => $nombre]);

        return response()->json(['data' => $area]);
    }

    public function cambiarEstado(Request $request, Area $area)
    {
        $this->verificarPropia($request, $area);
        abort_if($area->del_sistema, 409, 'El área «'.Area::GERENTE_GENERAL.'» es del sistema y no se puede desactivar.');

        $data = $request->validate(['activo' => ['required', 'boolean']]);
        $area->update(['activo' => $data['activo']]);

        return response()->json(['data' => $area]);
    }

    /**
     * Código del área (va en el número del requerimiento: 0001-0007-2026).
     * Único en la empresa. También el de «Gerente general». Cambiarlo no
     * cambia el número de los requerimientos ya creados.
     */
    public function cambiarCodigo(Request $request, Area $area)
    {
        $this->verificarPropia($request, $area);

        $data = $request->validate([
            'codigo' => ['required', 'integer', 'min:1', 'max:'.Area::CODIGO_MAXIMO],
        ], [
            'codigo.required' => 'Escribe el código.',
            'codigo.integer' => 'El código debe ser un número entero (ej.: 7).',
            'codigo.min' => 'El código debe ser 1 o más.',
            'codigo.max' => 'El código puede ser como máximo '.Area::CODIGO_MAXIMO.'.',
        ]);
        $codigo = (int) $data['codigo'];
        $otra = Area::where('empresa_id', $area->empresa_id)->where('codigo', $codigo)->where('id', '!=', $area->id)->first();
        if ($otra) {
            throw ValidationException::withMessages(['codigo' => ['El código '.Area::formatoCodigo($codigo).' ya lo usa el área «'.$otra->nombre.'».']]);
        }

        $area->codigo = $codigo;
        $area->save();

        return response()->json(['data' => $area]);
    }

    /**
     * Módulos que usa el área (casillas en la pantalla Áreas). El área
     * «Gerente general» no: el gerente entra como usuario de la empresa
     * y ya ve todo lo que su rol permite.
     */
    public function cambiarModulos(Request $request, Area $area)
    {
        $this->verificarPropia($request, $area);
        abort_if($area->del_sistema, 409, 'El área «'.Area::GERENTE_GENERAL.'» es del sistema: sus módulos no se cambian.');

        $data = $request->validate([
            'modulos' => ['present', 'array'],
            'modulos.*' => ['string', 'distinct', Rule::in(array_keys(Area::MODULOS))],
        ], ['modulos.*.in' => 'Ese módulo no existe.']);

        if ($area->tipo !== Area::TIPO_PROYECTO && array_intersect($data['modulos'], Area::MODULOS_SOLO_PROYECTO) !== []) {
            throw ValidationException::withMessages(['modulos' => ['Los módulos de equipos son solo para áreas de proyecto.']]);
        }

        if ($area->tipo === Area::TIPO_PROYECTO && array_intersect($data['modulos'], Area::MODULOS_SOLO_CORPORATIVO) !== []) {
            throw ValidationException::withMessages(['modulos' => ['Tesorería es solo para áreas corporativas.']]);
        }

        // Se guardan en el orden del catálogo, sin repetidos.
        $area->modulos = array_values(array_intersect(array_keys(Area::MODULOS), $data['modulos']));
        $area->save();

        return response()->json(['data' => $area]);
    }

    /** Un área de otra empresa se trata como inexistente. */
    private function verificarPropia(Request $request, Area $area): void
    {
        abort_unless($area->esVisiblePara($request->user()) && $request->user()->empresa_id !== null, 404);
    }

    /** Sin espacios de más: «  Logística   central » → «Logística central». */
    private function limpiar(string $nombre): string
    {
        return preg_replace('/\s+/u', ' ', trim($nombre));
    }

    /** No puede haber dos áreas con el mismo nombre en la misma lista (sin importar mayúsculas). */
    private function verificarNombreLibre(int $empresaId, string $tipo, string $nombre, ?int $ignorarId = null): void
    {
        $existe = Area::where('empresa_id', $empresaId)
            ->where('tipo', $tipo)
            ->when($ignorarId, fn ($q) => $q->where('id', '!=', $ignorarId))
            ->whereRaw('LOWER(nombre) = ?', [mb_strtolower($nombre)])
            ->exists();

        if ($existe) {
            $lista = $tipo === Area::TIPO_CORPORATIVO ? 'corporativas' : 'de proyecto';
            throw ValidationException::withMessages(['nombre' => ["Ya existe el área «{$nombre}» en la lista de áreas {$lista}."]]);
        }
    }
}
