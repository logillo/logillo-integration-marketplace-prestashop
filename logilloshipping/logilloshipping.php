<?php
/**
 * Logillo Shipping for PrestaShop: Logillo's transport at a shop's checkout —
 * live courier prices, parcel terminals, booking, labels and tracking.
 *
 * @license GPL-2.0-or-later
 */

use Logillo\PrestaShop\Carriers;
use Logillo\PrestaShop\Checkout;
use Logillo\PrestaShop\Logillo;
use Logillo\PrestaShop\OrderBox;
use Logillo\PrestaShop\Orders;
use Logillo\PrestaShop\Pricing;
use Logillo\PrestaShop\Schema;
use Logillo\PrestaShop\SettingsForm;
use Logillo\PrestaShop\Tracking;
use Logillo\PrestaShop\Updater;

if (!defined('_PS_VERSION_')) {
    exit;
}

// The module's classes (src/) and the shared Logillo library (vendor/), by Composer's autoloader.
require_once __DIR__ . '/vendor/autoload.php';

class LogilloShipping extends CarrierModule
{
    /** The hooks the module answers; registered on install and after every update. */
    const HOOKS = [
        'displayCarrierExtraContent',
        'actionValidateStepComplete',
        'actionValidateOrder',
        'displayOrderConfirmation',
        'displayOrderDetail',
        'sendMailAlterTemplateVars',
        'displayAdminOrderSide',
        'actionOrderGridDefinitionModifier',
        'actionFrontControllerSetMedia',
        'displayBackOfficeHeader',
    ];

    /** @var int Set by PrestaShop to the carrier it prices. */
    public $id_carrier;

    public function __construct()
    {
        $this->name = 'logilloshipping';
        $this->tab = 'shipping_logistics';
        $this->version = '0.1.0';
        $this->author = 'Logillo';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->ps_versions_compliancy = ['min' => '8.1.0', 'max' => '9.99.99'];
        parent::__construct();

        $this->displayName = $this->trans('Logillo Shipping for PrestaShop', [], 'Modules.Logilloshipping.Admin');
        $this->description = $this->trans('Live Logillo transport prices at checkout, parcel terminals, booking from the order, carrier labels and tracking.', [], 'Modules.Logilloshipping.Admin');
    }

    public function isUsingNewTranslationSystem()
    {
        return true;
    }

    public function install()
    {
        if (version_compare(PHP_VERSION, '7.4.0', '<')) {
            $this->_errors[] = $this->trans('Logillo Shipping needs PHP 7.4 or newer.', [], 'Modules.Logilloshipping.Admin');

            return false;
        }

        return parent::install()
            && Schema::install()
            && $this->registerHook(self::HOOKS)
            && Logillo::installTab($this);
    }

    public function uninstall()
    {
        Carriers::retireAll();
        Logillo::uninstallTab();

        return Schema::uninstall() && Logillo::forgetConfiguration() && parent::uninstall();
    }

    /** The settings page: Shipping → Logillo Shipping, Configure. */
    public function getContent()
    {
        Updater::finishPending($this);

        return (new SettingsForm($this))->render();
    }

    // ---- prices ---------------------------------------------------------------

    public function getPackageShippingCost($cart, $shipping_cost, $products)
    {
        return Pricing::cost($cart, (int) $this->id_carrier, $shipping_cost, (array) $products);
    }

    public function getOrderShippingCost($params, $shipping_cost)
    {
        return Pricing::cost($params, (int) $this->id_carrier, $shipping_cost, $params instanceof Cart ? $params->getProducts() : []);
    }

    public function getOrderShippingCostExternal($params)
    {
        return Pricing::cost($params, (int) $this->id_carrier, 0.0, $params instanceof Cart ? $params->getProducts() : []);
    }

    // ---- checkout ---------------------------------------------------------------

    public function hookDisplayCarrierExtraContent($params)
    {
        return Checkout::extraContent($this, $params);
    }

    public function hookActionValidateStepComplete($params)
    {
        Checkout::validateStep($params);
    }

    public function hookActionFrontControllerSetMedia()
    {
        Checkout::addMedia($this);
    }

    public function hookActionValidateOrder($params)
    {
        Orders::keepChoice($params);
    }

    public function hookDisplayOrderConfirmation($params)
    {
        return Checkout::orderSummary($this, isset($params['order']) ? $params['order'] : null);
    }

    public function hookDisplayOrderDetail($params)
    {
        return Checkout::orderSummary($this, isset($params['order']) ? $params['order'] : null);
    }

    public function hookSendMailAlterTemplateVars($params)
    {
        Tracking::alterMail($params);
    }

    // ---- back office ------------------------------------------------------------

    public function hookDisplayAdminOrderSide($params)
    {
        return OrderBox::render($this, (int) $params['id_order']);
    }

    public function hookActionOrderGridDefinitionModifier($params)
    {
        OrderBox::addBulkAction($params['definition']);
    }

    public function hookDisplayBackOfficeHeader()
    {
        Updater::finishPending($this);

        return Logillo::backgroundJobs($this);
    }
}
