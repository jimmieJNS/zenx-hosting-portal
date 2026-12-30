<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
if (!defined('FILENAME_ZENX_HOSTING_PORTAL')) define('FILENAME_ZENX_HOSTING_PORTAL', 'zenx_hosting_portal');
// Legacy alias for cross-plugin/template references (dual-read).
if (!defined('FILENAME_JNS_HOSTING_PORTAL')) define('FILENAME_JNS_HOSTING_PORTAL', 'zenx_hosting_portal');
