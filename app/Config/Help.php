<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * In-app help (Help controller, "?" button of components/page_header, sidebar "Bantuan").
 * Each topic is a guide in app/Views/help/{id,en}/<key>.php (title / summary in Language/{id,en}/Help.php).
 * 'permissions': the user needs any of them to see the topic ([] = everyone). Inside a guide, parts for a narrower
 * audience are wrapped in `if (user_can('…'))`. 'pages': app pages the guide links to as "related pages".
 */
class Help extends BaseConfig
{
    /**
     * Sections of the help index, in order (title key Help.section_<key>).
     *
     * @var list<string>
     */
    public array $sections = ['basics', 'sales', 'finance', 'purchasing', 'admin'];

    /**
     * @var array<string, array{icon: string, section: string, permissions: list<string>, pages: list<array{0: string, 1: string, 2?: string}>}>
     *      pages: [uri, Nav language key, permission (optional)].
     */
    public array $topics = [
        'start'      => ['icon' => 'compass', 'section' => 'basics', 'permissions' => [], 'pages' => [['/', 'Nav.dashboard']]],
        'tasks'      => ['icon' => 'check2-square', 'section' => 'basics', 'permissions' => [], 'pages' => [['tasks', 'Nav.tasks'], ['activities', 'Nav.activities', 'crm.view']]],
        'rules'      => ['icon' => 'shield-check', 'section' => 'basics', 'permissions' => [], 'pages' => []],
        'customers'  => ['icon' => 'building', 'section' => 'sales', 'permissions' => ['customers.view'], 'pages' => [['customers', 'Nav.customers'], ['contacts', 'Nav.contacts']]],
        'proposals'  => ['icon' => 'file-earmark-text', 'section' => 'sales', 'permissions' => ['proposals.view'], 'pages' => [['proposals', 'Nav.proposals']]],
        'contracts'  => ['icon' => 'file-earmark-ruled', 'section' => 'sales', 'permissions' => ['contracts.view'], 'pages' => [['contracts', 'Nav.contracts']]],
        'deliveries' => ['icon' => 'truck', 'section' => 'sales', 'permissions' => ['deliveries.view'], 'pages' => [['deliveries', 'Nav.deliveries']]],
        'products'   => ['icon' => 'box-seam', 'section' => 'sales', 'permissions' => ['products.view'], 'pages' => [['products', 'Nav.products']]],
        'invoices'   => ['icon' => 'receipt', 'section' => 'finance', 'permissions' => ['invoices.view'], 'pages' => [['invoices', 'Nav.invoices'], ['credit-notes', 'Nav.creditNotes', 'credit_notes.manage']]],
        'payments'   => ['icon' => 'cash-coin', 'section' => 'finance', 'permissions' => ['payments.view'], 'pages' => [['payments', 'Nav.payments']]],
        'reports'    => ['icon' => 'bar-chart-line', 'section' => 'finance', 'permissions' => ['reports.view'], 'pages' => [['reports', 'Nav.reports']]],
        'exports'    => ['icon' => 'download', 'section' => 'finance', 'permissions' => ['export.use'], 'pages' => [['exports', 'Nav.exports']]],
        'purchasing' => ['icon' => 'cart-check', 'section' => 'purchasing', 'permissions' => ['purchases.view', 'vendors.view'], 'pages' => [['purchase-orders', 'Nav.purchaseOrders'], ['vendors', 'Nav.vendors', 'vendors.view']]],
        'approvals'  => ['icon' => 'patch-check', 'section' => 'admin', 'permissions' => ['proposals.approve', 'records.delete_approve', 'records.delete_request'], 'pages' => [['proposals?status=price_pending', 'Nav.proposals'], ['deletions', 'Nav.deletions']]],
        'settings'   => ['icon' => 'gear', 'section' => 'admin', 'permissions' => ['settings.manage'], 'pages' => [['settings', 'Nav.settings']]],
        'system'     => ['icon' => 'cpu', 'section' => 'admin', 'permissions' => ['users.manage', 'settings.system', 'backups.manage'], 'pages' => [['users', 'Nav.users'], ['settings/backups', 'Nav.settings'], ['audit-log', 'Nav.auditLog', 'audit.view']]],
    ];
}
