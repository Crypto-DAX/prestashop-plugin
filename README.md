# CryptoDAX for PrestaShop

Accept crypto payments in PrestaShop 8 and 9. Prices can be in USD, EUR, GBP or 20 other currencies; CryptoDAX converts them to USD when the invoice is created.

1. In the CryptoDAX dashboard, save the shop's address as your website.
2. Upload the zip under **Modules > Module Manager** and open **Configure**.
3. Enter the API key and the webhook secret.
4. Let a cron job open the URL shown on that page every 5 minutes. It catches lost notifications.

| CryptoDAX invoice | PrestaShop order |
|---|---|
| waiting | Awaiting crypto payment |
| paid, overpaid | Payment accepted |
| paid, but the price differs from the order | Payment error |
| expired, cancelled | Canceled |

The smallest payment is 10 USD. Refunds are sent from the CryptoDAX dashboard.
