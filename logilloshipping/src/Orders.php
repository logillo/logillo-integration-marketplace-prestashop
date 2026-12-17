<?php
namespace Logillo\PrestaShop;

use Logillo\Marketplace\ApiError;
use Logillo\Marketplace\BookingRequest;
use Logillo\Marketplace\PriceRequest;
use Logillo\Marketplace\Quote;
use Logillo\Marketplace\RateBook;
use Logillo\Marketplace\TerminalCheck;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * An order's Logillo delivery: what the customer chose at checkout, kept
 * when the order is made, and its booking — the quote chosen while it still
 * holds for a collection date to come, else the same service priced again
 * for the next collection date.
 */
final class Orders
{
    public static function row($id_order)
    {
        $row = \Db::getInstance()->getRow('SELECT * FROM `' . _DB_PREFIX_ . 'logillo_order` WHERE `id_order` = ' . (int) $id_order, false);
        if (!$row) {
            return null;
        }
        $row['chosen'] = json_decode((string) $row['chosen'], true) ?: [];

        return $row;
    }

    /** Keeps, on a new order shipping by a Logillo carrier, what checkout found for it. */
    public static function keepChoice(array $params)
    {
        $order = isset($params['order']) ? $params['order'] : null;
        if (!$order instanceof \Order) {
            return;
        }
        $record = Carriers::record((int) $order->id_carrier);
        if (!$record) {
            return;
        }
        $data = CartData::get((int) $order->id_cart, $record['id_reference']);
        $chosen = isset($data['quote']) && is_array($data['quote']) ? $data['quote'] : ['tier' => $record['tier']];
        if (Carriers::TERMINAL === $record['kind'] && isset($data['check']) && TerminalCheck::AVAILABLE === $data['check']['status']) {
            $chosen = TerminalCheck::chosen($data['check']);
        }
        $now = date('Y-m-d H:i:s');
        \Db::getInstance()->insert('logillo_order', [
            'id_order' => (int) $order->id,
            'id_reference' => (int) $record['id_reference'],
            'kind' => pSQL($record['kind']),
            'network' => pSQL($record['network']),
            'point_id' => pSQL(isset($data['point']) ? $data['point'] : ''),
            'place_id' => pSQL(isset($data['place']) ? $data['place'] : ''),
            'point_text' => pSQL(isset($data['point_text']) ? $data['point_text'] : ''),
            'chosen' => pSQL(json_encode($chosen)),
            'date_add' => $now,
            'date_upd' => $now,
        ], false, false, \Db::REPLACE);
    }

    public static function update($id_order, array $fields)
    {
        $fields['date_upd'] = date('Y-m-d H:i:s');
        foreach ($fields as $key => $value) {
            $fields[$key] = is_int($value) ? $value : pSQL((string) $value);
        }
        \Db::getInstance()->update('logillo_order', $fields, '`id_order` = ' . (int) $id_order);
    }

    /**
     * Logillo's refusals of the price booked rather than of the order: the
     * service was switched off, or the carrier replaced, refused or let run
     * out the offer. Another price for the order can be booked.
     */
    const PRICE_REFUSED = ['SERVICE_NOT_ACTIVE', 'QUOTE_SUPERSEDED', 'QUOTE_REFUSED', 'QUOTE_EXPIRED'];

    /**
     * Books the order with Logillo. An order a Logillo carrier did not take
     * at checkout is priced now and takes the cheapest service. Booking twice
     * returns the first booking.
     *
     * @throws ApiError|\RuntimeException When the order cannot be booked.
     */
    public static function book(\Order $order)
    {
        $t = Logillo::translator();
        $row = self::row((int) $order->id);
        if ($row && '' !== $row['booking_id']) {
            return $row;
        }
        if (!$row) {
            self::adopt($order);
            $row = self::row((int) $order->id);
        }
        if ($todo = Setup::todo()) {
            throw new \RuntimeException($t->trans('Finish setting up Logillo Shipping first: %todo%', ['%todo%' => implode(' ', $todo)], 'Modules.Logilloshipping.Admin'));
        }
        $settings = Settings::get();
        $quote = self::quoteToBook($order, $row, $settings);
        $address = new \Address((int) $order->id_address_delivery);
        $customer = new \Customer((int) $order->id_customer);
        $party = [
                // The order's own reference is random: a retry returns its booking.
                'idempotency_key' => 'ps-' . \Tools::getShopDomain() . '-' . $order->id . '-' . $order->reference,
                'reference' => (string) $order->reference,
                'company' => (string) $address->company,
                'person' => trim($address->firstname . ' ' . $address->lastname),
                'phone' => '' !== trim((string) $address->phone_mobile) ? (string) $address->phone_mobile : (string) $address->phone,
                'email' => (string) $customer->email,
                'terminal' => Carriers::TERMINAL === $row['kind'],
        ];
        $send = static function (array $quote) use ($order, $party, $settings) {
            Logillo::log(sprintf('Booking order %s on quote %s.', $order->reference, $quote['id']));

            return Logillo::api()->book(BookingRequest::build($quote, $party, $settings, Logillo::timezone()));
        };
        try {
            $answer = $send($quote);
        } catch (ApiError $e) {
            if (!in_array($e->error_code, self::PRICE_REFUSED, true)) {
                self::failed($order, $e);
            }
            // Logillo refused the price itself: the order is priced again and
            // booked once more.
            Logillo::log(sprintf('Booking order %s: %s; pricing it again.', $order->reference, $e->describe()));
            $quote = self::quoteToBook($order, $row, $settings, true);
            try {
                $answer = $send($quote);
            } catch (ApiError $again) {
                self::failed($order, $again);
            }
        }
        $booked = BookingRequest::outcome($answer);
        if (!$booked) {
            throw new \RuntimeException($t->trans('Logillo answered without a booking.', [], 'Modules.Logilloshipping.Admin'));
        }
        self::update((int) $order->id, [
            'booking_id' => $booked['booking_id'],
            'shipment_id' => $booked['shipment_id'],
            'booking_number' => $booked['booking_number'],
            'carrier_reference' => $booked['carrier_reference'],
            'tracking_url' => $booked['tracking_url'],
            'status' => $booked['status'],
            'label_available' => $booked['label_available'] ? 1 : 0,
            'pickup_warning' => $booked['pickup_warning'],
            'pickup_date' => $quote['pickup_date'],
            'booked_quote' => $quote['id'],
            'booked_price' => json_encode(['sellPrice' => (int) $quote['sell_price'], 'currency' => $quote['currency']]),
            'tracking_due' => Tracking::nextCheck($booked['status']),
        ]);
        Tracking::keepCarrierNumber($order, $booked['carrier_reference']);

        $note = $t->trans('Booked with Logillo: %number%, collection on %date%.', ['%number%' => $booked['booking_number'], '%date%' => $quote['pickup_date']], 'Modules.Logilloshipping.Admin');
        if ('' !== $booked['carrier_reference']) {
            $note .= ' ' . $t->trans('Carrier number %number%.', ['%number%' => $booked['carrier_reference']], 'Modules.Logilloshipping.Admin');
        }
        if ('' !== $booked['pickup_warning']) {
            $note .= ' ' . $t->trans('Courier pickup not ordered: %reason%', ['%reason%' => $booked['pickup_warning']], 'Modules.Logilloshipping.Admin');
        }
        self::note($order, $note);

        return self::row((int) $order->id);
    }

    /** Notes and logs a refused booking, and throws it on. */
    private static function failed(\Order $order, ApiError $e)
    {
        self::note($order, Logillo::translator()->trans('Logillo booking failed: %reason%', ['%reason%' => ErrorText::of($e, true)], 'Modules.Logilloshipping.Admin'));
        Logillo::log(sprintf('Booking order %s failed: %s', $order->reference, $e->describe()), 'error');
        throw $e;
    }

    /**
     * A dated line added to the order's own note, which the order page shows
     * (a private order message it does not). One statement appends it, so a
     * line written at the same time is kept, and the shop's own text is left
     * as it is: only the line is cleaned.
     */
    public static function note(\Order $order, $text)
    {
        $db = \Db::getInstance();
        $line = pSQL(date('Y-m-d H:i') . ' ' . strip_tags((string) $text), true);
        $db->execute('UPDATE `' . _DB_PREFIX_ . 'orders` SET `note` = IF(TRIM(COALESCE(`note`, \'\')) = \'\', \'' . $line . '\', CONCAT(`note`, \'\\n\', \'' . $line . '\')) WHERE `id_order` = ' . (int) $order->id);
        $order->note = (string) $db->getValue('SELECT `note` FROM `' . _DB_PREFIX_ . 'orders` WHERE `id_order` = ' . (int) $order->id, false);
    }

    /** An order another carrier took at checkout: booked with the courier, priced at booking. */
    private static function adopt(\Order $order)
    {
        $now = date('Y-m-d H:i:s');
        \Db::getInstance()->insert('logillo_order', [
            'id_order' => (int) $order->id,
            'id_reference' => 0,
            'kind' => Carriers::COURIER,
            'chosen' => pSQL(json_encode([])),
            'date_add' => $now,
            'date_upd' => $now,
        ], false, false, \Db::REPLACE);
    }

    /**
     * The checkout quote while it holds, its collection date is still to come
     * and no other order booked it; otherwise the order priced again for the
     * next collection date. An order to a parcel terminal is priced to that
     * terminal and books a quote for it. $again prices the order again
     * whatever its checkout quote.
     */
    private static function quoteToBook(\Order $order, array $row, array $settings, $again = false)
    {
        $t = Logillo::translator();
        $chosen = $row['chosen'];
        $terminal = Carriers::TERMINAL === $row['kind'];
        if ($terminal && ('' === $row['point_id'] || '' === $row['place_id'])) {
            throw new \RuntimeException($t->trans('The order names no parcel terminal.', [], 'Modules.Logilloshipping.Admin'));
        }
        $earliest = Logillo::collectionDate($settings)->format('Y-m-d');
        if (!$again && isset($chosen['quote_id']) && Quote::still_bookable($chosen, $earliest, time()) && !self::bookedByAnother($chosen['quote_id'], (int) $order->id)) {
            return ['id' => $chosen['quote_id']] + $chosen;
        }

        $address = new \Address((int) $order->id_address_delivery);
        $to = [
            'country' => strtoupper((string) \Country::getIsoById((int) $address->id_country)),
            'postcode' => (string) $address->postcode,
            'city' => (string) $address->city,
            'address_1' => (string) $address->address1,
            'address_2' => (string) $address->address2,
            'company' => (string) $address->company,
        ];
        $request = PriceRequest::build($to, Pricing::lines($order->getProducts()), $settings, Logillo::collectionDate($settings), $terminal ? $row['place_id'] : '');
        if (!$request) {
            throw new \RuntimeException($t->trans('The order has no delivery address with a country and postcode, or nothing in it ships.', [], 'Modules.Logilloshipping.Admin'));
        }
        $result = Logillo::search()->run($request, 60, false);
        $quotes = $result ? $result['quotes'] : [];
        if ($terminal) {
            $quotes = TerminalCheck::quotes_for($quotes, $row['point_id']);
        }
        $currency = new \Currency((int) $order->id_currency);
        $quote = $result ? RateBook::replacement($quotes, isset($chosen['service_id']) ? $chosen['service_id'] : '', isset($chosen['tier']) ? $chosen['tier'] : '', $currency->iso_code) : null;
        if (!$quote && $terminal) {
            throw new \RuntimeException($t->trans('Logillo has no service delivering this order to its parcel terminal. Book it in the Logillo portal, or ask the customer for another terminal.', [], 'Modules.Logilloshipping.Admin'));
        }
        if (!$quote) {
            throw new \RuntimeException($t->trans("No carrier priced this order's parcel. Check the products' weights and sizes and the delivery address.", [], 'Modules.Logilloshipping.Admin'));
        }
        self::note($order, $t->trans('Logillo priced the order again for collection on %date%: %price%.', [
            '%date%' => $result['pickupDate'],
            '%price%' => \Tools::getContextLocale(\Context::getContext())->formatPrice((int) $quote['sellPrice'] / 100, (string) $quote['currency']),
        ], 'Modules.Logilloshipping.Admin'));
        $kept = Quote::chosen($quote, $result['pricingId'], $result['pickupDate']);

        return ['id' => $kept['quote_id']] + $kept;
    }

    private static function bookedByAnother($quote_id, $id_order)
    {
        return (bool) \Db::getInstance()->getValue(
            'SELECT `id_order` FROM `' . _DB_PREFIX_ . 'logillo_order` WHERE `booked_quote` = \'' . pSQL($quote_id) . '\' AND `id_order` != ' . (int) $id_order,
            false
        );
    }
}
