<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Rules\ValidCuit;
use App\Support\Cuit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /** Alta de una empresa nueva en el SaaS, con su primer usuario como administrador. */
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company_name' => ['required', 'string', 'max:255'],
            'cuit' => ['required', 'string', new ValidCuit],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', Password::min(8)],
        ]);

        $cuit = Cuit::normalize($data['cuit']);
        if (Tenant::where('cuit', $cuit)->exists()) {
            throw ValidationException::withMessages(['cuit' => 'Ya hay una empresa registrada con ese CUIT.']);
        }

        $user = DB::transaction(function () use ($data, $cuit) {
            $tenant = Tenant::create(['name' => $data['company_name'], 'cuit' => $cuit]);

            return User::create([
                'tenant_id' => $tenant->id,
                'role' => Role::Admin,
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
            ]);
        });

        return response()->json([
            'token' => $user->createToken('api')->plainTextToken,
            'user' => $this->userData($user),
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $data['email'])->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => 'Email o contraseña incorrectos.']);
        }

        return response()->json([
            'token' => $user->createToken('api')->plainTextToken,
            'user' => $this->userData($user),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Sesión cerrada.']);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json($this->userData($request->user()));
    }

    /** @return array<string, mixed> */
    private function userData(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role->value,
            'permissions' => $user->role->permissions(),
            'company' => ['id' => $user->tenant->id, 'name' => $user->tenant->name, 'cuit' => $user->tenant->cuit],
        ];
    }
}
