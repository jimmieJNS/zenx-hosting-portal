<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/**
 * zenX Hosting Portal: membership/customer portal tied to the store
 * customer account. Login is the normal store login; there is no
 * second portal password.
 */
$portalManagerFiles = glob(DIR_FS_CATALOG . 'zc_plugins/ZenxHostingPortal/*/catalog/includes/classes/ZenxHostingPortalManager.php');
require_once $portalManagerFiles[0];

$robotsNoIndex = true;
$portalViews = ['dashboard', 'services', 'invoices', 'renew', 'support', 'ticket', 'controlpanel'];
$portalView = isset($_GET['view']) && in_array($_GET['view'], $portalViews, true)
    ? $_GET['view'] : 'dashboard';
$portalBrand = ZenxHostingPortalManager::setting('ZENX_HOSTING_PORTAL_BRAND') ?: 'Hosting';
$portalCustomerId = (int)($_SESSION['customer_id'] ?? 0);
$portalE = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$portalLink = static fn(array $params = []) => zen_href_link('hosting_portal',
    http_build_query($params), 'SSL');

if (!ZenxHostingPortalManager::enabled()) {
    $messageStack->add_session('hosting_portal', 'The customer portal is temporarily unavailable. Please call '
        . ZenxHostingPortalManager::setting('ZENX_HOSTING_PORTAL_SUPPORT_PHONE') . '.', 'caution');
    zen_redirect(zen_href_link(FILENAME_DEFAULT, '', 'SSL'));
}
if ($portalCustomerId <= 0) {
    if (isset($_SESSION['navigation']) && is_object($_SESSION['navigation'])
        && method_exists($_SESSION['navigation'], 'set_snapshot')) {
        $_SESSION['navigation']->set_snapshot();
    }
    $messageStack->add_session('login', 'Log in with your store account to open your '
        . $portalBrand . ' customer portal. New customer? Create an account first, then use the same email and password here.', 'caution');
    zen_redirect(zen_href_link(FILENAME_LOGIN, '', 'SSL'));
}

ZenxHostingPortalManager::ensureSchema();
ZenxHostingPortalManager::syncRenewalProduct();
ZenxHostingPortalManager::reconcileOrders();

if (empty($_SESSION['hosting_portal_token'])) {
    $_SESSION['hosting_portal_token'] = bin2hex(random_bytes(16));
}
$portalToken = $_SESSION['hosting_portal_token'];
$portalCustomer = ZenxHostingPortalManager::customer($portalCustomerId);
$portalName = ZenxHostingPortalManager::customerName($portalCustomerId);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($portalToken, (string)($_POST['portal_token'] ?? ''))) {
        $messageStack->add_session('hosting_portal', 'Security token mismatch — please try again.', 'error');
        zen_redirect($portalLink(['view' => $portalView]));
    }
    $action = (string)($_POST['portal_action'] ?? '');
    $ticketsTable = ZenxHostingPortalManager::table('tickets');
    $messagesTable = ZenxHostingPortalManager::table('ticket_messages');
    if ($action === 'new_ticket') {
        $subject = trim((string)($_POST['subject'] ?? ''));
        $body = trim((string)($_POST['body'] ?? ''));
        $serviceId = (int)($_POST['service_id'] ?? 0);
        $priority = in_array($_POST['priority'] ?? '', ['low', 'normal', 'high'], true)
            ? $_POST['priority'] : 'normal';
        if ($serviceId > 0) {
            $own = $db->Execute("SELECT service_id FROM " . ZenxHostingPortalManager::table('services')
                . " WHERE service_id = $serviceId AND customers_id = $portalCustomerId LIMIT 1");
            if ($own->EOF) {
                $serviceId = 0;
            }
        }
        if ($subject === '' || $body === '') {
            $messageStack->add_session('hosting_portal', 'Ticket subject and message are required.', 'error');
            zen_redirect($portalLink(['view' => 'support']));
        }
        $db->Execute("INSERT INTO $ticketsTable (customers_id, service_id, subject, status, priority, date_added, last_modified)"
            . " VALUES ($portalCustomerId, $serviceId, '" . zen_db_input($subject) . "', 'open', '$priority', NOW(), NOW())");
        $ticketId = (int)$db->Insert_ID();
        $db->Execute("INSERT INTO $messagesTable (ticket_id, customers_id, author_type, author_name, body, date_added)"
            . " VALUES ($ticketId, $portalCustomerId, 'customer', '" . zen_db_input($portalName) . "', '"
            . zen_db_input($body) . "', NOW())");
        ZenxHostingPortalManager::notifySupport('[' . $portalBrand . ' support #' . $ticketId . '] ' . $subject,
            $portalName . ' (' . ($portalCustomer['customers_email_address'] ?? '') . ") opened a support ticket:\n\n"
            . $body . "\n\nReply in Admin > Tools > zenX Hosting Portal.");
        $messageStack->add_session('hosting_portal', 'Support ticket #' . $ticketId . ' opened. We reply here and by email.', 'success');
        zen_redirect($portalLink(['view' => 'ticket', 'id' => $ticketId]));
    }
    if ($action === 'ticket_reply' || $action === 'ticket_close') {
        $ticketId = (int)($_POST['ticket_id'] ?? 0);
        $own = $db->Execute("SELECT ticket_id FROM $ticketsTable"
            . " WHERE ticket_id = $ticketId AND customers_id = $portalCustomerId LIMIT 1");
        if ($own->EOF) {
            zen_redirect($portalLink(['view' => 'support']));
        }
        if ($action === 'ticket_close') {
            $db->Execute("UPDATE $ticketsTable SET status = 'closed', last_modified = NOW() WHERE ticket_id = $ticketId");
            $messageStack->add_session('hosting_portal', 'Ticket #' . $ticketId . ' closed.', 'success');
        } else {
            $body = trim((string)($_POST['body'] ?? ''));
            if ($body === '') {
                $messageStack->add_session('hosting_portal', 'Reply was empty.', 'error');
                zen_redirect($portalLink(['view' => 'ticket', 'id' => $ticketId]));
            }
            $db->Execute("INSERT INTO $messagesTable (ticket_id, customers_id, author_type, author_name, body, date_added)"
                . " VALUES ($ticketId, $portalCustomerId, 'customer', '" . zen_db_input($portalName) . "', '"
                . zen_db_input($body) . "', NOW())");
            $db->Execute("UPDATE $ticketsTable SET status = 'open', last_modified = NOW() WHERE ticket_id = $ticketId");
            ZenxHostingPortalManager::notifySupport('[' . $portalBrand . ' support #' . $ticketId . '] Customer reply',
                $portalName . " replied:\n\n" . $body . "\n\nReply in Admin > Tools > zenX Hosting Portal.");
            $messageStack->add_session('hosting_portal', 'Reply sent.', 'success');
        }
        zen_redirect($portalLink(['view' => 'ticket', 'id' => $ticketId]));
    }
    zen_redirect($portalLink(['view' => $portalView]));
}

$portalServices = ZenxHostingPortalManager::services($portalCustomerId);
$portalInvoices = ZenxHostingPortalManager::invoices($portalCustomerId);
$portalTickets = ZenxHostingPortalManager::tickets($portalCustomerId);
$portalRenewalProduct = ZenxHostingPortalManager::renewalProduct();
$portalTicket = null;
$portalTicketMessages = [];
if ($portalView === 'ticket') {
    $ticketId = (int)($_GET['id'] ?? 0);
    foreach ($portalTickets as $t) {
        if ((int)$t['ticket_id'] === $ticketId) {
            $portalTicket = $t;
            break;
        }
    }
    if ($portalTicket) {
        $portalTicketMessages = ZenxHostingPortalManager::ticketMessages($ticketId);
    }
}
$portalNextRenewal = null;
foreach ($portalServices as $s) {
    if ($s['status'] === 'active' && !empty($s['renewal_date'])
        && ($portalNextRenewal === null || $s['renewal_date'] < $portalNextRenewal)) {
        $portalNextRenewal = $s['renewal_date'];
    }
}
$portalOpenTickets = count(array_filter($portalTickets,
    static fn($t) => in_array($t['status'], ['open', 'answered'], true)));
