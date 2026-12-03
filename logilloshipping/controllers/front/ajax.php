<?php
/**
 * The checkout's terminal picker: the terminals of a carrier's network that
 * take the cart, and the pick with Logillo's check of it. Also the cron
 * address a shop may call hourly for bookings' statuses (token required).
 */

use Logillo\PrestaShop\Checkout;
use Logillo\PrestaShop\Tracking;

if (!defined('_PS_VERSION_')) {
    exit;
}

class LogilloshippingAjaxModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    public function initContent()
    {
        $action = (string) Tools::getValue('action');
        if ('cron' === $action) {
            $this->json(hash_equals(Tracking::cronToken(), (string) Tools::getValue('token')) ? ['tracked' => Tracking::sync()] : ['error' => 'token'], 200);
        }
        $cart = $this->context->cart;
        if (!$cart || !$cart->id || Tools::getValue('token') !== Tools::getToken(false)) {
            $this->json(['points' => [], 'problem' => ''], 403);
        }
        $id_carrier = (int) Tools::getValue('id_carrier');
        if ('terminals' === $action) {
            $this->json(['points' => Checkout::terminals($cart, $id_carrier)]);
        }
        if ('pick' === $action) {
            $this->json(['problem' => Checkout::pick($cart, $id_carrier, (string) Tools::getValue('point'))]);
        }
        $this->json(['error' => 'action'], 400);
    }

    private function json(array $payload, $status = 200)
    {
        http_response_code($status);
        header('Content-Type: application/json');
        echo json_encode($payload);
        exit;
    }
}
