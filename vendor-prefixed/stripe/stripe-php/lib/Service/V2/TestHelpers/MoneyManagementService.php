<?php

// File generated from our OpenAPI spec

namespace STFWC\Vendor\Stripe\Service\V2\TestHelpers;

/**
 * @phpstan-import-type RequestOptionsArray from \STFWC\Vendor\Stripe\Util\RequestOptions
 *
 * @psalm-import-type RequestOptionsArray from \STFWC\Vendor\Stripe\Util\RequestOptions
 */
class MoneyManagementService extends \STFWC\Vendor\Stripe\Service\AbstractService
{
    /**
     * Creates a RecipientVerification with a specified match result for testing
     * purposes in a Sandbox environment.
     *
     * @param null|array{match_result: string, payout_method: string, recipient?: string} $params
     * @param null|RequestOptionsArray|\STFWC\Vendor\Stripe\Util\RequestOptions $opts
     *
     * @return \STFWC\Vendor\Stripe\V2\MoneyManagement\RecipientVerification
     *
     * @throws \STFWC\Vendor\Stripe\Exception\ApiErrorException if the request fails
     */
    public function recipientVerifications($params = null, $opts = null)
    {
        return $this->request('post', '/v2/test_helpers/money_management/recipient_verifications', $params, $opts);
    }
}
