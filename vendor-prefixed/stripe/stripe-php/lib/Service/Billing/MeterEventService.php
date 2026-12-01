<?php

// File generated from our OpenAPI spec

namespace STFWC\Vendor\Stripe\Service\Billing;

/**
 * @phpstan-import-type RequestOptionsArray from \STFWC\Vendor\Stripe\Util\RequestOptions
 *
 * @psalm-import-type RequestOptionsArray from \STFWC\Vendor\Stripe\Util\RequestOptions
 */
class MeterEventService extends \STFWC\Vendor\Stripe\Service\AbstractService
{
    /**
     * Creates a billing meter event.
     *
     * @param null|array{event_name: string, expand?: string[], identifier?: string, payload: array<string, string>, timestamp?: int} $params
     * @param null|RequestOptionsArray|\STFWC\Vendor\Stripe\Util\RequestOptions $opts
     *
     * @return \STFWC\Vendor\Stripe\Billing\MeterEvent
     *
     * @throws \STFWC\Vendor\Stripe\Exception\ApiErrorException if the request fails
     */
    public function create($params = null, $opts = null)
    {
        return $this->request('post', '/v1/billing/meter_events', $params, $opts);
    }
}
