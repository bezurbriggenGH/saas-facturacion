<?php

namespace App\Http\Middleware;

use App\Tenancy\CurrentTenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Fija la empresa activa a partir del usuario autenticado. Va después de auth:sanctum. */
class SetCurrentTenant
{
    public function __construct(private CurrentTenant $currentTenant) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->currentTenant->set($request->user()->tenant_id);

        return $next($request);
    }
}
