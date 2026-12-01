<?php

// File generated from our OpenAPI spec

namespace STFWC\Vendor\Stripe\Service\TestHelpers\Treasury;

/**
 * @phpstan-import-type RequestOptionsArray from \STFWC\Vendor\Stripe\Util\RequestOptions
 *
 * @psalm-import-type RequestOptionsArray from \STFWC\Vendor\Stripe\Util\RequestOptions
 */
class InboundTransferService extends \STFWC\Vendor\Stripe\Service\AbstractService
{
    /**
     * Transitions a test <code>InboundTransfer</code> to the <code>failed</code>
     * status. The <code>InboundTransfer</code> must already be in the
     * <code>processing</code> state.
     *
     * @param string $id
     * @param null|array{expand?: string[], failure_details?: array{code?: string, network_details?: array{ach?: array{return_code: string}, type: string}}} $params
     * @param null|RequestOptionsArray|\STFWC\Vendor\Stripe\Util\RequestOptions $opts
     *
     * @return \STFWC\Vendor\Stripe\Treasury\InboundTransfer
     *
     * @throws \STFWC\Vendor\Stripe\Exception\ApiErrorException if the request fails
     */
    public function fail($id, $params = null, $opts = null)
    {
        return $this->request('post', $this->buildPath('/v1/test_helpers/treasury/inbound_transfers/%s/fail', $id), $params, $opts);
    }

    /**
     * Marks the test <code>InboundTransfer</code> object as returned and links the
     * <code>InboundTransfer</code> to a <code>ReceivedDebit</code>. The
     * <code>InboundTransfer</code> must already be in the <code>succeeded</code>
     * state.
     *
     * @param string $id
     * @param null|array{expand?: string[], failure_details?: array{code?: string, network_details?: array{ach?: array{return_code: string}, type: string}}} $params
     * @param null|RequestOptionsArray|\STFWC\Vendor\Stripe\Util\RequestOptions $opts
     *
     * @return \STFWC\Vendor\Stripe\Treasury\InboundTransfer
     *
     * @throws \STFWC\Vendor\Stripe\Exception\ApiErrorException if the request fails
     */
    public function returnInboundTransfer($id, $params = null, $opts = null)
    {
        return $this->request('post', $this->buildPath('/v1/test_helpers/treasury/inbound_transfers/%s/return', $id), $params, $opts);
    }

    /**
     * Transitions a test <code>InboundTransfer</code> to the <code>succeeded</code>
     * status. The <code>InboundTransfer</code> must already be in the
     * <code>processing</code> state.
     *
     * @param string $id
     * @param null|array{expand?: string[]} $params
     * @param null|RequestOptionsArray|\STFWC\Vendor\Stripe\Util\RequestOptions $opts
     *
     * @return \STFWC\Vendor\Stripe\Treasury\InboundTransfer
     *
     * @throws \STFWC\Vendor\Stripe\Exception\ApiErrorException if the request fails
     */
    public function succeed($id, $params = null, $opts = null)
    {
        return $this->request('post', $this->buildPath('/v1/test_helpers/treasury/inbound_transfers/%s/succeed', $id), $params, $opts);
    }
}
