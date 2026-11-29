<?php

namespace App\Enums;

final class Permission
{
    public const CUSTOMERS_VIEW = 'customers.view';

    public const CUSTOMERS_MANAGE = 'customers.manage';

    public const INVOICES_VIEW = 'invoices.view';

    public const INVOICES_CREATE = 'invoices.create';

    public const INVOICES_ISSUE = 'invoices.issue';

    public const INVOICES_VOID = 'invoices.void';

    public const INVOICES_CHARGE = 'invoices.charge';

    public const REPORTS_VIEW = 'reports.view';

    public const USERS_MANAGE = 'users.manage';

    public const SETTINGS_MANAGE = 'settings.manage';

    public const ALL = [
        self::CUSTOMERS_VIEW,
        self::CUSTOMERS_MANAGE,
        self::INVOICES_VIEW,
        self::INVOICES_CREATE,
        self::INVOICES_ISSUE,
        self::INVOICES_VOID,
        self::INVOICES_CHARGE,
        self::REPORTS_VIEW,
        self::USERS_MANAGE,
        self::SETTINGS_MANAGE,
    ];
}
