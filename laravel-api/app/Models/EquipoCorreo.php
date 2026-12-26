<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/** Correo al que se envían las actas de inspección de un proyecto. Un adicional sin correo propio usa el de su principal. */
class EquipoCorreo extends Model
{
    use PerteneceAEmpresa;

    protected $fillable = [];

    /** El que se usa en el proyecto (el suyo o el del principal), o null si nadie lo registró. */
    public static function de(Proyecto $proyecto): ?string
    {
        $correos = self::whereIn('proyecto_id', array_filter([$proyecto->id, $proyecto->proyecto_padre_id]))->pluck('correo', 'proyecto_id');

        return $correos[$proyecto->id] ?? $correos[$proyecto->proyecto_padre_id] ?? null;
    }

    /** Registra el correo del proyecto; vacío lo quita. */
    public static function registrar(User $gerente, Proyecto $proyecto, mixed $correo): void
    {
        $correo = is_scalar($correo) ? mb_strtolower(trim((string) $correo)) : '';
        if ($correo === '') {
            self::where('proyecto_id', $proyecto->id)->delete();

            return;
        }
        if (mb_strlen($correo) > 150 || ! filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['correo' => 'Escribe un correo válido (ej.: equipos@empresa.com).']);
        }
        $c = self::where('proyecto_id', $proyecto->id)->first() ?? new self;
        $c->empresa_id = $proyecto->empresa_id;
        $c->proyecto_id = $proyecto->id;
        $c->correo = $correo;
        $c->actualizado_nombre = $gerente->name;
        $c->save();
    }
}
