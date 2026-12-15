<?php
namespace Logillo\PrestaShop;

use Logillo\Marketplace\ContractCheck;
use Logillo\Marketplace\PriceRequest;
use Logillo\Marketplace\SyncPlan;
use Logillo\Marketplace\TerminalCheck;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * "Sync networks": adds the carriers the shop's Logillo contract offers and
 * the shop has none for — the courier (one carrier, or one per speed), then
 * a carrier per parcel terminal network the contract delivers to in a
 * country the shop sells to. Each is added switched off, in the zones of its
 * countries, at the default parcel terminal price, for the shop to review.
 * A carrier the shop has is never changed.
 *
 * It runs one check per request, driven by the settings page, so no request
 * runs long and no cron is needed. It runs by itself once after a key of
 * another company is saved, then when the shop asks.
 */
final class NetworkSync
{
    const STATE = 'LOGILLO_NETWORK_SYNC';

    public static function state()
    {
        $state = json_decode((string) \Configuration::getGlobalValue(self::STATE), true);

        return is_array($state) ? $state : [];
    }

    private static function save(array $state)
    {
        \Configuration::updateGlobalValue(self::STATE, json_encode($state));
    }

    public static function running()
    {
        $state = self::state();

        return !empty($state['tasks']) && null !== SyncPlan::next($state['tasks']);
    }

    /**
     * Plans a sync of the shop as it is now. Without a full collection
     * address every check would be refused, so the sync waits for one.
     */
    public static function start()
    {
        $settings = Settings::get();
        $blank = PriceRequest::missing_pickup($settings);
        if ($blank) {
            self::save(['started' => time(), 'finished' => 0, 'blank' => $blank, 'tasks' => []]);

            return;
        }
        $countries = Carriers::shopCountries();
        $networks = [];
        foreach ($countries as $country) {
            $networks[$country] = Logillo::lists()->networks($country);
        }
        $have = Carriers::all();
        $keys = [];
        $tiers = [];
        foreach ($have as $record) {
            if (Carriers::TERMINAL === $record['kind']) {
                $keys[] = $record['network'];
            } else {
                $tiers[] = $record['tier'];
            }
        }
        $missing = array_values(array_diff(Carriers::courierTiers($settings), $tiers));
        $zone = [
            'id' => 0,
            'name' => (string) \Configuration::get('PS_SHOP_NAME'),
            'countries' => $countries,
            'keys' => $keys,
            'courier' => !$missing,
        ];
        self::save([
            'started' => time(),
            'finished' => 0,
            'missing_tiers' => $missing,
            'tasks' => SyncPlan::tasks([$zone], $networks),
        ]);
    }

    /** Runs the next task: adds the courier carriers, or checks one country of a network. */
    public static function step()
    {
        $state = self::state();
        if (empty($state['tasks'])) {
            return self::payload();
        }
        $index = SyncPlan::next($state['tasks']);
        if (null === $index) {
            return self::payload();
        }
        $task = $state['tasks'][$index];
        if ('courier' === $task['kind']) {
            $made = [];
            foreach ((array) $state['missing_tiers'] as $tier) {
                $made[] = Carriers::create(Carriers::COURIER, $tier, '', Carriers::name(Carriers::COURIER, $tier, ''), 0, $task['countries']);
            }
            $task['outcome'] = in_array(0, $made, true) || !$made ? 'not_added' : 'created';
            $task['made'] = array_map(static function ($tier) {
                return Carriers::name(Carriers::COURIER, $tier, '');
            }, (array) $state['missing_tiers']);
        } elseif ('deliver' === $task['outcome']) {
            $task = self::create($task);
        } else {
            list($found, $reason) = self::check($task['countries'][$task['next']], $task['key']);
            $task = SyncPlan::advance($task, $found, $reason);
            if ('deliver' === $task['outcome']) {
                $task = self::create($task);
            }
        }
        $state['tasks'][$index] = $task;
        if (null === SyncPlan::next($state['tasks'])) {
            $state['finished'] = time();
        }
        self::save($state);

        return self::payload();
    }

    /**
     * Whether the shop's contract delivers to a network in a country: one
     * parcel of the shop's default box priced to the network's first
     * terminal there, always asking Logillo. Returns the finding
     * (SyncPlan::AVAILABLE, UNAVAILABLE, REFUSED or NO_ANSWER) and, for a
     * refusal, Logillo's reason.
     */
    public static function check($country, $key)
    {
        $points = Logillo::lists()->points($country, $key);
        if (!$points) {
            return [SyncPlan::UNAVAILABLE, ''];
        }
        $settings = Settings::get();
        $request = PriceRequest::default_parcel($settings, Logillo::collectionDate($settings), (string) $points[0]['placeId']);
        if (!$request) {
            return [SyncPlan::UNAVAILABLE, ''];
        }
        $currency = \Currency::getDefaultCurrency();
        $check = TerminalCheck::run(Logillo::search(), $request, (string) $points[0]['id'], $currency ? $currency->iso_code : 'EUR', max(3, (int) $settings['quote_timeout']), false);

        return [TerminalCheck::finding($check), TerminalCheck::reason($check)];
    }

    private static function create(array $task)
    {
        $settings = Settings::get();
        $id = Carriers::create(Carriers::TERMINAL, '', $task['key'], Carriers::name(Carriers::TERMINAL, '', $task['network']), (float) $settings['terminal_default_price'], $task['countries']);
        if (!$id) {
            $task['outcome'] = 'not_added';

            return $task;
        }
        $carrier = new \Carrier($id);
        $records = [];
        foreach ($task['seen'] as $country => $found) {
            $check = in_array($found, [SyncPlan::NO_ANSWER, SyncPlan::REFUSED], true) ? ['status' => TerminalCheck::PENDING, 'error' => true] : ['status' => $found];
            $records[$country] = ContractCheck::after(null, $check, time());
        }
        Carriers::keepContract((int) $carrier->id_reference, $records);
        $task['outcome'] = 'created';
        $task['instance_id'] = $id;

        return $task;
    }

    /** What the settings page shows: whether it runs, how far, and each task's result. */
    public static function payload()
    {
        $state = self::state();
        $tasks = isset($state['tasks']) ? $state['tasks'] : [];
        $t = Logillo::translator();
        list($done, $all) = $tasks ? SyncPlan::progress($tasks) : [0, 0];
        $rows = [];
        foreach ($tasks as $task) {
            if (null === $task['outcome'] || 'deliver' === $task['outcome']) {
                continue;
            }
            $rows[] = ['option' => self::optionName($task), 'result' => self::result($task)];
        }
        $running = $tasks && null !== SyncPlan::next($tasks);
        $next = $running ? $tasks[SyncPlan::next($tasks)] : null;

        return [
            'running' => $running,
            'done' => $done,
            'all' => $all,
            'status' => !empty($state['blank'])
                ? $t->trans('Fill in the collection address first — street, city, postcode and country code under Collection — and save; then sync.', [], 'Modules.Logilloshipping.Admin')
                : ($running
                ? ('courier' === $next['kind']
                    ? $t->trans('Adding the courier — %done% of %all%…', ['%done%' => $done + 1, '%all%' => $all], 'Modules.Logilloshipping.Admin')
                    : $t->trans('Checking %network% in %country% — %done% of %all%…', ['%network%' => $next['network'], '%country%' => $next['countries'][$next['next']], '%done%' => $done + 1, '%all%' => $all], 'Modules.Logilloshipping.Admin'))
                : (!empty($state['finished'])
                    ? $t->trans('Last synced %date%.', ['%date%' => \Tools::displayDate(date('Y-m-d H:i:s', (int) $state['finished']), true)], 'Modules.Logilloshipping.Admin')
                    : $t->trans('Not synced yet.', [], 'Modules.Logilloshipping.Admin'))),
            'rows' => $rows,
        ];
    }

    private static function optionName(array $task)
    {
        if ('courier' === $task['kind']) {
            return !empty($task['made']) ? implode('; ', $task['made']) : Carriers::name(Carriers::COURIER, '', '');
        }

        return Carriers::name(Carriers::TERMINAL, '', $task['network']);
    }

    private static function result(array $task)
    {
        $t = Logillo::translator();
        switch ($task['outcome']) {
            case 'created':
                return 'courier' === $task['kind']
                    ? $t->trans('Added, switched off — check its markup under Courier prices and switch it on in Shipping → Carriers.', [], 'Modules.Logilloshipping.Admin')
                    : $t->trans('Added, switched off — set its price and switch it on in Shipping → Carriers.', [], 'Modules.Logilloshipping.Admin');
            case 'exists':
                return 'courier' === $task['kind']
                    ? $t->trans('The shop has the courier already.', [], 'Modules.Logilloshipping.Admin')
                    : $t->trans('The shop has a carrier for it already.', [], 'Modules.Logilloshipping.Admin');
            case SyncPlan::UNAVAILABLE:
                return $t->trans('Your Logillo contract does not deliver to it. Ask Logillo to add it.', [], 'Modules.Logilloshipping.Admin');
            case SyncPlan::REFUSED:
                return $t->trans('Logillo refused the check: %reason%', ['%reason%' => isset($task['reason']) ? $task['reason'] : ''], 'Modules.Logilloshipping.Admin');
            case 'not_added':
                return $t->trans('PrestaShop did not add the carrier. Sync again; see Advanced Parameters → Logs if it fails again.', [], 'Modules.Logilloshipping.Admin');
        }

        return $t->trans('Logillo did not answer. Sync again later.', [], 'Modules.Logilloshipping.Admin');
    }
}
