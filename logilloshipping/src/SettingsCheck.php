<?php
namespace Logillo\PrestaShop;

use Logillo\Marketplace\Regions;
use Logillo\Marketplace\SettingsRules;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The settings page's checks of what a shop owner saves: a value that fails
 * is not saved, and the page shows why at the field.
 */
final class SettingsCheck
{
    /**
     * The values as they would be saved, and the errors of those that cannot
     * be: field => message. The rules are the library's (SettingsRules); the
     * postcode's format is PrestaShop's for the country.
     *
     * @param array $posted Field => what the page sent; only fields the page showed.
     * @return array [values, errors]
     */
    public static function run(array $posted)
    {
        list($values, $codes) = SettingsRules::check($posted, array_keys(self::countries()), [
            'region' => array_keys(Regions::all(Settings::dev())),
            'courier_price' => ['live', 'own'],
            'courier_offer' => ['tiers', 'cheapest'],
            'round_to' => ['0', '0.1', '0.5', '1'],
        ]);
        $errors = [];
        foreach ($codes as $field => list($code, $params)) {
            $errors[$field] = self::message($field, $code, $params);
        }
        if (!isset($errors['pickup_postcode']) && !empty($values['pickup_postcode']) && !empty($values['pickup_country'])) {
            $country = new \Country((int) \Country::getByIso($values['pickup_country']));
            if ($country->need_zip_code && !$country->checkZipCode($values['pickup_postcode'])) {
                $errors['pickup_postcode'] = Logillo::translator()->trans('Not a postcode of %country%.', ['%country%' => self::countries()[$values['pickup_country']]], 'Modules.Logilloshipping.Admin');
                unset($values['pickup_postcode']);
            }
        }

        return [$values, $errors];
    }

    /** A rule's error in the shop owner's words. */
    private static function message($field, $code, array $params)
    {
        $t = Logillo::translator();
        $d = 'Modules.Logilloshipping.Admin';
        switch ($code) {
            case 'required':
                return 'api_key' === $field
                    ? $t->trans('Paste the API key of your Logillo integration.', [], $d)
                    : $t->trans('Required.', [], $d);
            case 'phone':
                return $t->trans('Enter a phone number, such as +372 5555 5555.', [], $d);
            case 'email':
                return $t->trans('Enter an email address.', [], $d);
            case 'country':
                return $t->trans('Choose a country.', [], $d);
            case 'time':
                return $t->trans('Enter a time as HH:MM, such as 14:00.', [], $d);
            case 'later':
                return $t->trans('Must be later than %time%.', ['%time%' => $params['time']], $d);
            case 'whole':
                return $t->trans('Enter a whole number.', [], $d);
            case 'number':
                return $t->trans('Enter a number.', [], $d);
            case 'range':
                return $t->trans('Enter a number from %low% to %high%.', ['%low%' => $params['low'], '%high%' => $params['high']], $d);
        }

        return 'region' === $field
            ? $t->trans('Choose a region.', [], $d)
            : $t->trans('Choose one of the options.', [], $d);
    }

    /** The countries the shop sells to: ISO code => name, in the employee's language. */
    public static function countries()
    {
        $out = [];
        foreach (\Country::getCountries((int) \Context::getContext()->language->id, true) as $country) {
            $out[strtoupper($country['iso_code'])] = $country['name'];
        }
        asort($out);

        return $out;
    }
}
