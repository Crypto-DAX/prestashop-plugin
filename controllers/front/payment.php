<?php
/**
 * @author    CryptoDAX
 * @copyright 2026 CryptoDAX
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

/** The buyer clicked "Place order". */
class CryptodaxPaymentModuleFrontController extends ModuleFrontController
{
    /** @var Cryptodax */
    public $module;

    public function postProcess()
    {
        $cart = $this->context->cart;
        $isReady = $cart->id_customer && $cart->id_address_delivery && $cart->id_address_invoice
            && $cart->secure_key === $this->context->customer->secure_key
            && !$cart->orderExists()
            && $this->module->isAvailable($cart)
            && in_array($this->module->name, array_column(Module::getPaymentModules(), 'name'), true);
        if (!$isReady) {
            Tools::redirect($this->context->link->getPageLink('order'));
        }

        try {
            $paymentUrl = $this->module->startPayment($cart);
        } catch (CryptodaxException $e) {
            PrestaShopLogger::addLog('CryptoDAX: ' . $e->getMessage(), 3, null, 'Cart', $cart->id);
            $this->errors[] = $this->trans('The crypto payment could not be started. Crypto payments start at 10 USD. Please try again or choose another payment method.', [], 'Modules.Cryptodax.Shop');
            $this->redirectWithNotifications($this->context->link->getPageLink('order'));

            return;
        }
        Tools::redirect($paymentUrl);
    }
}
