<?php
namespace Logillo\PrestaShop;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The module's own tables:
 * - logillo_carrier: each Logillo carrier (by PrestaShop's carrier reference,
 *   which an edit keeps): courier or parcel terminal, its speed or network,
 *   and the contract checks per country;
 * - logillo_cart: what checkout found for a cart and carrier: the courier's
 *   quote, or the terminal picked and its check;
 * - logillo_order: the order's Logillo delivery: the choice made at checkout
 *   and the booking;
 * - logillo_cache: what the shared library caches, with an expiry.
 */
final class Schema
{
    public static function statements()
    {
        $p = _DB_PREFIX_;
        $engine = _MYSQL_ENGINE_;

        return [
            "CREATE TABLE IF NOT EXISTS `{$p}logillo_carrier` (
                `id_reference` INT UNSIGNED NOT NULL,
                `kind` VARCHAR(16) NOT NULL,
                `tier` VARCHAR(32) NOT NULL DEFAULT '',
                `network` VARCHAR(64) NOT NULL DEFAULT '',
                `contract` TEXT NULL,
                `date_add` DATETIME NOT NULL,
                PRIMARY KEY (`id_reference`)
            ) ENGINE={$engine} DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS `{$p}logillo_cart` (
                `id_cart` INT UNSIGNED NOT NULL,
                `id_reference` INT UNSIGNED NOT NULL,
                `data` MEDIUMTEXT NULL,
                `date_upd` DATETIME NOT NULL,
                PRIMARY KEY (`id_cart`, `id_reference`)
            ) ENGINE={$engine} DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS `{$p}logillo_order` (
                `id_order` INT UNSIGNED NOT NULL,
                `id_reference` INT UNSIGNED NOT NULL,
                `kind` VARCHAR(16) NOT NULL,
                `network` VARCHAR(64) NOT NULL DEFAULT '',
                `point_id` VARCHAR(64) NOT NULL DEFAULT '',
                `place_id` VARCHAR(64) NOT NULL DEFAULT '',
                `point_text` VARCHAR(255) NOT NULL DEFAULT '',
                `chosen` TEXT NULL,
                `booking_id` VARCHAR(64) NOT NULL DEFAULT '',
                `shipment_id` VARCHAR(64) NOT NULL DEFAULT '',
                `booking_number` VARCHAR(64) NOT NULL DEFAULT '',
                `carrier_reference` VARCHAR(128) NOT NULL DEFAULT '',
                `tracking_url` VARCHAR(512) NOT NULL DEFAULT '',
                `status` VARCHAR(32) NOT NULL DEFAULT '',
                `label_available` TINYINT(1) NOT NULL DEFAULT 0,
                `pickup_warning` VARCHAR(512) NOT NULL DEFAULT '',
                `pickup_date` VARCHAR(10) NOT NULL DEFAULT '',
                `booked_quote` VARCHAR(64) NOT NULL DEFAULT '',
                `booked_price` VARCHAR(64) NOT NULL DEFAULT '',
                `tracking_due` INT UNSIGNED NOT NULL DEFAULT 0,
                `date_add` DATETIME NOT NULL,
                `date_upd` DATETIME NOT NULL,
                PRIMARY KEY (`id_order`),
                KEY `booked_quote` (`booked_quote`),
                KEY `tracking_due` (`tracking_due`)
            ) ENGINE={$engine} DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS `{$p}logillo_cache` (
                `name` VARCHAR(191) NOT NULL,
                `value` MEDIUMTEXT NOT NULL,
                `expires` INT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (`name`)
            ) ENGINE={$engine} DEFAULT CHARSET=utf8mb4",
        ];
    }

    public static function install()
    {
        foreach (self::statements() as $sql) {
            if (!\Db::getInstance()->execute($sql)) {
                return false;
            }
        }

        return true;
    }

    public static function uninstall()
    {
        foreach (['logillo_carrier', 'logillo_cart', 'logillo_order', 'logillo_cache'] as $table) {
            \Db::getInstance()->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . $table . '`');
        }

        return true;
    }
}
