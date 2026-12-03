<?php
/**
 * The release facts `make release` needs, from the module's own files:
 *   php dev/release.php check      problems that stop a release, exit 1 on any
 *   php dev/release.php manifest   update.json of the version stated
 *   php dev/release.php notes      that version's changelog, for the release
 * The version is the module's ($this->version); each version has a section
 * "## x.y.z" in CHANGELOG.md.
 */

const REPOSITORY = 'https://github.com/logillo/logillo-integration-marketplace-prestashop';

function module_version($main_php)
{
    return preg_match("/\\\$this->version = '([^']+)';/", $main_php, $m) ? $m[1] : '';
}

function minimum_prestashop($main_php)
{
    return preg_match("/'min' => '([^']+)'/", $main_php, $m) ? $m[1] : '';
}

/** Each version's changelog lines, newest first. */
function changelog($markdown)
{
    $versions = [];
    $current = null;
    foreach (preg_split('/\R/', $markdown) as $line) {
        if (preg_match('/^##\s+(\S+)\s*$/', $line, $m)) {
            $current = $m[1];
            $versions[$current] = [];
        } elseif (null !== $current && preg_match('/^[-*]\s+(.+)$/', $line, $m)) {
            $versions[$current][] = trim($m[1]);
        }
    }

    return $versions;
}

function problems($main_php, $markdown)
{
    $problems = [];
    $version = module_version($main_php);
    if (!preg_match('/^\d+\.\d+\.\d+$/', $version)) {
        $problems[] = "the module's version is not x.y.z: '{$version}'";
    }
    $log = changelog($markdown);
    if (empty($log[$version])) {
        $problems[] = "CHANGELOG.md has no entry for {$version}";
    }

    return $problems;
}

function manifest($main_php, $markdown)
{
    $version = module_version($main_php);
    $log = changelog($markdown);

    return [
        'name' => 'Logillo Shipping for PrestaShop',
        'version' => $version,
        'package' => REPOSITORY . '/releases/download/v' . $version . '/logilloshipping.zip',
        'url' => 'https://logillo.com/prestashop',
        'requires' => minimum_prestashop($main_php),
        'requires_php' => '7.4',
        'changelog' => [$version => isset($log[$version]) ? $log[$version] : []],
    ];
}

if (PHP_SAPI === 'cli' && realpath($argv[0]) === __FILE__) {
    $root = dirname(__DIR__);
    $main_php = (string) file_get_contents($root . '/logilloshipping/logilloshipping.php');
    $markdown = (string) file_get_contents($root . '/CHANGELOG.md');
    $command = isset($argv[1]) ? $argv[1] : '';
    if ('check' === $command) {
        $problems = problems($main_php, $markdown);
        foreach ($problems as $problem) {
            fwrite(STDERR, "release: {$problem}\n");
        }
        passthru('php ' . escapeshellarg(__DIR__ . '/i18n.php'), $untranslated);
        exit($problems || $untranslated ? 1 : 0);
    }
    if ('manifest' === $command) {
        echo json_encode(manifest($main_php, $markdown), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
        exit(0);
    }
    if ('notes' === $command) {
        foreach (changelog($markdown)[module_version($main_php)] as $line) {
            echo "* {$line}\n";
        }
        exit(0);
    }
    fwrite(STDERR, "usage: php dev/release.php check|manifest|notes\n");
    exit(2);
}
