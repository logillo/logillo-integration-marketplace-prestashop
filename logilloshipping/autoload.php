<?php
/**
 * Loads the module's classes on first use: Logillo\PrestaShop\X is src/X.php,
 * and the shared Logillo library's Logillo\Marketplace\X is lib/X.php (a copy
 * of logillo-library-php-marketplace's src/, made by `make lib`).
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

spl_autoload_register(static function ($class) {
    foreach (['Logillo\\PrestaShop\\' => '/src/', 'Logillo\\Marketplace\\' => '/lib/'] as $prefix => $folder) {
        if (0 === strpos($class, $prefix)) {
            $file = __DIR__ . $folder . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }

            return;
        }
    }
});
