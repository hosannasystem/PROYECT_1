<?php

namespace App\Services;

use App\Models\Comprobante;
use App\Models\Orden;
use App\Models\Requerimiento;
use App\Models\TipoComprobante;
use Carbon\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Reglas del comprobante que registra el proveedor (Bloque E3):
 * - tipo de comprobante activo de la empresa; serie (letras y números, en
 *   MAYÚSCULAS) y número (solo dígitos); fecha de emisión que no sea futura
 *   y fecha de vencimiento, que no sea anterior a la emisión;
 * - monto mayor que 0 y que no pase lo que falta facturar de la orden;
 * - detracción opcional: si se llena, detracción + corriente = monto y el
 *   código de la cuenta de detracciones es obligatorio; tasa opcional;
 * - guía opcional: serie, número y fecha juntos;
 * - informe opcional: número y fecha juntos, solo si el proveedor es una
 *   persona (el que sustenta el servicio que prestó);
 * - el mismo comprobante (tipo + serie + número) no se repite para el
 *   proveedor mientras no esté anulado.
 */
class ReglasComprobante
{
    /**
     * Valida y deja los datos listos para guardar.
     *
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public static function validar(array $datos, Orden $orden, ?Comprobante $actual = null): array
    {
        $d = self::normalizar($datos);
        $hoy = Carbon::now(Requerimiento::ZONA)->toDateString();

        $v = Validator::make($d, [
            'tipo_comprobante_id' => ['required', 'integer'],
            'serie' => ['required', 'string', 'max:10', 'regex:/^[A-Z0-9]+$/'],
            'numero' => ['required', 'string', 'max:20', 'regex:/^\d+$/'],
            'fecha_emision' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$hoy],
            'fecha_vencimiento' => ['required', 'date_format:Y-m-d', 'after_or_equal:fecha_emision'],
            'monto' => ['required', 'numeric', 'gt:0', 'max:999999999999', 'decimal:0,2'],
            'detraccion_tasa' => ['nullable', 'numeric', 'gt:0', 'max:100', 'decimal:0,2'],
            'detraccion' => ['nullable', 'numeric', 'gt:0', 'max:999999999999', 'decimal:0,2'],
            'corriente' => ['nullable', 'numeric', 'min:0', 'max:999999999999', 'decimal:0,2'],
            'detraccion_cuenta' => ['nullable', 'string', 'max:30', 'regex:/^[A-Z0-9\-]+$/'],
            'guia_serie' => ['nullable', 'string', 'max:10', 'regex:/^[A-Z0-9]+$/'],
            'guia_numero' => ['nullable', 'string', 'max:20', 'regex:/^\d+$/'],
            'guia_fecha' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.$hoy],
            'informe_numero' => ['nullable', 'string', 'max:30', 'regex:/^[A-Z0-9][A-Z0-9\-\/.]*$/'],
            'informe_fecha' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.$hoy],
        ], [
            'tipo_comprobante_id.required' => 'Elige el tipo de comprobante.',
            'serie.required' => 'Escribe la serie (por ejemplo E001).',
            'serie.regex' => 'La serie lleva solo letras y números (por ejemplo E001).',
            'numero.required' => 'Escribe el número del comprobante.',
            'numero.regex' => 'El número lleva solo dígitos.',
            'fecha_emision.required' => 'Escribe la fecha de emisión.',
            'fecha_emision.before_or_equal' => 'La fecha de emisión no puede ser futura.',
            'fecha_vencimiento.required' => 'Escribe la fecha de vencimiento.',
            'fecha_vencimiento.after_or_equal' => 'La fecha de vencimiento no puede ser anterior a la emisión.',
            'monto.required' => 'Escribe el monto.',
            'monto.gt' => 'El monto debe ser mayor que 0.',
            'monto.decimal' => 'El monto lleva hasta 2 decimales.',
            'detraccion.gt' => 'La detracción debe ser mayor que 0.',
            'detraccion.decimal' => 'La detracción lleva hasta 2 decimales.',
            'corriente.decimal' => 'El monto corriente lleva hasta 2 decimales.',
            'detraccion_tasa.max' => 'La tasa va de 0 a 100 %.',
            'detraccion_cuenta.regex' => 'El código de la cuenta lleva solo letras, números y guiones.',
            'guia_serie.regex' => 'La serie de la guía lleva solo letras y números (por ejemplo T001).',
            'guia_numero.regex' => 'El número de la guía lleva solo dígitos.',
            'guia_fecha.before_or_equal' => 'La fecha de la guía no puede ser futura.',
            'informe_numero.regex' => 'El número del informe lleva letras, números, guiones, puntos o barras (por ejemplo 001-2026).',
            'informe_fecha.before_or_equal' => 'La fecha del informe no puede ser futura.',
        ], [
            'serie' => 'serie', 'numero' => 'número', 'monto' => 'monto', 'detraccion' => 'detracción', 'corriente' => 'corriente',
            'detraccion_cuenta' => 'código de la cuenta', 'detraccion_tasa' => 'tasa', 'guia_serie' => 'serie de la guía',
            'guia_numero' => 'número de la guía', 'guia_fecha' => 'fecha de la guía',
            'informe_numero' => 'número del informe', 'informe_fecha' => 'fecha del informe',
        ]);

        $v->after(function ($v) use ($d, $orden, $actual) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            // Tipo de comprobante de la empresa y activo.
            $tipo = TipoComprobante::where('empresa_id', $orden->empresa_id)->whereKey($d['tipo_comprobante_id'])->first();
            if (! $tipo || (! $tipo->activo && $actual?->tipo_comprobante_id !== $tipo->id)) {
                $v->errors()->add('tipo_comprobante_id', 'Ese tipo de comprobante no está disponible.');
            }
            // Monto: no pasa lo que falta facturar.
            $pendiente = Comprobante::pendienteDe($orden, $actual?->id);
            if ((float) $d['monto'] > $pendiente + 0.001) {
                $v->errors()->add('monto', 'El monto pasa lo que falta facturar de la orden ('.number_format($pendiente, 2, '.', ',').').');
            }
            // Detracción: todo o nada; detracción + corriente = monto.
            $llenos = array_filter(['detraccion' => $d['detraccion'], 'corriente' => $d['corriente'], 'detraccion_cuenta' => $d['detraccion_cuenta'], 'detraccion_tasa' => $d['detraccion_tasa']],
                fn ($x) => $x !== null);
            if ($llenos) {
                foreach (['detraccion' => 'Escribe el monto de la detracción.', 'corriente' => 'Escribe el monto corriente.',
                    'detraccion_cuenta' => 'Escribe el código de la cuenta de detracciones.'] as $campo => $msg) {
                    if ($d[$campo] === null) {
                        $v->errors()->add($campo, $msg);
                    }
                }
                if ($d['detraccion'] !== null && $d['corriente'] !== null
                    && abs(round((float) $d['detraccion'] + (float) $d['corriente'], 2) - round((float) $d['monto'], 2)) > 0.001) {
                    $v->errors()->add('corriente', 'La detracción más el corriente debe dar el monto ('.number_format((float) $d['monto'], 2, '.', ',').').');
                }
            }
            // Guía: los tres datos juntos.
            $guia = array_filter(['guia_serie' => $d['guia_serie'], 'guia_numero' => $d['guia_numero'], 'guia_fecha' => $d['guia_fecha']], fn ($x) => $x !== null);
            if ($guia && count($guia) < 3) {
                foreach (['guia_serie' => 'Escribe la serie de la guía.', 'guia_numero' => 'Escribe el número de la guía.', 'guia_fecha' => 'Escribe la fecha de la guía.'] as $campo => $msg) {
                    if ($d[$campo] === null) {
                        $v->errors()->add($campo, $msg);
                    }
                }
            }
            // Informe: los dos datos juntos, y solo de una persona.
            if ($d['informe_numero'] !== null || $d['informe_fecha'] !== null) {
                if (! $orden->proveedor->esPersona()) {
                    $v->errors()->add('informe_numero', 'El informe es solo para personas que prestaron un servicio.');
                } elseif ($d['informe_numero'] === null) {
                    $v->errors()->add('informe_numero', 'Escribe el número del informe.');
                } elseif ($d['informe_fecha'] === null) {
                    $v->errors()->add('informe_fecha', 'Escribe la fecha del informe.');
                }
            }
            // Mismo comprobante, una sola vez.
            if ($tipo && Comprobante::where('empresa_id', $orden->empresa_id)->where('proveedor_id', $orden->proveedor_id)
                ->where('tipo_comprobante_id', $tipo->id)->where('serie', $d['serie'])->where('numero', $d['numero'])
                ->where('estado', '<>', Comprobante::ANULADO)->when($actual, fn ($q) => $q->whereKeyNot($actual->id))->exists()) {
                $v->errors()->add('numero', "Ya registraste el comprobante {$d['serie']}-{$d['numero']}.");
            }
        });
        $v->validate();

        return [
            'tipo_comprobante_id' => (int) $d['tipo_comprobante_id'],
            'serie' => $d['serie'],
            'numero' => $d['numero'],
            'fecha_emision' => $d['fecha_emision'],
            'fecha_vencimiento' => $d['fecha_vencimiento'],
            'monto' => round((float) $d['monto'], 2),
            'detraccion_tasa' => $d['detraccion_tasa'] === null ? null : round((float) $d['detraccion_tasa'], 2),
            'detraccion' => $d['detraccion'] === null ? null : round((float) $d['detraccion'], 2),
            'corriente' => $d['corriente'] === null ? null : round((float) $d['corriente'], 2),
            'detraccion_cuenta' => $d['detraccion_cuenta'],
            'guia_serie' => $d['guia_serie'],
            'guia_numero' => $d['guia_numero'],
            'guia_fecha' => $d['guia_fecha'],
            'informe_numero' => $d['informe_numero'],
            'informe_fecha' => $d['informe_fecha'],
        ];
    }

    /** Textos sin espacios de más y en MAYÚSCULAS; vacíos → null. */
    private static function normalizar(array $datos): array
    {
        $texto = function ($v, bool $mayus = true) {
            if ($v === null || is_array($v)) {
                return $v === null ? null : $v;
            }
            $v = preg_replace('/\s+/u', '', (string) $v);

            return $v === '' ? null : ($mayus ? mb_strtoupper($v) : $v);
        };
        $num = fn ($v) => ($v === null || $v === '') ? null : $v;

        return [
            'tipo_comprobante_id' => $datos['tipo_comprobante_id'] ?? null,
            'serie' => $texto($datos['serie'] ?? null),
            'numero' => $texto($datos['numero'] ?? null, false),
            'fecha_emision' => $num($datos['fecha_emision'] ?? null),
            'fecha_vencimiento' => $num($datos['fecha_vencimiento'] ?? null),
            'monto' => $num($datos['monto'] ?? null),
            'detraccion_tasa' => $num($datos['detraccion_tasa'] ?? null),
            'detraccion' => $num($datos['detraccion'] ?? null),
            'corriente' => $num($datos['corriente'] ?? null),
            'detraccion_cuenta' => $texto($datos['detraccion_cuenta'] ?? null),
            'guia_serie' => $texto($datos['guia_serie'] ?? null),
            'guia_numero' => $texto($datos['guia_numero'] ?? null, false),
            'guia_fecha' => $num($datos['guia_fecha'] ?? null),
            'informe_numero' => $texto($datos['informe_numero'] ?? null),
            'informe_fecha' => $num($datos['informe_fecha'] ?? null),
        ];
    }
}
