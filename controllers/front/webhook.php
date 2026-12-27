<?php
/**
 * @author    CryptoDAX
 * @copyright 2026 CryptoDAX
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

/** Payment notifications sent by CryptoDAX. */
class CryptodaxWebhookModuleFrontController extends ModuleFrontController
{
    /** @var Cryptodax */
    public $module;

    public function postProcess()
    {
        $secret = (string) Configuration::get('CRYPTODAX_WEBHOOK_SECRET');
        $signature = hash_hmac('sha256', (string) file_get_contents('php://input'), $secret);
        if ($secret === '' || !hash_equals($signature, $_SERVER['HTTP_X_WEBHOOK_SIGNATURE'] ?? '')) {
            $this->answer(401);
        }

        try {
            $this->module->syncCart((int) Tools::getValue('id_cart'));
        } catch (CryptodaxException $e) {
            PrestaShopLogger::addLog('CryptoDAX: ' . $e->getMessage(), 2);
            $this->answer(503); // CryptoDAX sends the webhook again.
        }
        $this->answer(200);
    }

    private function answer(int $code): void
    {
        http_response_code($code);
        header('Content-Type: application/json');
        exit(json_encode(['ok' => $code === 200]));
    }
}
