# zenX Hosting Portal

Membership/customer portal for hosting services sold through a Zen Cart store.

- Same store customer login — no second portal password.
- Dashboard, services/domains/status/renewal dates, invoices from service orders, monthly renewal checkout, support tickets with replies, and control-panel access details.
- Paid service orders (configured model prefix, default `HOST-`) create pending services automatically.
- Monthly renewal product (default `HOST-RENEWAL-MO`, $10) is created in a hidden category; quantity = months. A paid renewal auto-extends the renewal date when the customer has exactly one active hosting service; otherwise it waits in admin for assignment — the portal never guesses which domain was paid for.
- Admin: Tools > zenX Hosting Portal — services, pending renewals, tickets, settings.
- Control-panel passwords are never stored or emailed by the portal.

## Install
Copy `ZenxHostingPortal/v1.0.2/` into `zc_plugins/ZenxHostingPortal/v1.0.2/`, then Admin > Modules > Plugin Manager > Install. The installer creates tables/settings/admin page, syncs the renewal product, and reconciles paid service orders. Then set your portal brand, support email/phone and control-panel URL in Tools > zenX Hosting Portal settings (defaults are blank/generic).

## Upgrade
Replace the version folder with the new version and run Plugin Manager upgrade. Tables, services, tickets, and settings are preserved.

## Uninstall
Plugin Manager uninstall removes the admin menu and settings. Portal tables and the renewal product are kept so history survives reinstall.

## Purge
After uninstall, to remove all portal data:
```sql
DROP TABLE IF EXISTS zenx_hosting_services, zenx_hosting_tickets,
  zenx_hosting_ticket_messages, zenx_hosting_renewals;
```
(Adjust for your DB_PREFIX.) Delete the renewal product/category manually if no longer wanted. Orders/invoices are store records and are not deleted.

## External services
None. Email uses the store's own mail settings. The control-panel button links to the configured panel URL.


## License
GPL-2.0-or-later. See LICENSE.

## v1.0.2 (2026-12-21)

admin layout cleanup — How It Works help, service/ticket status badges, sticky save bar and unsaved-changes warning. Layout only — no settings, data or behavior changes.
