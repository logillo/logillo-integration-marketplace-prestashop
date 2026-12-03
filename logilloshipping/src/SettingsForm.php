<?php
namespace Logillo\PrestaShop;

use Logillo\Marketplace\ApiError;
use Logillo\Marketplace\Regions;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The module's settings page (Modules → Logillo Shipping → Configure):
 * the connection, the courier's prices, parcel terminals with "Sync
 * networks", the collection address and schedule, the parcel rules, and the
 * order statuses, updates and log.
 */
final class SettingsForm
{
    const SUBMIT = 'submitLogilloShipping';

    /** @var \Module */
    private $module;

    public function __construct(\Module $module)
    {
        $this->module = $module;
    }

    public function render()
    {
        $notices = '';
        if (\Tools::isSubmit(self::SUBMIT)) {
            $notices = $this->save();
        }
        $context = \Context::getContext();
        $context->controller->addJS(_MODULE_DIR_ . $this->module->name . '/views/js/admin.js');
        $t = Logillo::translator();
        \Media::addJsDef(['logilloAdmin' => [
            'url' => Logillo::adminLink(['ajax' => 1]),
            'syncRunning' => NetworkSync::running(),
            'labels' => [
                'checking' => $t->trans('Checking…', [], 'Modules.Logilloshipping.Admin'),
                'failed' => $t->trans('The check could not run.', [], 'Modules.Logilloshipping.Admin'),
                'stopped' => $t->trans('The sync stopped. Press Sync networks to go on.', [], 'Modules.Logilloshipping.Admin'),
            ],
        ]]);

        $helper = new \HelperForm();
        $helper->module = $this->module;
        $helper->name_controller = $this->module->name;
        $helper->token = \Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = \AdminController::$currentIndex . '&configure=' . $this->module->name;
        $helper->default_form_language = (int) \Configuration::get('PS_LANG_DEFAULT');
        $helper->submit_action = self::SUBMIT;
        $helper->show_toolbar = false;
        $settings = Settings::get();
        $values = [];
        foreach ($settings as $key => $value) {
            $values[$key] = in_array($key, ['register_pickup', 'mark_shipped', 'mark_delivered', 'auto_update', 'debug'], true) ? (int) ('yes' === $value) : $value;
        }
        $helper->tpl_vars = ['fields_value' => $values];

        return $notices . $helper->generateForm($this->forms($settings));
    }

    private function forms(array $settings)
    {
        $t = Logillo::translator();
        $d = 'Modules.Logilloshipping.Admin';
        $text = static function ($name, $label, $desc = '', $suffix = '') {
            return array_filter(['type' => 'text', 'name' => $name, 'label' => $label, 'desc' => $desc, 'suffix' => $suffix, 'class' => 'fixed-width-xxl']);
        };
        $switch = static function ($name, $label, $desc = '') use ($t) {
            return [
                'type' => 'switch',
                'name' => $name,
                'label' => $label,
                'desc' => $desc,
                'is_bool' => true,
                'values' => [
                    ['id' => $name . '_on', 'value' => 1, 'label' => $t->trans('Yes', [], 'Admin.Global')],
                    ['id' => $name . '_off', 'value' => 0, 'label' => $t->trans('No', [], 'Admin.Global')],
                ],
            ];
        };
        $select = static function ($name, $label, array $options, $desc = '') {
            $query = [];
            foreach ($options as $id => $option) {
                $query[] = ['id' => (string) $id, 'name' => $option];
            }

            return ['type' => 'select', 'name' => $name, 'label' => $label, 'desc' => $desc, 'options' => ['query' => $query, 'id' => 'id', 'name' => 'name']];
        };
        $save = ['title' => $t->trans('Save', [], 'Admin.Actions'), 'name' => self::SUBMIT];
        $regions = [];
        foreach (Regions::all(Settings::dev()) as $key => $region) {
            $regions[$key] = self::regionName($key, $region['name']);
        }
        $connected = '' !== $settings['party_id']
            ? $t->trans('Connected to %company%.', ['%company%' => $settings['party_name']], $d)
            : $t->trans('Not connected yet: save a key to connect.', [], $d);
        $cron = \Context::getContext()->link->getModuleLink($this->module->name, 'ajax', ['action' => 'cron', 'token' => Tracking::cronToken()], true);
        $update = Updater::state();
        $version = $t->trans('Installed: %version%.', ['%version%' => $this->module->version], $d);
        if (!empty($update['latest']) && version_compare($update['latest'], $this->module->version, '>')) {
            $version .= ' ' . $t->trans('Newest: %version%.', ['%version%' => $update['latest']], $d);
        }

        return [
            ['form' => [
                'legend' => ['title' => $t->trans('Connection', [], $d), 'icon' => 'icon-link'],
                'description' => $t->trans('Create an integration under My Company → Integrations in the Logillo portal, give it the role Logistician and an API key, and paste the key here.', [], $d),
                'input' => [
                    $text('api_key', $t->trans('API key', [], $d)),
                    $select('region', $t->trans('Region', [], $d), $regions, $t->trans('The Logillo region your company is in. Logillo tells you which.', [], $d)),
                    ['type' => 'html', 'name' => 'logillo_test', 'label' => '', 'html_content' => '<button type="button" class="btn btn-default" id="logillo-test">' . htmlspecialchars($t->trans('Test connection', [], $d)) . '</button> <span id="logillo-test-result" style="margin-left:8px">' . htmlspecialchars($connected) . '</span>'],
                ],
                'submit' => $save,
            ]],
            ['form' => [
                'legend' => ['title' => $t->trans('Courier prices', [], $d), 'icon' => 'icon-truck'],
                'input' => [
                    $select('courier_price', $t->trans('Price', [], $d), [
                        'live' => $t->trans("Logillo's live price, with your markup", [], $d),
                        'own' => $t->trans("The carrier's own price in PrestaShop", [], $d),
                    ], $t->trans('At its own price, booking takes the cheapest courier service of the carrier’s speed.', [], $d)),
                    $select('courier_offer', $t->trans('Offer', [], $d), [
                        'tiers' => $t->trans('One carrier per speed (economy, standard, express)', [], $d),
                        'cheapest' => $t->trans('One carrier, the cheapest service', [], $d),
                    ], $t->trans('Sync networks adds the carriers the choice needs.', [], $d)),
                    $text('markup_percent', $t->trans('Markup', [], $d), $t->trans("Added to Logillo's price, which excludes VAT.", [], $d), '%'),
                    $text('markup_fixed', $t->trans('Markup, fixed amount', [], $d)),
                    $select('round_to', $t->trans('Round up to', [], $d), ['0' => $t->trans('No rounding', [], $d), '0.1' => '0.10', '0.5' => '0.50', '1' => '1.00']),
                    $text('quote_timeout', $t->trans('Wait for prices', [], $d), $t->trans('How long checkout waits for the carriers. Most answer within 10 seconds.', [], $d), $t->trans('seconds', [], $d)),
                ],
                'submit' => $save,
            ]],
            ['form' => [
                'legend' => ['title' => $t->trans('Carriers', [], $d), 'icon' => 'icon-refresh'],
                'description' => $t->trans('Sync networks adds the courier and a carrier for each parcel terminal network your Logillo contract delivers to, switched off, for you to review in Shipping → Carriers. Carriers you have are never changed.', [], $d),
                'input' => [
                    $text('terminal_default_price', $t->trans('Default parcel terminal price', [], $d), $t->trans('The price of a parcel terminal carrier the sync adds, until you change it in Shipping → Carriers.', [], $d)),
                    ['type' => 'html', 'name' => 'logillo_sync', 'label' => '', 'html_content' => $this->syncBlock()],
                ],
                'submit' => $save,
            ]],
            ['form' => [
                'legend' => ['title' => $t->trans('Collection', [], $d), 'icon' => 'icon-home'],
                'description' => $t->trans('Where carriers collect your parcels. Blank address fields take the shop’s address from Shop Parameters → Contact → Stores. Carriers need a contact phone to book.', [], $d),
                'input' => [
                    $text('pickup_company', $t->trans('Company', [], $d)),
                    $text('pickup_contact_name', $t->trans('Contact person', [], $d)),
                    $text('pickup_phone', $t->trans('Contact phone', [], $d)),
                    $text('pickup_email', $t->trans('Contact email', [], $d)),
                    $text('pickup_street1', $t->trans('Street', [], $d)),
                    $text('pickup_street2', $t->trans('Street, second line', [], $d)),
                    $text('pickup_city', $t->trans('City', [], $d)),
                    $text('pickup_postcode', $t->trans('Postcode', [], $d)),
                    $text('pickup_country', $t->trans('Country code', [], $d), $t->trans('Two letters, such as EE.', [], $d)),
                    $text('handling_days', $t->trans('Days to prepare an order', [], $d), $t->trans('Working days between the order and its collection.', [], $d)),
                    $text('cutoff_time', $t->trans('Same-day cut-off', [], $d), $t->trans('Orders after this time (HH:MM) are collected on the next working day.', [], $d)),
                    $switch('register_pickup', $t->trans('Order the courier with the booking', [], $d), $t->trans('For services the courier collects on request. Leave it off when you hand parcels in yourself or have a regular pickup.', [], $d)),
                    $text('pickup_from', $t->trans('Parcels ready from', [], $d)),
                    $text('pickup_to', $t->trans('Collect by', [], $d)),
                ],
                'submit' => $save,
            ]],
            ['form' => [
                'legend' => ['title' => $t->trans('Parcels', [], $d), 'icon' => 'icon-archive'],
                'description' => $t->trans('An order ships as one box, grown to fit its largest product, split into more boxes when it is heavier than the limit. Give your products weights and sizes for the best prices.', [], $d),
                'input' => [
                    $text('box_length', $t->trans('Box length', [], $d), '', 'cm'),
                    $text('box_width', $t->trans('Box width', [], $d), '', 'cm'),
                    $text('box_height', $t->trans('Box height', [], $d), '', 'cm'),
                    $text('packaging_weight', $t->trans('Packaging weight per box', [], $d), '', 'kg'),
                    $text('default_weight', $t->trans('Weight of a product without one', [], $d), '', 'kg'),
                    $text('max_parcel_weight', $t->trans('Heaviest box', [], $d), '', 'kg'),
                ],
                'submit' => $save,
            ]],
            ['form' => [
                'legend' => ['title' => $t->trans('Orders and updates', [], $d), 'icon' => 'icon-cogs'],
                'input' => [
                    $switch('mark_shipped', $t->trans('Mark the order shipped when the carrier has the parcel', [], $d)),
                    $switch('mark_delivered', $t->trans('Mark the order delivered when the carrier delivers it', [], $d)),
                    $switch('auto_update', $t->trans('Install new versions automatically', [], $d), $version . ' <button type="button" class="btn btn-default btn-sm" id="logillo-update">' . htmlspecialchars($t->trans('Update now', [], $d)) . '</button> <span id="logillo-update-result"></span>'),
                    $switch('debug', $t->trans('Log price searches and bookings', [], $d), $t->trans('In Advanced Parameters → Logs. Errors are always logged.', [], $d)),
                    ['type' => 'html', 'name' => 'logillo_cron', 'label' => $t->trans('Cron address', [], $d), 'html_content' => '<p class="help-block">' . htmlspecialchars($t->trans('Bookings’ statuses update hourly while the back office is in use. To update them without it, have your hosting call this address hourly:', [], $d)) . '</p><code style="word-break:break-all">' . htmlspecialchars($cron) . '</code>'],
                ],
                'submit' => $save,
            ]],
        ];
    }

    private function syncBlock()
    {
        $t = Logillo::translator();
        $d = 'Modules.Logilloshipping.Admin';
        $payload = NetworkSync::payload();
        $rows = '';
        foreach ($payload['rows'] as $row) {
            $rows .= '<tr><td>' . htmlspecialchars($row['option']) . '</td><td>' . htmlspecialchars($row['result']) . '</td></tr>';
        }

        return '<button type="button" class="btn btn-default" id="logillo-sync"' . (Settings::connected() ? '' : ' disabled') . '>'
            . htmlspecialchars($t->trans('Sync networks', [], $d)) . '</button>'
            . ' <span id="logillo-sync-status" style="margin-left:8px">' . htmlspecialchars($payload['status']) . '</span>'
            . '<table class="table" id="logillo-sync-rows" style="margin-top:12px' . ($rows ? '' : ';display:none') . '"><thead><tr><th>'
            . htmlspecialchars($t->trans('Carrier', [], $d)) . '</th><th>' . htmlspecialchars($t->trans('Result', [], $d)) . '</th></tr></thead><tbody>' . $rows . '</tbody></table>';
    }

    /** Saves the settings; a key of another company connects and starts a sync. */
    private function save()
    {
        $t = Logillo::translator();
        $before = Settings::get();
        $changes = [];
        foreach (array_keys(Settings::defaults()) as $key) {
            if (in_array($key, ['party_id', 'party_name'], true)) {
                continue;
            }
            if (in_array($key, ['register_pickup', 'mark_shipped', 'mark_delivered', 'auto_update', 'debug'], true)) {
                $changes[$key] = \Tools::getValue($key) ? 'yes' : 'no';
            } elseif (false !== \Tools::getValue($key, false)) {
                $changes[$key] = trim((string) \Tools::getValue($key));
            }
        }
        $changes['pickup_country'] = strtoupper(isset($changes['pickup_country']) ? $changes['pickup_country'] : '');
        Settings::update($changes);

        $notice = $this->module->displayConfirmation($t->trans('Settings saved.', [], 'Modules.Logilloshipping.Admin'));
        $key_changed = $before['api_key'] !== Settings::get()['api_key'] || $before['region'] !== Settings::get()['region'];
        if ($key_changed || '' === $before['party_id']) {
            $notice = $this->connect() ?: $notice;
            $after = Settings::get();
            if ('' !== $after['party_id'] && $after['party_id'] !== $before['party_id']) {
                NetworkSync::start();
            }
        }
        if ($before['courier_offer'] !== Settings::get()['courier_offer'] && Settings::connected()) {
            NetworkSync::start();
        }

        return $notice;
    }

    /** Reads the company of the key saved; '' or an error to show. */
    private function connect()
    {
        $t = Logillo::translator();
        $settings = Settings::get();
        if ('' === trim($settings['api_key'])) {
            Settings::update(['party_id' => '', 'party_name' => '']);

            return '';
        }
        try {
            $company = Logillo::api()->own_company();
            if (!is_array($company) || empty($company['id'])) {
                throw new ApiError('NO_COMPANY', $t->trans('The key belongs to no company in Logillo.', [], 'Modules.Logilloshipping.Admin'));
            }
            $name = isset($company['legalEntity']['name']) ? (string) $company['legalEntity']['name'] : (string) $company['id'];
            Settings::update(['party_id' => (string) $company['id'], 'party_name' => $name]);

            return $this->module->displayConfirmation($t->trans('Connected to Logillo as %company%.', ['%company%' => $name], 'Modules.Logilloshipping.Admin'));
        } catch (ApiError $e) {
            Settings::update(['party_id' => '', 'party_name' => '']);
            Logillo::log('Connecting the key failed: ' . $e->describe(), 'error');

            return $this->module->displayError($t->trans('Logillo did not accept the key: %reason%', ['%reason%' => $e->describe()], 'Modules.Logilloshipping.Admin'));
        }
    }

    /** The "Test connection" check of a key and region not yet saved. */
    public static function testConnection($key, $region)
    {
        $t = Logillo::translator();
        $d = 'Modules.Logilloshipping.Admin';
        $key = trim($key);
        $region = Regions::key($region, Settings::dev());
        if ('' === $key) {
            return ['ok' => false, 'message' => $t->trans('Paste the API key first.', [], $d)];
        }
        $name = self::regionName($region, Regions::all(Settings::dev())[$region]['name']);
        try {
            $company = Logillo::client(Regions::api_base($region, Settings::dev(), Settings::env('LOGILLO_SHIPPING_API_BASE')), $key)->own_company();
            if (!is_array($company) || empty($company['id'])) {
                return ['ok' => false, 'message' => $t->trans('The key belongs to no company in Logillo.', [], $d)];
            }
            $company_name = isset($company['legalEntity']['name']) ? (string) $company['legalEntity']['name'] : (string) $company['id'];

            return ['ok' => true, 'message' => $t->trans('Connected to %company% in %region%.', ['%company%' => $company_name, '%region%' => $name], $d)];
        } catch (ApiError $e) {
            if (401 === $e->http_status || 403 === $e->http_status) {
                return ['ok' => false, 'message' => $t->trans("This key isn't accepted in %region%. Check the region and the key.", ['%region%' => $name], $d)];
            }

            return ['ok' => false, 'message' => $t->trans('Logillo could not be reached: %reason%', ['%reason%' => $e->describe()], $d)];
        }
    }

    public static function regionName($key, $fallback)
    {
        $t = Logillo::translator();
        switch ($key) {
            case 'eu-north':
                return $t->trans('Europe (EU North)', [], 'Modules.Logilloshipping.Admin');
            case 'dev':
                return $t->trans('Development (Logillo testing)', [], 'Modules.Logilloshipping.Admin');
        }

        return $fallback;
    }
}
