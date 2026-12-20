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
        $answer = $this->request('post', '/gwprocess/v4/api.php', [
            'tran_id' => $payment->reference, 'total_amount' => $payment->amount, 'currency' => 'BDT',
            'success_url' => route('payments.callback.success'), 'fail_url' => route('payments.callback.fail'),
            'cancel_url' => route('payments.callback.cancel'), 'ipn_url' => route('payments.ipn'),
            'product_name' => 'Farm order', 'product_category' => 'agriculture', 'product_profile' => 'physical-goods',
            'shipping_method' => 'NO', 'num_of_item' => 1, 'emi_option' => 0,
        ] + self::PLACEHOLDER_BUYER);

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

    /**
     * Ask the provider what it knows about a finished payment. This answer, never the buyer's browser, decides whether
     * an order is paid.
     *
     * @param  string  $validationId  the provider's val_id
     * @return array{valid: bool, reference: string, amount: string, currency: string, risky: bool, bank_transaction_id: ?string, method: ?string}
     *
     * @throws PaymentGatewayException
     */
    public function validate(string $validationId): array
    {
        $answer = $this->request('get', '/validator/api/validationserverAPI.php', ['val_id' => $validationId, 'v' => 1, 'format' => 'json']);

        return [
            'valid' => in_array($answer['status'] ?? null, ['VALID', 'VALIDATED'], true), // VALIDATED: asked before
            'reference' => trim((string) ($answer['tran_id'] ?? '')),
            'amount' => trim((string) ($answer['currency_amount'] ?? '')),
            'currency' => trim((string) ($answer['currency_type'] ?? '')),
            'risky' => (string) ($answer['risk_level'] ?? '1') !== '0', // no risk level in the answer counts as risky
            'bank_transaction_id' => Str::limit((string) ($answer['bank_tran_id'] ?? ''), 100, '') ?: null,
            // Only the kind of card or wallet. Digits are removed, so a card number could never be saved here.
            'method' => Str::limit(trim((string) preg_replace('/[^\p{L} .&()-]/u', '', (string) ($answer['card_type'] ?? ''))), 60, '') ?: null,
        ];
    }

    /**
     * Look an attempt up by our own reference, when the buyer never came back or the connection was lost.
     *
     * The sandbox answers with one record (seen on 2026-12-20): VALID with a val_id when paid, NO_TRANSACTION_FOUND for
     * an unknown reference, and FAILED both for a refused payment and for one the buyer has not finished. A list of
     * records under "element" is also read, in case several tries are returned: a successful one counts, else the last.
     *
     * @return array{status: string, validation_id: ?string}|null null when the provider has no payment for it
     *
     * @throws PaymentGatewayException
     */
    public function find(string $reference): ?array
    {
        $answer = $this->request('get', '/validator/api/merchantTransIDvalidationAPI.php', ['tran_id' => $reference, 'format' => 'json']);
        $found = collect(is_array($answer['element'] ?? null) ? $answer['element'] : [$answer])
            ->filter(fn ($row) => is_array($row) && is_string($row['status'] ?? null) && $row['status'] !== 'NO_TRANSACTION_FOUND');
        $row = $found->first(fn ($row) => in_array($row['status'], ['VALID', 'VALIDATED'], true)) ?? $found->last();

        return $row === null ? null : ['status' => $row['status'], 'validation_id' => ($row['val_id'] ?? null) ?: null];
    }

    /**
     * One call to the provider with the store's id and password added. Errors never contain the address, because the
     * provider wants the password in it for the two checks above.
     *
     * @return array<string, mixed>
     *
     * @throws PaymentGatewayException
     */
    private function request(string $verb, string $path, array $fields): array
    {
        if (! $this->isConfigured()) {
            throw new PaymentGatewayException(PaymentGatewayException::NOT_CONFIGURED);
        }

        $config = config('services.sslcommerz');
        try {
            $response = Http::asForm()->acceptJson()
                ->connectTimeout((int) $config['connect_timeout'])->timeout((int) $config['timeout'])
                ->{$verb}($config['base_url'].$path, ['store_id' => $config['store_id'], 'store_passwd' => $config['store_password']] + $fields);
        } catch (ConnectionException) {
            throw new PaymentGatewayException(PaymentGatewayException::UNREACHABLE);
        }

        if ($response->failed()) {
            throw new PaymentGatewayException(PaymentGatewayException::UNREACHABLE, ['http_status' => $response->status()]);
        }
        if (! is_array($response->json())) {
            throw new PaymentGatewayException(PaymentGatewayException::INVALID_RESPONSE, ['reason' => 'answer is not JSON']);
        }

        return $response->json();
    }

    /** We send the buyer to this address, so it must be a secure page of the provider and nothing else. */
    private function isProviderAddress(string $url): bool
    {
        return parse_url($url, PHP_URL_SCHEME) === 'https'
            && Str::endsWith('.'.strtolower((string) parse_url($url, PHP_URL_HOST)), '.sslcommerz.com');
    }
}
