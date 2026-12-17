#!/bin/sh
# Finishes the end-to-end shop once PrestaShop has installed itself: no mail
# (the shop has no mail server), and the module from dist/ installed. Runs as
# root in the shop's container; PrestaShop's own PHP runs as its web user.
set -e
cd /var/www/html
www() { su -s /bin/sh www-data -c "$1"; }

# The image installs PrestaShop, then starts the web server: wait for a page.
until php -r '@file_get_contents("http://localhost/", false, stream_context_create(array("http" => array("follow_location" => 0)))); exit(empty($http_response_header) ? 1 : 0);'; do sleep 3; done
chown -R www-data:www-data var

www "php -r 'require \"config/config.inc.php\"; Configuration::updateValue(\"PS_MAIL_METHOD\", 3);'"

ZIP=$(ls -t /dist/logilloshipping-*.zip | head -1)
rm -rf modules/logilloshipping
php -r '$z = new ZipArchive(); $z->open($argv[1]); $z->extractTo("modules"); $z->close();' "$ZIP"
chown -R www-data:www-data modules/logilloshipping
www 'php bin/console prestashop:module install logilloshipping'
echo "e2e shop ready: http://localhost:${E2E_PORT:-8093} with $(basename "$ZIP")"
