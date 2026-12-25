<?php
/**
 * @author    MEG Venture <info@megventure.com>
 * @copyright 2019-2026 MEG Venture & Consulting Ltd.
 * @license   https://opensource.org/licenses/MIT MIT License
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * 1.2.0: the storefront session of a member of staff is limited in time (30 minutes unless
 * changed), shows a banner and is recorded. Customers who sign in themselves are not affected.
 *
 * @param Module $module
 *
 * @return bool
 */
function upgrade_module_1_2_0($module)
{
    require_once dirname(__FILE__) . '/../classes/LoginAsCustomerSession.php';

    $ok = LoginAsCustomerSession::installSchema();
    foreach (array('displayHeader', 'displayBeforeBodyClosingTag', 'displayFooter', 'actionCustomerLogoutBefore') as $hook) {
        $ok = $module->registerHook($hook) && $ok;
    }
    if (Configuration::get('LOGINASCUSTOMER_SESSION') === false) {
        $ok = Configuration::updateValue('LOGINASCUSTOMER_SESSION', LoginAsCustomerSession::DEFAULT_MINUTES) && $ok;
    }

    return $ok;
}
