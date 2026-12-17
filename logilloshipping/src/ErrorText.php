<?php
namespace Logillo\PrestaShop;

use Logillo\Marketplace\ApiError;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * What a refused Logillo call tells the merchant: for a refusal the merchant
 * can act on, what to change in the shop; for any other, Logillo's message,
 * the carrier's own reasons and what to quote to Logillo. The API's own
 * wording of the refusals the merchant can act on names request fields, for
 * developers.
 */
final class ErrorText
{
    /**
     * @param bool $booking Whether the call booked the order: a booking that
     *                      got no answer in time may have been made.
     */
    public static function of(\Exception $e, $booking = false)
    {
        if (!$e instanceof ApiError) {
            return $e->getMessage();
        }
        $t = Logillo::translator();
        $d = 'Modules.Logilloshipping.Admin';
        // A 401 from Logillo is always the shop's key; a carrier refusing its
        // own credentials comes as a 502.
        if (401 === $e->http_status) {
            return $t->trans('Logillo did not accept the API key. Check it in Logillo Shipping settings.', [], $d);
        }
        switch ($e->error_code) {
            case 'PICKUP_POINT_CONTACT_PHONE_REQUIRED':
                return $t->trans('The delivery address has no phone number, and the parcel terminal sends its pickup code to it. Add the customer\'s phone to the delivery address, then book again.', [], $d);
            case 'PICKUP_POINT_CONTACT_PHONE_INVALID':
                return $t->trans('The phone number on the delivery address is not a valid number, and the parcel terminal sends its pickup code to it. Correct it on the delivery address, then book again.', [], $d);
            case 'PICKUP_POINT_INACTIVE':
                return $t->trans('The customer\'s parcel terminal no longer operates. Book the order in the Logillo portal, or ask the customer for another terminal.', [], $d);
            case 'PICKUP_POINT_DOES_NOT_TAKE_SHIPMENT':
                return $t->trans('The parcel is over the limits of the customer\'s parcel terminal. Book the order in the Logillo portal, or ask the customer for another terminal.', [], $d);
            case 'CREDIT_EXCEEDED':
                return $t->trans('Booking this order would go over your Logillo credit limit. Contact Logillo.', [], $d);
            case 'NO_ACTIVE_CREDIT_LIMIT':
                return $t->trans('Your Logillo account has no credit limit in this order\'s currency. Contact Logillo.', [], $d);
            case 'CUSTOMS_INVOICE_REQUIRED':
                return $t->trans('The carrier needs your own commercial or pro-forma invoice for the goods. Book the order in the Logillo portal and attach the invoice there.', [], $d);
            case 'NETWORK':
                if (!$e->timed_out) {
                    return $t->trans('Logillo could not be reached. Try again in a moment.', [], $d);
                }
                if ($booking) {
                    return $t->trans('Logillo did not answer in time, and the booking may have been made. Book again: the order gets that booking, never a second one.', [], $d);
                }

                return $t->trans('Logillo did not answer in time. Try again in a moment.', [], $d);
        }
        $text = $e->getMessage();
        $reasons = array_diff($e->carrier_reasons(), [$text]);
        if ($reasons) {
            $text .= ' ' . $t->trans('The carrier says: %reasons%', ['%reasons%' => implode(' ', $reasons)], $d);
        }
        $reference = $e->support_reference();
        if ('' === $reference) {
            return $text;
        }

        return $t->trans('%reason% If this repeats, contact Logillo and quote: %code%', ['%reason%' => $text, '%code%' => $reference], $d);
    }
}
