<?php
namespace Logillo\PrestaShop;

use Logillo\Marketplace\ApiError;
use Logillo\Marketplace\Statuses;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Follows booked orders: each open booking's Logillo status hourly, the
 * carrier's number in PrestaShop's own tracking field, the order moved to
 * Shipped and Delivered as the shop chooses, and the carrier's tracking link
 * in the customer's emails.
 */
final class Tracking
{
    const LAST_RUN = 'LOGILLO_TRACKING_RUN';

    /** When an open booking is checked next: an hour on; never once its status is final. */
    public static function nextCheck($status)
    {
        return Statuses::is_final($status) ? 0 : time() + 3600;
    }

    /** The token of the cron address, from the shop's own secret. */
    public static function cronToken()
    {
        return substr(hash('sha256', 'logillo-cron' . _COOKIE_KEY_), 0, 32);
    }

    /** Whether an hourly run is due. */
    public static function due()
    {
        return (int) \Configuration::getGlobalValue(self::LAST_RUN) < time() - 3600;
    }

    /**
     * Brings up to 50 open bookings up to date, the longest waiting first.
     * Each check, failed or not, sets the order's next one an hour on.
     */
    public static function sync()
    {
        \Configuration::updateGlobalValue(self::LAST_RUN, time());
        DbStore::prune();
        $ids = \Db::getInstance()->executeS(
            'SELECT `id_order` FROM `' . _DB_PREFIX_ . 'logillo_order` WHERE `booking_id` != \'\' AND `tracking_due` > 0 AND `tracking_due` <= ' . time() . ' ORDER BY `tracking_due` ASC LIMIT 50',
            true,
            false
        ) ?: [];
        $done = 0;
        foreach ($ids as $id) {
            $order = new \Order((int) $id['id_order']);
            try {
                self::refresh($order);
                ++$done;
            } catch (ApiError $e) {
                Logillo::log(sprintf('Status of order %s: %s', $order->reference, $e->describe()), 'error');
                Orders::update((int) $order->id, ['tracking_due' => time() + 3600]);
            }
        }

        return $done;
    }

    /**
     * Reads the booking's newest status into the order.
     *
     * @throws ApiError When Logillo cannot be read.
     */
    public static function refresh(\Order $order)
    {
        $row = Orders::row((int) $order->id);
        if (!$row || '' === $row['booking_id']) {
            return '';
        }
        $entry = Statuses::read(Logillo::api()->latest_status($row['booking_id']));
        $status = $entry['status'];
        if ('' === $status) {
            return '';
        }
        $changes = ['status' => $status, 'tracking_due' => self::nextCheck($status)];
        if ('' !== $entry['tracking_url'] && '' === $row['tracking_url']) {
            $changes['tracking_url'] = $entry['tracking_url'];
        }
        if ('' !== $entry['carrier_reference'] && '' === $row['carrier_reference']) {
            $changes['carrier_reference'] = $entry['carrier_reference'];
            self::keepCarrierNumber($order, $entry['carrier_reference']);
        }
        Orders::update((int) $order->id, $changes);

        if ($status !== $row['status']) {
            $note = Logillo::translator()->trans('Logillo: %status%.', ['%status%' => self::label($status)], 'Modules.Logilloshipping.Admin');
            if ('' !== $entry['reason']) {
                $note .= ' ' . $entry['reason'];
            }
            Orders::note($order, $note);
            self::moveOrder($order, $status);
        }

        return $status;
    }

    /** The order's state as the shop chose: Shipped once the carrier has the parcel, Delivered when it is delivered. */
    private static function moveOrder(\Order $order, $status)
    {
        $settings = Settings::get();
        $target = 0;
        if ('delivered' === $status && 'yes' === $settings['mark_delivered']) {
            $target = (int) \Configuration::get('PS_OS_DELIVERED');
        } elseif (in_array($status, ['picked_up', 'in_transit', 'out_for_delivery', 'ready_for_pickup'], true) && 'yes' === $settings['mark_shipped']) {
            $target = (int) \Configuration::get('PS_OS_SHIPPING');
        }
        if (!$target || (int) $order->getCurrentState() === $target || ($target === (int) \Configuration::get('PS_OS_SHIPPING') && $order->hasBeenDelivered())) {
            return;
        }
        // A cron or background request may have no currency; the state change invoices in the order's.
        $context = \Context::getContext();
        if (!$context->currency) {
            $context->currency = new \Currency((int) $order->id_currency);
        }
        $history = new \OrderHistory();
        $history->id_order = (int) $order->id;
        $history->changeIdOrderState($target, $order, true);
        $history->addWithemail(true);
    }

    /** The carrier's number in the order's own tracking field, which PrestaShop shows the customer. */
    public static function keepCarrierNumber(\Order $order, $number)
    {
        if ('' === (string) $number) {
            return;
        }
        $id = (int) $order->getIdOrderCarrier();
        if ($id) {
            $carrier = new \OrderCarrier($id);
            $carrier->tracking_number = \Tools::substr((string) $number, 0, 64);
            $carrier->update();
        }
    }

    /**
     * The customer's emails name the terminal with the carrier, and the
     * shipped email's tracking link is the carrier's own.
     */
    public static function alterMail(array $params)
    {
        if (!isset($params['template_vars']) || !is_array($params['template_vars']) || empty($params['template_vars']['{order_name}'])) {
            return;
        }
        $id_order = (int) \Db::getInstance()->getValue('SELECT `id_order` FROM `' . _DB_PREFIX_ . 'orders` WHERE `reference` = \'' . pSQL($params['template_vars']['{order_name}']) . '\' ORDER BY `id_order` DESC', false);
        $row = $id_order ? Orders::row($id_order) : null;
        if (!$row) {
            return;
        }
        if ('' !== $row['point_text'] && isset($params['template_vars']['{carrier}'])) {
            $params['template_vars']['{carrier}'] .= ' — ' . $row['point_text'];
        }
        if ('' !== $row['tracking_url'] && isset($params['template']) && in_array($params['template'], ['shipped', 'in_transit'], true)) {
            $params['template_vars']['{followup}'] = $row['tracking_url'];
        }
    }

    public static function label($status)
    {
        $t = Logillo::translator();
        $labels = [
            'pending' => $t->trans('Waiting for the carrier', [], 'Modules.Logilloshipping.Admin'),
            'submitted' => $t->trans('Sent to the carrier', [], 'Modules.Logilloshipping.Admin'),
            'confirmed' => $t->trans('Confirmed by the carrier', [], 'Modules.Logilloshipping.Admin'),
            'pickup_scheduled' => $t->trans('Pickup scheduled', [], 'Modules.Logilloshipping.Admin'),
            'picked_up' => $t->trans('Picked up', [], 'Modules.Logilloshipping.Admin'),
            'in_transit' => $t->trans('In transit', [], 'Modules.Logilloshipping.Admin'),
            'out_for_delivery' => $t->trans('Out for delivery', [], 'Modules.Logilloshipping.Admin'),
            'ready_for_pickup' => $t->trans('Ready for pickup', [], 'Modules.Logilloshipping.Admin'),
            'delivered' => $t->trans('Delivered', [], 'Modules.Logilloshipping.Admin'),
            'returned' => $t->trans('Returned', [], 'Modules.Logilloshipping.Admin'),
            'cancelled' => $t->trans('Cancelled', [], 'Modules.Logilloshipping.Admin'),
            'failed' => $t->trans('Refused by the carrier', [], 'Modules.Logilloshipping.Admin'),
        ];

        return isset($labels[$status]) ? $labels[$status] : (string) $status;
    }
}
