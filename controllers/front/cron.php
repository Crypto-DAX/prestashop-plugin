<?php
/**
 * @author    CryptoDAX
 * @copyright 2026 CryptoDAX
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

/** Opened by the shop's cron job. */
class CryptodaxCronModuleFrontController extends ModuleFrontController
{
    /** @var Cryptodax */
    public $module;

    public function postProcess()
    {
        if (!hash_equals((string) Configuration::getGlobalValue('CRYPTODAX_CRON_TOKEN'), (string) Tools::getValue('token'))) {
            http_response_code(403);
            exit;
        }
        try {
            $this->module->syncWaitingOrders();
        } catch (CryptodaxException $e) {
            http_response_code(503);
            exit($e->getMessage());
        }
        exit('OK');
    }
}
