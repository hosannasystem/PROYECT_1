<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Los correos que reciben el PDF del reporte diario de una obra. Un adicional sin correos propios usa los de su principal. */
class ReporteDiarioCorreo extends Model
{
    use PerteneceAEmpresa;

    public const MAX = 5;

    protected $fillable = [];

    /** @return list<string> los que se usan en la obra (los suyos o los del principal) */
    public static function de(Proyecto $proyecto): array
    {
        return self::propios($proyecto->id) ?: ($proyecto->proyecto_padre_id ? self::propios($proyecto->proyecto_padre_id) : []);
    }

    /** @return list<string> */
    public static function propios(int $proyectoId): array
    {
        return self::where('proyecto_id', $proyectoId)->orderBy('id')->pluck('correo')->all();
    }

    /** Deja los correos de la obra tal como vienen; los vacíos no cuentan. */
    public static function registrar(User $gerente, Proyecto $proyecto, array $correos): void
    {
        $limpios = [];
        foreach ($correos as $i => $c) {
            $c = is_scalar($c) ? mb_strtolower(trim((string) $c)) : '';
            if ($c === '') {
                continue;
            }
            if (mb_strlen($c) > 150 || ! filter_var($c, FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages(["correos.$i" => "«{$c}» no es un correo válido (ej.: reportes@gmail.com)."]);
            }
            if (in_array($c, $limpios, true)) {
                throw ValidationException::withMessages(["correos.$i" => "«{$c}» está repetido."]);
            }
            $limpios[] = $c;
        }
        if (count($limpios) > self::MAX) {
            throw ValidationException::withMessages(['correos' => 'Se pueden registrar hasta '.self::MAX.' correos por obra.']);
        }
        DB::transaction(function () use ($gerente, $proyecto, $limpios) {
            Proyecto::whereKey($proyecto->id)->lockForUpdate()->first();
            self::where('proyecto_id', $proyecto->id)->delete();
            foreach ($limpios as $c) {
                (new self)->forceFill(['empresa_id' => $proyecto->empresa_id, 'proyecto_id' => $proyecto->id, 'correo' => $c, 'actualizado_nombre' => $gerente->name])->save();
            }
        });
    }
}
