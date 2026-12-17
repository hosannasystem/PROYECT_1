<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/**
 * Actor "staff" — guard `sanctum_staff`. Debe coincidir con el guard del
 * provider `staff` en config/auth.php, o Spatie asigna los roles al
 * guard `web` por defecto y la asignación falla en silencio.
 *
 * `empresa_id` vacío = Super Admin (por encima de todas las empresas).
 * No está en $fillable a propósito: la empresa de un usuario la fija el
 * sistema (p. ej. Empresa::crearGerente), nunca lo que mande un formulario.
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable, PerteneceAEmpresa;

    /**
     * Rol del dueño del sistema: único, con todos los permisos de
     * administración del sistema (no los de empresa), el único
     * que puede crear empresas. No se asigna desde la pantalla de usuarios.
     */
    public const ROL_SUPER_ADMIN = 'super_admin';

    /**
     * Rol del responsable de una empresa (uno por empresa). Nace solo al
     * crear la empresa; sus permisos los define el Super Admin desde
     * "Roles y permisos".
     */
    public const ROL_GERENTE = 'gerente';

    /** Roles que el sistema asigna solo: nunca se reparten desde un formulario. */
    public const ROLES_DEL_SISTEMA = [self::ROL_SUPER_ADMIN, self::ROL_GERENTE];

    /**
     * Permisos que solo puede tener el Super Admin: dan acceso a datos de
     * TODAS las empresas, así que no se pueden marcar en ningún otro rol.
     */
    public const PERMISOS_SOLO_SUPER_ADMIN = [
        'empresas.administrar',
        'roles.administrar',
        'usuarios.administrar',
    ];

    /**
     * Permisos para trabajar DENTRO de una empresa (sus proyectos, áreas,
     * empleados, almacenes, tipos de orden y de comprobante, monedas, correos de recepción y el correo de envío, fases de proyecto, tipo de cambio, tipos de requerimiento, tipos de compra, ver el catálogo de materiales y los proveedores, configurar quién aprueba los requerimientos y aprobarlos, aprobar precios de proveedores). Solo sirven a quien pertenece a una empresa: el Super
     * Admin no los tiene, porque él no es de ninguna.
     */
    public const PERMISOS_DE_EMPRESA = [
        'proyectos.administrar',
        'areas.administrar',
        'empleados.administrar',
        'almacenes.administrar',
        'tipos_orden.administrar',
        'tipos_comprobante.administrar',
        'monedas.administrar',
        'correos_recepcion.administrar',
        'correo_envio.administrar',
        'fases_proyecto.administrar',
        'tipos_cambio.administrar',
        'tipos_requerimiento.administrar',
        'tipos_compra.administrar',
        'materiales.ver',
        'proveedores.ver',
        'aprobaciones.administrar',
        'requerimientos.aprobar',
        'requerimientos.ver',
        'precios.aprobar',
        'ordenes.aprobar',
    ];

    protected $guard_name = 'sanctum_staff';

    protected $fillable = [
        'name',
        'email',
        'password',
        'activo',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'activo' => 'boolean',
            'debe_cambiar_password' => 'boolean',
        ];
    }

    public function esSuperAdmin(): bool
    {
        return $this->hasRole(self::ROL_SUPER_ADMIN);
    }

    public function esGerente(): bool
    {
        return $this->hasRole(self::ROL_GERENTE);
    }

    /** Super Admin o gerente: su rol (y su empresa) no se cambian desde un formulario. */
    public function tieneRolDelSistema(): bool
    {
        return $this->hasAnyRole(self::ROLES_DEL_SISTEMA);
    }
}
