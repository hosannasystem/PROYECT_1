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
        $data = $this->validarDatos($request, $user->id);

        $user->fill([
            'name' => $data['name'],
            'email' => $data['email'],
            'activo' => $data['activo'] ?? $user->activo,
        ]);

        if (! empty($data['password'])) {
            $user->password = $data['password'];
        }

        $user->save();
        $user->syncRoles($data['roles']);

        return response()->json(['data' => $user->load('roles')]);
    }

    public function destroy(Request $request, User $user)
    {
        abort_if($user->id === $request->user()->id, 409, 'No podés eliminar tu propia cuenta.');

        $user->delete();

        return response()->json(['data' => null]);
    }

    private function validarDatos(Request $request, ?int $ignorarUserId = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'unique:users,email,'.($ignorarUserId ?? 'NULL').',id'],
            'password' => [$ignorarUserId ? 'nullable' : 'required', 'string', 'min:8'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => [Rule::exists('roles', 'name')],
            'activo' => ['sometimes', 'boolean'],
        ]);
    }
}
