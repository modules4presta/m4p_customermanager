<?php

declare(strict_types=1);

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

function upgrade_module_2_1_0(): bool
{
    $table = _DB_PREFIX_ . 'm4p_employee_phone';
    $db = Db::getInstance();
    $columns = array_column($db->executeS('SHOW COLUMNS FROM `' . $table . '`') ?: [], 'Field');

    if (!in_array('email', $columns, true)
        && !$db->execute('ALTER TABLE `' . $table . '` ADD `email` VARCHAR(255) NOT NULL DEFAULT \'\' AFTER `phone`')) {
        return false;
    }
    if (!in_array('photo', $columns, true)
        && !$db->execute('ALTER TABLE `' . $table . '` ADD `photo` VARCHAR(64) NOT NULL DEFAULT \'\' AFTER `email`')) {
        return false;
    }

    foreach ([M4p_CustomerManager::CONFIG_DEFAULT_EMPLOYEE => 0, M4p_CustomerManager::CONFIG_SHOW_NAV => 1, M4p_CustomerManager::CONFIG_SHOW_MESSAGES => 1] as $key => $default) {
        if (!Configuration::hasKey($key) && !Configuration::updateValue($key, $default)) {
            return false;
        }
    }

    return true;
}
