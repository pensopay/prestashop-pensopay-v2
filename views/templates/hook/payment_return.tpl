{**
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License version 3.0
 * that is bundled with this package in the file LICENSE.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/AFL-3.0
 *
 * @author    Pensopay <support@pensopay.com>
 * @copyright Since 2026 Pensopay
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 *}
<section class="pensopay-payment-return{if $pensopay_payment_return.pending} pensopay-payment-return--pending{/if}">
  <h3 class="pensopay-payment-return__title">{$pensopay_payment_return.title|escape:'html':'UTF-8'}</h3>
  {if $pensopay_payment_return.message}
    <p class="pensopay-payment-return__message">{$pensopay_payment_return.message|escape:'html':'UTF-8'}</p>
  {/if}
  {if $pensopay_payment_return.details}
    <dl class="pensopay-payment-return__details">
      {foreach $pensopay_payment_return.details as $detail}
        <dt>{$detail.label|escape:'html':'UTF-8'}</dt>
        <dd>{$detail.value|escape:'html':'UTF-8'}</dd>
      {/foreach}
    </dl>
  {/if}
</section>
