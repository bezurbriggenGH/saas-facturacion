<?php

namespace App\Enums;

/**
 * Roles de usuario dentro de una empresa (RBAC: control de acceso basado en roles).
 * Cada rol tiene una lista fija de permisos; las rutas piden permisos, nunca roles.
 */
enum Role: string
{
    case Admin = 'admin';
    case Contador = 'contador';
    case Vendedor = 'vendedor';

    /** @return list<string> */
    public function permissions(): array
    {
        return match ($this) {
            self::Admin => Permission::ALL,
            self::Contador => [
                Permission::CUSTOMERS_VIEW,
                Permission::INVOICES_VIEW,
                Permission::INVOICES_CREATE,
                Permission::INVOICES_ISSUE,
                Permission::INVOICES_VOID,
                Permission::INVOICES_CHARGE,
                Permission::REPORTS_VIEW,
            ],
            self::Vendedor => [
                Permission::CUSTOMERS_VIEW,
                Permission::CUSTOMERS_MANAGE,
                Permission::INVOICES_VIEW,
                Permission::INVOICES_CREATE,
                Permission::INVOICES_ISSUE,
                Permission::INVOICES_CHARGE,
            ],
        };
    }

    public function allows(string $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }
}
