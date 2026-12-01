<?php

// File generated from our OpenAPI spec

namespace STFWC\Vendor\Stripe\Events;

/**
 * @property \STFWC\Vendor\Stripe\RelatedObject $related_object Object containing the reference to API resource relevant to the event
 */
class V1CheckoutSessionAsyncPaymentSucceededEventNotification extends \STFWC\Vendor\Stripe\V2\Core\EventNotification
{
    const LOOKUP_TYPE = 'v1.checkout.session.async_payment_succeeded';
    public $related_object;

    /**
     * Retrieves the full event object from the API. Make an API request on every call.
     *
     * @return V1CheckoutSessionAsyncPaymentSucceededEvent
     *
     * @throws \STFWC\Vendor\Stripe\Exception\ApiErrorException if the request fails
     */
    public function fetchEvent()
    {
        return parent::fetchEvent();
    }

    /**
     * Retrieves the related object from the API. Make an API request on every call.
     *
     * @return \STFWC\Vendor\Stripe\Checkout\Session
     *
     * @throws \STFWC\Vendor\Stripe\Exception\ApiErrorException if the request fails
     */
    public function fetchRelatedObject()
    {
        return parent::fetchRelatedObject();
    }
}
