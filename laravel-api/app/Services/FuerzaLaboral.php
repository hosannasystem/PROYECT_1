<?php

namespace App\Services;

use App\Models\FichaTrabajador;
use App\Models\Proyecto;
use App\Models\RrhhLeyendaTareo;
use App\Models\Tareo;
use App\Models\Trabajador;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Fuerza laboral» de un proyecto y régimen entre DESDE y HASTA, sacada del
 * TAREO (abierto o cerrado):
 * - Por cada letra de la leyenda del tareo, cuántas PERSONAS la tuvieron al
 *   menos un día (una persona cuenta en cada letra que tuvo) y el total de
 *   personas distintas.
 * - La lista de personas: datos de la ficha (fecha de nacimiento, género,
 *   edad), fecha de ingreso (su primer día en el tareo del proyecto),
 *   condición (la última letra marcada en el rango) y, del rooster enviado o
 *   cerrado, la fecha de bajada a sus días libres y la de subida a obra
 *   (tomando como referencia el día HASTA).
 */
class FuerzaLaboral
{
    /** Rango más largo (un año). */
    public const MAX_DIAS = 366;

    public const GENEROS = ['M' => 'MASCULINO', 'F' => 'FEMENINO'];

    /** Estados del rooster que sirven para las fechas de bajada y subida (no el borrador). */
    public const ESTADOS_ROOSTER = ['revision', 'cerrado'];

    /** @return array{desde: string, hasta: string, regimen: string} */
    public static function validar($regimen, $desde, $hasta): array
    {
        $err = [];
        if (! is_string($regimen) || ! isset(Tareo::REGIMENES[$regimen])) {
            $err['regimen'] = 'Elige el régimen.';
        }
        $d = self::fecha($desde);
        $h = self::fecha($hasta);
        if (! $d) {
            $err['desde'] = 'Elige la fecha DESDE.';
        }
        if (! $h) {
            $err['hasta'] = 'Elige la fecha HASTA.';
        }
        if ($d && $h && $h < $d) {
            $err['hasta'] = 'HASTA no puede ser antes que DESDE.';
        } elseif ($d && $h && CarbonImmutable::parse($d)->diffInDays(CarbonImmutable::parse($h)) + 1 > self::MAX_DIAS) {
            $err['hasta'] = 'El rango es de hasta un año ('.self::MAX_DIAS.' días).';
        }
        if ($err) {
            throw ValidationException::withMessages($err);
        }

        return ['desde' => $d, 'hasta' => $h, 'regimen' => $regimen];
    }

    private static function fecha($v): ?string
    {
        if (! is_string($v) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            return null;
        }
        [$a, $m, $d] = array_map('intval', explode('-', $v));

        return checkdate($m, $d, $a) && $a >= 2000 && $a <= 2100 ? $v : null;
    }

    /** $p: el proyecto principal (el de la lista de trabajadores). */
    public static function calcular(Proyecto $p, $regimen, $desde, $hasta): array
    {
        ['desde' => $desde, 'hasta' => $hasta, 'regimen' => $regimen] = self::validar($regimen, $desde, $hasta);
        $d = CarbonImmutable::parse($desde);
        $h = CarbonImmutable::parse($hasta);

        // Los tareos de los meses del rango.
        $tareos = Tareo::where('proyecto_id', $p->id)->where('regimen', $regimen)
            ->whereRaw('anio * 100 + mes BETWEEN ? AND ?', [$d->year * 100 + $d->month, $h->year * 100 + $h->month])
            ->orderBy('anio')->orderBy('mes')->get();

        // Cada casilla marcada del rango, con los datos copiados del trabajador.
        $dias = DB::table('tareo_dias as d')
            ->join('tareo_trabajadores as tt', 'tt.id', '=', 'd.tareo_trabajador_id')
            ->whereIn('tt.tareo_id', $tareos->pluck('id'))
            ->whereBetween('d.fecha', [$desde, $hasta])
            ->orderBy('d.fecha')
            ->get(['tt.trabajador_id', 'tt.empleado_id', 'tt.codigo', 'tt.nombre_completo', 'tt.dni', 'tt.cargo', 'tt.tipo_trabajador', 'd.fecha', 'd.rrhh_leyenda_tareo_id as leyenda_id']);

        $leyenda = RrhhLeyendaTareo::where('empresa_id', $p->empresa_id)->orderBy('orden')->orderBy('id')->get()->keyBy('id');

        // Por persona: las letras que tuvo y la última (las casillas vienen por fecha).
        // Clave: «t» + trabajador o «e» + empleado del staff; quien fue las dos cosas
        // (mismo DNI) cuenta una sola vez, como trabajador.
        $porDni = $dias->whereNotNull('trabajador_id')->whereNotNull('dni')->pluck('trabajador_id', 'dni');
        $personas = [];
        foreach ($dias as $x) {
            $t = $x->trabajador_id ?? $porDni->get($x->dni);
            $id = $t ? "t$t" : "e{$x->empleado_id}";
            $personas[$id] ??= ['letras' => [], 'datos' => $x];
            $personas[$id]['letras'][$x->leyenda_id] = true;
            $personas[$id]['ultima'] = $x->leyenda_id;
            $personas[$id]['datos'] = $x; // los datos del tareo más reciente
        }
        // Los del staff no tienen rooster ni registro de trabajador.
        $ids = collect(array_keys($personas))->filter(fn ($k) => $k[0] === 't')->map(fn ($k) => (int) substr($k, 1))->values()->all();
        $idStaff = $dias->pluck('empleado_id')->filter()->unique()->values()->all();

        $ingreso = self::fechasDeIngreso($p, $ids, $idStaff, $porDni->all());
        $trabajadores = Trabajador::whereIn('id', $ids)->get(['id', 'dni'])->keyBy('id');
        $dnis = collect($personas)->map(fn ($x, $id) => $x['datos']->dni ?: $trabajadores->get((int) substr($id, 1))?->dni)->filter();
        $fichas = FichaTrabajador::where('empresa_id', $p->empresa_id)->whereIn('numero_documento', $dnis->unique()->values())
            ->get(['numero_documento', 'fecha_nacimiento', 'sexo'])->keyBy('numero_documento');
        $rooster = self::fechasDeRooster($p, $regimen, $ids, $h);
        $hoy = Tareo::hoy();

        $lista = collect($personas)->map(function ($x, $id) use ($dnis, $fichas, $ingreso, $rooster, $leyenda, $hoy) {
            $t = $x['datos'];
            $ficha = $fichas->get($dnis->get($id));
            $nace = $ficha?->fecha_nacimiento;
            $condicion = $leyenda->get($x['ultima']);

            return [
                'clave' => $id,
                'trabajador_id' => $id[0] === 't' ? (int) substr($id, 1) : null,
                'codigo' => $t->codigo,
                'nombre_completo' => $t->nombre_completo,
                'dni' => $t->dni,
                'fecha_nacimiento' => $nace?->toDateString(),
                'genero' => $ficha?->sexo ? self::GENEROS[$ficha->sexo] : null,
                'cargo' => $t->cargo,
                'edad' => $nace && $nace <= $hoy ? (int) $nace->diffInYears($hoy) : null, // una fecha futura (error de la ficha) no da edad
                'tipo_trabajador' => $t->tipo_trabajador,
                'tipo_texto' => Trabajador::TIPOS[$t->tipo_trabajador] ?? null,
                'fecha_ingreso' => $ingreso[$id] ?? null,
                'condicion' => $condicion ? ['id' => $condicion->id, 'abreviatura' => $condicion->abreviatura, 'descripcion' => $condicion->descripcion] : null,
                'letras' => array_keys($x['letras']),
                'fecha_bajada' => $rooster[$id[0] === 't' ? (int) substr($id, 1) : 0]['bajada'] ?? null,
                'fecha_subida' => $rooster[$id[0] === 't' ? (int) substr($id, 1) : 0]['subida'] ?? null,
            ];
        })->sortBy(fn ($x) => sprintf('%-10s%s', mb_strtoupper($x['codigo']), $x['nombre_completo']))->values();

        // Cantidad de personas por letra: las activas y las que se usaron en el rango.
        $cantidades = $leyenda->filter(fn ($l) => $l->activo || $lista->contains(fn ($x) => in_array($l->id, $x['letras'], true)))
            ->values()->map(fn ($l, $i) => [
                'id' => $l->id,
                'item' => $i + 1,
                'descripcion' => $l->descripcion,
                'abreviatura' => $l->abreviatura,
                'cantidad' => $lista->filter(fn ($x) => in_array($l->id, $x['letras'], true))->count(),
            ])->all();

        // Meses del rango: su tareo (o que falta) y su estado, para avisar si hay sin cerrar.
        $meses = [];
        for ($m = $d->startOfMonth(); $m <= $h; $m = $m->addMonth()) {
            $t = $tareos->first(fn ($t) => $t->anio === $m->year && $t->mes === $m->month);
            $meses[] = ['anio' => $m->year, 'mes' => $m->month, 'estado' => $t?->estado, 'estado_texto' => $t ? Tareo::ESTADOS[$t->estado] : 'Sin tareo'];
        }

        return [
            'proyecto' => ['id' => $p->id, 'codigo' => $p->codigo, 'nombre' => $p->nombre],
            'regimen' => $regimen,
            'regimen_texto' => Tareo::REGIMENES[$regimen],
            'desde' => $desde,
            'hasta' => $hasta,
            'cantidades' => $cantidades,
            'total_personas' => $lista->count(),
            'personas' => $lista->all(),
            'meses' => $meses,
            'sin_cerrar' => collect($meses)->filter(fn ($m) => $m['estado'] !== null && $m['estado'] !== 'cerrado')->count(),
            'hoy' => Tareo::hoy()->toDateString(),
        ];
    }

    /**
     * Fecha de ingreso de cada persona: su primer día con letra en el tareo
     * del proyecto (cualquier régimen y mes). $porDni: dni => trabajador, para
     * el staff que también es trabajador.
     *
     * @return array<string, string> «t» + trabajador o «e» + empleado => fecha
     */
    private static function fechasDeIngreso(Proyecto $p, array $ids, array $idStaff, array $porDni): array
    {
        $filas = DB::table('tareo_dias as d')
            ->join('tareo_trabajadores as tt', 'tt.id', '=', 'd.tareo_trabajador_id')
            ->join('tareos as t', 't.id', '=', 'tt.tareo_id')
            ->where('t.proyecto_id', $p->id)
            ->where(fn ($q) => $q->whereIn('tt.trabajador_id', $ids)->orWhereIn('tt.empleado_id', $idStaff))
            ->groupBy('tt.trabajador_id', 'tt.empleado_id', 'tt.dni')
            ->selectRaw('tt.trabajador_id, tt.empleado_id, tt.dni, MIN(d.fecha) as primera')->get();
        $r = [];
        foreach ($filas as $f) {
            $t = $f->trabajador_id ?? $porDni[$f->dni] ?? null;
            $clave = $t ? "t$t" : "e{$f->empleado_id}";
            $primera = substr((string) $f->primera, 0, 10);
            $r[$clave] = min($r[$clave] ?? $primera, $primera);
        }

        return $r;
    }

    /**
     * Del rooster (enviado o cerrado) del proyecto y régimen, respecto del día
     * $ref (HASTA):
     * - bajada: si $ref es día libre, el día en que empezaron esos libres; si
     *   no, el primer día libre después de $ref.
     * - subida: el primer día de guardia después de esa bajada (cuando vuelve).
     *
     * @return array<int, array{bajada: ?string, subida: ?string}>
     */
    public static function fechasDeRooster(Proyecto $p, string $regimen, array $ids, CarbonImmutable $ref): array
    {
        if (! $ids) {
            return [];
        }
        // Basta una ventana alrededor de $ref: un rooster dura hasta 31 días.
        $filas = DB::table('rooster_dias as d')
            ->join('rooster_trabajadores as rt', 'rt.id', '=', 'd.rooster_trabajador_id')
            ->join('roosters as r', 'r.id', '=', 'rt.rooster_id')
            ->join('rrhh_leyenda_rooster as l', 'l.id', '=', 'd.rrhh_leyenda_rooster_id')
            ->where('r.proyecto_id', $p->id)->where('r.regimen', $regimen)->whereIn('r.estado', self::ESTADOS_ROOSTER)
            ->whereIn('rt.trabajador_id', $ids)
            ->whereBetween('d.fecha', [$ref->subDays(93)->toDateString(), $ref->addDays(93)->toDateString()])
            ->orderBy('d.fecha')
            ->get(['rt.trabajador_id', 'd.fecha', 'l.cuenta']);

        $r = [];
        foreach ($filas->groupBy('trabajador_id') as $id => $dias) {
            /** @var Collection<string, string> $cuenta fecha => guardia|libre|nada */
            $cuenta = $dias->mapWithKeys(fn ($x) => [substr((string) $x->fecha, 0, 10) => $x->cuenta]);
            $dia = $ref->toDateString();
            $bajada = null;
            if ($cuenta->get($dia) === 'libre') {
                $f = $ref;
                while ($cuenta->get($f->subDay()->toDateString()) === 'libre') {
                    $f = $f->subDay();
                }
                $bajada = $f->toDateString();
            } else {
                $bajada = $cuenta->filter(fn ($c, $f) => $f > $dia && $c === 'libre')->keys()->first();
            }
            $subida = $bajada ? $cuenta->filter(fn ($c, $f) => $f > $bajada && $c === 'guardia')->keys()->first() : null;
            $r[$id] = ['bajada' => $bajada, 'subida' => $subida];
        }

        return $r;
    }
}
