<?php
namespace Logillo\PrestaShop;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * What checkout found for a cart and one Logillo carrier (by its reference):
 * for the courier, the quote priced; for a parcel terminal, the terminal
 * picked and Logillo's check of it.
 */
final class CartData
{
    public static function get($id_cart, $id_reference)
    {
        $value = \Db::getInstance()->getValue(
            'SELECT `data` FROM `' . _DB_PREFIX_ . 'logillo_cart` WHERE `id_cart` = ' . (int) $id_cart . ' AND `id_reference` = ' . (int) $id_reference,
            false
        );
        $data = json_decode((string) $value, true);

        return is_array($data) ? $data : [];
    }

    public static function put($id_cart, $id_reference, array $data)
    {
        \Db::getInstance()->insert(
            'logillo_cart',
            [
                'id_cart' => (int) $id_cart,
                'id_reference' => (int) $id_reference,
                'data' => pSQL(json_encode($data), true),
                'date_upd' => date('Y-m-d H:i:s'),
            ],
            false,
            false,
            \Db::REPLACE
        );
    }

    public static function merge($id_cart, $id_reference, array $changes)
    {
        self::put($id_cart, $id_reference, array_merge(self::get($id_cart, $id_reference), $changes));
    }
}
