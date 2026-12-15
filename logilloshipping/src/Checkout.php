<?php
namespace Logillo\PrestaShop;

use Logillo\Marketplace\PointLimits;
use Logillo\Marketplace\PriceRequest;
use Logillo\Marketplace\TerminalCheck;
use Logillo\Marketplace\TerminalLists;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Logillo at the shop's checkout: under the chosen courier, the service and
 * when it arrives; under a chosen parcel terminal carrier, one box to search
 * and pick the terminal. Picking a terminal checks that Logillo delivers to
 * it, and the delivery step does not go on without a terminal it delivers to
 * or a phone number for the terminal's code.
 */
final class Checkout
{
    public static function addMedia(\Module $module)
    {
        $controller = \Context::getContext()->controller;
        if (!$controller instanceof \OrderController) {
            return;
        }
        $controller->registerJavascript('logillo-picker', 'modules/' . $module->name . '/views/js/terminal-picker.js', ['position' => 'bottom', 'priority' => 200, 'version' => $module->version]);
        $t = Logillo::translator();
        \Media::addJsDef([
            'logilloShipping' => [
                'url' => \Context::getContext()->link->getModuleLink($module->name, 'ajax', [], true),
                'token' => \Tools::getToken(false),
                'labels' => [
                    'choose' => $t->trans('Choose a parcel terminal', [], 'Modules.Logilloshipping.Shop'),
                    'filter' => $t->trans('Search by city, street or name', [], 'Modules.Logilloshipping.Shop'),
                    'none' => $t->trans('No parcel terminal matches.', [], 'Modules.Logilloshipping.Shop'),
                    'load' => $t->trans('Loading parcel terminals…', [], 'Modules.Logilloshipping.Shop'),
                    'more' => $t->trans('%count% more — keep typing to narrow the list.', [], 'Modules.Logilloshipping.Shop'),
                    'checking' => $t->trans('Checking the parcel terminal…', [], 'Modules.Logilloshipping.Shop'),
                ],
            ],
        ]);
    }

    /** What shows under a Logillo carrier in the delivery step. */
    public static function extraContent(\Module $module, array $params)
    {
        $id_carrier = isset($params['carrier']['id']) ? (int) $params['carrier']['id'] : 0;
        $record = Carriers::record($id_carrier);
        $cart = \Context::getContext()->cart;
        if (!$record || !$cart || !$cart->id) {
            return '';
        }
        $data = CartData::get($cart->id, $record['id_reference']);
        $smarty = \Context::getContext()->smarty;
        if (Carriers::COURIER === $record['kind']) {
            if (empty($data['name']) && empty($data['estimate'])) {
                return '';
            }
            $smarty->assign(['logillo_service' => isset($data['name']) ? $data['name'] : '', 'logillo_estimate' => self::estimate(isset($data['estimate']) ? $data['estimate'] : null)]);

            return $module->fetch('module:logilloshipping/views/templates/hook/courier_extra.tpl');
        }
        $phone_needed = !self::hasPhone(new \Address((int) $cart->id_address_delivery));
        $smarty->assign([
            'logillo_phone_needed' => $phone_needed,
            // The step reloads the page after it refuses: what was typed and why
            // it was refused are kept on the cart.
            'logillo_phone' => $phone_needed && isset($data['phone']) ? (string) $data['phone'] : '',
            'logillo_phone_error' => $phone_needed && isset($data['phone_error']) ? (string) $data['phone_error'] : '',
            'logillo_carrier' => $id_carrier,
            'logillo_point' => isset($data['point']) ? (string) $data['point'] : '',
            'logillo_point_text' => isset($data['point_text']) ? (string) $data['point_text'] : '',
            'logillo_problem' => '' !== (isset($data['point']) ? (string) $data['point'] : '') ? self::problem($cart, $record) : '',
        ]);

        return $module->fetch('module:logilloshipping/views/templates/hook/terminal_extra.tpl');
    }

    /** The terminals of a carrier's network that take the cart's parcels, for the picker. */
    public static function terminals(\Cart $cart, $id_carrier)
    {
        $record = Carriers::record($id_carrier);
        if (!$record || Carriers::TERMINAL !== $record['kind']) {
            return [];
        }
        $to = Pricing::destination($cart);
        $points = Logillo::lists()->fitting($to['country'], $record['network'], self::parcels($cart));
        $out = [];
        foreach ($points as $point) {
            $out[] = [
                'id' => (string) $point['id'],
                'name' => isset($point['name']) ? (string) $point['name'] : '',
                'street' => isset($point['street']) ? (string) $point['street'] : '',
                'city' => isset($point['city']) ? (string) $point['city'] : '',
            ];
        }
        usort($out, static function ($a, $b) {
            return [$a['city'], $a['name']] <=> [$b['city'], $b['name']];
        });

        return $out;
    }

    /**
     * Keeps a pick for the cart and checks it; returns what the customer is
     * told, '' when Logillo delivers there.
     */
    public static function pick(\Cart $cart, $id_carrier, $point_id)
    {
        $record = Carriers::record($id_carrier);
        if (!$record || Carriers::TERMINAL !== $record['kind']) {
            return '';
        }
        $to = Pricing::destination($cart);
        $point = Logillo::lists()->point($to['country'], $record['network'], $point_id);
        CartData::merge($cart->id, $record['id_reference'], [
            'kind' => Carriers::TERMINAL,
            'network' => $record['network'],
            'country' => $to['country'],
            'point' => $point ? (string) $point['id'] : '',
            'place' => $point ? (string) $point['placeId'] : '',
            'point_text' => $point ? TerminalLists::describe($point) : '',
            'check' => null,
        ]);

        return self::problem($cart, $record);
    }

    /**
     * Whether Logillo delivers to the terminal picked: '' when it does, else
     * what the customer is told. A check is kept for the terminal, parcels and
     * collection date it was made for, so the next step does not price again.
     */
    public static function problem(\Cart $cart, array $record)
    {
        $t = Logillo::translator();
        $check = self::check($cart, $record);
        if ('none' === $check['status']) {
            return $t->trans('Choose a parcel terminal.', [], 'Modules.Logilloshipping.Shop');
        }
        if (TerminalCheck::AVAILABLE !== $check['status']) {
            return $t->trans('This parcel terminal cannot take your order. Choose another one.', [], 'Modules.Logilloshipping.Shop');
        }

        return '';
    }

    public static function check(\Cart $cart, array $record)
    {
        $data = CartData::get($cart->id, $record['id_reference']);
        $to = Pricing::destination($cart);
        $point = !empty($data['point']) ? Logillo::lists()->point($to['country'], $record['network'], $data['point']) : null;
        if (!$point) {
            return ['status' => 'none'];
        }
        $parcels = self::parcels($cart);
        if (!PointLimits::fits($point, $parcels)) {
            return ['status' => TerminalCheck::UNAVAILABLE];
        }
        $settings = Settings::get();
        $signature = md5(json_encode([$point['id'], $parcels, Logillo::collectionDate($settings)->format('Y-m-d')]));
        if (isset($data['check']['signature']) && $data['check']['signature'] === $signature && TerminalCheck::PENDING !== $data['check']['status']) {
            return $data['check'];
        }
        $request = PriceRequest::build([], Pricing::lines($cart->getProducts()), $settings, Logillo::collectionDate($settings), (string) $point['placeId']);
        if (!$request) {
            return ['status' => TerminalCheck::UNAVAILABLE];
        }
        $currency = new \Currency((int) $cart->id_currency);
        $check = TerminalCheck::run(Logillo::search(), $request, (string) $point['id'], $currency->iso_code, max(3, (int) $settings['quote_timeout']));
        $check['signature'] = $signature;
        CartData::merge($cart->id, $record['id_reference'], ['check' => $check]);

        return $check;
    }

    /**
     * The delivery step goes on only with a terminal Logillo delivers to, and
     * with a phone number for the terminal's code: when the delivery address
     * has none, the one typed under the picker is required and is saved onto
     * the address.
     */
    public static function validateStep(array $params)
    {
        if (!isset($params['step_name']) || 'delivery' !== $params['step_name']) {
            return;
        }
        $context = \Context::getContext();
        $cart = $context->cart;
        $id_carrier = $cart ? ((int) $cart->id_carrier ?: self::chosenCarrier($cart)) : 0;
        $record = $cart ? Carriers::record($id_carrier) : null;
        if (!$record || Carriers::TERMINAL !== $record['kind']) {
            return;
        }
        $phone_problem = self::savePhone($cart, $id_carrier);
        CartData::merge($cart->id, $record['id_reference'], ['phone' => '' === $phone_problem ? '' : self::typedPhone($id_carrier), 'phone_error' => $phone_problem]);
        $problem = self::problem($cart, $record);
        if ('' === $problem) {
            $problem = $phone_problem;
        }
        if ('' !== $problem) {
            $params['completed'] = false;
            $context->controller->errors[] = $problem;
        }
    }

    private static function hasPhone(\Address $address)
    {
        return '' !== trim($address->phone . $address->phone_mobile);
    }

    /** The phone typed under a carrier's terminal picker. */
    private static function typedPhone($id_carrier)
    {
        $typed = \Tools::getValue('logillo_phone');

        return is_array($typed) && isset($typed[$id_carrier]) ? trim((string) $typed[$id_carrier]) : '';
    }

    /** Why a phone typed under the picker is not taken; '' when it is. */
    private static function phoneProblem($phone)
    {
        $t = Logillo::translator();
        if ('' === $phone) {
            return $t->trans('Enter a phone number: the parcel terminal sends its code to it.', [], 'Modules.Logilloshipping.Shop');
        }
        if (!\Validate::isPhoneNumber($phone) || strlen($phone) > 32) {
            return $t->trans('Enter a valid phone number, such as +372 5555 5555.', [], 'Modules.Logilloshipping.Shop');
        }

        return '';
    }

    /**
     * Puts the phone typed under the picker onto the delivery address when it
     * has none; '' when the address has a phone now, else what the customer
     * is told. An address an earlier order used is kept for that order, as
     * PrestaShop does when a customer edits one: the cart gets a copy.
     */
    private static function savePhone(\Cart $cart, $id_carrier)
    {
        $address = new \Address((int) $cart->id_address_delivery);
        if (self::hasPhone($address)) {
            return '';
        }
        $phone = self::typedPhone($id_carrier);
        $problem = self::phoneProblem($phone);
        if ('' !== $problem) {
            return $problem;
        }
        if ($address->isUsed()) {
            $copy = $address->duplicateObject();
            if (!$copy) {
                return Logillo::translator()->trans('Your phone number could not be saved. Try again.', [], 'Modules.Logilloshipping.Shop');
            }
            $copy->phone = $phone;
            $copy->update();
            $cart->updateAddressId((int) $address->id, (int) $copy->id);
            $address->delete();
        } else {
            $address->phone = $phone;
            $address->update();
        }

        return '';
    }

    /** The terminal and the order's Logillo delivery, on the order confirmation and the customer's order page. */
    public static function orderSummary(\Module $module, $order)
    {
        if (!$order instanceof \Order) {
            return '';
        }
        $row = Orders::row((int) $order->id);
        if (!$row || ('' === $row['point_text'] && '' === $row['tracking_url'])) {
            return '';
        }
        \Context::getContext()->smarty->assign(['logillo_terminal' => $row['point_text'], 'logillo_tracking' => $row['tracking_url']]);

        return $module->fetch('module:logilloshipping/views/templates/hook/order_summary.tpl');
    }

    /** When the carrier says the parcel arrives, in the customer's words; '' when it says nothing. */
    public static function estimate($estimate)
    {
        if (!is_array($estimate)) {
            return '';
        }
        $t = Logillo::translator();
        if (isset($estimate['by'])) {
            return $t->trans('delivery by %date%', ['%date%' => \Tools::displayDate($estimate['by'])], 'Modules.Logilloshipping.Shop');
        }
        $span = $estimate['min'] < $estimate['max'] ? $estimate['min'] . '–' . $estimate['max'] : (string) $estimate['max'];
        $one = 1 === (int) $estimate['max'];
        switch ($estimate['unit']) {
            case 'business_days':
                return $one ? $t->trans('1 business day', [], 'Modules.Logilloshipping.Shop') : $t->trans('%span% business days', ['%span%' => $span], 'Modules.Logilloshipping.Shop');
            case 'calendar_days':
                return $one ? $t->trans('1 day', [], 'Modules.Logilloshipping.Shop') : $t->trans('%span% days', ['%span%' => $span], 'Modules.Logilloshipping.Shop');
            case 'hours':
                return $one ? $t->trans('1 hour', [], 'Modules.Logilloshipping.Shop') : $t->trans('%span% hours', ['%span%' => $span], 'Modules.Logilloshipping.Shop');
        }

        return '';
    }

    private static function parcels(\Cart $cart)
    {
        return PriceRequest::parcels(Pricing::lines($cart->getProducts()), Settings::get());
    }

    /** The carrier of the delivery option chosen, when the cart has not stored one yet. */
    private static function chosenCarrier(\Cart $cart)
    {
        $option = $cart->getDeliveryOption(null, false, false);
        $chosen = is_array($option) ? reset($option) : '';

        return (int) trim((string) $chosen, ',');
    }
}
