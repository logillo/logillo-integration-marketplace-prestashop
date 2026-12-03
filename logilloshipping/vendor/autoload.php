<?php
/**
 * PrestaShop loads an active module's vendor/autoload.php before routing its
 * back-office pages; the module has no Composer packages, so this loads its
 * own classes.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__DIR__) . '/autoload.php';
