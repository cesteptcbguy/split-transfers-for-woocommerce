<?php

// File generated from our OpenAPI spec

namespace STFWC\Vendor\Stripe\Service\Billing;

/**
 * @phpstan-import-type RequestOptionsArray from \STFWC\Vendor\Stripe\Util\RequestOptions
 *
 * @psalm-import-type RequestOptionsArray from \STFWC\Vendor\Stripe\Util\RequestOptions
 */
class FeedbackOptionService extends \STFWC\Vendor\Stripe\Service\AbstractService
{
    /**
     * Returns a list of your feedback options.
     *
     * @param null|array{ending_before?: string, expand?: string[], limit?: int, starting_after?: string, status?: string} $params
     * @param null|RequestOptionsArray|\STFWC\Vendor\Stripe\Util\RequestOptions $opts
     *
     * @return \STFWC\Vendor\Stripe\Collection<\STFWC\Vendor\Stripe\Billing\FeedbackOption>
     *
     * @throws \STFWC\Vendor\Stripe\Exception\ApiErrorException if the request fails
     */
    public function all($params = null, $opts = null)
    {
        return $this->requestCollection('get', '/v1/billing/feedback_options', $params, $opts);
    }

    /**
     * Creates a new feedback option.
     *
     * @param null|array{description: string, expand?: string[]} $params
     * @param null|RequestOptionsArray|\STFWC\Vendor\Stripe\Util\RequestOptions $opts
     *
     * @return \STFWC\Vendor\Stripe\Billing\FeedbackOption
     *
     * @throws \STFWC\Vendor\Stripe\Exception\ApiErrorException if the request fails
     */
    public function create($params = null, $opts = null)
    {
        return $this->request('post', '/v1/billing/feedback_options', $params, $opts);
    }

    /**
     * Deactivates a feedback option. Deactivated feedback options cannot be used in
     * portal configurations.
     *
     * @param string $id
     * @param null|array{expand?: string[]} $params
     * @param null|RequestOptionsArray|\STFWC\Vendor\Stripe\Util\RequestOptions $opts
     *
     * @return \STFWC\Vendor\Stripe\Billing\FeedbackOption
     *
     * @throws \STFWC\Vendor\Stripe\Exception\ApiErrorException if the request fails
     */
    public function deactivate($id, $params = null, $opts = null)
    {
        return $this->request('post', $this->buildPath('/v1/billing/feedback_options/%s/deactivate', $id), $params, $opts);
    }

    /**
     * Retrieves a feedback option object given an ID.
     *
     * @param string $id
     * @param null|array{expand?: string[]} $params
     * @param null|RequestOptionsArray|\STFWC\Vendor\Stripe\Util\RequestOptions $opts
     *
     * @return \STFWC\Vendor\Stripe\Billing\FeedbackOption
     *
     * @throws \STFWC\Vendor\Stripe\Exception\ApiErrorException if the request fails
     */
    public function retrieve($id, $params = null, $opts = null)
    {
        return $this->request('get', $this->buildPath('/v1/billing/feedback_options/%s', $id), $params, $opts);
    }

    /**
     * Updates the description of an existing feedback option.
     *
     * @param string $id
     * @param null|array{description?: string, expand?: string[]} $params
     * @param null|RequestOptionsArray|\STFWC\Vendor\Stripe\Util\RequestOptions $opts
     *
     * @return \STFWC\Vendor\Stripe\Billing\FeedbackOption
     *
     * @throws \STFWC\Vendor\Stripe\Exception\ApiErrorException if the request fails
     */
    public function update($id, $params = null, $opts = null)
    {
        return $this->request('post', $this->buildPath('/v1/billing/feedback_options/%s', $id), $params, $opts);
    }
}
