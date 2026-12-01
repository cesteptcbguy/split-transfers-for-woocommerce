<?php

// File generated from our OpenAPI spec

namespace STFWC\Vendor\Stripe\Service\V2\MoneyManagement;

/**
 * @phpstan-import-type RequestOptionsArray from \STFWC\Vendor\Stripe\Util\RequestOptions
 *
 * @psalm-import-type RequestOptionsArray from \STFWC\Vendor\Stripe\Util\RequestOptions
 */
class FinancialAccountService extends \STFWC\Vendor\Stripe\Service\AbstractService
{
    /**
     * Returns a list of FinancialAccounts in your account that match the provided
     * filters.
     *
     * @param null|array{include?: string[], limit?: int, statuses?: string[]} $params
     * @param null|RequestOptionsArray|\STFWC\Vendor\Stripe\Util\RequestOptions $opts
     *
     * @return \STFWC\Vendor\Stripe\V2\Collection<\STFWC\Vendor\Stripe\V2\MoneyManagement\FinancialAccount>
     *
     * @throws \STFWC\Vendor\Stripe\Exception\ApiErrorException if the request fails
     */
    public function all($params = null, $opts = null)
    {
        return $this->requestCollection('get', '/v2/money_management/financial_accounts', $params, $opts);
    }

    /**
     * Retrieves the details of an existing FinancialAccount.
     *
     * @param string $id
     * @param null|array{include?: string[]} $params
     * @param null|RequestOptionsArray|\STFWC\Vendor\Stripe\Util\RequestOptions $opts
     *
     * @return \STFWC\Vendor\Stripe\V2\MoneyManagement\FinancialAccount
     *
     * @throws \STFWC\Vendor\Stripe\Exception\ApiErrorException if the request fails
     */
    public function retrieve($id, $params = null, $opts = null)
    {
        return $this->request('get', $this->buildPath('/v2/money_management/financial_accounts/%s', $id), $params, $opts);
    }

    /**
     * Updates an existing FinancialAccount using the provided parameters.
     *
     * @param string $id
     * @param null|array{display_name?: string, metadata?: array<string, null|string>} $params
     * @param null|RequestOptionsArray|\STFWC\Vendor\Stripe\Util\RequestOptions $opts
     *
     * @return \STFWC\Vendor\Stripe\V2\MoneyManagement\FinancialAccount
     *
     * @throws \STFWC\Vendor\Stripe\Exception\ApiErrorException if the request fails
     */
    public function update($id, $params = null, $opts = null)
    {
        return $this->request('post', $this->buildPath('/v2/money_management/financial_accounts/%s', $id), $params, $opts);
    }
}
