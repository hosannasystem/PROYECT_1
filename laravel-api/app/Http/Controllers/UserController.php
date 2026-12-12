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
        // Al Super Admin solo se le cambian nombre, correo y contraseña:
        // su rol y su estado activo quedan fijos para que el sistema
        // nunca se quede sin dueño.
        $esSuperAdmin = $user->esSuperAdmin();

        $data = $this->validarDatos($request, $user->id, $esSuperAdmin);

        $user->fill([
            'name' => $data['name'],
            'email' => $data['email'],
            'activo' => $esSuperAdmin ? true : ($data['activo'] ?? $user->activo),
        ]);

        if (! empty($data['password'])) {
            $user->password = $data['password'];
        }

        $user->save();

        if (! $esSuperAdmin) {
            $user->syncRoles($data['roles']);
        }

        return response()->json(['data' => $user->load('roles')]);
    }

    public function destroy(Request $request, User $user)
    {
        abort_if($user->id === $request->user()->id, 409, 'No podés eliminar tu propia cuenta.');
        abort_if($user->esSuperAdmin(), 409, 'No se puede eliminar al Super Admin.');

        $user->delete();

        return response()->json(['data' => null]);
    }

    private function validarDatos(Request $request, ?int $ignorarUserId = null, bool $esSuperAdmin = false): array
    {
        $reglasRoles = $esSuperAdmin
            ? ['roles' => ['sometimes', 'array']]
            : [
                'roles' => ['required', 'array', 'min:1'],
                // El Super Admin es único: su rol no se reparte desde acá.
                'roles.*' => [Rule::exists('roles', 'name'), Rule::notIn([User::ROL_SUPER_ADMIN])],
            ];

        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'unique:users,email,'.($ignorarUserId ?? 'NULL').',id'],
            'password' => [$ignorarUserId ? 'nullable' : 'required', 'string', 'min:8'],
            ...$reglasRoles,
            'activo' => ['sometimes', 'boolean'],
        ], [
            'roles.*.not_in' => 'El rol Super Admin no se puede asignar.',
        ]);
    }
}
