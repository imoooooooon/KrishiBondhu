<?php

namespace App\Services;

use App\Exceptions\PaymentGatewayException;
use App\Models\Payment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * The only class that talks to SSLCommerz, the payment provider (F26). It knows the provider's addresses and field
 * names and nothing about our order rules; those are in PaymentService.
 *
 * Only the TEST environment is used: its address is fixed in config/services.php and there is no switch to the live one.
 * The buyer's real name, phone number, email and address are never sent. The provider requires those fields, so they get
 * the placeholder values below. Card details are typed on the provider's own page and never pass through this website.
 */
class SslCommerzClient
{
    /** Required by the provider, not needed for a test payment. example.com can never receive mail. */
    private const PLACEHOLDER_BUYER = [
        'cus_name' => 'Test buyer', 'cus_email' => 'buyer@example.com', 'cus_phone' => '01000000000',
        'cus_add1' => 'Dhaka', 'cus_city' => 'Dhaka', 'cus_postcode' => '1000', 'cus_country' => 'Bangladesh',
    ];

    public function isConfigured(): bool
    {
        return filled(config('services.sslcommerz.store_id')) && filled(config('services.sslcommerz.store_password'));
    }

    /**
     * Ask the provider to open a payment page for this attempt.
     *
     * @return string the address of the provider's page, where the buyer chooses card, mobile or internet banking
     *
     * @throws PaymentGatewayException
     */
    public function openPaymentPage(Payment $payment): string
    {
        if (! $this->isConfigured()) {
            throw new PaymentGatewayException(PaymentGatewayException::NOT_CONFIGURED);
        }

        $config = config('services.sslcommerz');
        try {
            $response = Http::asForm()->acceptJson()
                ->connectTimeout((int) $config['connect_timeout'])->timeout((int) $config['timeout'])
                ->post($config['base_url'].'/gwprocess/v4/api.php', [
                    'store_id' => $config['store_id'], 'store_passwd' => $config['store_password'],
                    'tran_id' => $payment->reference, 'total_amount' => $payment->amount, 'currency' => 'BDT',
                    'success_url' => route('payments.callback.success'), 'fail_url' => route('payments.callback.fail'),
                    'cancel_url' => route('payments.callback.cancel'), 'ipn_url' => route('payments.ipn'),
                    'product_name' => 'Farm order', 'product_category' => 'agriculture', 'product_profile' => 'physical-goods',
                    'shipping_method' => 'NO', 'num_of_item' => 1, 'emi_option' => 0,
                ] + self::PLACEHOLDER_BUYER);
        } catch (ConnectionException) {
            throw new PaymentGatewayException(PaymentGatewayException::UNREACHABLE);
        }

        if ($response->failed()) {
            throw new PaymentGatewayException(PaymentGatewayException::UNREACHABLE, ['http_status' => $response->status()]);
        }

        $answer = $response->json();
        if (! is_array($answer)) {
            throw new PaymentGatewayException(PaymentGatewayException::INVALID_RESPONSE, ['reason' => 'answer is not JSON']);
        }
        if (strtoupper((string) ($answer['status'] ?? '')) !== 'SUCCESS') {
            $reason = Str::limit((string) ($answer['failedreason'] ?? ''), 200);

            throw new PaymentGatewayException(Str::contains($reason, 'Store Credential', ignoreCase: true)
                ? PaymentGatewayException::INVALID_CREDENTIALS : PaymentGatewayException::REJECTED, ['provider_message' => $reason]);
        }

        $page = (string) ($answer['GatewayPageURL'] ?? '');
        if (! $this->isProviderAddress($page)) {
            throw new PaymentGatewayException(PaymentGatewayException::INVALID_RESPONSE, ['reason' => 'no usable payment page address']);
        }

        return $page;
    }

    /** We send the buyer to this address, so it must be a secure page of the provider and nothing else. */
    private function isProviderAddress(string $url): bool
    {
        return parse_url($url, PHP_URL_SCHEME) === 'https'
            && Str::endsWith('.'.strtolower((string) parse_url($url, PHP_URL_HOST)), '.sslcommerz.com');
    }
}
