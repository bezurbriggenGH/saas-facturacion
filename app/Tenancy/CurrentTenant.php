<?php

namespace App\Tenancy;

/**
 * Empresa (tenant) activa en la petición actual.
 *
 * La fija el middleware SetCurrentTenant a partir del usuario autenticado, o el
 * webhook a partir de la URL. Se registra como "scoped": se reinicia en cada
 * petición, así no puede quedar la empresa de una petición en la siguiente.
 */
class CurrentTenant
{
    private ?int $id = null;

    public function set(?int $id): void
    {
        $this->id = $id;
    }

    public function id(): ?int
    {
        return $this->id;
    }

    /**
     * Ejecuta algo con una empresa activa y después restaura la anterior.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function run(int $id, callable $callback): mixed
    {
        $previous = $this->id;
        $this->id = $id;

        try {
            return $callback();
        } finally {
            $this->id = $previous;
        }
    }
}
