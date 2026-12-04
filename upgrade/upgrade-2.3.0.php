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
 * Read state of the messages: the read_at column; messages from before it count as read.
 */
function upgrade_module_2_3_0(): bool
{
    $table = _DB_PREFIX_ . 'm4p_customer_message';
    $db = Db::getInstance();
    $columns = array_column($db->executeS('SHOW COLUMNS FROM `' . $table . '`') ?: [], 'Field');
    if (in_array('read_at', $columns, true)) {
        return true;
    }

    return $db->execute('ALTER TABLE `' . $table . '` ADD `read_at` DATETIME NULL DEFAULT NULL AFTER `date_add`')
        && $db->execute('UPDATE `' . $table . '` SET `read_at` = `date_add`');
}
