<?php

namespace App\Services;

use App\Models\EstadoPersonal;
use App\Models\Proyecto;
use App\Models\RrhhConfiguracion;
use App\Models\RrhhTurno;
use App\Models\Trabajador;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * «Ver estado de personal» de un proyecto (principal): cómo está AHORA cada
 * operador y conductor, sus paradas entre DESDE y HASTA y los totales.
 *
 * Los totales cuentan solo lo que cae dentro del rango. Los días son días
 * distintos por persona: dos paradas el mismo día son 1 día. Las anuladas
 * salen en la lista, pero no cuentan.
 */
class EstadoDelPersonal
{
    public const MAX_DIAS = 366;

    public static function calcular(Proyecto $p, mixed $desde, mixed $hasta): array
    {
        [$d, $h] = self::rango($desde, $hasta);
        EstadoPersonal::cerrarVencidas($p->empresa_id);

        $paradas = EstadoPersonal::with('estado')->where('proyecto_id', $p->id)
            ->where('inicio', '<', $h->addDay()->utc())
            ->where(fn ($q) => $q->whereNull('fin')->orWhere('fin', '>=', $d->utc()))
            ->orderByDesc('inicio')->orderByDesc('id')->get();
        // Los marcados hoy y los que tienen paradas en el rango (aunque ya no lo sean).
        $trabajadores = Trabajador::where('proyecto_id', $p->id)
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('activo', true)->whereNotNull('operador_tipo'))->orWhereIn('id', $paradas->pluck('trabajador_id')))
            ->get()->sortBy('codigo', SORT_NATURAL)->keyBy('id');
        $turnos = RrhhTurno::whereIn('id', $trabajadores->pluck('rrhh_turno_id')->filter())->get()->keyBy('id');
        $abiertas = EstadoPersonal::with('estado')->where('empresa_id', $p->empresa_id)->whereIn('dni', $trabajadores->pluck('dni')->filter())
            ->whereNull('fin')->whereNull('anulado_en')->get()->keyBy('dni');

        $filas = [];
        $porPersona = [];
        $porEstado = [];
        $vacio = ['paradas' => 0, 'minutos' => 0, 'fechas' => []];
        $sumar = fn (array $x, int $id, array $r) => [
            'paradas' => $x['paradas'] + 1,
            'minutos' => $x['minutos'] + $r['minutos'],
            'fechas' => $x['fechas'] + array_fill_keys(array_map(fn ($f) => "$id|$f", $r['fechas']), true),
        ];
        foreach ($paradas as $e) {
            $t = $trabajadores[$e->trabajador_id];
            $r = $e->enRango($d, $h, $turnos[$t->rrhh_turno_id] ?? null);
            if (! $r) {
                continue;
            }
            $filas[] = $e->paraLista() + [
                'trabajador_id' => $e->trabajador_id, 'codigo' => $t->codigo, 'nombre_completo' => $e->nombre_completo, 'dni' => $e->dni, 'cargo' => $e->cargo,
                'operador' => EstadoPersonal::TIPOS_OPERADOR[$e->operador_tipo],
                'minutos_rango' => $r['minutos'], 'dias_rango' => count($r['fechas']),
            ];
            if ($e->anulado_en) {
                continue;
            }
            $porPersona[$t->id] = $sumar($porPersona[$t->id] ?? $vacio, $t->id, $r);
            $porEstado[$e->rrhh_leyenda_estado_id] = $sumar($porEstado[$e->rrhh_leyenda_estado_id] ?? $vacio, $t->id, $r);
        }
        $suma = fn (?array $x) => ['paradas' => $x['paradas'] ?? 0, 'minutos' => $x['minutos'] ?? 0, 'dias' => count($x['fechas'] ?? [])];

        $personal = $trabajadores->map(function (Trabajador $t) use ($abiertas, $porPersona, $suma) {
            $actual = $t->dni ? $abiertas->get($t->dni) : null;

            return [
                'trabajador_id' => $t->id, 'codigo' => $t->codigo, 'nombre_completo' => $t->nombre_completo, 'dni' => $t->dni, 'cargo' => $t->cargo,
                'operador' => EstadoPersonal::TIPOS_OPERADOR[$t->operador_tipo] ?? null,
                'vigente' => $t->activo && $t->operador_tipo !== null,
                'actual' => $actual?->paraLista(),
            ] + $suma($porPersona[$t->id] ?? null);
        })->values();
        $vigentes = $personal->where('vigente', true);
        $leyenda = collect(RrhhConfiguracion::leyendaEstado($p->empresa_id));

        return [
            'proyecto' => ['id' => $p->id, 'codigo' => $p->codigo, 'nombre' => $p->nombre],
            'desde' => $d->toDateString(),
            'hasta' => $h->toDateString(),
            'ahora' => CarbonImmutable::now(EstadoPersonal::ZONA)->format('Y-m-d H:i'),
            'leyenda' => $leyenda->values()->all(),
            'personal' => $personal->all(),
            'paradas' => $filas,
            'por_estado' => $leyenda->where('trabajando', false)->map(fn ($l) => $l + $suma($porEstado[$l['id']] ?? null))
                ->filter(fn ($l) => $l['activo'] || $l['paradas'])->values()->all(),
            'resumen' => [
                'operadores' => $vigentes->count(),
                'parados' => $vigentes->whereNotNull('actual')->count(),
                'trabajando' => $vigentes->whereNull('actual')->count(),
                'paradas' => array_sum(array_column($porPersona, 'paradas')),
                'minutos' => array_sum(array_column($porPersona, 'minutos')),
                'dias' => $personal->sum('dias'),
            ],
        ];
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} las dos fechas, a las 00:00 de Lima */
    private static function rango(mixed $desde, mixed $hasta): array
    {
        $r = [];
        $err = [];
        foreach (['desde' => $desde, 'hasta' => $hasta] as $k => $v) {
            if (! is_string($v) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || (int) $m[1] < 2000) {
                $err[$k] = 'Elige la fecha '.mb_strtoupper($k).'.';
            } else {
                $r[] = CarbonImmutable::createFromFormat('!Y-m-d', $v, EstadoPersonal::ZONA);
            }
        }
        if (! $err && $r[1]->lt($r[0])) {
            $err['hasta'] = 'HASTA no puede ser antes que DESDE.';
        } elseif (! $err && $r[0]->diffInDays($r[1]) >= self::MAX_DIAS) {
            $err['hasta'] = 'El rango puede tener hasta un año.';
        }
        if ($err) {
            throw ValidationException::withMessages($err);
        }

        return $r;
    }
}
