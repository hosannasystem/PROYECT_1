<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Acta de inspección de un equipo. Reglas en ActasEquipos. */
class EquipoActa extends Model
{
    use PerteneceAEmpresa;

    public const CLASES = ['ingreso' => 'INGRESO', 'mensual' => 'MENSUAL', 'salida' => 'SALIDA'];

    /** Cuántas fotos caben en un acta (viajan juntas en un solo correo). */
    public const MAX_FOTOS = 20;

    private const REVISION = ['ok' => 'OK', 'mal' => 'MAL', 'na' => 'N/A'];

    private const ESTADO = ['titulo' => 'ESTADO', 'max' => 60, 'bajo_clase' => true, 'sugerencias' => ['BUENO', 'REGULAR', 'MALO']];

    private const CORRESPONDE = ['titulo' => 'CORRESPONDE A', 'max' => 120];

    /**
     * Las tablas del acta, en orden (hoja del usuario). De aquí salen la
     * pantalla y la revisión de lo escrito.
     * - titulos: la lista se divide en ítems (1 MOTOR) con subítems (1.1 …).
     * - modelo (tabla): sus ítems se preparan en la lista modelo.
     * Columnas: opciones = se elige; numero = solo números; modelo = se
     * escribe también en la lista modelo; principal = si está vacía, a esa
     * fila le falta llenarse; bajo_clase = va bajo el rótulo INGRESO,
     * MENSUAL o SALIDA.
     */
    public const SECCIONES = [
        'datos' => ['titulo' => 'DATOS DE EQUIPO', 'titulos' => false, 'modelo' => true, 'columnas' => [
            'descripcion' => ['titulo' => 'DETALLE DE EQUIPO', 'max' => 120, 'modelo' => true],
            'valor' => ['titulo' => 'DATOS', 'max' => 200, 'principal' => true],
        ]],
        'documentos' => ['titulo' => 'DOCUMENTACIÓN DE EQUIPOS', 'titulos' => false, 'modelo' => true, 'columnas' => [
            'descripcion' => ['titulo' => 'DESCRIPCIÓN', 'max' => 200, 'modelo' => true],
            'ok' => ['titulo' => 'OK', 'opciones' => ['ok' => 'OK', 'no_tiene' => 'NO TIENE'], 'principal' => true],
        ]],
        'seguridad' => ['titulo' => 'INSPECCIÓN DE INSUMOS DE SEGURIDAD', 'titulos' => false, 'modelo' => true, 'columnas' => [
            'descripcion' => ['titulo' => 'DESCRIPCIÓN', 'max' => 200, 'modelo' => true],
            'hay' => ['titulo' => 'SÍ/NO', 'opciones' => ['si' => 'SÍ', 'no' => 'NO'], 'principal' => true],
            'estado' => self::ESTADO,
            'observacion' => ['titulo' => 'OBSERVACIÓN', 'max' => 300, 'bajo_clase' => true],
            'corresponde' => self::CORRESPONDE,
        ]],
        'inspeccion' => ['titulo' => 'INSPECCIÓN DE EQUIPO', 'titulos' => true, 'modelo' => true, 'columnas' => [
            'descripcion' => ['titulo' => 'DESCRIPCIÓN', 'max' => 200, 'modelo' => true],
            'ok' => ['titulo' => 'OK', 'opciones' => self::REVISION, 'principal' => true],
            'estado' => self::ESTADO,
            'observacion' => ['titulo' => 'OBSERVACIÓN', 'max' => 300, 'bajo_clase' => true],
            'corresponde' => self::CORRESPONDE,
        ]],
        'botiquin' => ['titulo' => 'INSPECCIÓN DE BOTIQUÍN Y OTROS', 'titulos' => true, 'modelo' => true, 'columnas' => [
            'descripcion' => ['titulo' => 'DESCRIPCIÓN', 'max' => 200, 'modelo' => true],
            'unidad' => ['titulo' => 'U.M.', 'max' => 30, 'modelo' => true],
            'cantidad' => ['titulo' => 'CANTIDAD', 'numero' => true, 'modelo' => true],
            'ok' => ['titulo' => 'OK', 'opciones' => self::REVISION, 'principal' => true],
            'estado' => self::ESTADO,
            'corresponde' => self::CORRESPONDE,
        ]],
        'neumaticos' => ['titulo' => 'CHECK LIST DE NEUMÁTICOS', 'titulos' => false, 'modelo' => false, 'columnas' => [
            'marca' => ['titulo' => 'MARCA', 'max' => 60],
            'diseno' => ['titulo' => 'DISEÑO', 'max' => 60],
            'estado' => ['titulo' => 'ESTADO', 'max' => 60],
            'medida' => ['titulo' => 'MEDIDA', 'max' => 30],
            'aro' => ['titulo' => 'ARO', 'max' => 20],
            'alt_izq' => ['titulo' => 'ALT. IZQ.', 'max' => 20],
            'alt_der' => ['titulo' => 'ALT. DER.', 'max' => 20],
            'psi' => ['titulo' => 'PSI FRÍO', 'max' => 20],
            'extension' => ['titulo' => 'ESTADO EXTENS.', 'max' => 30],
            'tapa' => ['titulo' => 'ESTADO TAPA', 'max' => 30],
            'resultado' => ['titulo' => 'OK / MAL / N/A', 'opciones' => self::REVISION, 'principal' => true],
        ]],
    ];

    protected $fillable = [];

    protected function casts(): array
    {
        return ['fecha' => 'date:Y-m-d', 'contenido' => 'array', 'numero' => 'integer', 'version' => 'integer', 'fotos' => 'array', 'envios' => 'integer', 'enviado_en' => 'datetime', 'aprobado_en' => 'datetime'];
    }

    /** borrador → por_aprobar → aprobada; si el jefe la devuelve: devuelta → por_aprobar. */
    public function situacion(): string
    {
        return match (true) {
            $this->aprobado_en !== null => 'aprobada',
            $this->enviado_en !== null => 'por_aprobar',
            $this->devuelto_motivo !== null => 'devuelta',
            default => 'borrador',
        };
    }

    public function titulo(): string
    {
        return 'Acta de inspección de '.$this->clase." N.° {$this->numero}";
    }

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class);
    }

    public function equipo(): BelongsTo
    {
        return $this->belongsTo(Equipo::class);
    }
}
