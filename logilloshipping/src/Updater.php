<?php
namespace Logillo\PrestaShop;

use Logillo\Marketplace\ApiError;
use Logillo\Marketplace\CurlTransport;
use Logillo\Marketplace\Updates;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Updates from the module's GitHub releases, as automatically as PrestaShop
 * allows. A back office page looks for a new release at most daily
 * (update.json of the latest release); with automatic updates on (the
 * default) the release's zip is unpacked over the module, and the next back
 * office page finishes it as PrestaShop's own upgrade does: the upgrade/
 * scripts newer than the version installed, then the new version recorded.
 * A test shop's LOGILLO_SHIPPING_UPDATE_URL points at another update file.
 */
final class Updater
{
    const STATE = 'LOGILLO_UPDATE';
    const URL = 'https://github.com/logillo/logillo-integration-marketplace-prestashop/releases/latest/download/update.json';

    public static function state()
    {
        $state = json_decode((string) \Configuration::getGlobalValue(self::STATE), true);

        return is_array($state) ? $state : [];
    }

    private static function save(array $changes)
    {
        \Configuration::updateGlobalValue(self::STATE, json_encode(array_merge(self::state(), $changes)));
    }

    /** Whether a look for a new release is due: daily, or an hour after a failed look. */
    public static function due()
    {
        $state = self::state();
        $wait = !empty($state['failed']) ? 3600 : 86400;

        return empty($state['checked']) || (int) $state['checked'] < time() - $wait;
    }

    /** The newest release's update file, read now. */
    public static function manifest()
    {
        $url = Settings::env('LOGILLO_SHIPPING_UPDATE_URL') ?: self::URL;
        try {
            $response = (new CurlTransport())->request('GET', $url, ['Accept' => 'application/json'], null, 15);
        } catch (ApiError $e) {
            return null;
        }

        return 200 === (int) $response['status'] ? Updates::valid(json_decode($response['body'], true)) : null;
    }

    /**
     * Looks for a newer release and, with automatic updates on or when the
     * shop asks ($now), installs it. Returns what happened.
     */
    public static function install($now)
    {
        $t = Logillo::translator();
        $current = Logillo::version();
        $manifest = self::manifest();
        self::save(['checked' => time(), 'failed' => null === $manifest, 'latest' => $manifest ? $manifest['version'] : '']);
        if (!$manifest) {
            return ['installed' => false, 'message' => $t->trans('The update could not be read. Try again later.', [], 'Modules.Logilloshipping.Admin')];
        }
        if (!Updates::newer($manifest, $current)) {
            return ['installed' => false, 'message' => $t->trans('Logillo Shipping %version% is the newest version.', ['%version%' => $current], 'Modules.Logilloshipping.Admin')];
        }
        if (!$now && 'yes' !== Settings::get()['auto_update']) {
            return ['installed' => false, 'available' => $manifest['version']];
        }
        $problem = self::unpack((string) $manifest['package']);
        if ('' !== $problem) {
            Logillo::log('Updating to ' . $manifest['version'] . ' failed: ' . $problem, 'error');

            return ['installed' => false, 'message' => $t->trans('Updating failed: %reason%', ['%reason%' => $problem], 'Modules.Logilloshipping.Admin')];
        }
        self::save(['pending' => $manifest['version'], 'changelog' => $manifest['changelog']]);

        return ['installed' => true, 'version' => $manifest['version'], 'message' => $t->trans('Logillo Shipping %version% is installed.', ['%version%' => $manifest['version']], 'Modules.Logilloshipping.Admin')];
    }

    /** Unpacks a release's zip over the module; '' when done, else why not. */
    private static function unpack($package)
    {
        if (!class_exists('ZipArchive')) {
            return 'PHP has no zip extension.';
        }
        try {
            $response = (new CurlTransport())->request('GET', $package, ['Accept' => 'application/octet-stream'], null, 120);
        } catch (ApiError $e) {
            return $e->getMessage();
        }
        if (200 !== (int) $response['status']) {
            return 'HTTP ' . $response['status'];
        }
        $zip_file = tempnam(sys_get_temp_dir(), 'logillo');
        file_put_contents($zip_file, $response['body']);
        $zip = new \ZipArchive();
        if (true !== $zip->open($zip_file) || false === $zip->locateName('logilloshipping/logilloshipping.php')) {
            @unlink($zip_file);

            return 'The release is not a Logillo Shipping zip.';
        }
        $target = _PS_MODULE_DIR_;
        for ($i = 0; $i < $zip->numFiles; ++$i) {
            $name = (string) $zip->getNameIndex($i);
            // Only the module's own folder, and no way out of it.
            if (0 !== strpos($name, 'logilloshipping/') || false !== strpos($name, '..')) {
                $zip->close();
                @unlink($zip_file);

                return 'The release holds a file outside the module: ' . $name;
            }
        }
        if (!is_writable($target . 'logilloshipping')) {
            $zip->close();
            @unlink($zip_file);

            return 'The module folder is not writable.';
        }
        $ok = $zip->extractTo($target);
        $zip->close();
        @unlink($zip_file);

        return $ok ? '' : 'The zip could not be unpacked.';
    }

    /**
     * Finishes an update whose files are in place: on the first page after
     * it, runs the upgrade scripts as PrestaShop's Upgrade button does,
     * registers the hooks the new version answers and clears the caches.
     */
    public static function finishPending(\Module $module)
    {
        // The version PrestaShop recorded, read from its table: the module's
        // own database_version is not always loaded.
        $installed = (string) \Db::getInstance()->getValue('SELECT `version` FROM `' . _DB_PREFIX_ . 'module` WHERE `name` = \'' . pSQL($module->name) . '\'', false);
        if ('' === $installed || !version_compare((string) $module->version, $installed, '>')) {
            return;
        }
        $reached = self::runUpgrades($module, $installed);
        if ($reached !== (string) $module->version) {
            // A script failed: record how far it got, and try the rest on the next page.
            \Module::upgradeModuleVersion($module->name, $reached);
            Logillo::log('Updating stopped after ' . $reached . '.', 'error');

            return;
        }
        \Module::upgradeModuleVersion($module->name, $module->version);
        $module->database_version = $module->version;
        $module->registerHook(\LogilloShipping::HOOKS);
        Schema::install();
        Logillo::installTab($module);
        self::save(['pending' => '', 'updated' => $module->version, 'updated_at' => time()]);
        \Tools::clearAllCache();
        // The theme's combined scripts and styles hold the old checkout script.
        \Media::clearCache();
    }

    /**
     * Runs the upgrade/upgrade-x.y.z.php scripts newer than $from, oldest
     * first, as PrestaShop's Upgrade button does: each defines
     * upgrade_module_x_y_z($module), which returns true when done. Returns
     * the version reached: the module's own when every script succeeded.
     */
    private static function runUpgrades(\Module $module, $from)
    {
        $scripts = [];
        foreach (glob(_PS_MODULE_DIR_ . $module->name . '/upgrade/upgrade-*.php') ?: [] as $file) {
            if (preg_match('/upgrade-(\d+\.\d+\.\d+)\.php$/', $file, $m)
                && version_compare($m[1], $from, '>') && version_compare($m[1], (string) $module->version, '<=')) {
                $scripts[$m[1]] = $file;
            }
        }
        uksort($scripts, 'version_compare');
        $reached = $from;
        foreach ($scripts as $version => $file) {
            include_once $file;
            $function = 'upgrade_module_' . str_replace('.', '_', $version);
            if (!function_exists($function) || !$function($module)) {
                return $reached;
            }
            $reached = $version;
        }

        return (string) $module->version;
    }

    /** The version updated to in the last week, for the back office to mention; '' otherwise. */
    public static function notice()
    {
        $state = self::state();

        return !empty($state['updated']) && (int) $state['updated_at'] > time() - 7 * 86400 ? (string) $state['updated'] : '';
    }
}
