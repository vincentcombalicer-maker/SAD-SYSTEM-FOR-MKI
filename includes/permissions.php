<?php

require_once __DIR__ . '/auth.php';

const ADMIN_ROLE_PERMISSIONS = [
    'super_admin' => ['*'],
    'admin' => [
        'admin.dashboard.view',
        'admin.orders.view',
        'admin.orders.manage',
        'admin.products.manage',
        'admin.inventory.manage',
        'admin.delivery.manage',
        'admin.documents.manage',
        'admin.users.view',
        'admin.analytics.view',
        'admin.reports.view',
    ],
    'finance_department' => [
        'admin.dashboard.view',
        'admin.orders.view',
        'admin.payments.manage',
        'admin.documents.view',
        'admin.analytics.view',
        'admin.reports.view',
    ],
    'marketing_admin' => [
        'admin.dashboard.view',
        'admin.products.manage',
        'admin.analytics.view',
    ],
    'commissary_staff' => [
        'admin.dashboard.view',
        'admin.inventory.manage',
        'admin.delivery.manage',
        'admin.documents.view',
    ],
];

function role_has_permission(string $role, string $permission): bool
{
    $permissions = ADMIN_ROLE_PERMISSIONS[$role] ?? [];

    return in_array('*', $permissions, true) || in_array($permission, $permissions, true);
}

function has_permission(string $permission): bool
{
    $user = current_user();
    if ($user === null) {
        return false;
    }

    return role_has_permission($user['role'], $permission);
}
