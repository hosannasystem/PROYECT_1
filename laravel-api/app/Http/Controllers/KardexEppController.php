<?php

namespace App\Http\Controllers;

use App\Models\Empleado;
use App\Models\EppCambio;
use App\Models\EppEntrega;
use App\Models\EppFolio;
use App\Models\EppItem;
use App\Models\EppKardex;
use App\Models\Proyecto;
use App\Services\AccesoKardexEpp;
use App\Services\KardexEppPdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * «Kardex de EPP» del almacenero (/empleado/kardex-epp): busca a una persona
 * de su obra (trabajador o staff) por nombre o DNI y llena sus folios. Solo
 * el responsable del almacén de esa obra. Las reglas están en EppFolio.
 */
class KardexEppController extends Controller
{
    /** Personas que se muestran de una vez en el buscador. */
    private const MAX_PERSONAS = 100;

    private const MAX_HISTORIAL = 200;

    public function opciones(Request $request)
    {
        $actor = $request->user();

        return response()->json([
            'proyectos' => $this->obras($request)
                ->map(fn (Proyecto $p) => ['id' => $p->id, 'codigo' => $p->codigo, 'nombre' => $p->nombre, 'sin_dni' => AccesoKardexEpp::sinDni($actor, $p)])->values(),
            'hoy' => CarbonImmutable::now(EppFolio::ZONA)->toDateString(),
            'max_entregas' => EppFolio::MAX_ENTREGAS,
            'max_items' => EppFolio::MAX_ITEMS,
            'condicion' => EppEntrega::CONDICION,
        ]);
    }

    /** Buscador: ?proyecto_id, por = nombre|dni, buscar. */
    public function personas(Request $request)
    {
        $obra = $this->obraParaVer($request);
        $campo = $request->query('por') === 'dni' ? 'dni' : 'nombre_completo';
        $buscar = mb_substr($request->string('buscar')->toString(), 0, 200);
        $personas = AccesoKardexEpp::personas($request->user(), $obra)->filter(fn ($p) => AccesoKardexEpp::coincide($p, $buscar, $campo));
        $muestra = $personas->take(self::MAX_PERSONAS);
        $folios = EppKardex::where('empresa_id', $obra->empresa_id)->whereIn('dni', $muestra->pluck('dni'))->withCount('folios')->pluck('folios_count', 'dni');

        return response()->json([
            'data' => $muestra->map(fn ($p) => $p + ['folios' => (int) ($folios[$p['dni']] ?? 0)])->values(),
            'total' => $personas->count(),
        ]);
    }

    public function ver(Request $request, string $dni)
    {
        $obra = $this->obraParaVer($request);

        return response()->json($this->respuesta($obra, $this->persona($request, $obra, $dni)));
    }

    /** Para imprimir: ?folio=id (uno) o todos los folios. */
    public function pdf(Request $request, string $dni, KardexEppPdf $pdf)
    {
        $obra = $this->obraParaVer($request);
        $persona = $this->persona($request, $obra, $dni);
        $folios = EppFolio::whereHas('kardex', fn ($q) => $q->where('empresa_id', $obra->empresa_id)->where('dni', $persona['dni']))
            ->when($request->filled('folio'), fn ($q) => $q->whereKey((int) $request->query('folio')))
            ->with('items.entregas')->orderBy('numero')->get();
        abort_if($folios->isEmpty(), 404, 'Ese kardex todavía no tiene folios para imprimir.');

        return $pdf->generar($obra, $persona, $folios);
    }

    /** Guarda un folio completo: nuevo (sin $folio) o uno que ya existe. */
    public function guardar(Request $request, string $dni, ?int $folio = null)
    {
        [$obra, $quien] = $this->obra($request);
        $persona = $this->persona($request, $obra, $dni);
        $f = EppFolio::guardar($persona, $obra, $folio, $request->only(['numero', 'version', 'items']), $quien);

        return response()->json($this->respuesta($obra, $persona) + ['folio_id' => $f->id, 'message' => "Folio {$f->numero} guardado."]);
    }

    public function borrar(Request $request, string $dni, int $folio)
    {
        [$obra, $quien] = $this->obra($request);
        $persona = $this->persona($request, $obra, $dni);
        $f = EppFolio::whereHas('kardex', fn ($q) => $q->where('empresa_id', $obra->empresa_id)->where('dni', $persona['dni']))->findOrFail($folio);
        $f->borrar($quien);

        return response()->json($this->respuesta($obra, $persona) + ['message' => "Folio {$f->numero} borrado."]);
    }

    /** Obras que se eligen en la pantalla. @return Collection<int, Proyecto> */
    protected function obras(Request $request): Collection
    {
        $llena = AccesoKardexEpp::llena($request->user());
        abort_if($llena->isEmpty(), 403, 'El kardex de EPP lo llena el responsable del almacén de la obra: no tienes un almacén de proyecto a cargo.');

        return Proyecto::whereIn('id', $llena->keys())->orderBy('codigo')->get();
    }

    protected function obraParaVer(Request $request): Proyecto
    {
        return $this->obra($request)[0];
    }

    /** La obra pedida, si la llena quien entró. @return array{0: Proyecto, 1: Empleado} */
    private function obra(Request $request): array
    {
        $id = (int) $request->input('proyecto_id');
        $quien = AccesoKardexEpp::llena($request->user())->get($id);
        abort_unless($quien, 403, 'El kardex de EPP de esa obra lo llena el responsable de su almacén.');

        return [Proyecto::findOrFail($id), $quien];
    }

    private function persona(Request $request, Proyecto $obra, string $dni): array
    {
        $p = AccesoKardexEpp::personas($request->user(), $obra)->get($dni);
        abort_unless($p, 404, 'Esa persona no está en esta obra.');

        return $p;
    }

    private function respuesta(Proyecto $obra, array $persona): array
    {
        $k = EppKardex::de($obra->empresa_id, $persona['dni']);
        $folios = $k ? $k->folios()->with(['proyecto:id,codigo', 'items.entregas'])->get() : collect();
        $cambios = $k ? $k->cambios()->limit(self::MAX_HISTORIAL)->get() : collect();

        return [
            'persona' => $persona,
            'folios' => $folios->map(fn (EppFolio $f) => [
                'id' => $f->id,
                'numero' => $f->numero,
                'version' => $f->version,
                'proyecto' => $f->proyecto->codigo,
                'actualizado_nombre' => $f->actualizado_nombre,
                'actualizado_en' => $f->updated_at?->toIso8601String(),
                'items' => $f->items->map(fn (EppItem $i) => [
                    'id' => $i->id,
                    'descripcion' => $i->descripcion,
                    'entregas' => $i->entregas->map(fn (EppEntrega $e) => [
                        'numero' => $e->numero, 'fecha' => $e->fecha->toDateString(), 'condicion' => $e->condicion, 'vale' => $e->vale,
                    ])->values(),
                ])->values(),
            ])->values(),
            'historial' => $cambios->map(fn (EppCambio $c) => [
                'id' => $c->id, 'folio' => $c->folio, 'accion' => EppCambio::ACCIONES[$c->accion], 'descripcion' => $c->descripcion, 'entrega' => $c->entrega,
                'antes' => $c->antes, 'despues' => $c->despues, 'nombre' => $c->nombre, 'en' => $c->created_at?->toIso8601String(),
            ])->values(),
            // Nombres de EPP ya usados en la empresa, para escribirlos siempre igual.
            'sugerencias' => DB::table('epp_items as i')->join('epp_folios as f', 'f.id', '=', 'i.epp_folio_id')->join('epp_kardex as k', 'k.id', '=', 'f.epp_kardex_id')
                ->where('k.empresa_id', $obra->empresa_id)->groupBy('i.descripcion')->orderByRaw('COUNT(*) DESC, i.descripcion')->limit(200)->pluck('i.descripcion'),
        ];
    }
}
