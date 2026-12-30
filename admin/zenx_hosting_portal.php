<?php
if (!defined('IS_ADMIN_FLAG') && !is_file('includes/application_top.php')) { die('Illegal Access'); }
/** Tools > zenX Hosting Portal: services, tickets, settings. */
require 'includes/application_top.php';
global $db, $messageStack;
require_once dirname(__DIR__) . '/catalog/includes/classes/ZenxHostingPortalManager.php';
ZenxHostingPortalManager::ensureSchema();
$e = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$tokenField = '<input type="hidden" name="securityToken" value="' . $e($_SESSION['securityToken'] ?? '') . '">';
$servicesTable = ZenxHostingPortalManager::table('services');
$ticketsTable = ZenxHostingPortalManager::table('tickets');
$messagesTable = ZenxHostingPortalManager::table('ticket_messages');
$renewalsTable = ZenxHostingPortalManager::table('renewals');

function hosting_portal_save_setting(string $key, string $value): void
{
    global $db;
    $check = $db->Execute("SELECT configuration_id FROM " . TABLE_CONFIGURATION
        . " WHERE configuration_key = '" . zen_db_input($key) . "' LIMIT 1");
    if ($check->EOF) {
        $group = $db->Execute("SELECT configuration_group_id FROM " . TABLE_CONFIGURATION_GROUP
            . " WHERE configuration_group_title = 'zenX Hosting Portal' LIMIT 1");
        $groupId = $group->EOF ? 1 : (int)$group->fields['configuration_group_id'];
        $db->Execute("INSERT INTO " . TABLE_CONFIGURATION
            . " (configuration_title, configuration_key, configuration_value, configuration_description,"
            . " configuration_group_id, sort_order, date_added) VALUES ('" . zen_db_input($key) . "', '"
            . zen_db_input($key) . "', '" . zen_db_input($value) . "', 'Managed in Tools > zenX Hosting Portal.', "
            . $groupId . ", 10, NOW())");
    } else {
        $db->Execute("UPDATE " . TABLE_CONFIGURATION . " SET configuration_value = '"
            . zen_db_input($value) . "', last_modified = NOW() WHERE configuration_key = '"
            . zen_db_input($key) . "'");
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals((string)($_SESSION['securityToken'] ?? ''), (string)($_POST['securityToken'] ?? ''))) {
        $messageStack->add_session('Security token mismatch.', 'error');
        zen_redirect(zen_href_link(FILENAME_ZENX_HOSTING_PORTAL));
    }
    $action = (string)($_POST['portal_action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    if ($action === 'settings') {
        hosting_portal_save_setting('ZENX_HOSTING_PORTAL_ENABLED',
            ($_POST['ZENX_HOSTING_PORTAL_ENABLED'] ?? '') === '1' ? '1' : '0');
        hosting_portal_save_setting('ZENX_HOSTING_PORTAL_SHOW_ACCOUNT_LINK',
            ($_POST['ZENX_HOSTING_PORTAL_SHOW_ACCOUNT_LINK'] ?? '') === '1' ? '1' : '0');
        foreach (['ZENX_HOSTING_PORTAL_BRAND', 'ZENX_HOSTING_PORTAL_SUPPORT_EMAIL',
                  'ZENX_HOSTING_PORTAL_SUPPORT_PHONE', 'ZENX_HOSTING_PORTAL_PANEL_URL',
                  'ZENX_HOSTING_PORTAL_PRODUCT_PREFIX', 'ZENX_HOSTING_PORTAL_RENEWAL_MODEL',
                  'ZENX_HOSTING_PORTAL_PAID_STATUSES', 'ZENX_HOSTING_PORTAL_CATEGORY_NAME'] as $key) {
            $value = trim((string)($_POST[$key] ?? ''));
            if ($value !== '') {
                hosting_portal_save_setting($key, $value);
            }
        }
        hosting_portal_save_setting('ZENX_HOSTING_PORTAL_RENEWAL_PRICE',
            number_format(max(0.0, (float)($_POST['ZENX_HOSTING_PORTAL_RENEWAL_PRICE'] ?? 10)), 2, '.', ''));
        $messageStack->add_session('Hosting Portal settings saved. Use Sync renewal product after price/model changes.', 'success');
    } elseif ($action === 'sync_product') {
        foreach (ZenxHostingPortalManager::syncRenewalProduct() as $msg) {
            $messageStack->add_session($msg, 'success');
        }
    } elseif ($action === 'reconcile') {
        $r = ZenxHostingPortalManager::reconcileOrders();
        $messageStack->add_session('Reconciled paid orders: ' . $r['services_created']
            . ' service(s) created, ' . $r['renewals_applied'] . ' renewal(s) applied, '
            . $r['renewals_pending'] . ' renewal(s) pending assignment.', 'success');
    } elseif ($action === 'save_service') {
        $customersId = (int)($_POST['customers_id'] ?? 0);
        $name = trim((string)($_POST['service_name'] ?? ''));
        if ($customersId <= 0 || $name === '') {
            $messageStack->add_session('Customer ID and service name are required.', 'error');
            zen_redirect(zen_href_link(FILENAME_ZENX_HOSTING_PORTAL));
        }
        $fields = [
            'customers_id' => $customersId,
            'orders_id' => (int)($_POST['orders_id'] ?? 0),
            'domain' => trim((string)($_POST['domain'] ?? '')),
            'service_name' => $name,
            'service_type' => in_array($_POST['service_type'] ?? '', ['hosting', 'website', 'store', 'email', 'content', 'other'], true)
                ? $_POST['service_type'] : 'hosting',
            'status' => in_array($_POST['status'] ?? '', ['active', 'pending', 'suspended', 'cancelled'], true)
                ? $_POST['status'] : 'pending',
            'start_date' => trim((string)($_POST['start_date'] ?? '')) ?: null,
            'renewal_date' => trim((string)($_POST['renewal_date'] ?? '')) ?: null,
            'panel_username' => trim((string)($_POST['panel_username'] ?? '')),
            'notes' => trim((string)($_POST['notes'] ?? '')),
        ];
        if ($id > 0) {
            $sets = [];
            foreach ($fields as $k => $v) {
                $sets[] = $v === null ? "$k = NULL" : "$k = '" . zen_db_input((string)$v) . "'";
            }
            $db->Execute("UPDATE $servicesTable SET " . implode(', ', $sets)
                . ", last_modified = NOW() WHERE service_id = $id");
            $messageStack->add_session('Service updated.', 'success');
        } else {
            $cols = implode(', ', array_keys($fields));
            $vals = implode(', ', array_map(
                static fn($v) => $v === null ? 'NULL' : "'" . zen_db_input((string)$v) . "'", $fields));
            $db->Execute("INSERT INTO $servicesTable ($cols, date_added, last_modified)"
                . " VALUES ($vals, NOW(), NOW())");
            $messageStack->add_session('Service added to customer account.', 'success');
        }
    } elseif ($action === 'delete_service' && $id > 0) {
        $db->Execute("DELETE FROM $servicesTable WHERE service_id = $id");
        $messageStack->add_session('Service removed from portal (order/invoice history unchanged).', 'success');
    } elseif ($action === 'ticket_reply' && $id > 0) {
        $body = trim((string)($_POST['body'] ?? ''));
        $status = in_array($_POST['status'] ?? '', ['open', 'answered', 'closed'], true)
            ? $_POST['status'] : 'answered';
        $ticket = $db->Execute("SELECT * FROM $ticketsTable WHERE ticket_id = $id LIMIT 1");
        if (!$ticket->EOF && $body !== '') {
            $adminName = trim((string)($_SESSION['admin_name'] ?? 'Support')) ?: 'Support';
            $db->Execute("INSERT INTO $messagesTable (ticket_id, customers_id, author_type, author_name, body, date_added)"
                . " VALUES ($id, " . (int)$ticket->fields['customers_id'] . ", 'support', '"
                . zen_db_input($adminName) . "', '" . zen_db_input($body) . "', NOW())");
            $db->Execute("UPDATE $ticketsTable SET status = '$status', last_modified = NOW() WHERE ticket_id = $id");
            $customer = ZenxHostingPortalManager::customer((int)$ticket->fields['customers_id']);
            if ($customer) {
                ZenxHostingPortalManager::notify((string)$customer['customers_email_address'],
                    ZenxHostingPortalManager::customerName((int)$ticket->fields['customers_id']),
                    '[' . ZenxHostingPortalManager::setting('ZENX_HOSTING_PORTAL_BRAND')
                        . ' support #' . $id . '] ' . $ticket->fields['subject'],
                    $body . "\n\nReply in your customer portal or call "
                        . ZenxHostingPortalManager::setting('ZENX_HOSTING_PORTAL_SUPPORT_PHONE') . '.');
            }
            $messageStack->add_session('Ticket reply sent.', 'success');
        }
    } elseif ($action === 'ticket_status' && $id > 0) {
        $status = in_array($_POST['status'] ?? '', ['open', 'answered', 'closed'], true)
            ? $_POST['status'] : 'closed';
        $db->Execute("UPDATE $ticketsTable SET status = '$status', last_modified = NOW() WHERE ticket_id = $id");
        $messageStack->add_session('Ticket ' . $status . '.', 'success');
    } elseif ($action === 'assign_renewal' && $id > 0) {
        $serviceId = (int)($_POST['service_id'] ?? 0);
        $renewal = $db->Execute("SELECT * FROM $renewalsTable WHERE renewal_id = $id AND status = 'pending' LIMIT 1");
        $service = $db->Execute("SELECT * FROM $servicesTable WHERE service_id = $serviceId LIMIT 1");
        if (!$renewal->EOF && !$service->EOF) {
            $months = max(1, (int)$renewal->fields['months']);
            $base = $service->fields['renewal_date'] && $service->fields['renewal_date'] > date('Y-m-d')
                ? $service->fields['renewal_date'] : date('Y-m-d');
            $newDate = date('Y-m-d', strtotime($base . ' +' . $months . ' months'));
            $db->Execute("UPDATE $servicesTable SET renewal_date = '$newDate', status = 'active',"
                . " last_modified = NOW() WHERE service_id = $serviceId");
            $db->Execute("UPDATE $renewalsTable SET service_id = $serviceId, status = 'applied'"
                . " WHERE renewal_id = $id");
            $messageStack->add_session('Renewal applied; new renewal date ' . $newDate . '.', 'success');
        }
    }
    zen_redirect(zen_href_link(FILENAME_ZENX_HOSTING_PORTAL));
}

$counts = [
    'Services' => (int)$db->Execute("SELECT COUNT(*) AS c FROM $servicesTable")->fields['c'],
    'Active hosting' => (int)$db->Execute("SELECT COUNT(*) AS c FROM $servicesTable WHERE service_type='hosting' AND status='active'")->fields['c'],
    'Pending services' => (int)$db->Execute("SELECT COUNT(*) AS c FROM $servicesTable WHERE status='pending'")->fields['c'],
    'Open tickets' => (int)$db->Execute("SELECT COUNT(*) AS c FROM $ticketsTable WHERE status IN ('open','answered')")->fields['c'],
    'Pending renewals' => (int)$db->Execute("SELECT COUNT(*) AS c FROM $renewalsTable WHERE status='pending'")->fields['c'],
];
$services = [];
$rows = $db->Execute("SELECT s.*, c.customers_firstname, c.customers_lastname, c.customers_email_address"
    . " FROM $servicesTable s LEFT JOIN " . DB_PREFIX . "customers c ON c.customers_id = s.customers_id"
    . " ORDER BY FIELD(s.status,'pending','active','suspended','cancelled'), s.renewal_date IS NULL, s.renewal_date LIMIT 200");
while (!$rows->EOF) { $services[] = $rows->fields; $rows->MoveNext(); }
$tickets = [];
$rows = $db->Execute("SELECT t.*, c.customers_firstname, c.customers_lastname, c.customers_email_address, s.domain"
    . " FROM $ticketsTable t LEFT JOIN " . DB_PREFIX . "customers c ON c.customers_id = t.customers_id"
    . " LEFT JOIN $servicesTable s ON s.service_id = t.service_id"
    . " ORDER BY FIELD(t.status,'open','answered','closed'), t.last_modified DESC LIMIT 100");
while (!$rows->EOF) { $tickets[] = $rows->fields; $rows->MoveNext(); }
$pendingRenewals = [];
$rows = $db->Execute("SELECT r.*, c.customers_firstname, c.customers_lastname, c.customers_email_address"
    . " FROM $renewalsTable r LEFT JOIN " . DB_PREFIX . "customers c ON c.customers_id = r.customers_id"
    . " WHERE r.status = 'pending' ORDER BY r.date_added");
while (!$rows->EOF) { $pendingRenewals[] = $rows->fields; $rows->MoveNext(); }
$renewalProduct = ZenxHostingPortalManager::renewalProduct();
?>
<!doctype html>
<html <?php echo HTML_PARAMS; ?>>
<head>
<meta charset="<?php echo CHARSET; ?>">
<title>zenX Hosting Portal</title>
<?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
<style>
.zenx-hosting-admin{padding:18px 22px 28px}
.zenx-hosting-admin h1{color:var(--zenx-primary,#1b3a5c);font-weight:700;margin-top:0}
body.zenx-admin-skin.zenx-dark .zenx-hosting-admin h1{color:#fff}
.zenx-hosting-admin .card{background:#fff;border:1px solid #e1e8f0;border-radius:10px;padding:16px 18px;margin:14px 0;box-shadow:0 1px 4px rgba(0,0,0,.06)}
body.zenx-admin-skin.zenx-dark .zenx-hosting-admin .card{background:#1e242e;border-color:#333c48;color:#dde3ea}
.zenx-hosting-admin .card h3{margin-top:0}
.zenx-hosting-admin .stats{display:flex;flex-wrap:wrap;gap:10px;margin:12px 0}
.zenx-hosting-admin .stat{border:1px solid #e1e8f0;border-radius:8px;padding:8px 14px;font-size:13px}
body.zenx-admin-skin.zenx-dark .zenx-hosting-admin .stat{border-color:#333c48;background:#232b36}
.zenx-hosting-admin .stat strong{font-size:18px;display:block}
.zenx-hosting-admin label{display:block;margin:10px 0 4px;font-weight:600}
.zenx-hosting-admin .form-control{width:100%;max-width:420px}
body.zenx-admin-skin.zenx-dark .zenx-hosting-admin .form-control{background:#232b36;color:#dde3ea;border-color:#3a4452}
.zenx-hosting-admin .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px}
.zenx-hosting-admin .table>tbody>tr>td{vertical-align:top;padding:8px 12px}
.zenx-hosting-admin .small{font-size:12px;opacity:.75}
.zenx-hosting-admin details{margin:8px 0}
.zxmg-help{border:1px solid #dbe3ec;border-radius:12px;background:#fff;color:#1c2733;padding:12px 16px;margin:14px 0}
.zxmg-help>summary{cursor:pointer;font-weight:700;font-size:16px;list-style:none}
.zxmg-help>summary::-webkit-details-marker{display:none}
.zxmg-help>summary:before{content:"\25B8 ";color:#2b6cb0}
.zxmg-help[open]>summary:before{content:"\25BE "}
.zxmg-help div{margin-top:8px}
.zxmg-badge{display:inline-block;padding:3px 10px;border-radius:999px;background:#e8eef5;color:#1b3a5c;font-size:12px;font-weight:700;white-space:nowrap}
.zxmg-badge.good{background:#dff2e2;color:#14532d}
.zxmg-badge.warn{background:#fdf0d3;color:#713f12}
.zxmg-badge.bad{background:#fbe0e0;color:#7f1d1d}
.zxmg-badge.muted{background:#e5e7eb;color:#374151}
.zxmg-savebar{position:sticky;bottom:0;z-index:25;display:flex;gap:14px;align-items:center;flex-wrap:wrap;background:#fff;border:1px solid #dbe3ec;border-radius:12px;padding:13px 16px;margin-top:16px;box-shadow:0 -2px 10px rgba(0,0,0,.08);color:#1c2733}
.zxmg-unsaved{display:none;font-weight:700;color:#92400e;background:#fef3c7;border-radius:999px;padding:5px 13px}
.zxmg-unsaved.on{display:inline-block}
body.zenx-admin-skin.zenx-dark .zxmg-help{background:#1e242e;border-color:#39434f;color:#e2e8f0}
body.zenx-admin-skin.zenx-dark .zxmg-badge{background:#31435a;color:#d6e7f8}
body.zenx-admin-skin.zenx-dark .zxmg-badge.good{background:#1d4028;color:#b7e4c7}
body.zenx-admin-skin.zenx-dark .zxmg-badge.warn{background:#4a3a17;color:#f5dfae}
body.zenx-admin-skin.zenx-dark .zxmg-badge.bad{background:#4a2222;color:#f3c2c2}
body.zenx-admin-skin.zenx-dark .zxmg-badge.muted{background:#374151;color:#e5e7eb}
body.zenx-admin-skin.zenx-dark .zxmg-savebar{background:#232b36;border-color:#39434f;color:#e2e8f0}
body.zenx-admin-skin.zenx-dark .zxmg-unsaved{color:#fde68a;background:#4a3a17}
</style>
</head>
<body>
<?php require DIR_WS_INCLUDES . 'header.php'; ?>
<div class="container-fluid zenx-hosting-admin">
<h1>zenX Hosting Portal</h1>
<p>Membership portal tied to store customer accounts. Customers log in with their normal store
email/password to see services, invoices, renewal, control-panel details, and support tickets.
Panel passwords are never stored here.</p>
<details class="zxmg-help"><summary>How It Works</summary><div>
<p>Customers use their normal store login &mdash; no second portal password &mdash; to see services/domains, renewal dates, invoices, monthly renewal checkout, support tickets and control-panel access details.</p>
<p>Paid service orders create pending services automatically. A paid renewal auto-extends the renewal date only when the customer has exactly one active hosting service; otherwise it waits below for you to assign it &mdash; the portal never guesses which domain was paid for. Set brand, support email/phone and control-panel URL in Settings; control-panel passwords are never stored or emailed.</p>
</div></details>
<div class="stats">
<?php foreach ($counts as $label => $c) { ?><div class="stat"><strong><?php echo $c; ?></strong><?php echo $e($label); ?></div><?php } ?>
</div>
<p>
<form method="post" action="<?php echo zen_href_link(FILENAME_ZENX_HOSTING_PORTAL); ?>" style="display:inline">
<?php echo $tokenField; ?><input type="hidden" name="portal_action" value="reconcile">
<button class="btn btn-primary" type="submit">Reconcile paid service orders</button></form>
<form method="post" action="<?php echo zen_href_link(FILENAME_ZENX_HOSTING_PORTAL); ?>" style="display:inline">
<?php echo $tokenField; ?><input type="hidden" name="portal_action" value="sync_product">
<button class="btn btn-default" type="submit">Sync renewal product</button></form>
<?php if ($renewalProduct) { ?><span class="small">Renewal product #<?php echo (int)$renewalProduct['products_id']; ?>
<?php echo $e($renewalProduct['products_model']); ?> — $<?php echo number_format((float)$renewalProduct['products_price'], 2); ?>/month</span><?php } ?>
</p>

<div class="card"><h3>Services</h3>
<?php if ($services === []) { ?><p>No services yet. Paid service orders create pending services automatically; or add one below.</p><?php } else { ?>
<table class="table"><thead><tr><th>Customer</th><th>Service / Domain</th><th>Status</th><th>Renewal</th><th>Panel User</th><th></th></tr></thead><tbody>
<?php foreach ($services as $s) { ?>
<tr><td><strong><?php echo $e(trim($s['customers_firstname'] . ' ' . $s['customers_lastname'])); ?></strong><br>
<span class="small">#<?php echo (int)$s['customers_id']; ?> · <?php echo $e($s['customers_email_address']); ?></span></td>
<td><strong><?php echo $e($s['service_name']); ?></strong><br><?php echo $e($s['domain'] ?: 'Domain to confirm'); ?>
<?php if (!empty($s['orders_id'])) { ?><br><span class="small">Order #<?php echo (int)$s['orders_id']; ?></span><?php } ?></td>
<td><span class="zxmg-badge <?php echo ['active'=>'good','pending'=>'warn','suspended'=>'bad','cancelled'=>'muted'][$s['status']] ?? 'muted'; ?>"><?php echo $e(ucfirst($s['status'])); ?></span><br><span class="small"><?php echo $e($s['service_type']); ?></span></td>
<td><?php echo $e($s['renewal_date'] ?: '—'); ?></td>
<td><?php echo $e($s['panel_username'] ?: '—'); ?></td>
<td><details><summary>Edit</summary>
<form method="post" data-zxmg-dirty action="<?php echo zen_href_link(FILENAME_ZENX_HOSTING_PORTAL); ?>">
<?php echo $tokenField; ?><input type="hidden" name="portal_action" value="save_service">
<input type="hidden" name="id" value="<?php echo (int)$s['service_id']; ?>">
<label>Customer ID<input class="form-control" name="customers_id" type="number" value="<?php echo (int)$s['customers_id']; ?>" required></label>
<label>Order ID<input class="form-control" name="orders_id" type="number" value="<?php echo (int)$s['orders_id']; ?>"></label>
<label>Service name<input class="form-control" name="service_name" value="<?php echo $e($s['service_name']); ?>" required></label>
<label>Domain<input class="form-control" name="domain" value="<?php echo $e($s['domain']); ?>" placeholder="yourbusiness.com"></label>
<label>Type<select class="form-control" name="service_type">
<?php foreach (['hosting','website','store','email','content','other'] as $type) { ?>
<option value="<?php echo $type; ?>"<?php echo $s['service_type'] === $type ? ' selected' : ''; ?>><?php echo ucfirst($type); ?></option><?php } ?></select></label>
<label>Status<select class="form-control" name="status">
<?php foreach (['active','pending','suspended','cancelled'] as $status) { ?>
<option value="<?php echo $status; ?>"<?php echo $s['status'] === $status ? ' selected' : ''; ?>><?php echo ucfirst($status); ?></option><?php } ?></select></label>
<label>Start date<input class="form-control" name="start_date" type="date" value="<?php echo $e($s['start_date']); ?>"></label>
<label>Renewal date<input class="form-control" name="renewal_date" type="date" value="<?php echo $e($s['renewal_date']); ?>"></label>
<label>Panel username<input class="form-control" name="panel_username" value="<?php echo $e($s['panel_username']); ?>"></label>
<label>Notes<textarea class="form-control" name="notes" rows="3"><?php echo $e($s['notes']); ?></textarea></label>
<button class="btn btn-primary" type="submit">Save service</button> <span class="zxmg-unsaved">Unsaved changes</span></form>
<form method="post" action="<?php echo zen_href_link(FILENAME_ZENX_HOSTING_PORTAL); ?>" onsubmit="return confirm('Remove this service from the portal? Order history stays.')">
<?php echo $tokenField; ?><input type="hidden" name="portal_action" value="delete_service">
<input type="hidden" name="id" value="<?php echo (int)$s['service_id']; ?>">
<button class="btn btn-danger" type="submit">Remove</button></form>
</details></td></tr>
<?php } ?></tbody></table>
<?php } ?>
<details><summary><strong>Add a service to a customer account</strong></summary>
<form method="post" action="<?php echo zen_href_link(FILENAME_ZENX_HOSTING_PORTAL); ?>">
<?php echo $tokenField; ?><input type="hidden" name="portal_action" value="save_service">
<div class="grid">
<label>Customer ID<input class="form-control" name="customers_id" type="number" required></label>
<label>Order ID (optional)<input class="form-control" name="orders_id" type="number" value="0"></label>
<label>Service name<input class="form-control" name="service_name" required placeholder="Hosting + Business Email"></label>
<label>Domain<input class="form-control" name="domain" placeholder="yourbusiness.com"></label>
<label>Type<select class="form-control" name="service_type"><option>hosting</option><option>website</option><option>store</option><option>email</option><option>content</option><option>other</option></select></label>
<label>Status<select class="form-control" name="status"><option>active</option><option>pending</option><option>suspended</option><option>cancelled</option></select></label>
<label>Start date<input class="form-control" name="start_date" type="date"></label>
<label>Renewal date<input class="form-control" name="renewal_date" type="date"></label>
<label>Panel username<input class="form-control" name="panel_username"></label>
</div>
<label>Notes<textarea class="form-control" name="notes" rows="3"></textarea></label>
<button class="btn btn-primary" type="submit">Add service</button></form></details>
</div>

<?php if ($pendingRenewals !== []) { ?>
<div class="card"><h3>Renewal payments waiting for assignment</h3>
<p>These customers paid for renewal but have zero or multiple active hosting services, so the portal did not guess.</p>
<table class="table"><thead><tr><th>Order</th><th>Customer</th><th>Months</th><th>Apply to service</th></tr></thead><tbody>
<?php foreach ($pendingRenewals as $r) { ?>
<tr><td>#<?php echo (int)$r['orders_id']; ?></td>
<td><?php echo $e(trim($r['customers_firstname'] . ' ' . $r['customers_lastname'])); ?><br><span class="small"><?php echo $e($r['customers_email_address']); ?></span></td>
<td><?php echo (int)$r['months']; ?></td>
<td><form method="post" action="<?php echo zen_href_link(FILENAME_ZENX_HOSTING_PORTAL); ?>">
<?php echo $tokenField; ?><input type="hidden" name="portal_action" value="assign_renewal">
<input type="hidden" name="id" value="<?php echo (int)$r['renewal_id']; ?>">
<select class="form-control" name="service_id" required>
<?php foreach ($services as $s) { if ((int)$s['customers_id'] === (int)$r['customers_id']) { ?>
<option value="<?php echo (int)$s['service_id']; ?>"><?php echo $e(($s['domain'] ?: $s['service_name']) . ' — renews ' . ($s['renewal_date'] ?: 'not set')); ?></option>
<?php } } ?></select>
<button class="btn btn-primary" type="submit">Apply renewal</button></form></td></tr>
<?php } ?></tbody></table></div>
<?php } ?>

<div class="card"><h3>Support Tickets</h3>
<?php if ($tickets === []) { ?><p>No tickets yet.</p><?php } else { ?>
<table class="table"><thead><tr><th>Ticket</th><th>Customer</th><th>Status</th><th>Updated</th><th>Reply</th></tr></thead><tbody>
<?php foreach ($tickets as $t) { ?>
<tr><td><strong>#<?php echo (int)$t['ticket_id']; ?> <?php echo $e($t['subject']); ?></strong>
<?php if (!empty($t['domain'])) { ?><br><span class="small"><?php echo $e($t['domain']); ?></span><?php } ?>
<?php foreach (ZenxHostingPortalManager::ticketMessages((int)$t['ticket_id']) as $m) { ?>
<p class="small"><strong><?php echo $e($m['author_name']); ?>:</strong> <?php echo nl2br($e($m['body'])); ?></p>
<?php } ?></td>
<td><?php echo $e(trim($t['customers_firstname'] . ' ' . $t['customers_lastname'])); ?><br>
<span class="small"><?php echo $e($t['customers_email_address']); ?></span></td>
<td><span class="zxmg-badge <?php echo ['open'=>'warn','answered'=>'good','closed'=>'muted'][$t['status']] ?? 'muted'; ?>"><?php echo $e(ucfirst($t['status'])); ?></span><br><span class="small"><?php echo $e($t['priority']); ?></span></td>
<td><?php echo $e($t['last_modified']); ?></td>
<td><form method="post" action="<?php echo zen_href_link(FILENAME_ZENX_HOSTING_PORTAL); ?>">
<?php echo $tokenField; ?><input type="hidden" name="portal_action" value="ticket_reply">
<input type="hidden" name="id" value="<?php echo (int)$t['ticket_id']; ?>">
<label>Reply<textarea class="form-control" name="body" rows="4" required></textarea></label>
<label>Status<select class="form-control" name="status"><option value="answered">Answered</option><option value="open">Open</option><option value="closed">Closed</option></select></label>
<button class="btn btn-primary" type="submit">Send reply</button></form></td></tr>
<?php } ?></tbody></table>
<?php } ?></div>

<div class="card"><h3>Settings</h3>
<form method="post" data-zxmg-dirty action="<?php echo zen_href_link(FILENAME_ZENX_HOSTING_PORTAL); ?>">
<?php echo $tokenField; ?><input type="hidden" name="portal_action" value="settings">
<label><input type="checkbox" name="ZENX_HOSTING_PORTAL_ENABLED" value="1"
<?php echo ZenxHostingPortalManager::enabled() ? ' checked' : ''; ?>> Portal enabled</label>
<label><input type="checkbox" name="ZENX_HOSTING_PORTAL_SHOW_ACCOUNT_LINK" value="1"
<?php echo ZenxHostingPortalManager::setting('ZENX_HOSTING_PORTAL_SHOW_ACCOUNT_LINK') === '1' ? ' checked' : ''; ?>> Show portal link in My Account</label>
<div class="grid">
<?php foreach ([
    'ZENX_HOSTING_PORTAL_BRAND' => 'Brand',
    'ZENX_HOSTING_PORTAL_SUPPORT_EMAIL' => 'Support email',
    'ZENX_HOSTING_PORTAL_SUPPORT_PHONE' => 'Support phone',
    'ZENX_HOSTING_PORTAL_PANEL_URL' => 'Control panel URL',
    'ZENX_HOSTING_PORTAL_PRODUCT_PREFIX' => 'Service product model prefix',
    'ZENX_HOSTING_PORTAL_RENEWAL_MODEL' => 'Renewal product model',
    'ZENX_HOSTING_PORTAL_RENEWAL_PRICE' => 'Renewal price / month',
    'ZENX_HOSTING_PORTAL_PAID_STATUSES' => 'Paid order status IDs',
    'ZENX_HOSTING_PORTAL_CATEGORY_NAME' => 'Hidden service category',
] as $key => $label) { ?>
<label><?php echo $e($label); ?><input class="form-control" name="<?php echo $key; ?>"
value="<?php echo $e(ZenxHostingPortalManager::setting($key)); ?>"></label>
<?php } ?>
</div>
<div class="zxmg-savebar"><button class="btn btn-primary" type="submit">Save settings</button><span class="zxmg-unsaved">Unsaved changes</span></div>
<p class="small">After changing renewal model/price/category, click Sync renewal product above.</p>
</form></div>
</div>
<script>
(function(){var dirty=false;
document.querySelectorAll('form[data-zxmg-dirty]').forEach(function(f){
  function mark(){dirty=true;var u=f.querySelector('.zxmg-unsaved');if(u)u.classList.add('on');}
  f.addEventListener('input',mark);f.addEventListener('change',mark);
  f.addEventListener('submit',function(){dirty=false;});
});
window.addEventListener('beforeunload',function(e){if(dirty){e.preventDefault();e.returnValue='';}});
})();
</script>
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
</body>
</html>
