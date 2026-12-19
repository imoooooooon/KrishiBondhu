<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * The payment provider gave no usable answer (F26). Thrown only by SslCommerzClient.
 * $errorCode is a short, safe word that is saved on the payment. $context is for the server log only and never holds
 * the store password.
 */
class PaymentGatewayException extends RuntimeException
{
    public const NOT_CONFIGURED = 'not_configured';           // no test store in .env

    public const INVALID_CREDENTIALS = 'invalid_credentials'; // the provider does not accept the store id or password

    public const UNREACHABLE = 'unreachable';                 // no connection, or no answer in time

    public const REJECTED = 'rejected';                       // the provider refused the request

    public const INVALID_RESPONSE = 'invalid_response';       // an answer arrived but it is not usable

    /** @param  array<string, mixed>  $context */
    public function __construct(public readonly string $errorCode, public readonly array $context = [])
    {
        parent::__construct('Payment provider error: '.$errorCode);
    }
}
