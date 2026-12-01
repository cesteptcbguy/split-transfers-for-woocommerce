<?php

// File generated from our OpenAPI spec

namespace STFWC\Vendor\Stripe\Service\V2\Core;

/**
 * @phpstan-import-type RequestOptionsArray from \STFWC\Vendor\Stripe\Util\RequestOptions
 *
 * @psalm-import-type RequestOptionsArray from \STFWC\Vendor\Stripe\Util\RequestOptions
 */
class AccountLinkService extends \STFWC\Vendor\Stripe\Service\AbstractService
{
    /**
     * Creates an AccountLink object that includes a single-use URL that an account can
     * use to access a Stripe-hosted flow for collecting or updating required
     * information, or to access its Stripe-hosted Dashboard.
     *
     * @param null|array{account: string, use_case: array{account_dashboard?: array{refresh_url: string}, account_onboarding?: array{collection_options?: array{fields?: string, future_requirements?: string}, refresh_url: string, return_url?: string}, account_update?: array{collection_options?: array{fields?: string, future_requirements?: string}, refresh_url: string, return_url?: string}, type: string}} $params
     * @param null|RequestOptionsArray|\STFWC\Vendor\Stripe\Util\RequestOptions $opts
     *
     * @return \STFWC\Vendor\Stripe\V2\Core\AccountLink
     *
     * @throws \STFWC\Vendor\Stripe\Exception\RateLimitException
     */
    public function create($params = null, $opts = null)
    {
        return $this->request('post', '/v2/core/account_links', $params, $opts);
    }
}
