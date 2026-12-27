<?php
/**
 * Client for the CryptoDAX invoice API.
 *
 * @author    CryptoDAX
 * @copyright 2026 CryptoDAX
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class CryptodaxException extends Exception
{
}

class CryptodaxApi
{
    /** Currencies the gateway accepts. It converts everything except USD by itself. */
    public const CURRENCIES = ['USD', 'EUR', 'GBP', 'CHF', 'CAD', 'AUD', 'NZD', 'SEK', 'NOK', 'DKK', 'PLN', 'CZK', 'HUF', 'TRY', 'AED', 'SAR', 'INR', 'JPY', 'SGD', 'HKD', 'ZAR', 'BRL', 'MXN'];

    private string $apiKey;

    public function __construct(string $apiKey)
    {
        $this->apiKey = $apiKey;
    }

    /**
     * @param array $invoice amount, currency, order_id, callback_url, success_url, cancel_url, ...
     */
    public function createInvoice(array $invoice): array
    {
        return $this->request('POST', '/invoices', $invoice);
    }

    public function getInvoice(string $invoiceId): array
    {
        return $this->request('GET', '/invoices/' . rawurlencode($invoiceId));
    }

    public static function checkoutUrl(string $invoiceId): string
    {
        return self::url() . '/invoice/' . rawurlencode($invoiceId);
    }

    /** Define CRYPTODAX_URL in config/defines_custom.inc.php to use a sandbox. */
    private static function url(): string
    {
        return defined('CRYPTODAX_URL') ? rtrim(CRYPTODAX_URL, '/') : 'https://pay.cryptodax.io';
    }

    private function request(string $method, string $path, ?array $body = null): array
    {
        $curl = curl_init(self::url() . '/api/v1' . $path);
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $this->apiKey, 'Accept: application/json', 'Content-Type: application/json'],
        ]);
        if ($body !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($body));
        }
        $response = curl_exec($curl);
        $code = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);

        $data = json_decode((string) $response, true);
        if ($code < 200 || $code >= 300 || empty($data['invoice_id'])) {
            throw new CryptodaxException(sprintf('HTTP %d: %s', $code, $error ?: json_encode($data['detail'] ?? null)));
        }

        return $data;
    }
}
