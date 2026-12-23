<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * El trabajador (o el empleado del staff) justifica una falta (dentro del plazo de días hábiles).
 * Conversación corta con RRHH hasta que la ACEPTA (luego RRHH cambia la
 * letra a mano) o la declara IMPROCEDENTE (la casilla queda bloqueada).
 */
class TareoJustificacion extends Model
{
    protected $table = 'tareo_justificaciones';

    protected $fillable = [];

    public const ESTADOS = ['abierta' => 'Por responder', 'aceptada' => 'Aceptada', 'improcedente' => 'Improcedente'];

    /** Conversación corta: como mucho estos mensajes entre los dos. */
    public const MAX_MENSAJES = 10;

    protected function casts(): array
    {
        return ['respondido_en' => 'datetime'];
    }

    public function dia(): BelongsTo
    {
        return $this->belongsTo(TareoDia::class, 'tareo_dia_id');
    }

    public function mensajes(): HasMany
    {
        return $this->hasMany(TareoJustificacionMensaje::class)->orderBy('id');
    }

    /** ¿Esa letra de la leyenda es una falta que se puede justificar? (FALTA o AUSENTE). */
    public static function esFalta(RrhhLeyendaTareo|array|null $l): bool
    {
        $d = mb_strtoupper(Str::ascii((string) (is_array($l) ? ($l['descripcion'] ?? '') : $l?->descripcion)));

        return str_starts_with($d, 'FALTA') || str_starts_with($d, 'AUSENTE');
    }

    private static function texto($texto, string $campo = 'texto'): string
    {
        $texto = trim(preg_replace('/[ \t]+/u', ' ', (string) $texto));
        if ($texto === '') {
            throw ValidationException::withMessages([$campo => 'Escribe el mensaje.']);
        }
        if (mb_strlen($texto) > 1000) {
            throw ValidationException::withMessages([$campo => 'El mensaje es muy largo (hasta 1000 letras).']);
        }

        return $texto;
    }

    /** El tareo de la casilla, sin permitir nada si ya está cerrado. */
    private static function tareoAbiertoDe(TareoDia $dia): Tareo
    {
        $t = Tareo::findOrFail(TareoTrabajador::whereKey($dia->tareo_trabajador_id)->value('tareo_id'));
        abort_if($t->estado === 'cerrado', 422, 'El tareo de ese mes ya está aprobado y cerrado.');

        return $t;
    }

    /** El trabajador justifica la falta de esa casilla (dentro del plazo). */
    public static function pedir(TareoDia $dia, CuentaTrabajador|CuentaEmpleado $cuenta, $texto): self
    {
        $t = self::tareoAbiertoDe($dia);
        abort_unless(self::esFalta(RrhhLeyendaTareo::find($dia->rrhh_leyenda_tareo_id)), 422, 'Ese día no tiene una falta: no hay nada que justificar.');
        abort_if(self::where('tareo_dia_id', $dia->id)->exists(), 422, 'Ya justificaste ese día: sigue la conversación con '.$t->quienResponde().'.');
        $limite = Tareo::limiteJustificacion($t->empresa_id, $dia->fecha->toDateString());
        abort_unless(Tareo::hoy()->lte($limite), 422, 'Ya pasó el plazo para justificar esa falta (vencía el '.$limite->format('d/m/Y').').');
        $texto = self::texto($texto);

        return DB::transaction(function () use ($dia, $cuenta, $texto) {
            $j = new self;
            $j->tareo_dia_id = $dia->id;
            $j->estado = 'abierta';
            $j->save();
            $j->agregar('trabajador', $cuenta->nombreCompleto(), $texto);

            return $j;
        });
    }

    private function agregar(string $autor, ?string $nombre, string $texto): void
    {
        $m = new TareoJustificacionMensaje;
        $m->tareo_justificacion_id = $this->id;
        $m->autor = $autor;
        $m->autor_nombre = $nombre;
        $m->texto = $texto;
        $m->save();
    }

    private function exigirAbierta(): void
    {
        abort_unless($this->estado === 'abierta', 422, 'Esa justificación ya fue respondida ('.mb_strtolower(self::ESTADOS[$this->estado]).').');
        $t = self::tareoAbiertoDe($this->dia);
        abort_if($this->mensajes()->count() >= self::MAX_MENSAJES, 422, 'La conversación llegó a '.self::MAX_MENSAJES.' mensajes: '.$t->quienResponde().' debe aceptarla o declararla improcedente.');
    }

    /** El trabajador responde mientras siga abierta. */
    public function escribirTrabajador(CuentaTrabajador|CuentaEmpleado $cuenta, $texto): void
    {
        $this->exigirAbierta();
        $this->agregar('trabajador', $cuenta->nombreCompleto(), self::texto($texto));
    }

    /**
     * Recursos Humanos responde: «mensaje» (pregunta algo; sigue abierta),
     * «aceptar» (luego cambia la letra a mano) o «improcedente» (la casilla
     * queda bloqueada). En aceptar e improcedente el texto es opcional.
     */
    public function responder(string $accion, $texto, ?Empleado $quien): void
    {
        abort_unless(in_array($accion, ['mensaje', 'aceptar', 'improcedente'], true), 422, 'Elige: mensaje, aceptar o improcedente.');
        abort_unless($this->estado === 'abierta', 422, 'Esa justificación ya fue respondida ('.mb_strtolower(self::ESTADOS[$this->estado]).').');
        self::tareoAbiertoDe($this->dia);
        $limpio = trim((string) $texto) === '' && $accion !== 'mensaje' ? null : self::texto($texto);
        if ($accion === 'mensaje') {
            $this->exigirAbierta();
        }
        DB::transaction(function () use ($accion, $limpio, $quien) {
            if ($limpio !== null) {
                $this->agregar('rrhh', $quien?->nombre_completo, $limpio);
            }
            if ($accion === 'mensaje') {
                return;
            }
            $this->estado = $accion === 'aceptar' ? 'aceptada' : 'improcedente';
            $this->respondido_nombre = $quien?->nombre_completo;
            $this->respondido_en = now();
            $this->save();
            if ($accion === 'improcedente') {
                TareoDia::whereKey($this->tareo_dia_id)->update(['bloqueado' => true]);
            }
        });
    }

    public function paraLista(): array
    {
        $dia = $this->dia;
        $t = Tareo::find(TareoTrabajador::whereKey($dia->tareo_trabajador_id)->value('tareo_id'));
        $limite = Tareo::limiteJustificacion($t->empresa_id, $dia->fecha->toDateString());
        $mensajes = $this->mensajes;

        return [
            'id' => $this->id,
            'tareo_trabajador_id' => $dia->tareo_trabajador_id,
            'fecha' => $dia->fecha->toDateString(),
            'letra' => RrhhLeyendaTareo::whereKey($dia->rrhh_leyenda_tareo_id)->value('abreviatura'),
            'estado' => $this->estado,
            'estado_texto' => self::ESTADOS[$this->estado],
            'limite' => $limite->toDateString(),
            'respondido' => $this->respondido_en ? ['nombre' => $this->respondido_nombre, 'en' => $this->respondido_en->toIso8601String()] : null,
            'mensajes' => $mensajes->map(fn ($m) => ['autor' => $m->autor, 'autor_nombre' => $m->autor_nombre, 'texto' => $m->texto, 'en' => $m->created_at?->toIso8601String()])->all(),
            // Quién debe escribir ahora: si el último mensaje es de RRHH, le toca al trabajador.
            'espera_a' => $this->estado !== 'abierta' ? null : ($mensajes->last()?->autor === 'rrhh' ? 'trabajador' : 'rrhh'),
            'puede_escribir' => $this->estado === 'abierta' && $mensajes->count() < self::MAX_MENSAJES && $t->estado !== 'cerrado',
        ];
    }
}
