{**
 * m4p_customermanager
 *
 * @author    Modules4Presta <contact@modules4presta.io>
 * @copyright 2026 Nice Code sp. z o.o. (Modules4Presta)
 * @license   https://opensource.org/licenses/MIT MIT License
 *
 * The conversation with the account manager in the customer account. Themes override it in
 * themes/<theme>/modules/m4p_customermanager/views/templates/front/messages.tpl.
 *}
{extends file='customer/page.tpl'}

{block name='page_title'}
  {l s='Messages with your account manager' d='Modules.M4pcustomermanager.Shop'}
{/block}

{block name='page_content'}
  <p class="m4p-chat__who">
    <b>{$m4p_manager.name|escape:'html':'UTF-8'}</b>
    {if $m4p_manager.email} – <a href="mailto:{$m4p_manager.email|escape:'html':'UTF-8'}">{$m4p_manager.email|escape:'html':'UTF-8'}</a>{/if}
    {if $m4p_manager.phone} – <a href="tel:{$m4p_manager.phone|replace:' ':''|escape:'html':'UTF-8'}">{$m4p_manager.phone|escape:'html':'UTF-8'}</a>{/if}
  </p>

  {if $m4p_messages}
    <ol class="m4p-thread">
      {foreach from=$m4p_messages item=m}
        <li class="m4p-thread__item{if $m.from_customer} m4p-thread__item--mine{/if}">
          <span class="m4p-thread__meta">{if $m.from_customer}{l s='You' d='Modules.M4pcustomermanager.Shop'}{else}{$m.author|escape:'html':'UTF-8'}{/if} – {$m.date_add|escape:'html':'UTF-8'}</span>
          <span class="m4p-thread__text">{$m.message|escape:'html':'UTF-8'|nl2br nofilter}</span>
        </li>
      {/foreach}
    </ol>
  {else}
    <p class="m4p-thread__empty">{l s='No messages yet.' d='Modules.M4pcustomermanager.Shop'}</p>
  {/if}

  <form method="post" action="{$m4p_message_action|escape:'html':'UTF-8'}" class="m4p-thread__form">
    <input type="hidden" name="token" value="{$m4p_token|escape:'html':'UTF-8'}">
    <label for="m4p-message">{l s='New message' d='Modules.M4pcustomermanager.Shop'}</label>
    <textarea id="m4p-message" name="m4p_message" rows="4" class="form-control" maxlength="{$m4p_message_max|intval}" required{if $m4p_message_error} aria-invalid="true" aria-describedby="m4p-message-error"{/if}>{$m4p_message_value|escape:'html':'UTF-8'}</textarea>
    {if $m4p_message_error}<p class="m4p-thread__error" id="m4p-message-error">{$m4p_message_error|escape:'html':'UTF-8'}</p>{/if}
    <button type="submit" name="submitM4pCustomerMessage" class="btn btn-primary">{l s='Send' d='Modules.M4pcustomermanager.Shop'}</button>
  </form>
{/block}
