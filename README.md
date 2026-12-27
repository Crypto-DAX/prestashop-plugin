# CryptoDAX for PrestaShop

Accept crypto payments in PrestaShop 8 and 9. Prices can be in USD, EUR, GBP or 20 other currencies; CryptoDAX converts them to USD when the invoice is created.

1. In the CryptoDAX dashboard, save the shop's address as your website.
2. Download [cryptodax-prestashop.zip](https://github.com/Crypto-DAX/prestashop-plugin/releases/latest/download/cryptodax-prestashop.zip), upload it under **Modules > Module Manager** and open **Configure**. Do not use GitHub's "Source code" zip; PrestaShop does not accept it.
3. Enter the API key and the webhook secret.
4. Let a cron job open the URL shown on that page every 5 minutes. It catches lost notifications.

| CryptoDAX invoice | PrestaShop order |
|---|---|
| waiting | Awaiting crypto payment |
| paid, overpaid | Payment accepted |
| paid, but the price differs from the order | Payment error |
| expired, cancelled | Canceled |

The smallest payment is 10 USD. Refunds are sent from the CryptoDAX dashboard.

## New release

1. Change `$this->version` in `cryptodax.php`, commit and push.
2. Publish a GitHub release with the same version as its tag, for example `v1.0.1`. The zip is built and attached to it automatically.
