<?php
/** Add the portal link to My Account for logged-in customers. */
if (!defined('IS_ADMIN_FLAG')) { die('Illegal Access'); }
require_once dirname(__DIR__) . '/classes/ZenxHostingPortalManager.php';
if (!ZenxHostingPortalManager::enabled()
    || ZenxHostingPortalManager::setting('ZENX_HOSTING_PORTAL_SHOW_ACCOUNT_LINK') !== '1'
    || empty($_SESSION['customer_id'])
    || (($_GET['main_page'] ?? '') !== 'account')) {
    return;
}
$portalUrl = zen_href_link('hosting_portal', '', 'SSL');
$portalBrand = ZenxHostingPortalManager::setting('ZENX_HOSTING_PORTAL_BRAND') ?: 'Hosting';
ob_start(static function (string $html) use ($portalUrl, $portalBrand): string {
    if (strpos($html, 'data-hosting-portal-link') !== false) {
        return $html;
    }
    $item = '<li data-hosting-portal-link="1"><a href="'
        . htmlspecialchars($portalUrl, ENT_QUOTES, 'UTF-8') . '">'
        . htmlspecialchars($portalBrand, ENT_QUOTES, 'UTF-8')
        . ' Customer Portal — services, invoices, renewal &amp; support</a></li>';
    // Insert before the account-information list item when present.
    if (preg_match('/(<li[^>]*>\s*(?:<a[^>]+href="[^"]*account_edit[^"]*"))/i', $html, $m, PREG_OFFSET_CAPTURE)) {
        $pos = $m[1][1];
        return substr($html, 0, $pos) . $item . substr($html, $pos);
    }
    $pos = stripos($html, '</body>');
    return $pos === false ? $html : substr($html, 0, $pos)
        . '<div style="text-align:center;padding:12px">' . $item . '</div>' . substr($html, $pos);
});
