<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
$portalCss = glob(DIR_FS_CATALOG . 'zc_plugins/ZenxHostingPortal/*/catalog/includes/templates/default/css/stylesheet_hosting_portal.css');
$portalCssUrl = $portalCss ? str_replace(DIR_FS_CATALOG, DIR_WS_CATALOG, $portalCss[0]) : '';
$portalNav = ['dashboard' => 'Dashboard', 'services' => 'My Services', 'invoices' => 'Invoices',
    'renew' => 'Renew Hosting', 'controlpanel' => 'Control Panel', 'support' => 'Support'];
$portalDate = static fn($d) => $d ? date('M j, Y', strtotime((string)$d)) : '—';
$portalMoney = static fn($v) => '$' . number_format((float)$v, 2);
$portalPanelUrl = ZenxHostingPortalManager::setting('ZENX_HOSTING_PORTAL_PANEL_URL');
$portalSupportEmail = ZenxHostingPortalManager::setting('ZENX_HOSTING_PORTAL_SUPPORT_EMAIL');
$portalSupportPhone = ZenxHostingPortalManager::setting('ZENX_HOSTING_PORTAL_SUPPORT_PHONE');
?>
<?php if ($portalCssUrl) { ?><link rel="stylesheet" href="<?php echo $portalE($portalCssUrl); ?>"><?php } ?>
<div class="centerColumn hosting-portal">
  <div class="hp-head">
    <h1><?php echo $portalE($portalBrand); ?> Customer Portal</h1>
    <p>Welcome, <?php echo $portalE($portalName); ?>. You are signed in with your store account
    (<?php echo $portalE($portalCustomer['customers_email_address'] ?? ''); ?>) — the same login used for checkout.</p>
  </div>
  <nav class="hp-nav">
  <?php foreach ($portalNav as $view => $label) { ?>
    <a href="<?php echo $portalLink(['view' => $view]); ?>"<?php echo $portalView === $view || ($portalView === 'ticket' && $view === 'support') ? ' class="active"' : ''; ?>><?php echo $portalE($label); ?></a>
  <?php } ?>
    <a href="<?php echo zen_href_link(FILENAME_ACCOUNT, '', 'SSL'); ?>">Store Account</a>
    <a href="<?php echo zen_href_link(FILENAME_LOGOFF, '', 'SSL'); ?>">Log Out</a>
  </nav>
  <?php if ($messageStack->size('hosting_portal') > 0) { echo $messageStack->output('hosting_portal'); } ?>

<?php if ($portalView === 'dashboard') { ?>
  <div class="hp-grid">
    <div class="hp-card"><h3>My Services</h3><div class="hp-stat"><?php echo count($portalServices); ?></div>
      <p>Hosting, websites, email, stores, and content tied to this account.</p>
      <a class="hp-btn" href="<?php echo $portalLink(['view' => 'services']); ?>">View services</a></div>
    <div class="hp-card"><h3>Next Renewal</h3><div class="hp-stat"><?php echo $portalE($portalDate($portalNextRenewal)); ?></div>
      <p>Hosting is free for the first 6 months, then <?php echo $portalMoney(ZenxHostingPortalManager::setting('ZENX_HOSTING_PORTAL_RENEWAL_PRICE')); ?>/month with business email included.</p>
      <a class="hp-btn" href="<?php echo $portalLink(['view' => 'renew']); ?>">Renew hosting</a></div>
    <div class="hp-card"><h3>Invoices</h3><div class="hp-stat"><?php echo count($portalInvoices); ?></div>
      <p>Paid and pending service orders on this account.</p>
      <a class="hp-btn" href="<?php echo $portalLink(['view' => 'invoices']); ?>">View invoices</a></div>
    <div class="hp-card"><h3>Support</h3><div class="hp-stat"><?php echo (int)$portalOpenTickets; ?> open</div>
      <p>Open a ticket here, email <?php echo $portalE($portalSupportEmail); ?>, or call <?php echo $portalE($portalSupportPhone); ?>.</p>
      <a class="hp-btn" href="<?php echo $portalLink(['view' => 'support']); ?>">Get support</a></div>
  </div>
  <div class="hp-card"><h2>Control panel</h2>
    <p>Manage websites, email accounts, databases, and files in your control panel. Use the username we sent at setup;
    your password was set separately and is never stored here.</p>
    <a class="hp-btn" href="<?php echo $portalLink(['view' => 'controlpanel']); ?>">Control panel access</a></div>
<?php } ?>

<?php if ($portalView === 'services' || $portalView === 'controlpanel') { ?>
  <div class="hp-card"><h2><?php echo $portalView === 'controlpanel' ? 'Control Panel Access' : 'My Services'; ?></h2>
  <?php if ($portalServices === []) { ?>
    <p>No services are linked to this account yet. If you already bought hosting or a website with a different
    email address, open a <a href="<?php echo $portalLink(['view' => 'support']); ?>">support ticket</a> and tell us the domain —
    we will link it to this account. New here? <a href="index.php?main_page=contact_us">Buy a service</a> or call <?php echo $portalE($portalSupportPhone); ?>.</p>
  <?php } else { ?>
    <table><tr><th>Service</th><th>Domain</th><th>Status</th><th>Started</th><th>Renewal</th>
    <?php if ($portalView === 'controlpanel') { ?><th>Panel Username</th><?php } ?></tr>
    <?php foreach ($portalServices as $s) { ?>
      <tr><td><strong><?php echo $portalE($s['service_name']); ?></strong>
        <?php if (!empty($s['orders_id'])) { ?><br><span class="hp-small">Order #<?php echo (int)$s['orders_id']; ?></span><?php } ?></td>
      <td><?php echo $portalE($s['domain'] ?: 'To be confirmed'); ?></td>
      <td><span class="hp-badge <?php echo $portalE($s['status']); ?>"><?php echo $portalE(ucfirst($s['status'])); ?></span></td>
      <td><?php echo $portalE($portalDate($s['start_date'])); ?></td>
      <td><?php echo $portalE($portalDate($s['renewal_date'])); ?></td>
      <?php if ($portalView === 'controlpanel') { ?><td><?php echo $portalE($s['panel_username'] ?: 'Ask support'); ?></td><?php } ?></tr>
    <?php } ?></table>
  <?php } ?>
  <?php if ($portalView === 'controlpanel') { ?>
    <p style="margin-top:16px"><a class="hp-btn" href="<?php echo $portalE($portalPanelUrl); ?>" target="_blank" rel="noopener">Open Control Panel</a></p>
    <p class="hp-small">For your security, passwords are never sent by plain email and never stored in this portal.
    Lost your panel password? Open a support ticket or call <?php echo $portalE($portalSupportPhone); ?> and we will reset it with you.</p>
  <?php } else { ?>
    <p><a class="hp-btn" href="<?php echo $portalLink(['view' => 'renew']); ?>">Renew hosting</a>
    <a class="hp-btn ghost" href="<?php echo $portalLink(['view' => 'controlpanel']); ?>">Control panel</a></p>
  <?php } ?>
  </div>
<?php } ?>

<?php if ($portalView === 'invoices') { ?>
  <div class="hp-card"><h2>Invoices &amp; Payments</h2>
  <?php if ($portalInvoices === []) { ?>
    <p>No <?php echo $portalE($portalBrand); ?> invoices on this account yet. Service purchases made at checkout
    with this login appear here automatically.</p>
  <?php } else { ?>
    <table><tr><th>Invoice / Order</th><th>Date</th><th>Items</th><th>Status</th><th>Total</th><th></th></tr>
    <?php foreach ($portalInvoices as $inv) { ?>
      <tr><td><strong>#<?php echo (int)$inv['orders_id']; ?></strong></td>
      <td><?php echo $portalE($portalDate($inv['date_purchased'])); ?></td>
      <td><?php echo $portalE($inv['items']); ?></td>
      <td><?php echo $portalE($inv['orders_status_name'] ?: ('Status ' . $inv['orders_status'])); ?>
      <?php if ((float)($inv['balance_due'] ?? 0) > 0) { ?><br><span class="hp-badge pending">Balance <?php echo $portalMoney($inv['balance_due']); ?></span><?php } ?></td>
      <td><?php echo $portalMoney($inv['order_total']); ?></td>
      <td><a href="<?php echo zen_href_link(FILENAME_ACCOUNT_HISTORY_INFO, 'order_id=' . (int)$inv['orders_id'], 'SSL'); ?>">View</a></td></tr>
    <?php } ?></table>
  <?php } ?>
  <p class="hp-small">Need a copy for your records? Open the order and print it, or ask support and we will email one.</p></div>
<?php } ?>

<?php if ($portalView === 'renew') { ?>
  <div class="hp-card"><h2>Renew Hosting</h2>
    <p>Hosting with business email is <strong><?php echo $portalMoney(ZenxHostingPortalManager::setting('ZENX_HOSTING_PORTAL_RENEWAL_PRICE')); ?>/month</strong>
    after the first 6 months free. Pay for as many months as you like — quantity at checkout is the number of months.</p>
    <?php if ($portalNextRenewal) { ?><p>Your next renewal date on file is <strong><?php echo $portalE($portalDate($portalNextRenewal)); ?></strong>.</p><?php } ?>
    <?php if ($portalRenewalProduct) { ?>
      <p><a class="hp-btn" href="<?php echo zen_href_link(FILENAME_PRODUCT_INFO, 'products_id=' . (int)$portalRenewalProduct['products_id'], 'SSL'); ?>">
      Pay renewal — <?php echo $portalMoney($portalRenewalProduct['products_price']); ?>/month</a></p>
      <ol>
        <li>Click the button, set quantity to the number of months, and Add to Cart.</li>
        <li>Check out with this same account so the payment matches your services.</li>
        <li>Put your domain name in the checkout order comments.</li>
        <li>Pay by card or PayPal. No PayPal account is needed: enter your email, continue, then choose debit/credit card.</li>
      </ol>
      <p class="hp-small">After payment, your renewal date updates here automatically when you have one active hosting
      service. With more than one domain, we confirm which service the payment applies to before extending it.</p>
    <?php } else { ?>
      <p>Renewal checkout is being set up. Call <?php echo $portalE($portalSupportPhone); ?> to renew by phone.</p>
    <?php } ?>
  </div>
<?php } ?>

<?php if ($portalView === 'support') { ?>
  <div class="hp-card"><h2>Support Tickets</h2>
  <?php if ($portalTickets === []) { ?><p>No tickets yet.</p><?php } else { ?>
    <table><tr><th>Ticket</th><th>Subject</th><th>Service</th><th>Status</th><th>Updated</th></tr>
    <?php foreach ($portalTickets as $t) { ?>
      <tr><td><a href="<?php echo $portalLink(['view' => 'ticket', 'id' => (int)$t['ticket_id']]); ?>">#<?php echo (int)$t['ticket_id']; ?></a></td>
      <td><?php echo $portalE($t['subject']); ?></td>
      <td><?php echo $portalE($t['domain'] ?: ($t['service_name'] ?: 'General')); ?></td>
      <td><span class="hp-badge <?php echo $portalE($t['status']); ?>"><?php echo $portalE(ucfirst($t['status'])); ?></span></td>
      <td><?php echo $portalE($portalDate($t['last_modified'])); ?></td></tr>
    <?php } ?></table>
  <?php } ?>
  </div>
  <div class="hp-card"><h2>Open a Support Ticket</h2>
    <form method="post" action="<?php echo $portalLink(['view' => 'support']); ?>">
      <input type="hidden" name="portal_token" value="<?php echo $portalE($portalToken); ?>">
      <input type="hidden" name="portal_action" value="new_ticket">
      <label>Service
        <select name="service_id"><option value="0">General / not sure</option>
        <?php foreach ($portalServices as $s) { ?>
          <option value="<?php echo (int)$s['service_id']; ?>"><?php echo $portalE(($s['domain'] ?: $s['service_name']) . ' — ' . $s['service_name']); ?></option>
        <?php } ?></select></label>
      <label>Priority
        <select name="priority"><option value="normal">Normal</option><option value="high">High — site/email down</option><option value="low">Low</option></select></label>
      <label>Subject<input name="subject" required maxlength="191"></label>
      <label>What is happening?<textarea name="body" rows="6" required></textarea></label>
      <button class="hp-btn" type="submit">Send support ticket</button>
    </form>
    <p class="hp-small">Prefer email or phone? <?php echo $portalE($portalSupportEmail); ?> · <?php echo $portalE($portalSupportPhone); ?></p>
  </div>
<?php } ?>

<?php if ($portalView === 'ticket') { ?>
  <div class="hp-card">
  <?php if (!$portalTicket) { ?>
    <h2>Ticket not found</h2><p>That ticket is not on this account.</p>
    <p><a class="hp-btn" href="<?php echo $portalLink(['view' => 'support']); ?>">Back to support</a></p>
  <?php } else { ?>
    <h2>Ticket #<?php echo (int)$portalTicket['ticket_id']; ?> — <?php echo $portalE($portalTicket['subject']); ?></h2>
    <p><span class="hp-badge <?php echo $portalE($portalTicket['status']); ?>"><?php echo $portalE(ucfirst($portalTicket['status'])); ?></span>
    <span class="hp-small">Opened <?php echo $portalE($portalDate($portalTicket['date_added'])); ?></span></p>
    <?php foreach ($portalTicketMessages as $m) { ?>
      <div class="hp-msg <?php echo $portalE($m['author_type']); ?>">
        <strong><?php echo $portalE($m['author_name']); ?></strong>
        <span class="hp-small"><?php echo $portalE(date('M j, Y g:i A', strtotime((string)$m['date_added']))); ?></span>
        <p><?php echo nl2br($portalE($m['body'])); ?></p>
      </div>
    <?php } ?>
    <form method="post" action="<?php echo $portalLink(['view' => 'ticket', 'id' => (int)$portalTicket['ticket_id']]); ?>">
      <input type="hidden" name="portal_token" value="<?php echo $portalE($portalToken); ?>">
      <input type="hidden" name="ticket_id" value="<?php echo (int)$portalTicket['ticket_id']; ?>">
      <label>Reply<textarea name="body" rows="5"></textarea></label>
      <button class="hp-btn" type="submit" name="portal_action" value="ticket_reply">Send reply</button>
      <?php if ($portalTicket['status'] !== 'closed') { ?>
      <button class="hp-btn ghost" type="submit" name="portal_action" value="ticket_close" formnovalidate>Close ticket</button>
      <?php } ?>
    </form>
  <?php } ?>
  </div>
<?php } ?>
</div>
