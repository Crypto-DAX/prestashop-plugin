{**
 * @author    CryptoDAX
 * @copyright 2026 CryptoDAX
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0
 *}
{if $is_paid}
  <p>{l s='Your crypto payment has been received. Thank you!' d='Modules.Cryptodax.Shop'}</p>
{elseif $is_waiting}
  <p>{l s='We are waiting for your crypto payment. If you have already paid, we will email you as soon as it is confirmed.' d='Modules.Cryptodax.Shop'}</p>
  <p><a class="btn btn-primary" href="{$payment_url|escape:'htmlall':'UTF-8'}">{l s='Open the payment page' d='Modules.Cryptodax.Shop'}</a></p>
{else}
  <p>{l s='This order has not been paid. Please contact us if you have already sent the payment.' d='Modules.Cryptodax.Shop'}</p>
{/if}
