<?php

namespace App\Services;

use App\Models\CuentaBancariaProveedor;
use App\Models\Moneda;
use App\Models\Proveedor;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Reglas de los datos que llena el proveedor (hojas «Datos generales» y
 * «Datos bancarios»): cómo se limpian y qué se revisa. Las mismas para el
 * registro con el link y para cuando el proveedor corrige sus datos.
 */
class ReglasProveedor
{
    public const MAX_CUENTAS = 20;

    private const NOMBRES = [
        'ruc' => 'RUC',
        'razon_social' => 'razón social',
        'direccion' => 'dirección',
        'distrito' => 'distrito',
        'provincia' => 'provincia',
        'departamento' => 'departamento',
        'celular' => 'celular',
        'correo' => 'correo',
        'fecha_inicio_actividad' => 'fecha de inicio de actividad',
        'actividad_1' => 'actividad 1',
        'ciiu_1' => 'CIIU 1',
        'actividad_2' => 'actividad 2',
        'ciiu_2' => 'CIIU 2',
        'actividad_3' => 'actividad 3',
        'ciiu_3' => 'CIIU 3',
        'comentario' => 'comentario',
        'password' => 'clave',
        'cuentas' => 'cuentas bancarias',
        'cuentas.*.banco' => 'banco',
        'cuentas.*.nomenclatura' => 'nomenclatura',
        'cuentas.*.numero_cuenta' => 'número de cuenta',
        'cuentas.*.cci' => 'CCI',
        'cuentas.*.moneda_id' => 'moneda',
    ];

    /**
     * Mayúsculas y sin espacios de más; correo en minúsculas; en RUC,
     * celular, CIIU, número de cuenta y CCI se quitan los espacios. Vacío → null.
     */
    public static function normalizarDatos(array $d): array
    {
        $texto = fn ($v) => ($v = mb_strtoupper(preg_replace('/\s+/u', ' ', trim((string) $v)))) === '' ? null : $v;
        $numero = fn ($v) => ($v = preg_replace('/\s+/u', '', (string) $v)) === '' ? null : $v;

        foreach (['razon_social', 'direccion', 'distrito', 'provincia', 'departamento', 'actividad_1', 'actividad_2', 'actividad_3', 'comentario'] as $c) {
            if (array_key_exists($c, $d)) {
                $d[$c] = is_string($d[$c]) || $d[$c] === null ? $texto($d[$c]) : $d[$c];
            }
        }
        foreach (['ruc', 'celular', 'ciiu_1', 'ciiu_2', 'ciiu_3'] as $c) {
            if (array_key_exists($c, $d) && (is_string($d[$c]) || is_int($d[$c]) || $d[$c] === null)) {
                $d[$c] = $numero($d[$c]);
            }
        }
        if (array_key_exists('correo', $d) && is_string($d['correo'])) {
            $d['correo'] = mb_strtolower(trim($d['correo'])) ?: null;
        }
        if (array_key_exists('fecha_inicio_actividad', $d) && $d['fecha_inicio_actividad'] === '') {
            $d['fecha_inicio_actividad'] = null;
        }

        return $d;
    }

    public static function normalizarCuentas(array $cuentas): array
    {
        $texto = fn ($v) => ($v = mb_strtoupper(preg_replace('/\s+/u', ' ', trim((string) $v)))) === '' ? null : $v;
        $numero = fn ($v) => ($v = preg_replace('/\s+/u', '', (string) $v)) === '' ? null : $v;

        return array_map(function ($c) use ($texto, $numero) {
            if (! is_array($c)) {
                return $c;
            }
            foreach (['banco', 'nomenclatura'] as $k) {
                if (array_key_exists($k, $c) && (is_string($c[$k]) || $c[$k] === null)) {
                    $c[$k] = $texto($c[$k]);
                }
            }
            // «DETRACCION» sin tilde también vale.
            if (($c['nomenclatura'] ?? null) === 'DETRACCION') {
                $c['nomenclatura'] = 'DETRACCIÓN';
            }
            foreach (['numero_cuenta', 'cci'] as $k) {
                if (array_key_exists($k, $c) && (is_string($c[$k]) || is_int($c[$k]) || $c[$k] === null)) {
                    $c[$k] = $numero($c[$k]);
                }
            }

            return $c;
        }, array_values($cuentas));
    }

    /**
     * Revisa los datos generales. `$conRuc`: si el RUC se está registrando
     * (al corregir datos, el RUC ya no cambia). `$ignorarId`: el propio
     * proveedor, para no chocar consigo mismo.
     *
     * @throws ValidationException
     */
    public function validarDatos(array $d, int $empresaId, bool $conRuc = true, ?int $ignorarId = null, array $extra = [], array $mensajesExtra = []): void
    {
        $reglas = [
            'razon_social' => ['required', 'string', 'max:200'],
            'direccion' => ['required', 'string', 'max:200'],
            'distrito' => ['required', 'string', 'max:100'],
            'provincia' => ['required', 'string', 'max:100'],
            'departamento' => ['required', 'string', 'max:100'],
            'celular' => ['required', 'string', 'regex:/^[0-9]{6,15}$/'],
            'correo' => ['required', 'string', 'max:150', 'email'],
            'fecha_inicio_actividad' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'actividad_1' => ['required', 'string', 'max:150'],
            'comentario' => ['nullable', 'string', 'max:500'],
        ];
        foreach ([1, 2, 3] as $n) {
            $reglas["actividad_{$n}"] ??= ['nullable', 'string', 'max:150'];
            $reglas["ciiu_{$n}"] = ['nullable', 'string', 'regex:/^[0-9]{1,10}$/'];
        }
        if ($conRuc) {
            $reglas['ruc'] = ['required', 'string', 'regex:/^[0-9]{11}$/'];
        }

        $validador = Validator::make($d, $reglas + $extra, [
            'ruc.regex' => 'El RUC debe tener 11 números.',
            'celular.regex' => 'El celular solo lleva números (de 6 a 15).',
            'ciiu_1.regex' => 'El CIIU solo lleva números.',
            'ciiu_2.regex' => 'El CIIU solo lleva números.',
            'ciiu_3.regex' => 'El CIIU solo lleva números.',
            'fecha_inicio_actividad.before_or_equal' => 'La fecha de inicio de actividad no puede ser futura.',
            'fecha_inicio_actividad.date_format' => 'Escribe una fecha válida.',
            'actividad_1.required' => 'Escribe al menos la actividad económica principal (según SUNAT).',
            ...$mensajesExtra,
        ], self::NOMBRES);

        $validador->after(function ($v) use ($d, $empresaId, $conRuc, $ignorarId) {
            // Si el RUC ya tiene un error de formato, no se revisa más el RUC.
            if ($conRuc && isset($d['ruc']) && ! $v->errors()->has('ruc')) {
                if (! Proveedor::rucValido($d['ruc'])) {
                    $v->errors()->add('ruc', 'Este RUC no es válido: revisa los números (debe empezar en 10, 15, 16, 17 o 20 y el último dígito no cuadra).');
                } elseif (Proveedor::where('empresa_id', $empresaId)->where('ruc', $d['ruc'])->when($ignorarId, fn ($q) => $q->where('id', '!=', $ignorarId))->exists()) {
                    $v->errors()->add('ruc', 'Este RUC ya está registrado como proveedor de esta empresa. Entra con tu RUC y tu clave.');
                }
            }
            foreach ([1, 2, 3] as $n) {
                if (! empty($d["ciiu_{$n}"]) && empty($d["actividad_{$n}"])) {
                    $v->errors()->add("actividad_{$n}", "Escribe la actividad {$n} de ese CIIU.");
                }
            }
        });

        $validador->validate();
    }

    /**
     * Revisa la lista de cuentas bancarias: datos de cada una, moneda activa
     * de la empresa, CCI de 20 números y sin cuentas repetidas.
     *
     * @throws ValidationException
     */
    public function validarCuentas(array $cuentas, int $empresaId, bool $obligatorias = false, array $monedaPrevia = []): void
    {
        $monedas = Moneda::where('empresa_id', $empresaId)->where('activo', true)->pluck('id')->all();
        // `$monedaPrevia`: índice => moneda que esa cuenta ya tenía (vale aunque se haya desactivado).
        $porCuenta = [];
        foreach ($monedaPrevia as $i => $id) {
            $porCuenta["cuentas.$i.moneda_id"] = ['required', 'integer', 'in:'.implode(',', [...$monedas, $id])];
        }

        $validador = Validator::make(['cuentas' => $cuentas], [
            'cuentas' => [$obligatorias ? 'required' : 'present', 'array', 'max:'.self::MAX_CUENTAS],
            'cuentas.*' => ['array'],
            'cuentas.*.banco' => ['required', 'string', 'max:100'],
            'cuentas.*.nomenclatura' => ['required', 'string', 'in:'.implode(',', CuentaBancariaProveedor::NOMENCLATURAS)],
            'cuentas.*.numero_cuenta' => ['required', 'string', 'max:30', 'regex:/^[0-9][0-9-]*$/'],
            'cuentas.*.cci' => ['nullable', 'string', 'regex:/^[0-9]{'.CuentaBancariaProveedor::LARGO_CCI.'}$/'],
            'cuentas.*.moneda_id' => ['required', 'integer', 'in:'.implode(',', $monedas ?: [0])],
            ...$porCuenta,
        ], [
            'cuentas.required' => 'Agrega al menos una cuenta bancaria.',
            'cuentas.max' => 'Puedes registrar hasta '.self::MAX_CUENTAS.' cuentas.',
            'cuentas.*.nomenclatura.in' => 'Elige AHORROS, CORRIENTE o DETRACCIÓN.',
            'cuentas.*.numero_cuenta.regex' => 'El número de cuenta solo lleva números y guiones.',
            'cuentas.*.cci.regex' => 'El CCI tiene '.CuentaBancariaProveedor::LARGO_CCI.' números.',
            'cuentas.*.moneda_id.in' => 'Elige una moneda de la lista.',
            'cuentas.*.moneda_id.required' => 'Elige la moneda.',
            ...collect($porCuenta)->keys()->mapWithKeys(fn ($k) => ["$k.in" => 'Elige una moneda de la lista.'])->all(),
        ], self::NOMBRES);

        $validador->after(function ($v) use ($cuentas) {
            $vistas = [];
            foreach ($cuentas as $i => $c) {
                if (! is_array($c) || empty($c['banco']) || empty($c['numero_cuenta'])) {
                    continue;
                }
                $clave = $c['banco'].'|'.str_replace('-', '', $c['numero_cuenta']);
                if (isset($vistas[$clave])) {
                    $v->errors()->add("cuentas.$i.numero_cuenta", 'Esta cuenta ya está en la lista (ítem '.($vistas[$clave] + 1).').');
                } else {
                    $vistas[$clave] = $i;
                }
            }
        });

        $validador->validate();
    }

    /** Solo lo que se guarda de cada cuenta. */
    public static function camposCuenta(array $c): array
    {
        return [
            'banco' => $c['banco'],
            'nomenclatura' => $c['nomenclatura'],
            'numero_cuenta' => $c['numero_cuenta'],
            'cci' => $c['cci'] ?? null,
            'moneda_id' => (int) $c['moneda_id'],
        ];
    }
}
