<?php
/**
 * Unit tests for what this module keeps of its own: release facts. The
 * shared core is tested in logillo-library-php-marketplace. Run:
 * php tests/run.php
 */

require dirname(__DIR__) . '/dev/release.php';

$failures = 0;
$checks = 0;
function check($name, $got, $want)
{
    global $failures, $checks;
    ++$checks;
    if ($got !== $want) {
        ++$failures;
        fwrite(STDERR, "FAIL {$name}\n  got:  " . var_export($got, true) . "\n  want: " . var_export($want, true) . "\n");
    }
}

$root = dirname(__DIR__);
$main_php = (string) file_get_contents($root . '/logilloshipping/logilloshipping.php');
$markdown = (string) file_get_contents($root . '/CHANGELOG.md');
$version = module_version($main_php);
$manifest = manifest($main_php, $markdown);

check('the module as it is can be released', problems($main_php, $markdown), []);
check('the version is x.y.z', (bool) preg_match('/^\d+\.\d+\.\d+$/', $version), true);
check('the package is the zip of that exact release', $manifest['package'], "https://github.com/logillo/logillo-integration-marketplace-prestashop/releases/download/v{$version}/logilloshipping.zip");
check('the changelog leads with the version released', array_keys($manifest['changelog']), [$version]);
check('the minimum PrestaShop is the module\'s own', $manifest['requires'], '8.1.0');
check('a version without a changelog entry cannot be released', problems($main_php, "## 0.0.1\n- One\n"), ["CHANGELOG.md has no entry for {$version}"]);
check('the changelog reads each version\'s lines', changelog("# Changelog\n\n## 1.1.0\n- Two\n\n## 1.0.0\n- One\n"), ['1.1.0' => ['Two'], '1.0.0' => ['One']]);

fwrite(STDOUT, sprintf("%d checks, %d failed\n", $checks, $failures));
exit($failures ? 1 : 0);
