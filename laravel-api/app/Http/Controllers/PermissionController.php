<?php

namespace App\Http\Controllers;

use Spatie\Permission\Models\Permission;

class PermissionController extends Controller
{
    public function index()
    {
        return response()->json([
            'data' => Permission::where('guard_name', 'sanctum_staff')->orderBy('name')->pluck('name'),
        ]);
    }
}
