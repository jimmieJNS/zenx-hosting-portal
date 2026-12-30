<?php
return [
    'pluginVersion' => 'v1.0.5',
    'pluginName' => 'zenX Hosting Portal',
    'pluginDescription' => 'Membership/customer portal for hosting services sold through the store: same Zen Cart customer login, admin-managed services/domains/renewal dates, invoices from service orders, monthly renewal checkout with auto-extension, support tickets, and control-panel access details (passwords never stored).',
    'pluginAuthor' => 'zenX',
    'pluginId' => 0,
    'zcVersions' => ['v200', 'v201', 'v210', 'v221', 'v222', 'v223'],
        'changelog' => 'v1.0.5 2026-12-30: direct-access guards on plugin PHP files (typing a plugin file URL now shows Illegal Access instead of a server error); uninstall configuration-group cleanup. v1.0.4 2026-12-23: Zen Cart 2.0.0-2.2.3 compatibility (PHP 8.0 or later; Zen Cart 2.2.x itself requires PHP 8.2+). Installer no longer requires the ScriptedInstallHelpers added in 2.0.1 / changed in 2.1.0, and executeUpgrade signature matches the 2.0.x parent class. No settings, data or feature changes. v1.0.3 2026-12-22: restored the Show Portal Link in My Account setting (dropped in the v1.0.2 admin cleanup, so the link showed even when set to off); the My Account link now honors the toggle. v1.0.2 2026-12-21: admin layout cleanup — How It Works help, service/ticket status badges, sticky save bar and unsaved-changes warning; v1.0.1 2026-12-17: installer migrates any legacy plugin registration, version history, admin page/profile access and stored set_function references, preserving configuration keys, tables, settings and all merchant data. v1.0.1 Initial release.',
    'pluginGroups' => [],
    'removesOldVersions' => true,
];
