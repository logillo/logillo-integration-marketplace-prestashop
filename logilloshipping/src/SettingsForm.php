<?php
namespace Logillo\PrestaShop;

use Logillo\Marketplace\ApiError;
use Logillo\Marketplace\Regions;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The module's settings page (Modules → Logillo Shipping → Configure), laid
 * out in the order a shop owner sets the module up: a checklist of where the
 * shop stands, then Connection; once Logillo accepts the key, the collection
 * address, Carriers (Sync networks), courier prices, parcels, and orders and
 * updates. A value that fails its check is not saved; the page shows why at
 * the field. The first sync runs by itself once the key and the collection
 * address are both in.
 */
final class SettingsForm
{
    const SUBMIT = 'submitLogilloShipping';
    const SWITCHES = ['register_pickup', 'mark_shipped', 'mark_delivered', 'auto_update', 'debug'];

    /** @var \Module */
    private $module;
    /** @var array Field => why its value was not saved. */
    private $errors = [];
    /** @var array Field => what the shop owner typed, shown again when not saved. */
    private $typed = [];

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
        // The version in the address: an update never runs a script the browser kept.
        $context->controller->addJS(_MODULE_DIR_ . $this->module->name . '/views/js/admin.js?v=' . $this->module->version);
        $t = Logillo::translator();
        $d = 'Modules.Logilloshipping.Admin';
        \Media::addJsDef(['logilloAdmin' => [
            'url' => Logillo::adminLink(['ajax' => 1]),
            'syncRunning' => NetworkSync::running(),
            'errors' => (object) $this->errors,
            'labels' => [
                'checking' => $t->trans('Checking…', [], $d),
                'failed' => $t->trans('The check could not run.', [], $d),
                'stopped' => $t->trans('The sync stopped. Press Sync networks to go on.', [], $d),
                'saveToUse' => $t->trans('Press Save to connect the shop with it.', [], $d),
                'saveFirst' => $t->trans('Save the new key first: Sync networks uses the saved one.', [], $d),
            ],
        ]]);

        $settings = Settings::get();
        $values = [];
        foreach ($settings as $key => $value) {
            $values[$key] = in_array($key, self::SWITCHES, true) ? (int) ('yes' === $value) : $value;
        }
        foreach ($this->typed as $key => $value) {
            $values[$key] = $value;
        }

        $helper = new \HelperForm();
        $helper->module = $this->module;
        $helper->name_controller = $this->module->name;
        $helper->token = \Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = \AdminController::$currentIndex . '&configure=' . $this->module->name;
        $helper->default_form_language = (int) \Configuration::get('PS_LANG_DEFAULT');
        $helper->submit_action = self::SUBMIT;
        $helper->show_toolbar = false;
        $helper->tpl_vars = ['fields_value' => $values];

        return $notices . $this->checklist() . $helper->generateForm($this->forms($settings));
    }

    /** Where the shop stands: connected, collection address, carriers. */
    private function checklist()
    {
        $t = Logillo::translator();
        $d = 'Modules.Logilloshipping.Admin';
        $settings = Settings::get();
        $connected = Setup::connected($settings);
        $missing = Setup::missing($settings);
        $labels = Setup::labels();
        $carriers = Setup::carriers();
        $sync = NetworkSync::state();
        $e = static function ($text) {
            return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
        };
        $field = static function ($name) use ($labels, $e) {
            return '<a href="#" data-logillo-field="' . $e($name) . '">' . $e($labels[$name]) . '</a>';
        };
        $steps = [];

        $steps[] = $connected
            ? ['done', $t->trans('Connected to Logillo', [], $d), $e($t->trans('%company%, %region%.', ['%company%' => $settings['party_name'], '%region%' => self::regionName($settings['region'], $settings['region'])], $d))]
            : ['todo', $t->trans('Connect to Logillo', [], $d), $e($t->trans('Paste the API key of your Logillo integration below and save. The other settings open once Logillo accepts it.', [], $d))];

        if (!$connected) {
            $steps[] = ['later', $t->trans('Collection address', [], $d), $e($t->trans('Opens once connected.', [], $d))];
        } elseif ($missing) {
            $steps[] = ['todo', $t->trans('Collection address', [], $d), $e($t->trans('Fill in:', [], $d)) . ' ' . implode(', ', array_map($field, $missing))];
        } else {
            $steps[] = ['done', $t->trans('Collection address', [], $d), $e(implode(', ', array_filter([$settings['pickup_street1'], trim($settings['pickup_postcode'] . ' ' . $settings['pickup_city']), $settings['pickup_country']])))];
        }

        $carriers_link = '<a href="' . $e(\Context::getContext()->link->getAdminLink('AdminCarriers')) . '">' . $e($t->trans('Shipping → Carriers', [], $d)) . '</a>';
        if (!$connected || $missing) {
            $steps[] = ['later', $t->trans('Carriers', [], $d), $e($t->trans('Added by themselves once the two steps above are done.', [], $d))];
        } elseif (NetworkSync::running()) {
            $steps[] = ['todo', $t->trans('Carriers', [], $d), $e($t->trans('Adding your carriers…', [], $d))];
        } elseif (!$carriers['added']) {
            $steps[] = ['todo', $t->trans('Carriers', [], $d), $e(empty($sync['finished'])
                ? $t->trans('Not added yet: press Sync networks under Carriers.', [], $d)
                : $t->trans('None added: see the results under Carriers.', [], $d))];
        } elseif (!$carriers['on']) {
            // The link goes into the sentence where its words fall in each language.
            $steps[] = ['todo', $t->trans('Carriers', [], $d), str_replace('%carriers%', $carriers_link, $e($t->trans('%added% added, none switched on yet: set their prices and switch them on in %carriers%.', ['%added%' => $carriers['added']], $d)))];
        } else {
            $steps[] = ['done', $t->trans('Carriers', [], $d), str_replace('%carriers%', $carriers_link, $e($t->trans('%on% of %added% switched on, in %carriers%.', ['%on%' => $carriers['on'], '%added%' => $carriers['added']], $d)))];
        }

        $html = '<div class="panel" id="logillo-checklist"><h3><i class="icon-tasks"></i> ' . $e($t->trans('Setup', [], $d)) . '</h3><ol style="list-style:none;padding:0;margin:0">';
        foreach ($steps as $i => list($state, $title, $text)) {
            $mark = 'done' === $state ? '<span style="color:#2e7d32;font-weight:700">✓</span>' : ('todo' === $state ? '<span style="color:#c05621;font-weight:700">' . ($i + 1) . '</span>' : '<span style="opacity:.5">' . ($i + 1) . '</span>');
            $html .= '<li style="display:flex;gap:12px;padding:8px 0;' . ('later' === $state ? 'opacity:.6;' : '') . ($i ? 'border-top:1px solid #eee;' : '') . '">'
                . '<span style="width:22px;text-align:center">' . $mark . '</span>'
                . '<span><strong>' . $e($title) . '</strong><br>' . $text . '</span></li>';
        }
        $ready = $connected && !$missing && $carriers['on'];

        return $html . '</ol>' . ($ready ? '<p class="alert alert-success" style="margin:12px 0 0">' . $e($t->trans('Your checkout offers Logillo.', [], $d)) . '</p>' : '') . '</div>';
    }

    private function forms(array $settings)
    {
        $t = Logillo::translator();
        $d = 'Modules.Logilloshipping.Admin';
        $labels = Setup::labels();
        $required = static function (array $input) {
            $input['required'] = true;

            return $input;
        };
        $text = static function ($name, $desc = '', $suffix = '') use ($labels) {
            return array_filter(['type' => 'text', 'name' => $name, 'label' => $labels[$name], 'desc' => $desc, 'suffix' => $suffix, 'class' => 'fixed-width-xxl']);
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
        $select = static function ($name, array $options, $desc = '') use ($labels) {
            $query = [];
            foreach ($options as $id => $option) {
                $query[] = ['id' => (string) $id, 'name' => $option];
            }

            return ['type' => 'select', 'name' => $name, 'label' => $labels[$name], 'desc' => $desc, 'options' => ['query' => $query, 'id' => 'id', 'name' => 'name']];
        };
        $save = ['title' => $t->trans('Save', [], 'Admin.Actions'), 'name' => self::SUBMIT];
        $regions = [];
        foreach (Regions::all(Settings::dev()) as $key => $region) {
            $regions[$key] = self::regionName($key, $region['name']);
        }
        $connected = Setup::connected($settings);
        $status = $connected
            ? $t->trans('Connected to %company%.', ['%company%' => $settings['party_name']], $d)
            : $t->trans('Not connected yet: paste the key and save.', [], $d);

        $forms = [
            ['form' => [
                'legend' => ['title' => $t->trans('Connection', [], $d), 'icon' => 'icon-link'],
                'description' => $t->trans('Create an integration under My Company → Integrations in the Logillo portal, give it the role Logistician and an API key, and paste the key here.', [], $d),
                'input' => [
                    // The key is never shown again: a saved key stays until another is pasted.
                    '' === trim($settings['api_key'])
                        ? $required(['type' => 'password', 'name' => 'api_key', 'label' => $labels['api_key'], 'class' => 'fixed-width-xxl'])
                        : ['type' => 'password', 'name' => 'api_key', 'label' => $labels['api_key'], 'class' => 'fixed-width-xxl', 'desc' => $t->trans('A key ending in %end% is saved. Paste another key only to replace it.', ['%end%' => substr(trim($settings['api_key']), -4)], $d)],
                    $select('region', $regions, $t->trans('The Logillo region your company is in. Logillo tells you which.', [], $d)),
                    ['type' => 'html', 'name' => 'logillo_test', 'label' => '', 'html_content' => '<button type="button" class="btn btn-default" id="logillo-test">' . htmlspecialchars($t->trans('Test connection', [], $d)) . '</button> <span id="logillo-test-result" style="margin-left:8px">' . htmlspecialchars($status) . '</span>'],
                ],
                'submit' => $save,
            ]],
        ];
        if (!$connected) {
            return $forms;
        }

        $cron = \Context::getContext()->link->getModuleLink($this->module->name, 'ajax', ['action' => 'cron', 'token' => Tracking::cronToken()], true);
        $update = Updater::state();
        $version = $t->trans('Installed: %version%.', ['%version%' => $this->module->version], $d);
        if (!empty($update['latest']) && version_compare($update['latest'], $this->module->version, '>')) {
            $version .= ' ' . $t->trans('Newest: %version%.', ['%version%' => $update['latest']], $d);
        }

        $forms[] = ['form' => [
            'legend' => ['title' => $t->trans('Collection', [], $d), 'icon' => 'icon-home'],
            'description' => $t->trans('Where and when carriers collect your parcels. Logillo needs every field marked * to price and book; the fields start from your shop’s own address and contact.', [], $d),
            'input' => [
                $required($text('pickup_company')),
                $required($text('pickup_contact_name')),
                $required($text('pickup_phone', $t->trans('Carriers call this number on collection.', [], $d))),
                $text('pickup_email'),
                $required($select('pickup_country', ['' => '—'] + SettingsCheck::countries())),
                $required($text('pickup_street1')),
                $text('pickup_street2'),
                $required($text('pickup_postcode')),
                $required($text('pickup_city')),
                $text('handling_days', $t->trans('Working days between the order and its collection.', [], $d)),
                $text('cutoff_time', $t->trans('Orders after this time (HH:MM) are collected on the next working day.', [], $d)),
                $switch('register_pickup', $t->trans('Order the courier with the booking', [], $d), $t->trans('For services the courier collects on request. Leave it off when you hand parcels in yourself or have a regular pickup.', [], $d)),
                $text('pickup_from', $t->trans('HH:MM', [], $d)),
                $text('pickup_to', $t->trans('HH:MM', [], $d)),
            ],
            'submit' => $save,
        ]];
        $forms[] = ['form' => [
            'legend' => ['title' => $t->trans('Carriers', [], $d), 'icon' => 'icon-refresh'],
            'description' => $t->trans('Sync networks adds the courier and a carrier for each parcel terminal network your Logillo contract delivers to, switched off, for you to review in Shipping → Carriers. Carriers you have are never changed.', [], $d) . ' ' . $t->trans("The courier is offered at Logillo's live price or at your own (Courier prices, below); a parcel terminal carrier always at the price you set in Shipping → Carriers, never at Logillo's.", [], $d),
            'input' => [
                $text('terminal_default_price', $t->trans('The price of a parcel terminal carrier the sync adds, until you change it in Shipping → Carriers.', [], $d)),
                ['type' => 'html', 'name' => 'logillo_sync', 'label' => '', 'html_content' => $this->syncBlock()],
            ],
            'submit' => $save,
        ]];
        $forms[] = ['form' => [
            'legend' => ['title' => $t->trans('Courier prices', [], $d), 'icon' => 'icon-truck'],
            'input' => [
                $select('courier_price', [
                    'live' => $t->trans("Logillo's live price, with your markup", [], $d),
                    'own' => $t->trans("The carrier's own price in PrestaShop", [], $d),
                ], $t->trans('At its own price, booking takes the cheapest courier service of the carrier’s speed.', [], $d)),
                $select('courier_offer', [
                    'tiers' => $t->trans('One carrier per speed (economy, standard, express)', [], $d),
                    'cheapest' => $t->trans('One carrier, the cheapest service', [], $d),
                ], $t->trans('Sync networks adds the carriers the choice needs.', [], $d)),
                $text('markup_percent', $t->trans("Added to Logillo's price, which excludes VAT.", [], $d), '%'),
                $text('markup_fixed'),
                $select('round_to', ['0' => $t->trans('No rounding', [], $d), '0.1' => '0.10', '0.5' => '0.50', '1' => '1.00']),
                $text('quote_timeout', $t->trans('How long checkout waits for the carriers. Most answer within 10 seconds.', [], $d), $t->trans('seconds', [], $d)),
            ],
            'submit' => $save,
        ]];
        $forms[] = ['form' => [
            'legend' => ['title' => $t->trans('Parcels', [], $d), 'icon' => 'icon-archive'],
            'description' => $t->trans('An order ships as one box, grown to fit its largest product, split into more boxes when it is heavier than the limit. Give your products weights and sizes for the best prices.', [], $d),
            'input' => [
                $text('box_length', '', 'cm'),
                $text('box_width', '', 'cm'),
                $text('box_height', '', 'cm'),
                $text('packaging_weight', '', 'kg'),
                $text('default_weight', '', 'kg'),
                $text('max_parcel_weight', '', 'kg'),
            ],
            'submit' => $save,
        ]];
        $forms[] = ['form' => [
            'legend' => ['title' => $t->trans('Orders and updates', [], $d), 'icon' => 'icon-cogs'],
            'input' => [
                $switch('mark_shipped', $t->trans('Mark the order shipped when the carrier has the parcel', [], $d)),
                $switch('mark_delivered', $t->trans('Mark the order delivered when the carrier delivers it', [], $d)),
                $switch('auto_update', $t->trans('Install new versions automatically', [], $d), $version . ' <button type="button" class="btn btn-default btn-sm" id="logillo-update">' . htmlspecialchars($t->trans('Update now', [], $d)) . '</button> <span id="logillo-update-result"></span>'),
                $switch('debug', $t->trans('Log price searches and bookings', [], $d), $t->trans('In Advanced Parameters → Logs. Errors are always logged.', [], $d)),
                ['type' => 'html', 'name' => 'logillo_cron', 'label' => $t->trans('Cron address', [], $d), 'html_content' => '<p class="help-block">' . htmlspecialchars($t->trans('Bookings’ statuses update hourly while the back office is in use. To update them without it, have your hosting call this address hourly:', [], $d)) . '</p><code style="word-break:break-all">' . htmlspecialchars($cron) . '</code>'],
            ],
            'submit' => $save,
        ]];

        return $forms;
    }

    /** The fields a set of forms shows. */
    private static function fieldNames(array $forms)
    {
        $names = [];
        foreach ($forms as $form) {
            foreach ($form['form']['input'] as $input) {
                if ('html' !== $input['type']) {
                    $names[$input['name']] = $input['type'];
                }
            }
        }

        return $names;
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
        $ready = Setup::ready();
        $status = $ready ? $payload['status'] : $t->trans('Sync networks opens once the collection address is complete.', [], $d);

        return '<button type="button" class="btn btn-default" id="logillo-sync"' . ($ready ? '' : ' disabled') . '>'
            . htmlspecialchars($t->trans('Sync networks', [], $d)) . '</button>'
            . ' <span id="logillo-sync-status" style="margin-left:8px">' . htmlspecialchars($status) . '</span>'
            . '<table class="table" id="logillo-sync-rows" style="margin-top:12px' . ($rows ? '' : ';display:none') . '"><thead><tr><th>'
            . htmlspecialchars($t->trans('Carrier', [], $d)) . '</th><th>' . htmlspecialchars($t->trans('Result', [], $d)) . '</th></tr></thead><tbody>' . $rows . '</tbody></table>';
    }

    /**
     * Saves what the page showed: values that pass their checks are saved,
     * the rest are shown again with why. A new key is checked with Logillo at
     * once. The first sync starts when the key and the address are both in,
     * and again when the courier's offer changes.
     */
    private function save()
    {
        $t = Logillo::translator();
        $d = 'Modules.Logilloshipping.Admin';
        $before = Settings::get();
        $was_ready = Setup::ready();
        $posted = [];
        $switches = [];
        foreach (self::fieldNames($this->forms($before)) as $name => $type) {
            if ('switch' === $type) {
                $switches[$name] = \Tools::getValue($name) ? 'yes' : 'no';
            } else {
                $posted[$name] = (string) \Tools::getValue($name, '');
            }
        }
        if (isset($posted['api_key']) && '' === trim($posted['api_key']) && '' !== trim($before['api_key'])) {
            // The key field is left empty to keep the saved key.
            unset($posted['api_key']);
        }
        list($values, $this->errors) = SettingsCheck::run($posted);
        foreach (array_keys($this->errors) as $name) {
            $this->typed[$name] = $posted[$name];
        }
        Settings::update($values + $switches);

        $after = Settings::get();
        $notice = '';
        if ($before['api_key'] !== $after['api_key'] || $before['region'] !== $after['region'] || !Setup::connected($before)) {
            $notice = $this->connect();
            $after = Settings::get();
        }
        $first_ready = Setup::ready() && (!$was_ready || $before['party_id'] !== $after['party_id']);
        if (Setup::ready() && ($first_ready || $before['courier_offer'] !== $after['courier_offer'])) {
            NetworkSync::start();
        }

        if ($this->errors) {
            $labels = Setup::labels();
            $lines = [];
            foreach ($this->errors as $name => $message) {
                $lines[] = (isset($labels[$name]) ? $labels[$name] : $name) . ': ' . $message;
            }

            return $notice . $this->module->displayError(array_merge([$t->trans('These were not saved; see the fields marked below:', [], $d)], $lines));
        }

        return $notice ?: $this->module->displayConfirmation($t->trans('Settings saved.', [], $d));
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

            return $this->module->displayError(ErrorText::of($e));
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

            return ['ok' => false, 'message' => ErrorText::of($e)];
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
