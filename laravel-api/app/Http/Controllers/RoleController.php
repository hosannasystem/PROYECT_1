<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    public function index()
    {
        return response()->json(['data' => Role::with('permissions')->orderBy('name')->get(['id', 'name'])]);
    }

    public function store(Request $request)
    {
        $data = $this->validarDatos($request);

        $role = Role::create(['name' => $data['name'], 'guard_name' => 'sanctum_staff']);
        $role->syncPermissions($data['permissions'] ?? []);

        return response()->json(['data' => $role->load('permissions')], 201);
    }

    public function update(Request $request, Role $role)
    {
        abort_if($role->name === User::ROL_SUPER_ADMIN, 409, 'No se puede modificar el rol Super Admin.');

        $data = $this->validarDatos($request, $role->id);

        // El rol gerente lo usa el sistema por su nombre: se le pueden
        // cambiar los permisos, pero no renombrar.
        abort_if(
            $role->name === User::ROL_GERENTE && $data['name'] !== User::ROL_GERENTE,
            409,
            'El rol gerente no se puede renombrar; solo se pueden cambiar sus permisos.'
        );

        $role->update(['name' => $data['name']]);
        $role->syncPermissions($data['permissions'] ?? []);

        return response()->json(['data' => $role->load('permissions')]);
    }

    public function destroy(Role $role)
    {
        abort_if(in_array($role->name, User::ROLES_DEL_SISTEMA, true), 409, "El rol {$role->name} es del sistema y no se puede eliminar.");
        abort_if(User::role($role->name)->exists(), 409, 'No se puede eliminar un rol con usuarios asignados.');

        $role->delete();

        return response()->json(['data' => null]);
    }

    private function validarDatos(Request $request, ?int $ignorarRoleId = null): array
    {
        return $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('roles', 'name')
                    ->ignore($ignorarRoleId)
                    ->where(fn ($query) => $query->where('guard_name', 'sanctum_staff')),
            ],
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => [
                Rule::exists('permissions', 'name'),
                // Estos permisos dan acceso a todas las empresas: solo
                // los tiene el Super Admin, nunca otro rol.
                Rule::notIn(User::PERMISOS_SOLO_SUPER_ADMIN),
            ],
        ], [
            'permissions.*.not_in' => 'El permiso :input es exclusivo del Super Admin.',
        ]);
    }
}
