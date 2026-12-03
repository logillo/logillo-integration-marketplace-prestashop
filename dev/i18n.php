<?php
/**
 * The module's texts against its translations: every text the code passes
 * to trans() or {l s=…} with a Modules.Logilloshipping.* domain must have
 * a target in each translations/<locale>/*.xlf. Lists what is missing or no
 * longer used; exits 1 on anything missing. Run: php dev/i18n.php
 */

$module = dirname(__DIR__) . '/logilloshipping';
$texts = [];
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($module, FilesystemIterator::SKIP_DOTS));
foreach ($files as $file) {
    $path = (string) $file;
    if (false !== strpos($path, '/vendor/') || false !== strpos($path, '/translations/')) {
        continue;
    }
    $code = (string) file_get_contents($path);
    if ('php' === $file->getExtension()) {
        preg_match_all("/->trans\\(\\s*(['\"])((?:\\\\.|(?!\\1).)*)\\1/s", $code, $calls, PREG_OFFSET_CAPTURE);
        foreach ($calls[2] as $i => $match) {
            $after = substr($code, $calls[0][$i][1] + strlen($calls[0][$i][0]), 700);
            if (!preg_match("/'([A-Z]\\w+\\.\\w+(?:\\.\\w+)?)'|\\\$d\\b/", $after, $domain)) {
                continue;
            }
            $name = isset($domain[1]) && '' !== $domain[1] ? $domain[1] : 'Modules.Logilloshipping.Admin';
            if (0 === strpos($name, 'Modules.Logilloshipping.')) {
                $text = "'" === $calls[1][$i][0] ? str_replace("\\'", "'", $match[0]) : $match[0];
                $texts[$name][$text] = true;
            }
        }
    } elseif ('tpl' === $file->getExtension()) {
        preg_match_all("/\\{l s='((?:\\\\'|[^'])*)'[^}]*d='(Modules\\.Logilloshipping\\.\\w+)'/", $code, $calls, PREG_SET_ORDER);
        foreach ($calls as $call) {
            $texts[$call[2]][str_replace("\\'", "'", $call[1])] = true;
        }
    }
}

$missing = 0;
foreach (glob($module . '/translations/*', GLOB_ONLYDIR) as $folder) {
    $locale = basename($folder);
    foreach ($texts as $domain => $wanted) {
        $file = $folder . '/' . str_replace('.', '', $domain) . '.' . $locale . '.xlf';
        $have = [];
        if (is_file($file)) {
            $xml = simplexml_load_file($file);
            $xml->registerXPathNamespace('x', 'urn:oasis:names:tc:xliff:document:1.2');
            foreach ($xml->xpath('//x:trans-unit') as $unit) {
                if ('' !== trim((string) $unit->target)) {
                    $have[(string) $unit->source] = true;
                }
            }
        }
        foreach (array_keys($wanted) as $text) {
            if (!isset($have[$text])) {
                ++$missing;
                echo "missing {$locale} {$domain}: {$text}\n";
            }
        }
        foreach (array_keys(array_diff_key($have, $wanted)) as $text) {
            echo "unused {$locale} {$domain}: {$text}\n";
        }
    }
}
echo $missing ? "{$missing} texts untranslated\n" : "every text translated\n";
exit($missing ? 1 : 0);
