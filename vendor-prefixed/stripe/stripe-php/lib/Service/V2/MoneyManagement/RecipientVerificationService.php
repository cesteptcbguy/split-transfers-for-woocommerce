<?php

// File generated from our OpenAPI spec

namespace STFWC\Vendor\Stripe\Service\V2\MoneyManagement;

/**
 * @phpstan-import-type RequestOptionsArray from \STFWC\Vendor\Stripe\Util\RequestOptions
 *
 * @psalm-import-type RequestOptionsArray from \STFWC\Vendor\Stripe\Util\RequestOptions
 */
class RecipientVerificationService extends \STFWC\Vendor\Stripe\Service\AbstractService
{
    /**
     * Acknowledges an existing RecipientVerification in the `awaiting_acknowledgement`
     * state.
     *
     * @param string $id
     * @param null|array $params
     * @param null|RequestOptionsArray|\STFWC\Vendor\Stripe\Util\RequestOptions $opts
     *
     * @return \STFWC\Vendor\Stripe\V2\MoneyManagement\RecipientVerification
     *
     * @throws \STFWC\Vendor\Stripe\Exception\ApiErrorException if the request fails
     */
    public function acknowledge($id, $params = null, $opts = null)
    {
        return $this->request('post', $this->buildPath('/v2/money_management/recipient_verifications/%s/acknowledge', $id), $params, $opts);
    }

    /**
     * Creates a RecipientVerification to verify the recipient you intend to send funds
     * to.
     *
     * @param null|array{payout_method: string, recipient?: string} $params
     * @param null|RequestOptionsArray|\STFWC\Vendor\Stripe\Util\RequestOptions $opts
     *
     * @return \STFWC\Vendor\Stripe\V2\MoneyManagement\RecipientVerification
     *
     * @throws \STFWC\Vendor\Stripe\Exception\ApiErrorException if the request fails
     */
    public function create($params = null, $opts = null)
    {
        return $this->request('post', '/v2/money_management/recipient_verifications', $params, $opts);
    }

    /**
     * Retrieves the details of an existing RecipientVerification by passing the unique
     * RecipientVerification ID.
     *
     * @param string $id
     * @param null|array $params
     * @param null|RequestOptionsArray|\STFWC\Vendor\Stripe\Util\RequestOptions $opts
     *
     * @return \STFWC\Vendor\Stripe\V2\MoneyManagement\RecipientVerification
     *
     * @throws \STFWC\Vendor\Stripe\Exception\ApiErrorException if the request fails
     */
    public function retrieve($id, $params = null, $opts = null)
    {
        return $this->request('get', $this->buildPath('/v2/money_management/recipient_verifications/%s', $id), $params, $opts);
    }
}
