<?php
namespace Logillo\PrestaShop\Controller;

use Logillo\PrestaShop\ErrorText;
use Logillo\PrestaShop\Logillo;
use Logillo\PrestaShop\Orders;
use PrestaShopBundle\Controller\Admin\FrameworkBundleAdminController;
use Symfony\Component\HttpFoundation\Request;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * "Book with Logillo" on the orders selected in the orders list.
 */
class BulkBookController extends FrameworkBundleAdminController
{
    public function bookAction(Request $request)
    {
        $t = Logillo::translator();
        $booked = [];
        $failed = [];
        // The ticked orders, read from the whole form: all() takes a key only
        // from Symfony 5 on, and PrestaShop 8 runs Symfony 4.4.
        $posted = $request->request->all();
        foreach (isset($posted['order_orders_bulk']) ? (array) $posted['order_orders_bulk'] : [] as $id) {
            $order = new \Order((int) $id);
            if (!\Validate::isLoadedObject($order)) {
                continue;
            }
            try {
                $row = Orders::book($order);
                $booked[] = $order->reference . ': ' . $row['booking_number'];
            } catch (\Exception $e) {
                $failed[] = $order->reference . ': ' . ErrorText::of($e, true);
            }
        }
        if ($booked) {
            $this->addFlash('success', $t->trans('Booked with Logillo: %orders%', ['%orders%' => implode(', ', $booked)], 'Modules.Logilloshipping.Admin'));
        }
        // One message per order: the back office folds a message taller than five lines into "Read More".
        foreach ($failed as $reason) {
            $this->addFlash('error', $t->trans('Not booked: %orders%', ['%orders%' => $reason], 'Modules.Logilloshipping.Admin'));
        }

        return $this->redirectToRoute('admin_orders_index');
    }
}
