<?php

namespace App\Models;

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
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    /**
     * Rol del dueño del sistema: único, con todos los permisos, el único
     * que puede crear empresas. No se asigna desde la pantalla de usuarios.
     */
    public const ROL_SUPER_ADMIN = 'super_admin';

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
        ];
    }

    public function esSuperAdmin(): bool
    {
        return $this->hasRole(self::ROL_SUPER_ADMIN);
    }
}
