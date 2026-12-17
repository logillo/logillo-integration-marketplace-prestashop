<?php
/**
 * The module's back office actions, under a hidden tab: an order's booking,
 * label and status; the settings page's connection check, network sync and
 * update; and the background work back office pages start.
 */

use Logillo\Marketplace\ApiError;
use Logillo\PrestaShop\ErrorText;
use Logillo\PrestaShop\Logillo;
use Logillo\PrestaShop\NetworkSync;
use Logillo\PrestaShop\OrderBox;
use Logillo\PrestaShop\Orders;
use Logillo\PrestaShop\Settings;
use Logillo\PrestaShop\SettingsForm;
use Logillo\PrestaShop\Tracking;
use Logillo\PrestaShop\Updater;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminLogilloShippingController extends ModuleAdminController
{
    public function __construct()
    {
        $this->bootstrap = true;
        parent::__construct();
    }

    public function postProcess()
    {
        $action = (string) Tools::getValue('action');
        $id_order = (int) Tools::getValue('id_order');
        switch ($action) {
            case 'book':
                $this->onOrder($id_order, static function (Order $order) {
                    try {
                        $row = Orders::book($order);
                    } catch (ApiError $e) {
                        throw new RuntimeException(ErrorText::of($e, true), 0, $e);
                    }

                    return Logillo::translator()->trans('Order %order% booked with Logillo: %number%.', ['%order%' => $order->reference, '%number%' => $row['booking_number']], 'Modules.Logilloshipping.Admin');
                });
                break;
            case 'refresh':
                $this->onOrder($id_order, static function (Order $order) {
                    $status = Tracking::refresh($order);

                    return Logillo::translator()->trans('Logillo status: %status%.', ['%status%' => Tracking::label($status)], 'Modules.Logilloshipping.Admin');
                });
                break;
            case 'label':
                $this->label($id_order);
                break;
            case 'testConnection':
                // An empty key field tests the key saved.
                $this->json(SettingsForm::testConnection((string) Tools::getValue('api_key') ?: Settings::get()['api_key'], (string) Tools::getValue('region')));
                break;
            case 'syncStart':
                NetworkSync::start();
                $this->json(NetworkSync::payload());
                break;
            case 'syncStep':
                $this->json(NetworkSync::step());
                break;
            case 'updateNow':
                $this->json(Updater::install(true));
                break;
            case 'background':
                $this->background((string) Tools::getValue('jobs'));
                break;
        }

        return parent::postProcess();
    }

    private function onOrder($id_order, callable $action)
    {
        $order = new Order((int) $id_order);
        $back = $this->context->link->getAdminLink('AdminOrders', true, ['route' => 'admin_orders_view', 'orderId' => (int) $id_order], ['id_order' => (int) $id_order, 'vieworder' => 1]);
        if (!Validate::isLoadedObject($order)) {
            Tools::redirectAdmin($back);
        }
        try {
            OrderBox::notify('success', $action($order));
        } catch (Exception $e) {
            OrderBox::notify('error', ErrorText::of($e));
        }
        Tools::redirectAdmin($back);
    }

    private function label($id_order)
    {
        $row = Orders::row((int) $id_order);
        $t = Logillo::translator();
        if (!$row || '' === $row['booking_id']) {
            $this->plain(404, $t->trans('The order is not booked with Logillo.', [], 'Modules.Logilloshipping.Admin'));
        }
        try {
            $response = Logillo::api()->label($row['booking_id']);
        } catch (ApiError $e) {
            $this->plain(502, $t->trans('The label could not be fetched: %reason%', ['%reason%' => ErrorText::of($e)], 'Modules.Logilloshipping.Admin'));
        }
        if (202 === (int) $response['status']) {
            $retry = isset($response['headers']['retry-after']) ? (int) $response['headers']['retry-after'] : 15;
            $this->plain(202, $t->trans('The carrier is still producing the label. Try again in %seconds% seconds.', ['%seconds%' => $retry], 'Modules.Logilloshipping.Admin'));
        }
        if (200 !== (int) $response['status']) {
            $this->plain(502, $t->trans('The label could not be fetched: %reason%', ['%reason%' => ErrorText::of(ApiError::from_response($response))], 'Modules.Logilloshipping.Admin'));
        }
        $type = isset($response['headers']['content-type']) ? (string) $response['headers']['content-type'] : 'application/pdf';
        $extension = false !== stripos($type, 'zpl') ? 'zpl' : (false !== stripos($type, 'png') ? 'png' : 'pdf');
        header('Content-Type: ' . $type);
        header('Content-Disposition: attachment; filename="logillo-label-' . preg_replace('/[^A-Za-z0-9-]/', '', $row['booking_number']) . '.' . $extension . '"');
        echo $response['body'];
        exit;
    }

    /** Background work a back office page asked for: statuses, an update. */
    private function background($jobs)
    {
        $jobs = explode(',', $jobs);
        $done = [];
        if (in_array('track', $jobs, true) && Tracking::due()) {
            $done['tracked'] = Tracking::sync();
        }
        if (in_array('update', $jobs, true) && Updater::due()) {
            $done['update'] = Updater::install(false);
        }
        $this->json($done);
    }

    private function json($payload)
    {
        header('Content-Type: application/json');
        echo json_encode($payload);
        exit;
    }

    private function plain($status, $text)
    {
        http_response_code($status);
        header('Content-Type: text/plain; charset=utf-8');
        echo $text;
        exit;
    }
}
