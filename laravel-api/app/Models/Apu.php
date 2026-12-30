<?php

namespace App\Models;

use App\Services\PedidoPorPartida;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Análisis de precio unitario (APU) de una partida del presupuesto. El
 * sistema calcula siempre, a partir de lo que escribe la persona:
 * - recursos por hora (HH, HM) con cuadrilla: cantidad = cuadrilla × jornada ÷
 *   rendimiento (el de MO o el de EQ);
 * - recursos en «%MO»: precio = suma de la mano de obra de la partida;
 * - parcial = cantidad × precio; precio de la partida = suma de parciales.
 * Un recurso «solo detalle» no tiene precio: no suma y su cantidad es la
 * escrita, sin multiplicarla por el metrado. Es detalle de otro de su sección
 * (detalle_de): en los materiales se pide el detalle y no el original.
 * El precio de la partida en el presupuesto es el de su APU.
 */
class Apu extends Model
{
    /** Secciones de la hoja, en su orden: clave => título. */
    public const TIPOS = [
        'mano_obra' => 'MANO DE OBRA',
        'material' => 'INSUMOS MATERIALES',
        'herramienta' => 'HERRAMIENTAS MANUALES',
        'equipo' => 'EQUIPOS',
        'subcontrato' => 'SUBCONTRATOS',
    ];

    private const UNIDADES_HORA = ['HH', 'HM', 'HE', 'H', 'HR', 'HORA', 'HORAS'];

    /** Todo lo fija guardarVarios(). */
    protected $fillable = [];

    protected function casts(): array
    {
        return ['rendimiento_mo' => 'decimal:4', 'rendimiento_eq' => 'decimal:4', 'precio' => 'decimal:4'];
    }

    public function partida(): BelongsTo
    {
        return $this->belongsTo(PresupuestoPartida::class, 'presupuesto_partida_id');
    }

    public function recursos(): HasMany
    {
        return $this->hasMany(ApuRecurso::class)->orderBy('orden');
    }

    public static function esPorcentaje(?string $unidad): bool
    {
        return str_starts_with(trim((string) $unidad), '%');
    }

    /** ¿Se mide en horas (HH, HM)? */
    public static function enHoras(?string $unidad): bool
    {
        return in_array(mb_strtoupper(rtrim(trim((string) $unidad), '.')), self::UNIDADES_HORA, true);
    }

    /** ¿Su cantidad la calcula el sistema con la cuadrilla y el rendimiento? */
    public static function porCuadrilla(array $recurso, ?string $rendimiento): bool
    {
        return in_array($recurso['tipo'], ['mano_obra', 'equipo'], true)
            && self::enHoras($recurso['unidad'])
            && $recurso['cuadrilla'] !== null && $rendimiento !== null && bccomp($rendimiento, '0', 4) > 0;
    }

    /**
     * Calcula cantidades, parciales y el precio de la partida.
     *
     * @param  array<int, array<string, mixed>>  $recursos  tipo, descripcion, unidad, cuadrilla, cantidad, precio (números como texto)
     * @return array{recursos: array<int, array<string, mixed>>, precio: string}
     */
    public static function calcular(array $recursos, ?string $rendimientoMo, ?string $rendimientoEq, string $jornada): array
    {
        $manoObra = '0';
        foreach ($recursos as &$r) {
            if ($r['detalle'] ?? false) {
                $r['precio'] = '0.000000';
            }
            $rendimiento = $r['tipo'] === 'mano_obra' ? $rendimientoMo : $rendimientoEq;
            if (! ($r['detalle'] ?? false) && self::porCuadrilla($r, $rendimiento)) {
                $r['cantidad'] = self::redondear(bcdiv(bcmul((string) $r['cuadrilla'], $jornada, 12), $rendimiento, 12), 8);
            }
            if (! self::esPorcentaje($r['unidad'])) {
                $r['parcial'] = self::redondear(bcmul((string) $r['cantidad'], (string) $r['precio'], 14), 6);
                if ($r['tipo'] === 'mano_obra') {
                    $manoObra = bcadd($manoObra, $r['parcial'], 6);
                }
            }
        }
        unset($r);
        $precio = '0';
        foreach ($recursos as &$r) {
            if (self::esPorcentaje($r['unidad'])) {
                $r['precio'] = bcadd($manoObra, '0', 6);
                $r['parcial'] = self::redondear(bcmul((string) $r['cantidad'], $manoObra, 14), 6);
            }
            $precio = bcadd($precio, $r['parcial'], 6);
        }
        unset($r);

        return ['recursos' => $recursos, 'precio' => self::redondear($precio, 4)];
    }

    /**
     * Revisa lo que se escribió en la pantalla para un APU y lo deja listo
     * para guardarVarios(). Mismas reglas que la hoja de Excel (ApusExcel).
     * Los errores van como rendimiento_mo, rendimiento_eq y recursos.N.campo.
     *
     * @param  array<string, mixed>  $datos  rendimiento_unidad, rendimiento_mo, rendimiento_eq, recursos
     * @return array<string, mixed>
     */
    public static function limpiar(array $datos, PresupuestoPartida $partida, string $jornada): array
    {
        $errores = [];
        $numero = function (mixed $v, int $decimales, string $clave, string $que) use (&$errores): ?string {
            $v = is_float($v) ? sprintf('%.10F', $v) : (is_scalar($v) ? trim((string) $v) : '');
            if ($v === '') {
                return null;
            }
            if (! preg_match('/^\d{1,9}(\.\d+)?$/', $v)) {
                $errores[$clave] = "$que no es un número válido (usa punto decimal: 1500.50).";

                return null;
            }

            return self::redondear($v, $decimales);
        };
        $texto = fn (mixed $v) => is_scalar($v) ? trim(preg_replace('/\s+/u', ' ', (string) $v)) : '';

        $r = ['partida_id' => $partida->id, 'rendimiento_unidad' => $texto($datos['rendimiento_unidad'] ?? null) ?: null, 'recursos' => []];
        if (mb_strlen((string) $r['rendimiento_unidad']) > 30) {
            $errores['rendimiento_unidad'] = 'La unidad del rendimiento tiene más de 30 caracteres.';
        }
        foreach (['rendimiento_mo' => 'El rendimiento de mano de obra', 'rendimiento_eq' => 'El rendimiento de equipos'] as $c => $que) {
            $r[$c] = $numero($datos[$c] ?? null, 4, $c, $que);
            if ($r[$c] !== null && bccomp($r[$c], '0', 4) <= 0) {
                $errores[$c] = "$que debe ser mayor que 0.";
            }
        }
        // En el orden de la hoja: por secciones.
        $orden = array_flip(array_keys(self::TIPOS));
        $originales = [];
        foreach (array_values($datos['recursos'] ?? []) as $i => $x) {
            $clave = "recursos.$i";
            $tipo = is_string($x['tipo'] ?? null) ? $x['tipo'] : '';
            $nombre = $texto($x['descripcion'] ?? null);
            $unidad = $texto($x['unidad'] ?? null);
            $donde = $nombre === '' ? 'Un recurso' : "«{$nombre}»";
            if (! isset($orden[$tipo])) {
                $errores["$clave.tipo"] = "$donde: la sección no es válida.";

                continue;
            }
            if ($nombre === '' || mb_strlen($nombre) > 300) {
                $errores["$clave.descripcion"] = $nombre === '' ? 'Falta la descripción de un recurso en '.self::TIPOS[$tipo].'.' : 'La descripción de un recurso tiene más de 300 caracteres.';
            }
            if ($unidad === '' || mb_strlen($unidad) > 20) {
                $errores["$clave.unidad"] = "$donde: ".($unidad === '' ? 'falta la unidad de medida.' : 'la unidad tiene más de 20 caracteres.');
            }
            $recurso = [
                'tipo' => $tipo, 'descripcion' => $nombre, 'unidad' => $unidad,
                'cuadrilla' => in_array($tipo, ['mano_obra', 'equipo'], true) ? $numero($x['cuadrilla'] ?? null, 4, "$clave.cuadrilla", "$donde: la cuadrilla") : null,
                'cantidad' => $numero($x['cantidad'] ?? null, 8, "$clave.cantidad", "$donde: la cantidad"),
                'precio' => $numero($x['precio'] ?? null, 6, "$clave.precio", "$donde: el precio"),
            ];
            // Un material sin precio es detalle; los demás, solo si se agregó como detalle: así no se escapa un precio olvidado.
            $recurso['detalle'] = $tipo === 'material' ? ! self::esPorcentaje($unidad) && $texto($x['precio'] ?? null) === '' : (bool) ($x['detalle'] ?? false);
            if ($recurso['detalle']) {
                if (self::esPorcentaje($unidad)) {
                    $errores["$clave.unidad"] = "$donde: un detalle no va en porcentaje. Escribe su unidad (UND, HH…).";
                }
                $recurso['precio'] = '0.000000';
                $recurso['cuadrilla'] = null;
                $recurso['cantidad'] ??= '0.00000000';
                $recurso['detalle_de'] = is_numeric($x['detalle_de'] ?? null) ? (int) $x['detalle_de'] : null; // qué fila; abajo, su clave
            } elseif ($tipo !== 'material' || ! self::esPorcentaje($unidad)) {
                $originales[$i] = [$tipo, ApuComplemento::clave($nombre, $unidad)];
            }
            if ($recurso['cantidad'] === null && ! self::porCuadrilla($recurso, $tipo === 'mano_obra' ? $r['rendimiento_mo'] : $r['rendimiento_eq'])) {
                $errores["$clave.cantidad"] ??= "$donde: falta la cantidad".($recurso['cuadrilla'] !== null ? ' (o el rendimiento, para calcularla con la cuadrilla).' : '.');
            }
            if (self::esPorcentaje($unidad)) {
                if ($recurso['cantidad'] !== null && bccomp($recurso['cantidad'], '1', 8) > 0) {
                    $errores["$clave.cantidad"] = "$donde: el porcentaje no puede pasar de 100 %.";
                }
            } elseif ($recurso['precio'] === null) {
                $errores["$clave.precio"] ??= "$donde: falta el precio.";
            }
            $r['recursos'][] = $recurso;
        }
        foreach ($r['recursos'] as &$recurso) {
            // Un material puede ser detalle de ninguno; los demás necesitan otro con precio en su sección, como en el Excel.
            if ($recurso['detalle'] && $recurso['tipo'] !== 'material' && ! in_array($recurso['tipo'], array_column($originales, 0), true)) {
                $errores['recursos'] = "«{$recurso['descripcion']}»: en ".self::TIPOS[$recurso['tipo']].' no hay un recurso con precio del que sea detalle. Agrégalo «Con precio».';
            }
            if (($recurso['detalle_de'] ?? null) !== null) {
                [$tipo, $clave] = $originales[$recurso['detalle_de']] ?? [null, null];
                $recurso['detalle_de'] = $tipo === $recurso['tipo'] ? $clave : null; // solo de su misma sección
            }
        }
        unset($recurso);
        if (! array_filter($r['recursos'], fn ($x) => ! $x['detalle']) && ! $errores) {
            $errores['recursos'] = $r['recursos'] ? 'Agrega al menos un recurso con precio al APU.' : 'Agrega al menos un recurso al APU.';
        }
        if ($errores) {
            throw ValidationException::withMessages($errores);
        }
        usort($r['recursos'], fn ($a, $b) => $orden[$a['tipo']] <=> $orden[$b['tipo']]);

        $precio = self::calcular($r['recursos'], $r['rendimiento_mo'], $r['rendimiento_eq'], $jornada)['precio'];
        if (bccomp($precio, '999999999', 4) > 0 || bccomp(bcmul($precio, $partida->metrado ?? '0', 4), '999999999999', 4) > 0) {
            throw ValidationException::withMessages(['recursos' => 'El precio de la partida sale demasiado grande: revisa las cantidades y los precios.']);
        }

        return $r;
    }

    /**
     * Guarda los APUs de esas partidas (reemplaza el que tuvieran) y pone sus
     * precios en el presupuesto. Los APUs de otras partidas se conservan; si
     * cambia la jornada, se vuelven a calcular con la nueva. Sin jornada, queda
     * la que tenía el presupuesto. $conMotivo: solo lo pasa Presupuesto::modificar.
     *
     * @param  array<int, array<string, mixed>>  $apus  partida_id, rendimiento_unidad, rendimiento_mo, rendimiento_eq, recursos
     */
    public static function guardarVarios(Empleado $quien, Presupuesto $presupuesto, array $apus, ?string $jornada = null, bool $conMotivo = false): Presupuesto
    {
        return DB::transaction(function () use ($quien, $presupuesto, $apus, $jornada, $conMotivo) {
            $presupuesto = Presupuesto::whereKey($presupuesto->id)->lockForUpdate()->firstOrFail();
            $presupuesto->exigirBaseAbierta($conMotivo);
            $jornada ??= $presupuesto->jornada;
            $otraJornada = bccomp($jornada, (string) $presupuesto->jornada, 2) !== 0;
            $presupuesto->jornada = $jornada;
            $presupuesto->actualizado_por = $quien->id;
            $presupuesto->actualizado_nombre = $quien->nombre_completo;
            $presupuesto->save();

            $partidas = $presupuesto->partidas()->where('es_titulo', false)->pluck('id')->flip();
            foreach ($apus as $a) {
                abort_unless($partidas->has($a['partida_id']), 422, 'El presupuesto cambió mientras trabajabas en los APUs. Vuelve a abrirlo e inténtalo otra vez.');
                $apu = self::firstWhere('presupuesto_partida_id', $a['partida_id']) ?? new self;
                $apu->presupuesto_partida_id = $a['partida_id'];
                foreach (['rendimiento_unidad', 'rendimiento_mo', 'rendimiento_eq'] as $c) {
                    $apu->{$c} = $a[$c];
                }
                $apu->actualizado_por = $quien->id;
                $apu->actualizado_nombre = $quien->nombre_completo;
                $apu->save();
                // El Excel no dice de qué recurso es cada detalle: se conserva lo que había.
                $tenian = $apu->recursos()->where('detalle', true)->get()->mapWithKeys(fn (ApuRecurso $r) => [PedidoPorPartida::claveRecurso($r) => $r->detalle_de]);
                $apu->recursos()->delete();
                $apu->ponerRecursos(array_map(fn ($r) => ($r['detalle'] ?? false) ? $r + ['detalle_de' => $tenian[$r['tipo'].'|'.ApuComplemento::clave($r['descripcion'], $r['unidad'])] ?? null] : $r, $a['recursos']), $jornada);
            }
            // Los que no vinieron siguen, pero con la jornada de ahora.
            $venian = array_column($apus, 'partida_id');
            $otros = $otraJornada ? self::whereIn('presupuesto_partida_id', $partidas->keys()->diff($venian))->with('recursos')->get() : [];
            foreach ($otros as $apu) {
                $recursos = $apu->recursos->map(fn (ApuRecurso $r) => $r->only(['tipo', 'descripcion', 'unidad', 'cuadrilla', 'cantidad', 'precio', 'detalle', 'detalle_de']))->all();
                $apu->recursos()->delete();
                $apu->ponerRecursos($recursos, $jornada);
            }
            $presupuesto->tomarPreciosDeApus();

            return $presupuesto->fresh();
        });
    }

    private function ponerRecursos(array $recursos, string $jornada): void
    {
        $r = self::calcular($recursos, $this->rendimiento_mo, $this->rendimiento_eq, $jornada);
        $ahora = now();
        ApuRecurso::insert(array_map(fn ($x, $i) => [
            'apu_id' => $this->id, 'orden' => $i + 1, 'tipo' => $x['tipo'], 'descripcion' => $x['descripcion'], 'unidad' => $x['unidad'],
            'cuadrilla' => $x['cuadrilla'], 'cantidad' => $x['cantidad'], 'precio' => $x['precio'], 'parcial' => $x['parcial'], 'detalle' => $x['detalle'] ?? false, 'detalle_de' => $x['detalle_de'] ?? null,
            'created_at' => $ahora, 'updated_at' => $ahora,
        ], array_values($r['recursos']), array_keys(array_values($r['recursos']))));
        $this->precio = $r['precio'];
        $this->save();
    }

    /** Redondeo de un número no negativo en texto. */
    public static function redondear(string $n, int $decimales): string
    {
        return bcadd($n, '0.'.str_repeat('0', $decimales).'5', $decimales);
    }
}
