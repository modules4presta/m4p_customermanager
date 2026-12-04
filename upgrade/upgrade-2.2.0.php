<?php

/**
 * m4p_customermanager
 *
 * @author    Modules4Presta <contact@modules4presta.io>
 * @copyright 2026 Nice Code sp. z o.o. (Modules4Presta)
 * @license   https://opensource.org/licenses/MIT MIT License
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * E-mails about new messages: on unless the shop has set otherwise.
 */
function upgrade_module_2_2_0(): bool
{
    return Configuration::hasKey(M4p_CustomerManager::CONFIG_NOTIFY)
        || Configuration::updateValue(M4p_CustomerManager::CONFIG_NOTIFY, 1);
}
