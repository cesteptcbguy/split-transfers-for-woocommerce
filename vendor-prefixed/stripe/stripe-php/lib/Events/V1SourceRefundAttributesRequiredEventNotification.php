<?php

// File generated from our OpenAPI spec

namespace STFWC\Vendor\Stripe\Events;

/**
 * @property \STFWC\Vendor\Stripe\RelatedObject $related_object Object containing the reference to API resource relevant to the event
 */
class V1SourceRefundAttributesRequiredEventNotification extends \STFWC\Vendor\Stripe\V2\Core\EventNotification
{
    const LOOKUP_TYPE = 'v1.source.refund_attributes_required';
    public $related_object;

    /**
     * Retrieves the full event object from the API. Make an API request on every call.
     *
     * @return V1SourceRefundAttributesRequiredEvent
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
     * @return \STFWC\Vendor\Stripe\Source
     *
     * @throws \STFWC\Vendor\Stripe\Exception\ApiErrorException if the request fails
     */
    public function fetchRelatedObject()
    {
        return parent::fetchRelatedObject();
    }
}
