<?php

// File generated from our OpenAPI spec

namespace STFWC\Vendor\Stripe\Events;

/**
 * @property \STFWC\Vendor\Stripe\RelatedObject $related_object Object containing the reference to API resource relevant to the event
 */
class V2CommerceProductCatalogImportsSucceededWithErrorsEvent extends \STFWC\Vendor\Stripe\V2\Core\Event
{
    const LOOKUP_TYPE = 'v2.commerce.product_catalog.imports.succeeded_with_errors';

    /**
     * Retrieves the related object from the API. Make an API request on every call.
     *
     * @return \STFWC\Vendor\Stripe\V2\Commerce\ProductCatalogImport
     *
     * @throws \STFWC\Vendor\Stripe\Exception\ApiErrorException if the request fails
     */
    public function fetchRelatedObject()
    {
        $apiMode = \STFWC\Vendor\Stripe\Util\Util::getApiMode($this->related_object->url);
        list($object, $options) = $this->_request('get', $this->related_object->url, [], [
            'stripe_context' => $this->context,
            'headers' => ['Stripe-Request-Trigger' => 'event=' . $this->id],
        ], [], $apiMode);

        return \STFWC\Vendor\Stripe\Util\Util::convertToStripeObject($object, $options, $apiMode);
    }
}
