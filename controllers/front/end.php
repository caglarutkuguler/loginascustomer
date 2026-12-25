<?php
/**
 * @author    MEG Venture <info@megventure.com>
 * @copyright 2019-2026 MEG Venture & Consulting Ltd.
 * @license   https://opensource.org/licenses/MIT MIT License
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'loginascustomer/classes/LoginAsCustomerToken.php';
require_once _PS_MODULE_DIR_ . 'loginascustomer/classes/LoginAsCustomerSession.php';

/**
 * "End session" of the banner: signs the customer out of a session that a member of staff opened.
 * It does nothing for an ordinary customer session, and nothing without the key of the session.
 */
class LoginascustomerEndModuleFrontController extends ModuleFrontController
{
    public function __construct()
    {
        parent::__construct();
        $this->ssl = (bool) Configuration::get('PS_SSL_ENABLED');
    }

    public function postProcess()
    {
        $module = $this->module;
        $state = $module instanceof LoginAsCustomer ? $module->getStaffSession() : null;
        if ($state !== null && isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $idCustomer = (int) $this->context->customer->id;
            $key = LoginAsCustomerSession::endKey(LoginAsCustomerToken::readSecret(), $idCustomer, $state['id_session']);
            if (LoginAsCustomerSession::same($key, (string) Tools::getValue('lac_end'))) {
                $module->endStaffSession($state, 'staff');
            }
        }
        Tools::redirect('index.php');
    }
}
