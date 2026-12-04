{**
 * m4p_customermanager
 *
 * @author    Modules4Presta <contact@modules4presta.io>
 * @copyright 2026 Nice Code sp. z o.o. (Modules4Presta)
 * @license   https://opensource.org/licenses/MIT MIT License
 *}

{if isset($m4p_manager) && $m4p_manager}
    <div class="m4p-manager-nav">
        {if $m4p_icon_tpl}{include file=$m4p_icon_tpl icon='contact-round' icon_size=18}{/if}
        <span class="m4p-manager-nav__label">{l s='Account manager:' d='Modules.M4pcustomermanager.Shop'}</span>
        <span class="m4p-manager-nav__name">{$m4p_manager.firstname|escape:'html':'UTF-8'} {$m4p_manager.lastname|escape:'html':'UTF-8'}</span>
        {if $m4p_manager.phone}
            <a class="m4p-manager-nav__link" href="tel:{$m4p_manager.phone|replace:' ':''|escape:'html':'UTF-8'}">{$m4p_manager.phone|escape:'html':'UTF-8'}</a>
        {/if}
        <a class="m4p-manager-nav__link m4p-manager-nav__mail" href="mailto:{$m4p_manager.email|escape:'html':'UTF-8'}" title="{$m4p_manager.email|escape:'html':'UTF-8'}" aria-label="{$m4p_manager.email|escape:'html':'UTF-8'}">
            {if $m4p_icon_tpl}{include file=$m4p_icon_tpl icon='mail' icon_size=16}{else}{$m4p_manager.email|escape:'html':'UTF-8'}{/if}
        </a>
    </div>
{/if}
