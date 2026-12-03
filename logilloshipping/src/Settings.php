<?php
namespace Logillo\PrestaShop;

use Logillo\Marketplace\Regions;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The module's settings, kept as one JSON value in PrestaShop's
 * configuration, with the shop's own address and contact as the collection
 * address until the shop states another.
 *
 * Development is listed only on a test shop whose config/defines.inc.php (or
 * the web server) sets the environment variable or constant
 * LOGILLO_SHIPPING_DEV; LOGILLO_SHIPPING_API_BASE and LOGILLO_SHIPPING_LISTS_BASE
 * there point the module at a stand-in API.
 */
final class Settings
{
    const KEY = 'LOGILLO_SETTINGS';

    public static function defaults()
    {
        $country = (int) \Configuration::get('PS_SHOP_COUNTRY_ID');

        return [
            'api_key' => '',
            'region' => Regions::DEFAULT_REGION,
            'party_id' => '',
            'party_name' => '',
            'courier_price' => 'live',
            'courier_offer' => 'tiers',
            'markup_percent' => '0',
            'markup_fixed' => '0',
            'round_to' => '0',
            'terminal_default_price' => '0',
            'pickup_company' => (string) \Configuration::get('PS_SHOP_NAME'),
            'pickup_contact_name' => '',
            'pickup_phone' => (string) \Configuration::get('PS_SHOP_PHONE'),
            'pickup_email' => (string) \Configuration::get('PS_SHOP_EMAIL'),
            'pickup_street1' => (string) \Configuration::get('PS_SHOP_ADDR1'),
            'pickup_street2' => (string) \Configuration::get('PS_SHOP_ADDR2'),
            'pickup_city' => (string) \Configuration::get('PS_SHOP_CITY'),
            'pickup_postcode' => (string) \Configuration::get('PS_SHOP_CODE'),
            'pickup_country' => $country ? (string) \Country::getIsoById($country) : '',
            'handling_days' => '0',
            'cutoff_time' => '14:00',
            'pickup_from' => '09:00',
            'pickup_to' => '17:00',
            'register_pickup' => 'yes',
            'default_weight' => '0.5',
            'packaging_weight' => '0.2',
            'box_length' => '30',
            'box_width' => '20',
            'box_height' => '15',
            'max_parcel_weight' => '25',
            'quote_timeout' => '20',
            'mark_shipped' => 'yes',
            'mark_delivered' => 'yes',
            'auto_update' => 'yes',
            'debug' => 'no',
        ];
    }

    /**
     * The saved settings over the defaults. A blank address field takes the
     * shop's own, so a shop that never filled them in still prices.
     */
    public static function get()
    {
        $saved = json_decode((string) \Configuration::getGlobalValue(self::KEY), true);
        $defaults = self::defaults();
        $settings = array_merge($defaults, is_array($saved) ? $saved : []);
        foreach (['pickup_street1', 'pickup_city', 'pickup_postcode', 'pickup_country', 'pickup_company'] as $key) {
            if ('' === trim((string) $settings[$key])) {
                $settings[$key] = $defaults[$key];
            }
        }
        $settings['pickup_country'] = strtoupper(trim((string) $settings['pickup_country']));
        $settings['region'] = Regions::key($settings['region'], self::dev());
        $settings['api_base'] = Regions::api_base($settings['region'], self::dev(), self::env('LOGILLO_SHIPPING_API_BASE'));
        $settings['lists_base'] = Regions::lists_base($settings['region'], self::dev(), self::env('LOGILLO_SHIPPING_LISTS_BASE'));

        return $settings;
    }

    public static function update(array $changes)
    {
        $saved = json_decode((string) \Configuration::getGlobalValue(self::KEY), true);
        \Configuration::updateGlobalValue(self::KEY, json_encode(array_merge(is_array($saved) ? $saved : [], $changes)));
    }

    public static function connected()
    {
        $settings = self::get();

        return '' !== $settings['party_id'] && '' !== trim($settings['api_key']);
    }

    /** Whether this is a test shop that lists Logillo's development region. */
    public static function dev()
    {
        return '' !== self::env('LOGILLO_SHIPPING_DEV');
    }

    /** A test shop's setting: a constant, else an environment variable. */
    public static function env($name)
    {
        if (defined($name)) {
            return (string) constant($name);
        }
        $value = getenv($name);

        return false === $value ? '' : (string) $value;
    }
}
