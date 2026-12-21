<?php

namespace App\PaymentService\Gateways;

use App\PaymentService\Contracts\PaymentGateway;
use App\PaymentService\Data\GatewayResult;
use App\PaymentService\Data\PaymentIntent;
use InvalidArgumentException;
use LogicException;

class VnpayGateway implements PaymentGateway
{
    public function createCheckoutUrl(PaymentIntent $intent): string
    {
        $this->ensureConfigured();

        $now = now()->setTimezone('Asia/Ho_Chi_Minh');
        $parameters = [
            'vnp_Version' => config('payments.vnpay.version'),
            'vnp_Command' => config('payments.vnpay.command'),
            'vnp_TmnCode' => config('payments.vnpay.tmn_code'),
            'vnp_Amount' => $intent->amount * 100,
            'vnp_CurrCode' => 'VND',
            'vnp_TxnRef' => $intent->transactionReference,
            'vnp_OrderInfo' => $intent->orderInfo,
            'vnp_OrderType' => config('payments.vnpay.order_type'),
            'vnp_Locale' => config('payments.vnpay.locale'),
            'vnp_ReturnUrl' => $intent->returnUrl,
            'vnp_IpAddr' => filter_var($intent->ipAddress, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
                ? $intent->ipAddress
                : '127.0.0.1',
            'vnp_CreateDate' => $now->format('YmdHis'),
            'vnp_ExpireDate' => $intent->expiresAt
                ->setTimezone(new \DateTimeZone('Asia/Ho_Chi_Minh'))
                ->format('YmdHis'),
        ];

        ksort($parameters);
        $hashData = $this->encodeParameters($parameters);
        $query = http_build_query($parameters, '', '&', PHP_QUERY_RFC1738);
        $secureHash = hash_hmac(
            'sha512',
            $hashData,
            (string) config('payments.vnpay.hash_secret'),
        );

        return rtrim((string) config('payments.vnpay.payment_url'), '?')
            .'?'.$query.'&vnp_SecureHash='.$secureHash;
    }

    public function parseCallback(array $parameters): GatewayResult
    {
        $this->ensureConfigured();

        $providedHash = (string) ($parameters['vnp_SecureHash'] ?? '');
        $merchantCode = (string) ($parameters['vnp_TmnCode'] ?? '');

        if (
            $providedHash === ''
            || ! hash_equals((string) config('payments.vnpay.tmn_code'), $merchantCode)
            || ! hash_equals($this->signCallback($parameters), strtolower($providedHash))
        ) {
            throw new InvalidArgumentException('Invalid VNPAY callback signature.');
        }

        $amount = filter_var($parameters['vnp_Amount'] ?? null, FILTER_VALIDATE_INT);
        $transactionReference = trim((string) ($parameters['vnp_TxnRef'] ?? ''));
        $providerTransactionId = trim((string) ($parameters['vnp_TransactionNo'] ?? ''));

        if ($amount === false || $amount < 1 || $transactionReference === '' || $providerTransactionId === '') {
            throw new InvalidArgumentException('VNPAY callback is missing required payment fields.');
        }

        return new GatewayResult(
            transactionReference: $transactionReference,
            amountSubunits: $amount,
            providerTransactionId: $providerTransactionId,
            responseCode: (string) ($parameters['vnp_ResponseCode'] ?? ''),
            transactionStatus: (string) ($parameters['vnp_TransactionStatus'] ?? ''),
            bankCode: isset($parameters['vnp_BankCode']) ? (string) $parameters['vnp_BankCode'] : null,
            cardType: isset($parameters['vnp_CardType']) ? (string) $parameters['vnp_CardType'] : null,
            paidAt: isset($parameters['vnp_PayDate']) ? (string) $parameters['vnp_PayDate'] : null,
        );
    }

    private function signCallback(array $parameters): string
    {
        unset($parameters['vnp_SecureHash'], $parameters['vnp_SecureHashType']);

        $parameters = array_filter(
            $parameters,
            static fn (mixed $value, string|int $key): bool => str_starts_with((string) $key, 'vnp_')
                && ! is_array($value)
                && ! is_object($value),
            ARRAY_FILTER_USE_BOTH,
        );
        ksort($parameters);

        return hash_hmac(
            'sha512',
            $this->encodeParameters($parameters),
            (string) config('payments.vnpay.hash_secret'),
        );
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function encodeParameters(array $parameters): string
    {
        $pairs = [];

        foreach ($parameters as $key => $value) {
            $pairs[] = urlencode((string) $key).'='.urlencode((string) $value);
        }

        return implode('&', $pairs);
    }

    private function ensureConfigured(): void
    {
        if (
            (string) config('payments.vnpay.tmn_code') === ''
            || (string) config('payments.vnpay.hash_secret') === ''
            || (string) config('payments.vnpay.payment_url') === ''
            || (string) config('payments.vnpay.return_url') === ''
        ) {
            throw new LogicException('VNPAY merchant settings are not configured.');
        }
    }
}
