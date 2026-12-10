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
{extends file='page.tpl'}

{block name='page_content'}
  <section id="pensopay-processing"
           class="pensopay-processing"
           data-status-url="{$pensopay_status_url|escape:'html':'UTF-8'}"
           data-interval="{$pensopay_poll_interval|intval}"
           data-tries="{$pensopay_poll_tries|intval}">
    <p class="pensopay-processing__title pensopay-processing-waiting">{$pensopay_processing_text|escape:'html':'UTF-8'}</p>
    <p class="pensopay-processing-timeout" hidden>{$pensopay_timeout_text|escape:'html':'UTF-8'}</p>
    <noscript><p>{$pensopay_timeout_text|escape:'html':'UTF-8'}</p></noscript>
  </section>
{/block}
