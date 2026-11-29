<?php

namespace App\Providers;

use App\Enums\Permission;
use App\Models\User;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // "scoped": una instancia por petición, así la empresa activa nunca pasa de una petición a otra.
        $this->app->scoped(CurrentTenant::class);
    }

    public function boot(): void
    {
        // RBAC: cada permiso es un Gate que consulta el rol del usuario.
        foreach (Permission::ALL as $permission) {
            Gate::define($permission, fn (User $user) => $user->role->allows($permission));
        }
    }
}
