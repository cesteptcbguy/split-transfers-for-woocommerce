<?php

// File generated from our OpenAPI spec

namespace STFWC\Vendor\Stripe\Service\V2\MoneyManagement;

/**
 * @phpstan-import-type RequestOptionsArray from \STFWC\Vendor\Stripe\Util\RequestOptions
 *
 * @psalm-import-type RequestOptionsArray from \STFWC\Vendor\Stripe\Util\RequestOptions
 */
class InboundTransferService extends \STFWC\Vendor\Stripe\Service\AbstractService
{
    /**
     * Retrieves a list of InboundTransfers.
     *
     * @param null|array{created?: array{gt?: string, gte?: string, lt?: string, lte?: string}, limit?: int} $params
     * @param null|RequestOptionsArray|\STFWC\Vendor\Stripe\Util\RequestOptions $opts
     *
     * @return \STFWC\Vendor\Stripe\V2\Collection<\STFWC\Vendor\Stripe\V2\MoneyManagement\InboundTransfer>
     *
     * @throws \STFWC\Vendor\Stripe\Exception\ApiErrorException if the request fails
     */
    public function all($params = null, $opts = null)
    {
        return $this->requestCollection('get', '/v2/money_management/inbound_transfers', $params, $opts);
    }

    /**
     * Creates an InboundTransfer to pull funds from a bank account into a financial
     * account. Per-transfer and rolling weekly limits vary by account and payment
     * rail. See [transfer limits](/treasury/add-funds#transfer-limits).
     *
     * @param null|array{amount: \STFWC\Vendor\Stripe\StripeObject, description?: string, from: array{currency?: string, payment_method: string}, to: array{currency: string, financial_account: string}} $params
     * @param null|RequestOptionsArray|\STFWC\Vendor\Stripe\Util\RequestOptions $opts
     *
     * @return \STFWC\Vendor\Stripe\V2\MoneyManagement\InboundTransfer
     *
     * @throws \STFWC\Vendor\Stripe\Exception\BlockedByStripeException
     */
    public function create($params = null, $opts = null)
    {
        return $this->request('post', '/v2/money_management/inbound_transfers', $params, $opts);
    }

    /**
     * Retrieve an InboundTransfer by ID.
     *
     * @param string $id
     * @param null|array $params
     * @param null|RequestOptionsArray|\STFWC\Vendor\Stripe\Util\RequestOptions $opts
     *
     * @return \STFWC\Vendor\Stripe\V2\MoneyManagement\InboundTransfer
     *
     * @throws \STFWC\Vendor\Stripe\Exception\ApiErrorException if the request fails
     */
    public function retrieve($id, $params = null, $opts = null)
    {
        return $this->request('get', $this->buildPath('/v2/money_management/inbound_transfers/%s', $id), $params, $opts);
    }
}
