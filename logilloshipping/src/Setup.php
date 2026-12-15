<?php
namespace Logillo\PrestaShop;

use Logillo\Marketplace\SettingsRules;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Where the shop stands in setting the module up, in the order a shop owner
 * goes: connected to Logillo, a complete collection address, carriers
 * added. Checkout offers Logillo and orders book only once the first two are
 * done (ready()); the settings page shows all three as a checklist and opens
 * each step after the one before.
 */
final class Setup
{
    /** The collection fields a shop must fill: the library's rule. */
    const REQUIRED = SettingsRules::REQUIRED;

    public static function connected(?array $settings = null)
    {
        $settings = $settings ?: Settings::get();

        return '' !== (string) $settings['party_id'] && '' !== trim((string) $settings['api_key']);
    }

    /** The required collection fields the shop has left blank (after its own address filled what it could). */
    public static function missing(?array $settings = null)
    {
        return SettingsRules::missing_collection($settings ?: Settings::get());
    }

    /** Whether Logillo can price and book for the shop: connected, with a complete collection address. */
    public static function ready()
    {
        $settings = Settings::get();

        return self::connected($settings) && !self::missing($settings);
    }

    /** The shop's Logillo carriers: how many there are and how many are switched on. */
    public static function carriers()
    {
        $all = Carriers::all();
        $on = 0;
        foreach ($all as $record) {
            $on += (int) $record['active'];
        }

        return ['added' => count($all), 'on' => $on];
    }

    /** What the shop must still do before booking, in its own words; [] when ready. */
    public static function todo()
    {
        $t = Logillo::translator();
        $d = 'Modules.Logilloshipping.Admin';
        if (!self::connected()) {
            return [$t->trans('Connect your Logillo API key.', [], $d)];
        }
        $missing = self::missing();
        if (!$missing) {
            return [];
        }
        $labels = self::labels();

        return [$t->trans('Fill in the collection address: %fields%.', ['%fields%' => implode(', ', array_map(static function ($field) use ($labels) {
            return $labels[$field];
        }, $missing))], $d)];
    }

    /** Every setting's name as the settings page shows it. */
    public static function labels()
    {
        $t = Logillo::translator();
        $d = 'Modules.Logilloshipping.Admin';

        return [
            'api_key' => $t->trans('API key', [], $d),
            'region' => $t->trans('Region', [], $d),
            'pickup_company' => $t->trans('Company', [], $d),
            'pickup_contact_name' => $t->trans('Contact person', [], $d),
            'pickup_phone' => $t->trans('Contact phone', [], $d),
            'pickup_email' => $t->trans('Contact email', [], $d),
            'pickup_street1' => $t->trans('Street', [], $d),
            'pickup_street2' => $t->trans('Street, second line', [], $d),
            'pickup_city' => $t->trans('City', [], $d),
            'pickup_postcode' => $t->trans('Postcode', [], $d),
            'pickup_country' => $t->trans('Country', [], $d),
            'handling_days' => $t->trans('Days to prepare an order', [], $d),
            'cutoff_time' => $t->trans('Same-day cut-off', [], $d),
            'pickup_from' => $t->trans('Parcels ready from', [], $d),
            'pickup_to' => $t->trans('Collect by', [], $d),
            'courier_price' => $t->trans('Price', [], $d),
            'courier_offer' => $t->trans('Offer', [], $d),
            'markup_percent' => $t->trans('Markup', [], $d),
            'markup_fixed' => $t->trans('Markup, fixed amount', [], $d),
            'round_to' => $t->trans('Round up to', [], $d),
            'quote_timeout' => $t->trans('Wait for prices', [], $d),
            'terminal_default_price' => $t->trans('Default parcel terminal price', [], $d),
            'box_length' => $t->trans('Box length', [], $d),
            'box_width' => $t->trans('Box width', [], $d),
            'box_height' => $t->trans('Box height', [], $d),
            'packaging_weight' => $t->trans('Packaging weight per box', [], $d),
            'default_weight' => $t->trans('Weight of a product without one', [], $d),
            'max_parcel_weight' => $t->trans('Heaviest box', [], $d),
        ];
    }
}
