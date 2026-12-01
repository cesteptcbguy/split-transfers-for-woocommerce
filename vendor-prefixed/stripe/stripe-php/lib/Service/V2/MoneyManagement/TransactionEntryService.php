<?php

// File generated from our OpenAPI spec

namespace STFWC\Vendor\Stripe\Service\V2\MoneyManagement;

/**
 * @phpstan-import-type RequestOptionsArray from \STFWC\Vendor\Stripe\Util\RequestOptions
 *
 * @psalm-import-type RequestOptionsArray from \STFWC\Vendor\Stripe\Util\RequestOptions
 */
class TransactionEntryService extends \STFWC\Vendor\Stripe\Service\AbstractService
{
    /**
     * Returns a list of TransactionEntries that match the provided filters.
     *
     * @param null|array{created?: array{gt?: string, gte?: string, lt?: string, lte?: string}, limit?: int, transaction?: string} $params
     * @param null|RequestOptionsArray|\STFWC\Vendor\Stripe\Util\RequestOptions $opts
     *
     * @return \STFWC\Vendor\Stripe\V2\Collection<\STFWC\Vendor\Stripe\V2\MoneyManagement\TransactionEntry>
     *
     * @throws \STFWC\Vendor\Stripe\Exception\ApiErrorException if the request fails
     */
    public function all($params = null, $opts = null)
    {
        return $this->requestCollection('get', '/v2/money_management/transaction_entries', $params, $opts);
    }

    /**
     * Retrieves the details of a TransactionEntry by ID.
     *
     * @param string $id
     * @param null|array $params
     * @param null|RequestOptionsArray|\STFWC\Vendor\Stripe\Util\RequestOptions $opts
     *
     * @return \STFWC\Vendor\Stripe\V2\MoneyManagement\TransactionEntry
     *
     * @throws \STFWC\Vendor\Stripe\Exception\ApiErrorException if the request fails
     */
    public function retrieve($id, $params = null, $opts = null)
    {
        return $this->request('get', $this->buildPath('/v2/money_management/transaction_entries/%s', $id), $params, $opts);
    }
}
