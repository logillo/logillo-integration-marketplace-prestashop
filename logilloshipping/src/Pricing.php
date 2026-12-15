<?php
namespace Logillo\PrestaShop;

use Logillo\Marketplace\ApiError;
use Logillo\Marketplace\PriceRequest;
use Logillo\Marketplace\Quote;
use Logillo\Marketplace\RateBook;
use Logillo\Marketplace\Units;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * A Logillo carrier's price for a cart, as PrestaShop asks for it:
 * - the courier at Logillo's live price: the cheapest quote (of its speed,
 *   when the courier is one carrier per speed) with the shop's markup;
 * - the courier at the shop's own price, and a parcel terminal: the price
 *   PrestaShop worked out from the carrier's own ranges.
 * False hides the carrier: no quote for the address, or no terminal of the
 * network takes the parcels.
 */
final class Pricing
{
    /** @return float|false */
    public static function cost($cart, $id_carrier, $shipping_cost, array $products)
    {
        // Nothing at checkout until the shop is connected with a complete collection address.
        if (!$cart instanceof \Cart || !Setup::ready()) {
            return false;
        }
        $record = Carriers::record($id_carrier);
        if (!$record) {
            return false;
        }
        $settings = Settings::get();
        $to = self::destination($cart);
        $lines = self::lines($products);
        if (!$lines) {
            return false;
        }

        if (Carriers::TERMINAL === $record['kind']) {
            $parcels = PriceRequest::parcels($lines, $settings);
            if ('' === $to['country'] || !Logillo::lists()->fitting($to['country'], $record['network'], $parcels)) {
                return false;
            }
            CartData::merge($cart->id, $record['id_reference'], ['kind' => Carriers::TERMINAL, 'network' => $record['network'], 'country' => $to['country']]);

            return $shipping_cost;
        }

        if ('own' === $settings['courier_price']) {
            CartData::put($cart->id, $record['id_reference'], ['kind' => Carriers::COURIER, 'tier' => $record['tier']]);

            return $shipping_cost;
        }

        $request = PriceRequest::build($to, $lines, $settings, Logillo::collectionDate($settings));
        if (!$request) {
            return false;
        }
        try {
            $result = Logillo::search()->run($request, max(3, (int) $settings['quote_timeout']));
        } catch (ApiError $e) {
            Logillo::log('Pricing the cart failed: ' . $e->describe(), 'error');

            return false;
        }
        $currency = new \Currency((int) $cart->id_currency);
        $quote = $result ? self::forTier(RateBook::select($result['quotes'], 'all', $currency->iso_code), $record['tier']) : null;
        if (!$quote) {
            return false;
        }
        CartData::put($cart->id, $record['id_reference'], [
            'kind' => Carriers::COURIER,
            'tier' => $record['tier'],
            'quote' => Quote::chosen($quote, $result['pricingId'], $result['pickupDate']),
            'name' => Quote::name($quote),
            'estimate' => Quote::estimate($quote),
        ]);
        if (self::freeByShop($cart)) {
            return 0.0;
        }

        return RateBook::shopper_cost($quote['sellPrice'], (float) $settings['markup_percent'], (float) $settings['markup_fixed'], (float) $settings['round_to']);
    }

    /** The cheapest quote of a speed; of all, for the courier carrier that has no speed. */
    public static function forTier(array $quotes, $tier)
    {
        foreach ($quotes as $quote) {
            if ('' === (string) $tier || RateBook::tier_of($quote) === $tier) {
                return $quote;
            }
        }

        return null;
    }

    /**
     * The cart's delivery address as the library reads it; the visitor's
     * country, without a postcode, before an address is given.
     */
    public static function destination(\Cart $cart)
    {
        $address = new \Address((int) $cart->id_address_delivery);
        if (!\Validate::isLoadedObject($address)) {
            $country = \Context::getContext()->country;

            return ['country' => $country ? strtoupper((string) $country->iso_code) : '', 'postcode' => '', 'city' => '', 'state' => '', 'address_1' => '', 'address_2' => '', 'company' => ''];
        }
        $state = $address->id_state ? new \State((int) $address->id_state) : null;

        return [
            'country' => strtoupper((string) \Country::getIsoById((int) $address->id_country)),
            'postcode' => (string) $address->postcode,
            'city' => (string) $address->city,
            'state' => $state && \Validate::isLoadedObject($state) ? (string) $state->iso_code : '',
            'address_1' => (string) $address->address1,
            'address_2' => (string) $address->address2,
            'company' => (string) $address->company,
        ];
    }

    /** The goods of a cart's (or order's) products, in kilograms and centimetres. */
    public static function lines(array $products)
    {
        $weight_unit = (string) \Configuration::get('PS_WEIGHT_UNIT');
        $size_unit = (string) \Configuration::get('PS_DIMENSION_UNIT');
        $lines = [];
        foreach ($products as $product) {
            if (!empty($product['is_virtual'])) {
                continue;
            }
            $quantity = isset($product['cart_quantity']) ? (int) $product['cart_quantity'] : (int) (isset($product['product_quantity']) ? $product['product_quantity'] : 0);
            $lines[] = [
                'quantity' => $quantity,
                'weightKg' => Units::to_kg(isset($product['weight']) ? (float) $product['weight'] : (float) (isset($product['product_weight']) ? $product['product_weight'] : 0), $weight_unit),
                'lengthCm' => Units::to_cm(isset($product['depth']) ? (float) $product['depth'] : 0, $size_unit),
                'widthCm' => Units::to_cm(isset($product['width']) ? (float) $product['width'] : 0, $size_unit),
                'heightCm' => Units::to_cm(isset($product['height']) ? (float) $product['height'] : 0, $size_unit),
            ];
        }

        return $lines;
    }

    /**
     * Whether the shop's own free shipping applies (Shipping → Preferences:
     * free from an order total or a weight). PrestaShop still asks the
     * module then, and the live price must not override it.
     */
    private static function freeByShop(\Cart $cart)
    {
        $price = (float) \Configuration::get('PS_SHIPPING_FREE_PRICE');
        if ($price > 0) {
            $price = \Tools::convertPrice($price, \Currency::getCurrencyInstance((int) $cart->id_currency));
            if ($cart->getOrderTotal(true, \Cart::BOTH_WITHOUT_SHIPPING, null, null, false) >= $price) {
                return true;
            }
        }
        $weight = (float) \Configuration::get('PS_SHIPPING_FREE_WEIGHT');

        return $weight > 0 && $cart->getTotalWeight() >= $weight;
    }
}
