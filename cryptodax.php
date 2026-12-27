<?php
/**
 * CryptoDAX Payment Gateway for PrestaShop
 *
 * 1. The buyer chooses crypto: an invoice and an order "Awaiting crypto payment" are created.
 * 2. The buyer pays on the CryptoDAX page.
 * 3. A webhook, the buyer's return or the cron URL calls syncCart(), which asks the API
 *    for the real invoice status. Nothing a caller sends is trusted.
 *
 * @author    CryptoDAX
 * @copyright 2026 CryptoDAX
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/src/CryptodaxApi.php';

use PrestaShop\PrestaShop\Core\Payment\PaymentOption;

class Cryptodax extends PaymentModule
{
    public function __construct()
    {
        $this->name = 'cryptodax';
        $this->tab = 'payments_gateways';
        $this->version = '1.0.0';
        $this->author = 'CryptoDAX';
        $this->bootstrap = true;
        $this->currencies = true;
        $this->currencies_mode = 'checkbox';
        $this->controllers = ['payment', 'webhook', 'return', 'cron'];
        $this->ps_versions_compliancy = ['min' => '8.0.0', 'max' => '9.99.99'];
        parent::__construct();

        $this->displayName = 'CryptoDAX';
        $this->description = $this->trans('Accept crypto payments with CryptoDAX.', [], 'Modules.Cryptodax.Admin');
    }

    public function isUsingNewTranslationSystem()
    {
        return true;
    }

    /* ---------------------------------------------------------------- Install */

    public function install()
    {
        return parent::install()
            && $this->registerHook(['paymentOptions', 'displayPaymentReturn'])
            && $this->createOrderState()
            && Configuration::updateGlobalValue('CRYPTODAX_CRON_TOKEN', bin2hex(random_bytes(16)))
            && Db::getInstance()->execute(
                'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'cryptodax_invoice` (
                    `id_cart` INT UNSIGNED NOT NULL PRIMARY KEY,
                    `invoice_id` VARCHAR(64) NOT NULL
                ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4'
            );
    }

    /** The order state and the invoice table stay, because existing orders use them. */
    public function uninstall()
    {
        return Configuration::deleteByName('CRYPTODAX_API_KEY')
            && Configuration::deleteByName('CRYPTODAX_WEBHOOK_SECRET')
            && Configuration::deleteByName('CRYPTODAX_CRON_TOKEN')
            && parent::uninstall();
    }

    private function createOrderState()
    {
        if (Validate::isLoadedObject(new OrderState($this->awaitingStateId()))) {
            return true;
        }
        $state = new OrderState();
        $state->name = array_fill_keys(Language::getIDs(false), 'Awaiting crypto payment');
        $state->module_name = $this->name;
        $state->color = '#34209E';
        $state->unremovable = true;

        return $state->add() && Configuration::updateGlobalValue('CRYPTODAX_OS_AWAITING', $state->id);
    }

    private function awaitingStateId(): int
    {
        return (int) Configuration::getGlobalValue('CRYPTODAX_OS_AWAITING');
    }

    /* --------------------------------------------------------------- Settings */

    public function getContent()
    {
        $message = '';
        if (Tools::isSubmit('submitCryptodax')) {
            foreach (['CRYPTODAX_API_KEY', 'CRYPTODAX_WEBHOOK_SECRET'] as $name) {
                $value = trim((string) Tools::getValue($name));
                if ($value !== '') {
                    Configuration::updateValue($name, $value);
                }
            }
            $message = $this->displayConfirmation($this->trans('Settings saved.', [], 'Modules.Cryptodax.Admin'));
        }

        return $message . $this->renderSettingsForm();
    }

    private function renderSettingsForm(): string
    {
        $cronUrl = $this->context->link->getModuleLink($this->name, 'cron', ['token' => Configuration::getGlobalValue('CRYPTODAX_CRON_TOKEN')]);
        $saved = $this->trans('Saved. Leave empty to keep it.', [], 'Modules.Cryptodax.Admin');

        $form = new HelperForm();
        $form->module = $this;
        $form->submit_action = 'submitCryptodax';
        $form->currentIndex = $this->context->link->getAdminLink('AdminModules', false, [], ['configure' => $this->name]);
        $form->token = Tools::getAdminTokenLite('AdminModules');
        $form->fields_value = ['CRYPTODAX_API_KEY' => '', 'CRYPTODAX_WEBHOOK_SECRET' => ''];

        return $form->generateForm([['form' => [
            'legend' => ['title' => 'CryptoDAX'],
            'description' => $this->trans('The website saved in your CryptoDAX dashboard must match this shop. To catch lost notifications, let a cron job open this URL every 5 minutes:', [], 'Modules.Cryptodax.Admin') . ' ' . $cronUrl,
            'input' => [
                [
                    'type' => 'password',
                    'name' => 'CRYPTODAX_API_KEY',
                    'label' => $this->trans('API key', [], 'Modules.Cryptodax.Admin'),
                    'desc' => Configuration::get('CRYPTODAX_API_KEY') ? $saved : '',
                ],
                [
                    'type' => 'password',
                    'name' => 'CRYPTODAX_WEBHOOK_SECRET',
                    'label' => $this->trans('Webhook secret', [], 'Modules.Cryptodax.Admin'),
                    'desc' => Configuration::get('CRYPTODAX_WEBHOOK_SECRET') ? $saved : '',
                ],
            ],
            'submit' => ['title' => $this->trans('Save', [], 'Admin.Actions')],
        ]]]);
    }

    /* --------------------------------------------------------------- Checkout */

    public function hookPaymentOptions($params)
    {
        if (!$this->isAvailable($params['cart'])) {
            return [];
        }
        $option = new PaymentOption();
        $option->setModuleName($this->name)
            ->setCallToActionText($this->trans('Pay with crypto', [], 'Modules.Cryptodax.Shop'))
            ->setAction($this->context->link->getModuleLink($this->name, 'payment'));

        return [$option];
    }

    public function isAvailable(Cart $cart): bool
    {
        $currency = new Currency($cart->id_currency);
        $enabledForModule = array_column($this->getCurrency($cart->id_currency) ?: [], 'id_currency');

        return $this->active
            && Configuration::get('CRYPTODAX_API_KEY')
            && in_array($currency->iso_code, CryptodaxApi::CURRENCIES, true)
            && in_array($currency->id, $enabledForModule);
    }

    /**
     * Create the invoice first: if that fails, the buyer still has the cart.
     *
     * @return string URL of the CryptoDAX payment page
     */
    public function startPayment(Cart $cart): string
    {
        $total = (float) $cart->getOrderTotal(true, Cart::BOTH);
        $currency = new Currency($cart->id_currency);
        $returnUrl = $this->context->link->getModuleLink($this->name, 'return', ['id_cart' => $cart->id, 'key' => $cart->secure_key]);

        $invoice = $this->api()->createInvoice([
            'amount' => number_format($total, 2, '.', ''),
            'currency' => $currency->iso_code,
            'order_id' => 'PS' . $cart->id . 'T' . time(), // Letters and digits only, new for every attempt.
            'description' => sprintf('Cart #%d at %s', $cart->id, Configuration::get('PS_SHOP_NAME')),
            'callback_url' => $this->context->link->getModuleLink($this->name, 'webhook', ['id_cart' => $cart->id]),
            'success_url' => $returnUrl,
            'cancel_url' => $returnUrl,
            'expire_minutes' => 30,
        ]);

        Db::getInstance()->insert('cryptodax_invoice', [
            'id_cart' => (int) $cart->id,
            'invoice_id' => pSQL($invoice['invoice_id']),
        ], false, true, Db::REPLACE);

        $this->validateOrder($cart->id, $this->awaitingStateId(), $total, $this->displayName, null, [], $currency->id, false, $cart->secure_key);

        return CryptodaxApi::checkoutUrl($invoice['invoice_id']);
    }

    public function hookDisplayPaymentReturn($params)
    {
        $order = $params['order'];
        if ($order->module !== $this->name) {
            return '';
        }
        $this->context->smarty->assign([
            'is_paid' => $order->hasBeenPaid(),
            'is_waiting' => (int) $order->current_state === $this->awaitingStateId(),
            'payment_url' => CryptodaxApi::checkoutUrl($this->invoiceId($order->id_cart)),
        ]);

        return $this->fetch('module:cryptodax/views/templates/hook/payment_return.tpl');
    }

    /* -------------------------------------------------------- Payment updates */

    private function api(): CryptodaxApi
    {
        return new CryptodaxApi((string) Configuration::get('CRYPTODAX_API_KEY'));
    }

    private function invoiceId(int $cartId): string
    {
        return (string) Db::getInstance()->getValue(
            'SELECT `invoice_id` FROM `' . _DB_PREFIX_ . 'cryptodax_invoice` WHERE `id_cart` = ' . (int) $cartId
        );
    }

    /** Backup for lost webhooks: check every order that is still waiting. */
    public function syncWaitingOrders(): void
    {
        $carts = Db::getInstance()->executeS(
            'SELECT DISTINCT `id_cart` FROM `' . _DB_PREFIX_ . 'orders`
            WHERE `module` = "cryptodax" AND `current_state` = ' . $this->awaitingStateId() . '
            AND `id_shop` = ' . (int) $this->context->shop->id . ' ORDER BY `id_cart` DESC LIMIT 50'
        );
        foreach ($carts as $cart) {
            $this->syncCart((int) $cart['id_cart']);
        }
    }

    /**
     * Bring the orders of a cart in line with its invoice. PrestaShop can split one cart into several orders.
     *
     * @throws CryptodaxException when the API could not be reached
     */
    public function syncCart(int $cartId): void
    {
        $invoiceId = $this->invoiceId($cartId);
        if ($invoiceId === '') {
            return;
        }

        // The webhook and the returning buyer often arrive together; only one may change the orders.
        $db = Db::getInstance();
        $lock = pSQL(_DB_NAME_ . _DB_PREFIX_ . 'cryptodax' . $cartId);
        if (!$db->getValue('SELECT GET_LOCK("' . $lock . '", 15)', false)) {
            throw new CryptodaxException('Cart ' . $cartId . ' is busy');
        }
        try {
            $orders = $this->openOrders($cartId);
            if ($orders) {
                $this->applyInvoice($orders, $this->api()->getInvoice($invoiceId));
            }
        } finally {
            $db->getValue('SELECT RELEASE_LOCK("' . $lock . '")', false);
        }
    }

    /**
     * Orders that a crypto payment may still complete. A cancelled one counts: the buyer may pay late.
     *
     * @return Order[]
     */
    private function openOrders(int $cartId): array
    {
        $rows = Db::getInstance()->executeS(
            'SELECT `id_order` FROM `' . _DB_PREFIX_ . 'orders`
            WHERE `module` = "cryptodax" AND `id_cart` = ' . $cartId . '
            AND `current_state` IN (' . $this->awaitingStateId() . ', ' . (int) Configuration::get('PS_OS_CANCELED') . ')',
            true,
            false
        );

        return array_map(static fn (array $row) => new Order((int) $row['id_order']), $rows);
    }

    /** @param Order[] $orders */
    private function applyInvoice(array $orders, array $invoice): void
    {
        if (in_array($invoice['status'], ['paid', 'overpaid'], true)) {
            $total = array_sum(array_map(static fn (Order $order) => (float) $order->total_paid, $orders));
            $samePrice = $invoice['order_currency'] === (new Currency($orders[0]->id_currency))->iso_code
                && abs((float) $invoice['order_amount'] - $total) < 0.005;
            $newState = (int) Configuration::get($samePrice ? 'PS_OS_PAYMENT' : 'PS_OS_ERROR');
        } elseif (in_array($invoice['status'], ['expired', 'cancelled'], true)) {
            $newState = (int) Configuration::get('PS_OS_CANCELED');
        } else {
            return;
        }

        foreach ($orders as $order) {
            if ((int) $order->current_state === $newState) {
                continue;
            }
            $history = new OrderHistory();
            $history->id_order = $order->id;
            $history->changeIdOrderState($newState, $order, true);
            $history->addWithemail();

            foreach ($order->getOrderPayments() as $payment) {
                $payment->transaction_id = $invoice['invoice_id'];
                $payment->update();
            }
        }
    }
}
