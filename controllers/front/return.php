<?php
/**
 * @author    CryptoDAX
 * @copyright 2026 CryptoDAX
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

/** The buyer comes back from the CryptoDAX payment page. */
class CryptodaxReturnModuleFrontController extends ModuleFrontController
{
    /** @var Cryptodax */
    public $module;

    public function postProcess()
    {
        $cart = new Cart((int) Tools::getValue('id_cart'));
        if (!Validate::isLoadedObject($cart) || !hash_equals((string) $cart->secure_key, (string) Tools::getValue('key'))) {
            Tools::redirect($this->context->link->getPageLink('index'));
        }

        try {
            $this->module->syncCart((int) $cart->id);
        } catch (CryptodaxException $e) {
            PrestaShopLogger::addLog('CryptoDAX: ' . $e->getMessage(), 2, null, 'Cart', $cart->id);
        }

        Tools::redirect($this->context->link->getPageLink('order-confirmation', null, null, [
            'id_cart' => $cart->id,
            'id_module' => $this->module->id,
            'id_order' => Order::getIdByCartId($cart->id),
            'key' => $cart->secure_key,
        ]));
    }
}
