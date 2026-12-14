<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index()
    {
        return response()->json(['data' => User::with('roles.permissions')->orderBy('name')->get()]);
    }

    public function store(Request $request)
    {
        $data = $this->validarDatos($request);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'activo' => $data['activo'] ?? true,
        ]);

        $user->syncRoles($data['roles']);

        return response()->json(['data' => $user->load('roles')], 201);
    }

    public function update(Request $request, User $user)
    {
        // Super Admin y gerentes tienen rol del sistema: desde acá solo se
        // les cambian nombre, correo y contraseña. El Super Admin además
        // nunca se desactiva, para que el sistema no se quede sin dueño.
        $esSuperAdmin = $user->esSuperAdmin();
        $rolFijo = $user->tieneRolDelSistema();

        $data = $this->validarDatos($request, $user->id, $rolFijo);

        $user->fill([
            'name' => $data['name'],
            'email' => $data['email'],
            'activo' => $esSuperAdmin ? true : ($data['activo'] ?? $user->activo),
        ]);

        if (! empty($data['password'])) {
            $user->password = $data['password'];
        }

        $user->save();

        if (! $rolFijo) {
            $user->syncRoles($data['roles']);
        }

        return response()->json(['data' => $user->load('roles')]);
    }

    public function destroy(Request $request, User $user)
    {
        abort_if($user->id === $request->user()->id, 409, 'No podés eliminar tu propia cuenta.');
        abort_if($user->esSuperAdmin(), 409, 'No se puede eliminar al Super Admin.');
        abort_if($user->esGerente(), 409, 'No se puede eliminar al gerente: toda empresa necesita uno.');

        $user->delete();

        return response()->json(['data' => null]);
    }

    private function validarDatos(Request $request, ?int $ignorarUserId = null, bool $rolFijo = false): array
    {
        $reglasRoles = $rolFijo
            ? ['roles' => ['sometimes', 'array']]
            : [
                'roles' => ['required', 'array', 'min:1'],
                // Super Admin (único) y gerente (nace con su empresa) los
                // asigna solo el sistema, nunca este formulario.
                'roles.*' => [Rule::exists('roles', 'name'), Rule::notIn(User::ROLES_DEL_SISTEMA)],
            ];

        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'unique:users,email,'.($ignorarUserId ?? 'NULL').',id'],
            'password' => [$ignorarUserId ? 'nullable' : 'required', 'string', 'min:8'],
            ...$reglasRoles,
            'activo' => ['sometimes', 'boolean'],
        ], [
            'roles.*.not_in' => 'El rol :input lo asigna solo el sistema.',
        ]);
    }
}
