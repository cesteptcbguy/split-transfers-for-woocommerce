<?php

// File generated from our OpenAPI spec

namespace STFWC\Vendor\Stripe\Events;

class V1AccountApplicationAuthorizedEventNotification extends \STFWC\Vendor\Stripe\V2\Core\EventNotification
{
    const LOOKUP_TYPE = 'v1.account.application.authorized';

    /**
     * Retrieves the full event object from the API. Make an API request on every call.
     *
     * @return V1AccountApplicationAuthorizedEvent
     *
     * @throws \STFWC\Vendor\Stripe\Exception\ApiErrorException if the request fails
     */
    public function fetchEvent()
    {
        return parent::fetchEvent();
    }
}
