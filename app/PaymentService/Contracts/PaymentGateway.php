<?php

namespace App\PaymentService\Contracts;

use App\PaymentService\Data\GatewayResult;
use App\PaymentService\Data\PaymentIntent;

interface PaymentGateway
{
    public function createCheckoutUrl(PaymentIntent $intent): string;

    /**
     * @param  array<string, mixed>  $parameters
     */
    public function parseCallback(array $parameters): GatewayResult;
}
