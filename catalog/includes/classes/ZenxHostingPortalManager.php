<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/**
 * zenX Hosting Portal manager.
 *
 * A membership/customer portal for hosting services sold through the
 * store. Identity is the ordinary Zen Cart customer account: the same
 * login used for checkout opens the portal, so services, invoices
 * (orders containing the configured product-model prefix), renewal
 * payments, support tickets, and control-panel details all hang off
 * customers_id. No second password is created and no control-panel
 * password is ever stored.
 */
class ZenxHostingPortalManager
{
    public static function table(string $name): string
    {
        return DB_PREFIX . 'zenx_hosting_' . $name;
    }

    public static function defaults(): array
    {
        return [
            'ZENX_HOSTING_PORTAL_ENABLED' => '1',
            'ZENX_HOSTING_PORTAL_SHOW_ACCOUNT_LINK' => '1',
            'ZENX_HOSTING_PORTAL_BRAND' => 'Hosting Portal',
            'ZENX_HOSTING_PORTAL_SUPPORT_EMAIL' => '',
            'ZENX_HOSTING_PORTAL_SUPPORT_PHONE' => '',
            'ZENX_HOSTING_PORTAL_PANEL_URL' => '',
            'ZENX_HOSTING_PORTAL_PRODUCT_PREFIX' => 'HOST-',
            'ZENX_HOSTING_PORTAL_RENEWAL_MODEL' => 'HOST-RENEWAL-MO',
            'ZENX_HOSTING_PORTAL_RENEWAL_PRICE' => '10.00',
            'ZENX_HOSTING_PORTAL_PAID_STATUSES' => '2,3',
            'ZENX_HOSTING_PORTAL_CATEGORY_NAME' => 'Hosting Services',
        ];
    }

    public static function setting(string $key): string
    {
        if (defined($key)) {
            return (string)constant($key);
        }
        $defaults = self::defaults();
        return $defaults[$key] ?? '';
    }

    public static function enabled(): bool
    {
        return self::setting('ZENX_HOSTING_PORTAL_ENABLED') === '1';
    }

    public static function ensureSchema(): void
    {
        global $db;
        $services = self::table('services');
        $tickets = self::table('tickets');
        $messages = self::table('ticket_messages');
        $renewals = self::table('renewals');
        $db->Execute("CREATE TABLE IF NOT EXISTS $services (
            service_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            customers_id INT UNSIGNED NOT NULL DEFAULT 0,
            orders_id INT UNSIGNED NOT NULL DEFAULT 0,
            domain VARCHAR(191) NOT NULL DEFAULT '',
            service_name VARCHAR(191) NOT NULL DEFAULT '',
            service_type VARCHAR(32) NOT NULL DEFAULT 'hosting',
            status VARCHAR(24) NOT NULL DEFAULT 'pending',
            start_date DATE NULL DEFAULT NULL,
            renewal_date DATE NULL DEFAULT NULL,
            panel_username VARCHAR(128) NOT NULL DEFAULT '',
            notes TEXT,
            date_added DATETIME NOT NULL,
            last_modified DATETIME NOT NULL,
            PRIMARY KEY (service_id),
            UNIQUE KEY order_service (orders_id, service_name),
            KEY customer_status (customers_id, status, renewal_date)
        ) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4");
        $db->Execute("CREATE TABLE IF NOT EXISTS $tickets (
            ticket_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            customers_id INT UNSIGNED NOT NULL DEFAULT 0,
            service_id INT UNSIGNED NOT NULL DEFAULT 0,
            subject VARCHAR(191) NOT NULL DEFAULT '',
            status VARCHAR(24) NOT NULL DEFAULT 'open',
            priority VARCHAR(16) NOT NULL DEFAULT 'normal',
            date_added DATETIME NOT NULL,
            last_modified DATETIME NOT NULL,
            PRIMARY KEY (ticket_id),
            KEY customer_status (customers_id, status, last_modified)
        ) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4");
        $db->Execute("CREATE TABLE IF NOT EXISTS $messages (
            message_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            ticket_id INT UNSIGNED NOT NULL DEFAULT 0,
            customers_id INT UNSIGNED NOT NULL DEFAULT 0,
            author_type VARCHAR(16) NOT NULL DEFAULT 'customer',
            author_name VARCHAR(128) NOT NULL DEFAULT '',
            body TEXT,
            date_added DATETIME NOT NULL,
            PRIMARY KEY (message_id),
            KEY ticket_date (ticket_id, date_added)
        ) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4");
        $db->Execute("CREATE TABLE IF NOT EXISTS $renewals (
            renewal_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            orders_id INT UNSIGNED NOT NULL DEFAULT 0,
            customers_id INT UNSIGNED NOT NULL DEFAULT 0,
            service_id INT UNSIGNED NOT NULL DEFAULT 0,
            months SMALLINT UNSIGNED NOT NULL DEFAULT 1,
            status VARCHAR(24) NOT NULL DEFAULT 'pending',
            date_added DATETIME NOT NULL,
            PRIMARY KEY (renewal_id),
            UNIQUE KEY orders_id (orders_id),
            KEY customer_status (customers_id, status)
        ) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4");
    }

    public static function customer(int $customersId): ?array
    {
        global $db;
        if ($customersId <= 0) {
            return null;
        }
        $row = $db->Execute("SELECT customers_id, customers_firstname, customers_lastname,"
            . " customers_email_address, customers_telephone FROM " . DB_PREFIX . "customers"
            . " WHERE customers_id = $customersId LIMIT 1");
        return $row->EOF ? null : $row->fields;
    }

    public static function customerName(int $customersId): string
    {
        $c = self::customer($customersId);
        if (!$c) {
            return 'Customer';
        }
        $name = trim($c['customers_firstname'] . ' ' . $c['customers_lastname']);
        return $name !== '' ? $name : (string)$c['customers_email_address'];
    }

    public static function services(int $customersId): array
    {
        global $db;
        $out = [];
        $rows = $db->Execute("SELECT * FROM " . self::table('services')
            . " WHERE customers_id = $customersId"
            . " ORDER BY FIELD(status,'active','pending','suspended','cancelled'),"
            . " renewal_date IS NULL, renewal_date, service_id");
        while (!$rows->EOF) {
            $out[] = $rows->fields;
            $rows->MoveNext();
        }
        return $out;
    }

    /** Orders containing portal-prefix products = the customer's invoices. */
    public static function invoices(int $customersId): array
    {
        global $db;
        $prefix = self::setting('ZENX_HOSTING_PORTAL_PRODUCT_PREFIX') ?: 'HOST-';
        $out = [];
        $rows = $db->Execute("SELECT o.orders_id, o.date_purchased, o.orders_status,"
            . " o.order_total, o.balance_due, s.orders_status_name,"
            . " GROUP_CONCAT(CONCAT(op.products_name, ' x', TRIM(TRAILING '.0000' FROM op.products_quantity))"
            . " ORDER BY op.orders_products_id SEPARATOR '; ') AS items"
            . " FROM " . DB_PREFIX . "orders o"
            . " INNER JOIN " . DB_PREFIX . "orders_products op ON op.orders_id = o.orders_id"
            . " LEFT JOIN " . DB_PREFIX . "orders_status s ON s.orders_status_id = o.orders_status AND s.language_id = 1"
            . " WHERE o.customers_id = $customersId"
            . " AND op.products_model LIKE '" . zen_db_input($prefix) . "%'"
            . " GROUP BY o.orders_id ORDER BY o.date_purchased DESC LIMIT 100");
        while (!$rows->EOF) {
            $out[] = $rows->fields;
            $rows->MoveNext();
        }
        return $out;
    }

    public static function tickets(int $customersId): array
    {
        global $db;
        $out = [];
        $rows = $db->Execute("SELECT t.*, s.domain, s.service_name,"
            . " (SELECT COUNT(*) FROM " . self::table('ticket_messages') . " m WHERE m.ticket_id = t.ticket_id) AS message_count"
            . " FROM " . self::table('tickets') . " t"
            . " LEFT JOIN " . self::table('services') . " s ON s.service_id = t.service_id"
            . " WHERE t.customers_id = $customersId"
            . " ORDER BY FIELD(t.status,'open','answered','closed'), t.last_modified DESC LIMIT 100");
        while (!$rows->EOF) {
            $out[] = $rows->fields;
            $rows->MoveNext();
        }
        return $out;
    }

    public static function ticketMessages(int $ticketId): array
    {
        global $db;
        $out = [];
        $rows = $db->Execute("SELECT * FROM " . self::table('ticket_messages')
            . " WHERE ticket_id = $ticketId ORDER BY date_added, message_id");
        while (!$rows->EOF) {
            $out[] = $rows->fields;
            $rows->MoveNext();
        }
        return $out;
    }

    public static function renewalProduct(): ?array
    {
        global $db;
        $model = self::setting('ZENX_HOSTING_PORTAL_RENEWAL_MODEL') ?: 'HOST-RENEWAL-MO';
        $row = $db->Execute("SELECT p.products_id, p.products_model, p.products_price, pd.products_name"
            . " FROM " . DB_PREFIX . "products p"
            . " LEFT JOIN " . DB_PREFIX . "products_description pd"
            . " ON pd.products_id = p.products_id AND pd.language_id = 1"
            . " WHERE p.products_model = '" . zen_db_input($model) . "' LIMIT 1");
        return $row->EOF ? null : $row->fields;
    }

    /**
     * Create/refresh the hidden-category monthly hosting renewal product
     * so renewal is a normal store checkout (card/PayPal, invoice in
     * order history). Quantity = months.
     */
    public static function syncRenewalProduct(): array
    {
        global $db;
        $messages = [];
        $catName = trim(self::setting('ZENX_HOSTING_PORTAL_CATEGORY_NAME')) ?: 'Hosting Services';
        $cat = $db->Execute("SELECT c.categories_id FROM " . DB_PREFIX . "categories c"
            . " INNER JOIN " . DB_PREFIX . "categories_description cd"
            . " ON cd.categories_id = c.categories_id AND cd.language_id = 1"
            . " WHERE cd.categories_name = '" . zen_db_input($catName) . "' LIMIT 1");
        if ($cat->EOF) {
            $db->Execute("INSERT INTO " . DB_PREFIX . "categories"
                . " (categories_image, parent_id, sort_order, date_added, categories_status)"
                . " VALUES ('', 0, 999, NOW(), 0)");
            $catId = (int)$db->Insert_ID();
            $db->Execute("INSERT INTO " . DB_PREFIX . "categories_description"
                . " (categories_id, language_id, categories_name, categories_description)"
                . " VALUES ($catId, 1, '" . zen_db_input($catName) . "', '"
                . zen_db_input('Hosting, websites, email, content, and related services.') . "')");
            $messages[] = 'Created hidden category "' . $catName . '" (#' . $catId . ').';
        } else {
            $catId = (int)$cat->fields['categories_id'];
            $db->Execute("UPDATE " . DB_PREFIX . "categories SET categories_status = 0"
                . " WHERE categories_id = $catId");
        }
        $model = self::setting('ZENX_HOSTING_PORTAL_RENEWAL_MODEL') ?: 'HOST-RENEWAL-MO';
        $price = max(0.0, (float)self::setting('ZENX_HOSTING_PORTAL_RENEWAL_PRICE'));
        $brand = self::setting('ZENX_HOSTING_PORTAL_BRAND') ?: 'Hosting Portal';
        $name = $brand . ': Hosting Renewal (1 month)';
        $desc = 'Monthly hosting renewal with business email included. Quantity = number of months.'
            . ' Put your domain name in the checkout order comments. Your renewal date is updated'
            . ' in the customer portal after payment; if you have more than one service, we confirm'
            . ' which domain the payment applies to.';
        $existing = self::renewalProduct();
        if (!$existing) {
            $db->Execute("INSERT INTO " . DB_PREFIX . "products"
                . " (products_quantity, products_model, products_image, products_price,"
                . " products_date_added, products_last_modified, products_date_available,"
                . " products_weight, products_status, products_tax_class_id, manufacturers_id,"
                . " products_ordered, products_quantity_order_min, products_quantity_order_units,"
                . " products_priced_by_attribute, product_is_free, product_is_call, products_virtual,"
                . " products_qty_box_status, products_quantity_order_max, products_sort_order,"
                . " products_discount_type, products_discount_type_from, master_categories_id)"
                . " VALUES (9999, '" . zen_db_input($model) . "', '', $price,"
                . " NOW(), NOW(), NULL, 0, 1, 0, 0, 0, 1, 1, 0, 0, 0, 1, 0, 0, 10, 0, 0, $catId)");
            $pid = (int)$db->Insert_ID();
            $db->Execute("INSERT INTO " . DB_PREFIX . "products_description"
                . " (products_id, language_id, products_name, products_description, products_url, products_viewed)"
                . " VALUES ($pid, 1, '" . zen_db_input($name) . "', '" . zen_db_input($desc) . "', '', 0)");
            $messages[] = 'Created renewal product ' . $model . ' (#' . $pid . ') at $' . number_format($price, 2) . '/month.';
        } else {
            $pid = (int)$existing['products_id'];
            $db->Execute("UPDATE " . DB_PREFIX . "products SET products_price = $price,"
                . " products_status = 1, products_virtual = 1, products_quantity = 9999,"
                . " master_categories_id = $catId, products_last_modified = NOW() WHERE products_id = $pid");
            $db->Execute("UPDATE " . DB_PREFIX . "products_description SET products_name = '"
                . zen_db_input($name) . "', products_description = '" . zen_db_input($desc) . "'"
                . " WHERE products_id = $pid AND language_id = 1");
            $messages[] = 'Updated renewal product ' . $model . ' (#' . $pid . ') to $' . number_format($price, 2) . '/month.';
        }
        $db->Execute("INSERT IGNORE INTO " . DB_PREFIX . "products_to_categories"
            . " (products_id, categories_id) VALUES ($pid, $catId)");
        $db->Execute("TRUNCATE TABLE " . DB_PREFIX . "db_cache");
        return $messages;
    }

    private static function paidStatuses(): string
    {
        $ids = array_filter(array_map('intval', explode(',',
            self::setting('ZENX_HOSTING_PORTAL_PAID_STATUSES'))));
        return $ids ? implode(',', $ids) : '2,3';
    }

    /**
     * Reconcile paid portal orders into services/renewals. Idempotent:
     * one service row per order+item, one renewal row per order.
     * A renewal auto-extends only when the customer has exactly one
     * active hosting service; otherwise it waits for admin assignment.
     */
    public static function reconcileOrders(): array
    {
        global $db;
        self::ensureSchema();
        $prefix = self::setting('ZENX_HOSTING_PORTAL_PRODUCT_PREFIX') ?: 'HOST-';
        $renewalModel = self::setting('ZENX_HOSTING_PORTAL_RENEWAL_MODEL') ?: 'HOST-RENEWAL-MO';
        $paid = self::paidStatuses();
        $created = 0;
        $renewed = 0;
        $pending = 0;
        $rows = $db->Execute("SELECT o.orders_id, o.customers_id, o.date_purchased,"
            . " op.products_model, op.products_name, op.products_quantity"
            . " FROM " . DB_PREFIX . "orders o"
            . " INNER JOIN " . DB_PREFIX . "orders_products op ON op.orders_id = o.orders_id"
            . " WHERE o.orders_status IN ($paid) AND o.customers_id > 0"
            . " AND op.products_model LIKE '" . zen_db_input($prefix) . "%'"
            . " ORDER BY o.date_purchased, o.orders_id");
        while (!$rows->EOF) {
            $r = $rows->fields;
            $ordersId = (int)$r['orders_id'];
            $customersId = (int)$r['customers_id'];
            if ($r['products_model'] === $renewalModel) {
                $seen = $db->Execute("SELECT renewal_id FROM " . self::table('renewals')
                    . " WHERE orders_id = $ordersId LIMIT 1");
                if ($seen->EOF) {
                    $months = max(1, (int)round((float)$r['products_quantity']));
                    $active = [];
                    $svc = $db->Execute("SELECT service_id, renewal_date FROM " . self::table('services')
                        . " WHERE customers_id = $customersId AND service_type = 'hosting'"
                        . " AND status = 'active' ORDER BY renewal_date, service_id");
                    while (!$svc->EOF) {
                        $active[] = $svc->fields;
                        $svc->MoveNext();
                    }
                    if (count($active) === 1) {
                        $serviceId = (int)$active[0]['service_id'];
                        $base = $active[0]['renewal_date'] && $active[0]['renewal_date'] > date('Y-m-d')
                            ? $active[0]['renewal_date'] : date('Y-m-d');
                        $newDate = date('Y-m-d', strtotime($base . ' +' . $months . ' months'));
                        $db->Execute("UPDATE " . self::table('services')
                            . " SET renewal_date = '$newDate', last_modified = NOW()"
                            . " WHERE service_id = $serviceId");
                        $db->Execute("INSERT INTO " . self::table('renewals')
                            . " (orders_id, customers_id, service_id, months, status, date_added)"
                            . " VALUES ($ordersId, $customersId, $serviceId, $months, 'applied', NOW())");
                        $renewed++;
                    } else {
                        $db->Execute("INSERT INTO " . self::table('renewals')
                            . " (orders_id, customers_id, service_id, months, status, date_added)"
                            . " VALUES ($ordersId, $customersId, 0, $months, 'pending', NOW())");
                        $pending++;
                    }
                }
            } else {
                $name = (string)$r['products_name'];
                $type = stripos($r['products_model'], 'CONTENT') !== false ? 'content'
                    : (stripos($r['products_model'], 'STORE') !== false ? 'store' : 'website');
                if (stripos($r['products_model'], 'SETUP') !== false) {
                    $type = 'hosting';
                }
                $before = $db->Execute("SELECT service_id FROM " . self::table('services')
                    . " WHERE orders_id = $ordersId AND service_name = '" . zen_db_input($name) . "' LIMIT 1");
                $db->Execute("INSERT IGNORE INTO " . self::table('services')
                    . " (customers_id, orders_id, domain, service_name, service_type, status,"
                    . " start_date, renewal_date, panel_username, notes, date_added, last_modified)"
                    . " VALUES ($customersId, $ordersId, '', '" . zen_db_input($name) . "', '$type',"
                    . " 'pending', '" . substr((string)$r['date_purchased'], 0, 10) . "', NULL, '',"
                    . " 'Created from paid order #" . $ordersId . ". Set domain, dates, and panel username in admin.',"
                    . " NOW(), NOW())");
                if ($before->EOF) {
                    $created++;
                }
            }
            $rows->MoveNext();
        }
        return ['services_created' => $created, 'renewals_applied' => $renewed,
                'renewals_pending' => $pending];
    }

    public static function notify(string $to, string $name, string $subject, string $body): void
    {
        if ($to === '' || !function_exists('zen_mail')) {
            return;
        }
        $from = defined('EMAIL_FROM') && EMAIL_FROM !== '' ? EMAIL_FROM : $to;
        $store = defined('STORE_NAME') && STORE_NAME !== '' ? STORE_NAME : 'Store';
        @zen_mail($name, $to, $subject, $body, $store, $from, [], 'hosting_portal');
    }

    public static function notifySupport(string $subject, string $body): void
    {
        self::notify(self::setting('ZENX_HOSTING_PORTAL_SUPPORT_EMAIL'),
            self::setting('ZENX_HOSTING_PORTAL_BRAND') ?: 'Support', $subject, $body);
    }
}

// Legacy class alias for cross-plugin/template references (dual-read).
if (!class_exists('JnsHostingPortalManager', false)) class_alias('ZenxHostingPortalManager', 'JnsHostingPortalManager');
