<?php
namespace Logillo\PrestaShop;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The shop's Logillo carriers. PrestaShop gives each carrier one price, so
 * the courier is one carrier at the cheapest service, or one per speed; and
 * each parcel terminal network is a carrier of its own. A carrier is known
 * by its reference, which PrestaShop keeps when the shop edits it.
 */
final class Carriers
{
    const COURIER = 'courier';
    const TERMINAL = 'terminal';

    /** The Logillo record of a carrier (kind, tier, network, contract), or null when it is not one. */
    public static function record($id_carrier)
    {
        $carrier = new \Carrier((int) $id_carrier);
        if (!\Validate::isLoadedObject($carrier) || 'logilloshipping' !== $carrier->external_module_name) {
            return null;
        }
        $row = \Db::getInstance()->getRow('SELECT * FROM `' . _DB_PREFIX_ . 'logillo_carrier` WHERE `id_reference` = ' . (int) $carrier->id_reference, false);
        if (!$row) {
            return null;
        }
        $row['contract'] = json_decode((string) $row['contract'], true) ?: [];
        $row['id_carrier'] = (int) $carrier->id;
        $row['name'] = $carrier->name;

        return $row;
    }

    /** Every Logillo carrier the shop has (not deleted): id_reference => record with its current carrier. */
    public static function all()
    {
        $rows = \Db::getInstance()->executeS(
            'SELECT lc.*, c.`id_carrier`, c.`name`, c.`active` FROM `' . _DB_PREFIX_ . 'logillo_carrier` lc
             INNER JOIN `' . _DB_PREFIX_ . 'carrier` c ON c.`id_reference` = lc.`id_reference` AND c.`deleted` = 0',
            true,
            false
        ) ?: [];
        $out = [];
        foreach ($rows as $row) {
            $row['contract'] = json_decode((string) $row['contract'], true) ?: [];
            $out[(int) $row['id_reference']] = $row;
        }

        return $out;
    }

    /** The speeds the courier is offered at: one carrier per tier, '' for the cheapest only. */
    public static function courierTiers(array $settings)
    {
        return 'tiers' === $settings['courier_offer'] ? ['economy', 'standard', 'express'] : [''];
    }

    /**
     * Adds a carrier, switched off, to the zones of $countries, for every
     * customer group, priced $price by weight in each zone (a parcel
     * terminal's price; the live courier prices itself).
     */
    public static function create($kind, $tier, $network, $name, $price, array $countries)
    {
        $carrier = new \Carrier();
        $carrier->name = \Tools::substr($name, 0, 64);
        $carrier->active = 0;
        $carrier->is_module = 1;
        $carrier->shipping_external = 1;
        $carrier->external_module_name = 'logilloshipping';
        $carrier->need_range = 1;
        $carrier->shipping_method = \Carrier::SHIPPING_METHOD_WEIGHT;
        $carrier->range_behavior = 0;
        $carrier->shipping_handling = 0;
        $carrier->is_free = 0;
        foreach (\Language::getLanguages(false) as $language) {
            $carrier->delay[(int) $language['id_lang']] = self::delay($kind, $language);
        }
        if (!$carrier->add()) {
            return 0;
        }
        $groups = array_map(static function ($group) {
            return (int) $group['id_group'];
        }, \Group::getGroups((int) \Configuration::get('PS_LANG_DEFAULT')));
        $carrier->setGroups($groups);

        $range = new \RangeWeight();
        $range->id_carrier = (int) $carrier->id;
        $range->delimiter1 = 0;
        $range->delimiter2 = 100000;
        $range->add();

        $prices = [];
        foreach (self::zones($countries) as $id_zone) {
            $carrier->addZone($id_zone);
            $prices[] = [
                'id_carrier' => (int) $carrier->id,
                'id_range_price' => null,
                'id_range_weight' => (int) $range->id,
                'id_zone' => (int) $id_zone,
                'price' => (float) $price,
            ];
        }
        if ($prices) {
            $carrier->addDeliveryPrice($prices);
        }

        \Db::getInstance()->insert('logillo_carrier', [
            'id_reference' => (int) $carrier->id_reference ?: (int) $carrier->id,
            'kind' => pSQL($kind),
            'tier' => pSQL($tier),
            'network' => pSQL($network),
            'contract' => pSQL(json_encode([])),
            'date_add' => date('Y-m-d H:i:s'),
        ], false, false, \Db::REPLACE);

        return (int) $carrier->id;
    }

    public static function keepContract($id_reference, array $records)
    {
        \Db::getInstance()->update('logillo_carrier', ['contract' => pSQL(json_encode($records))], '`id_reference` = ' . (int) $id_reference);
    }

    /** The shop's zones holding any of the countries (ISO codes) that the shop sells to. */
    public static function zones(array $countries)
    {
        $zones = [];
        foreach (\Country::getCountries((int) \Configuration::get('PS_LANG_DEFAULT'), true) as $country) {
            if (in_array(strtoupper($country['iso_code']), $countries, true)) {
                $zones[(int) $country['id_zone']] = (int) $country['id_zone'];
            }
        }

        return array_values($zones);
    }

    /** The countries the shop sells to (active, in a zone), as ISO codes. */
    public static function shopCountries()
    {
        $out = [];
        foreach (\Country::getCountries((int) \Configuration::get('PS_LANG_DEFAULT'), true) as $country) {
            if ((int) $country['id_zone']) {
                $out[] = strtoupper($country['iso_code']);
            }
        }

        return $out;
    }

    /** Leaves the carriers to the shop's order history: marked deleted, as PrestaShop does. */
    public static function retireAll()
    {
        \Db::getInstance()->update('carrier', ['deleted' => 1, 'active' => 0], '`external_module_name` = \'logilloshipping\'');
    }

    /** The name a new carrier gets, in the shop's default language. */
    public static function name($kind, $tier, $network)
    {
        $t = Logillo::translator();
        $locale = self::defaultLocale();
        if (self::TERMINAL === $kind) {
            return $t->trans('%network% parcel terminal', ['%network%' => $network], 'Modules.Logilloshipping.Admin', $locale);
        }
        switch ($tier) {
            case 'economy':
                return $t->trans('Courier, economy', [], 'Modules.Logilloshipping.Admin', $locale);
            case 'standard':
                return $t->trans('Courier, standard', [], 'Modules.Logilloshipping.Admin', $locale);
            case 'express':
                return $t->trans('Courier, express', [], 'Modules.Logilloshipping.Admin', $locale);
        }

        return $t->trans('Courier', [], 'Modules.Logilloshipping.Admin', $locale);
    }

    private static function delay($kind, array $language)
    {
        $t = Logillo::translator();
        $locale = isset($language['locale']) ? $language['locale'] : null;

        return self::TERMINAL === $kind
            ? $t->trans('To a parcel terminal you choose', [], 'Modules.Logilloshipping.Shop', $locale)
            : $t->trans('To your address', [], 'Modules.Logilloshipping.Shop', $locale);
    }

    private static function defaultLocale()
    {
        $language = new \Language((int) \Configuration::get('PS_LANG_DEFAULT'));

        return \Validate::isLoadedObject($language) ? $language->locale : null;
    }
}
