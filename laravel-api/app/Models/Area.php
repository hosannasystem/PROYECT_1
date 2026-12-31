<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;

/**
 * Área de trabajo de una empresa. Hay dos listas separadas:
 * - corporativo: oficina central;
 * - proyecto: una sola lista para todos los proyectos y adicionales.
 * No se borran (los empleados guardan la historia del área en que
 * estuvieron): se desactivan. «Gerente general» es del sistema: ahí
 * está el gerente, y no se renombra ni se desactiva.
 */
class Area extends Model
{
    use PerteneceAEmpresa;

    public const TIPO_CORPORATIVO = 'corporativo';

    public const TIPO_PROYECTO = 'proyecto';

    public const TIPOS = [self::TIPO_CORPORATIVO, self::TIPO_PROYECTO];

    public const GERENTE_GENERAL = 'Gerente general';

    /** Módulos de equipos: jefe, su asistente y el controlador. */
    public const MODULO_JEFE_EQUIPOS = 'equipos';

    public const MODULO_ASISTENTE_EQUIPOS = 'equipos_asistente';

    public const MODULO_CONTROLADOR = 'equipos_control';

    public const AREAS_EQUIPOS = ['Jefe de equipos', 'Asistente de jefe de equipos', 'Controlador de equipos'];

    /** Control de proyecto: crea las actividades de control (de obra o corporativa). */
    public const CONTROL_PROYECTO = 'Control de proyecto';

    public const MODULO_CONTROL_PROYECTO = 'control_proyecto';

    /** Tesorería: paga a los proveedores (solo corporativa). */
    public const TESORERIA = 'Tesorería';

    public const MODULO_TESORERIA = 'tesoreria';

    /** Áreas con las que empieza cada empresa (de sus hojas de Excel). */
    public const AREAS_INICIALES = [
        self::TIPO_CORPORATIVO => [
            self::GERENTE_GENERAL,
            'Administrador corporativo',
            'Contabilidad',
            'Almacenero principal',
            'Logístico',
            'Asistente administrativo',
            self::TESORERIA,
        ],
        self::TIPO_PROYECTO => [
            'Control de calidad',
            'SSOMA',
            'Producción',
            'Almacenero de obra',
            'Oficina técnica',
            'Topografía',
            'Mantenimiento de equipos',
            'Residente de obra',
            'Recursos humanos',
            'Administrador de obra',
            'Maestro de obra',
            'Supervisor de campo',
            ...self::AREAS_EQUIPOS,
            self::CONTROL_PROYECTO,
        ],
    ];

    /**
     * Módulos del sistema que un área puede usar: clave => nombre.
     * Se suman aquí a medida que se programan.
     */
    public const MODULOS = [
        'almacen' => 'Almacén',
        'logistica' => 'Logística',
        'contabilidad' => 'Contabilidad',
        self::MODULO_TESORERIA => 'Tesorería',
        'administracion' => 'Administración',
        'recursos_humanos' => 'Recursos Humanos',
        'planillas' => 'Planillas',
        self::MODULO_JEFE_EQUIPOS => 'Jefe de equipos',
        self::MODULO_ASISTENTE_EQUIPOS => 'Asistente de equipos',
        self::MODULO_CONTROLADOR => 'Controlador de equipos',
        self::MODULO_CONTROL_PROYECTO => 'Control de proyecto',
    ];

    /** Los que solo puede usar un área de proyecto (nunca una corporativa). */
    public const MODULOS_SOLO_PROYECTO = [self::MODULO_JEFE_EQUIPOS, self::MODULO_ASISTENTE_EQUIPOS, self::MODULO_CONTROLADOR];

    /** Los que solo puede usar un área corporativa. */
    public const MODULOS_SOLO_CORPORATIVO = [self::MODULO_TESORERIA];

    /** Áreas iniciales que ya vienen con módulos marcados. */
    public const MODULOS_INICIALES = [
        'Almacenero principal' => ['almacen'],
        'Almacenero de obra' => ['almacen'],
        'Logístico' => ['logistica'],
        'Contabilidad' => ['contabilidad'],
        self::TESORERIA => [self::MODULO_TESORERIA],
        'Administrador corporativo' => ['administracion'],
        'Administrador de obra' => ['administracion'],
        'Recursos humanos' => ['recursos_humanos'],
        'Jefe de equipos' => [self::MODULO_JEFE_EQUIPOS],
        'Asistente de jefe de equipos' => [self::MODULO_ASISTENTE_EQUIPOS],
        'Controlador de equipos' => [self::MODULO_CONTROLADOR],
        self::CONTROL_PROYECTO => [self::MODULO_CONTROL_PROYECTO],
    ];

    /** empresa_id, tipo, del_sistema y modulos los fija el sistema, nunca el formulario. */
    protected $fillable = ['nombre', 'activo'];

    protected $attributes = ['modulos' => '[]'];

    /** Código más alto (se muestra con 4 cifras: 0001). */
    public const CODIGO_MAXIMO = 9999;

    /** Si un área nueva no trae código, toma el siguiente libre de su empresa. */
    protected static function booted(): void
    {
        static::creating(function (Area $area) {
            if ($area->codigo === null) {
                $area->codigo = static::siguienteCodigo($area->empresa_id);
            }
        });
    }

    public static function siguienteCodigo(int $empresaId): int
    {
        return ((int) static::where('empresa_id', $empresaId)->max('codigo')) + 1;
    }

    /** Código con 4 cifras, como va en el número del requerimiento (0001). */
    public static function formatoCodigo(int $codigo): string
    {
        return str_pad((string) $codigo, 4, '0', STR_PAD_LEFT);
    }

    /** El área «Gerente general» representa al gerente en los flujos de aprobación. */
    public function esGerencia(): bool
    {
        return $this->del_sistema && $this->nombre === self::GERENTE_GENERAL;
    }

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
            'del_sistema' => 'boolean',
            'codigo' => 'integer',
            'modulos' => 'array',
        ];
    }

    public function usaModulo(string $modulo): bool
    {
        return in_array($modulo, $this->modulos ?? [], true);
    }

    /** Crea las áreas iniciales que le falten a una empresa (se puede repetir sin duplicar). */
    public static function crearIniciales(int $empresaId): void
    {
        foreach (self::AREAS_INICIALES as $tipo => $nombres) {
            foreach ($nombres as $nombre) {
                $area = static::firstOrNew(['empresa_id' => $empresaId, 'tipo' => $tipo, 'nombre' => $nombre]);
                if (! $area->exists) {
                    $area->empresa_id = $empresaId;
                    $area->tipo = $tipo;
                    $area->activo = true;
                    $area->del_sistema = $nombre === self::GERENTE_GENERAL;
                    $area->modulos = self::MODULOS_INICIALES[$nombre] ?? [];
                    $area->save();
                }
            }
        }
    }
}
