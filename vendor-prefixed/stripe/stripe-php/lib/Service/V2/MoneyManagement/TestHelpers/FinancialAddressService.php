<?php

// File generated from our OpenAPI spec

namespace STFWC\Vendor\Stripe\Service\V2\MoneyManagement\TestHelpers;

/**
 * @phpstan-import-type RequestOptionsArray from \STFWC\Vendor\Stripe\Util\RequestOptions
 *
 * @psalm-import-type RequestOptionsArray from \STFWC\Vendor\Stripe\Util\RequestOptions
 */
class FinancialAddressService extends \STFWC\Vendor\Stripe\Service\AbstractService
{
    /**
     * Simulate crediting a FinancialAddress in a Sandbox environment. This can be used
     * to add virtual funds and increase your balance for testing.
     *
     * @param string $id
     * @param null|array{amount: \STFWC\Vendor\Stripe\StripeObject, network: string, statement_descriptor?: string} $params
     * @param null|RequestOptionsArray|\STFWC\Vendor\Stripe\Util\RequestOptions $opts
     *
     * @return \STFWC\Vendor\Stripe\V2\MoneyManagement\FinancialAddressCreditSimulation
     *
     * @throws \STFWC\Vendor\Stripe\Exception\FeatureNotEnabledException
     */
    public function credit($id, $params = null, $opts = null)
    {
        return $this->request('post', $this->buildPath('/v2/money_management/test_helpers/financial_addresses/%s/credit', $id), $params, $opts);
    }
}
