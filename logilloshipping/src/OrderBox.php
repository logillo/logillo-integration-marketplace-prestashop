<?php
namespace Logillo\PrestaShop;

use PrestaShop\PrestaShop\Core\Grid\Action\Bulk\Type\SubmitBulkAction;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Logillo on the back office's order page: a box beside the order to book
 * it, download the label and follow the status; and "Book with Logillo" for
 * many orders at once in the orders list.
 */
final class OrderBox
{
    public static function render(\Module $module, $id_order)
    {
        $order = new \Order((int) $id_order);
        if (!\Validate::isLoadedObject($order)) {
            return '';
        }
        $row = Orders::row((int) $order->id);
        $t = Logillo::translator();
        $price = '';
        if ($row && isset($row['chosen']['sell_price']) && '' === $row['booking_id']) {
            $price = \Tools::getContextLocale(\Context::getContext())->formatPrice((int) $row['chosen']['sell_price'] / 100, (string) $row['chosen']['currency']);
        }
        $link = static function ($action) use ($order) {
            return Logillo::adminLink(['action' => $action, 'id_order' => (int) $order->id]);
        };
        \Context::getContext()->smarty->assign([
            'logillo' => [
                'connected' => Settings::connected(),
                'row' => $row,
                'ours' => $row && $row['id_reference'],
                'price' => $price,
                'status' => $row && '' !== $row['status'] ? Tracking::label($row['status']) : '',
                'book' => $link('book'),
                'label' => $link('label'),
                'refresh' => $link('refresh'),
                'settings' => \Context::getContext()->link->getAdminLink('AdminModules', true, [], ['configure' => 'logilloshipping']),
                'updated' => Updater::notice(),
                'notice' => self::takeNotice(),
            ],
        ]);

        return $module->fetch('module:logilloshipping/views/templates/hook/admin_order.tpl');
    }

    /** A message for the order page after an action redirects back to it. */
    public static function notify($type, $text)
    {
        $cookie = \Context::getContext()->cookie;
        $cookie->__set('logillo_notice', json_encode(['type' => $type, 'text' => (string) $text]));
        $cookie->write();
    }

    private static function takeNotice()
    {
        $cookie = \Context::getContext()->cookie;
        $notice = json_decode((string) $cookie->__get('logillo_notice'), true);
        if ($notice) {
            $cookie->__unset('logillo_notice');
            $cookie->write();
        }

        return is_array($notice) ? $notice : null;
    }

    public static function addBulkAction($definition)
    {
        $definition->getBulkActions()->add(
            (new SubmitBulkAction('logillo_book'))
                ->setName(Logillo::translator()->trans('Book with Logillo', [], 'Modules.Logilloshipping.Admin'))
                ->setOptions(['submit_route' => 'logilloshipping_bulk_book'])
        );
    }
}
