<?php
namespace Logillo\PrestaShop;

use Logillo\Marketplace\ApiClient;
use Logillo\Marketplace\CurlTransport;
use Logillo\Marketplace\PriceSearch;
use Logillo\Marketplace\Schedule;
use Logillo\Marketplace\TerminalLists;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * What the module's parts share: the API client, price search and terminal
 * lists built from the settings, the log, the translator, and the back office
 * tab its actions run under.
 */
final class Logillo
{
    const TAB = 'AdminLogilloShipping';

    /** @var TerminalLists|null */
    private static $lists;

    public static function api()
    {
        $settings = Settings::get();

        return self::client($settings['api_base'], $settings['api_key']);
    }

    public static function client($base, $key)
    {
        return new ApiClient(
            $base,
            $key,
            new CurlTransport(),
            'LogilloShipping/' . self::version() . ' PrestaShop/' . _PS_VERSION_,
            self::translator()->trans('Enter the Logillo API key in the settings of the Logillo Shipping module.', [], 'Modules.Logilloshipping.Admin')
        );
    }

    public static function search()
    {
        return new PriceSearch(self::api(), new DbStore(), [self::class, 'log']);
    }

    public static function lists()
    {
        if (!self::$lists) {
            $store = new DbStore();
            self::$lists = new TerminalLists(Settings::get()['lists_base'], new CurlTransport(), $store, $store, [self::class, 'log']);
        }

        return self::$lists;
    }

    /** The first collection date from now, in the shop's time zone. */
    public static function collectionDate(array $settings)
    {
        return Schedule::collection_date(new \DateTimeImmutable('now', self::timezone()), $settings['cutoff_time'], (int) $settings['handling_days']);
    }

    public static function timezone()
    {
        $zone = (string) \Configuration::get('PS_TIMEZONE');

        return new \DateTimeZone('' !== $zone ? $zone : date_default_timezone_get());
    }

    /** Writes to PrestaShop's log: errors always, the rest with debug logging on. */
    public static function log($message, $level = 'info')
    {
        if ('error' !== $level && 'yes' !== Settings::get()['debug']) {
            return;
        }
        \PrestaShopLogger::addLog('Logillo: ' . $message, 'error' === $level ? 3 : 1, null, 'LogilloShipping', null, true);
    }

    public static function translator()
    {
        return \Context::getContext()->getTranslator();
    }

    public static function version()
    {
        $module = \Module::getInstanceByName('logilloshipping');

        return $module ? (string) $module->version : '';
    }

    /** The hidden back office tab whose controller runs the module's actions. */
    public static function installTab(\Module $module)
    {
        if (\Tab::getIdFromClassName(self::TAB)) {
            return true;
        }
        $tab = new \Tab();
        $tab->class_name = self::TAB;
        $tab->module = $module->name;
        $tab->id_parent = -1;
        $tab->active = 1;
        foreach (\Language::getLanguages(false) as $language) {
            $tab->name[(int) $language['id_lang']] = 'Logillo Shipping';
        }

        return (bool) $tab->add();
    }

    public static function uninstallTab()
    {
        $id = (int) \Tab::getIdFromClassName(self::TAB);
        if ($id) {
            (new \Tab($id))->delete();
        }
    }

    public static function adminLink(array $params = [])
    {
        return \Context::getContext()->link->getAdminLink(self::TAB, true, [], $params);
    }

    public static function forgetConfiguration()
    {
        foreach ([Settings::KEY, NetworkSync::STATE, Updater::STATE, Tracking::LAST_RUN] as $key) {
            \Configuration::deleteByName($key);
        }

        return true;
    }

    /**
     * Work a shop needs no cron for: on a back office page, a request in the
     * background brings bookings' statuses up to date at most hourly, and
     * looks for a new module version at most daily.
     */
    public static function backgroundJobs(\Module $module)
    {
        if (!Settings::connected() && !Updater::due()) {
            return '';
        }
        $due = [];
        if (Settings::connected() && Tracking::due()) {
            $due[] = 'track';
        }
        if (Updater::due()) {
            $due[] = 'update';
        }
        if (!$due) {
            return '';
        }
        $url = self::adminLink(['ajax' => 1, 'action' => 'background', 'jobs' => implode(',', $due)]);

        return '<script>window.addEventListener("load",function(){try{fetch(' . json_encode($url) . ',{credentials:"same-origin"})}catch(e){}});</script>';
    }
}
