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
<div class="pensopay-logos">
  {foreach from=$pensopay_logos item=logo}
    <img src="{$logo.url|escape:'htmlall':'UTF-8'}" alt="{$logo.alt|escape:'htmlall':'UTF-8'}" height="24" loading="lazy" class="pensopay-logo">
  {/foreach}
</div>
