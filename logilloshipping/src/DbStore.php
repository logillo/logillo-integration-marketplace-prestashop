<?php
namespace Logillo\PrestaShop;

use Logillo\Marketplace\Store;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The shared library's store in PrestaShop: the logillo_cache table, each
 * value serialized as JSON with its expiry (0 = kept until replaced).
 */
final class DbStore implements Store
{
    public function get($key)
    {
        $row = \Db::getInstance()->getRow(
            'SELECT `value`, `expires` FROM `' . _DB_PREFIX_ . 'logillo_cache` WHERE `name` = \'' . pSQL($key) . '\'',
            false
        );
        if (!$row || ((int) $row['expires'] > 0 && (int) $row['expires'] < time())) {
            return null;
        }

        return json_decode($row['value'], true);
    }

    public function set($key, $value, $ttl)
    {
        \Db::getInstance()->insert(
            'logillo_cache',
            [
                'name' => pSQL($key),
                'value' => pSQL(json_encode($value), true),
                'expires' => (int) $ttl > 0 ? time() + (int) $ttl : 0,
            ],
            false,
            false,
            \Db::REPLACE
        );
    }

    public function delete($key)
    {
        \Db::getInstance()->delete('logillo_cache', '`name` = \'' . pSQL($key) . '\'');
    }

    /** Drops what expired, so the table does not grow. */
    public static function prune()
    {
        \Db::getInstance()->delete('logillo_cache', '`expires` > 0 AND `expires` < ' . (time() - 3600));
    }
}
