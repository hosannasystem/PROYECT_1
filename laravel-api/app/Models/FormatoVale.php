<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Control del formato impreso de cada vale («versión 1», «fecha de
 * aprobación 01/12/2026»), uno por empresa y tipo (salida / entrada). Lo
 * configura el gerente; sin configurar: versión 1 y sin fecha.
 */
class FormatoVale extends Model
{
    use PerteneceAEmpresa;

    public const VERSION_INICIAL = '1';

    protected $table = 'formatos_vale';

    /** Todo lo fija guardar(). */
    protected $fillable = [];

    protected function casts(): array
    {
        return ['fecha_aprobacion' => 'date:Y-m-d'];
    }

    /** @return array{tipo: string, texto: string, version: string, fecha_aprobacion: ?string} */
    public static function de(int $empresaId, string $tipo): array
    {
        $f = self::where('empresa_id', $empresaId)->where('tipo', $tipo)->first();

        return [
            'tipo' => $tipo,
            'texto' => ValeFlujo::TIPOS[$tipo] ?? $tipo,
            'version' => $f?->version ?? self::VERSION_INICIAL,
            'fecha_aprobacion' => $f?->fecha_aprobacion?->toDateString(),
        ];
    }

    public static function guardar(int $empresaId, string $tipo, ?string $version, ?string $fecha): self
    {
        $errores = [];
        if (! isset(ValeFlujo::TIPOS[$tipo])) {
            $errores['tipo'] = 'Tipo de vale no válido.';
        }
        $version = mb_strtoupper(trim((string) $version));
        if ($version === '') {
            $errores['version'] = 'Escribe la versión del formato.';
        } elseif (mb_strlen($version) > 10) {
            $errores['version'] = 'La versión puede tener hasta 10 caracteres.';
        }
        $fecha = $fecha === null || trim($fecha) === '' ? null : trim($fecha);
        if ($fecha !== null && (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || ! checkdate((int) substr($fecha, 5, 2), (int) substr($fecha, 8, 2), (int) substr($fecha, 0, 4)))) {
            $errores['fecha_aprobacion'] = 'Fecha no válida.';
        }
        if ($errores) {
            throw ValidationException::withMessages($errores);
        }
        $f = self::where('empresa_id', $empresaId)->where('tipo', $tipo)->first() ?? new self;
        $f->empresa_id = $empresaId;
        $f->tipo = $tipo;
        $f->version = $version;
        $f->fecha_aprobacion = $fecha;
        $f->save();

        return $f;
    }
}
