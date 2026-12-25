<?php
/**
 * Login As Customer - One-Click Support Access
 *
 * @author    MEG Venture <info@megventure.com>
 * @copyright 2019-2026 MEG Venture
 * @license   https://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'loginascustomer/classes/LoginAsCustomerToken.php';
require_once _PS_MODULE_DIR_ . 'loginascustomer/classes/LoginAsCustomerSession.php';

class LoginascustomerLoginModuleFrontController extends ModuleFrontController
{
    public function __construct()
    {
        parent::__construct();
        // Force HTTPS only when the shop actually has SSL enabled; forcing it on
        // a plain-HTTP shop would break the redirect (see the hepsiburada note).
        $this->ssl = (bool) Configuration::get('PS_SSL_ENABLED');
    }

    public function init()
    {
        $this->display_column_left = false;
        $this->display_column_right = false;

        parent::init();
    }

    public function initContent()
    {
        parent::initContent();

        if (!Module::isInstalled('loginascustomer') || !Module::isEnabled('loginascustomer')) {
            Tools::redirect('index.php');
        }

        $idCustomer = (int) Tools::getValue('id_customer');
        $idEmployee = (int) Tools::getValue('id_employee');
        $token = Tools::getValue('lac_token');

        if ($idCustomer <= 0 || $idEmployee <= 0) {
            Tools::redirect('index.php');
        }

        // Employee must still exist and be active — a fired staffer's link must die.
        $employee = new Employee($idEmployee);
        if (!Validate::isLoadedObject($employee) || !(bool) $employee->active) {
            Tools::redirect('index.php');
        }

        // Multistore: the customer must be able to log in on THIS shop, by the same
        // rule core applies to a customer login (own shop, or own shop group when the
        // group shares its customers). Checked before the jti is claimed so a link
        // opened on the wrong domain is refused without being burned.
        $idShop = (int) $this->context->shop->id;
        if (LoginAsCustomerToken::multistoreActive()) {
            $target = new Customer($idCustomer);
            if (!Validate::isLoadedObject($target) || !LoginAsCustomerToken::customerBelongsToCurrentShop($target)) {
                if (class_exists('PrestaShopLogger')) {
                    PrestaShopLogger::addLog(
                        sprintf(
                            'Login As Customer: refused cross-shop connect (employee #%d, customer #%d, shop #%d)',
                            $idEmployee,
                            $idCustomer,
                            $idShop
                        ),
                        2,
                        null,
                        'Customer',
                        $idCustomer,
                        true,
                        $idEmployee
                    );
                }
                Tools::redirect('index.php');
            }

            // The employee must (still) be allowed to manage the customer's own shop:
            // Employee::hasAuthOnShop() is true for a super administrator and for an
            // employee associated with that shop. Also checked here, not only when the
            // link is minted, so a revoked shop association stops outstanding links.
            if (!LoginAsCustomerToken::employeeMayAccessShop($employee, (int) $target->id_shop)) {
                if (class_exists('PrestaShopLogger')) {
                    PrestaShopLogger::addLog(
                        sprintf(
                            'Login As Customer: refused, employee #%d has no access to shop #%d of customer #%d',
                            $idEmployee,
                            (int) $target->id_shop,
                            $idCustomer
                        ),
                        2,
                        null,
                        'Customer',
                        $idCustomer,
                        true,
                        $idEmployee
                    );
                }
                Tools::redirect('index.php');
            }
        }

        // redeem() validates HMAC+TTL (+ shop binding with multistore) and atomically
        // marks the jti used (single-use).
        $redeem = LoginAsCustomerToken::redeem($idCustomer, $idEmployee, $token, $idShop);
        if ($redeem['status'] === 'already_used' && !empty($redeem['jti']) && class_exists('PrestaShopLogger')) {
            // Same jti twice is the merchant-facing replay signal (disclosure audit sentence).
            PrestaShopLogger::addLog(
                sprintf(
                    'Login As Customer: rejected replay of jti %s (employee #%d, customer #%d)',
                    $redeem['jti'],
                    $idEmployee,
                    $idCustomer
                ),
                2,
                null,
                'Customer',
                $idCustomer,
                true,
                $idEmployee > 0 ? $idEmployee : null
            );
        }
        if ($redeem['status'] === 'schema_missing' && class_exists('PrestaShopLogger')) {
            PrestaShopLogger::addLog(
                'Login As Customer: loginascustomer_used table missing; connect refused',
                3,
                null,
                'Module',
                null,
                true,
                $idEmployee > 0 ? $idEmployee : null
            );
        }
        if ($redeem['status'] !== 'consumed') {
            Tools::redirect('index.php');
        }

        $customer = new Customer($idCustomer);
        if (!Validate::isLoadedObject($customer) || !(bool) $customer->active) {
            Tools::redirect('index.php');
        }

        $customer->logged = 1;

        // Context::updateCustomer() is PrestaShop's own login mechanism on every
        // version 1.6 -> 9: it sets the cookie, associates the cart and, on the
        // versions that need it, registers the CustomerSession. Using it means
        // this module logs in exactly the way core does instead of hand-poking
        // cookie fields (which is what the 1.x module did and what broke on the
        // customer-session versions).
        if (method_exists($this->context, 'updateCustomer')) {
            $this->context->updateCustomer($customer);
        } else {
            $this->context->cookie->id_customer = (int) $customer->id;
            $this->context->cookie->customer_lastname = $customer->lastname;
            $this->context->cookie->customer_firstname = $customer->firstname;
            $this->context->cookie->passwd = $customer->passwd;
            $this->context->cookie->email = $customer->email;
            $this->context->cookie->is_guest = $customer->isGuest();
            $this->context->cookie->logged = 1;
            $this->context->customer = $customer;
        }

        // The session is limited in time and marked, so the storefront can show the staff banner
        // and sign the customer out when the time is over. The marks are signed for this customer.
        if (isset($this->context->cookie)) {
            $now = time();
            $until = $now + 60 * LoginAsCustomerSession::minutes(Configuration::get('LOGINASCUSTOMER_SESSION'));
            $idSession = LoginAsCustomerSession::start($idEmployee, $idCustomer, $idShop, $now, $until);
            $this->context->cookie->lac_until = $until;
            $this->context->cookie->lac_emp = $idEmployee;
            $this->context->cookie->lac_sid = $idSession;
            $this->context->cookie->lac_sig = LoginAsCustomerSession::sign(
                LoginAsCustomerToken::readSecret(),
                $idCustomer,
                $idEmployee,
                $until,
                $idSession
            );
        }
        if (isset($this->context->cookie)) {
            $this->context->cookie->write();
        }

        // Audit trail: who impersonated whom, with jti for replay correlation.
        if (class_exists('PrestaShopLogger')) {
            PrestaShopLogger::addLog(
                sprintf(
                    'Login As Customer: employee #%d connected as customer #%d (%s) jti=%s',
                    $idEmployee,
                    $idCustomer,
                    $customer->email,
                    $redeem['jti']
                ),
                1,
                null,
                'Customer',
                $idCustomer,
                true,
                $idEmployee > 0 ? $idEmployee : null
            );
        }

        $landing = Configuration::get('LOGINASCUSTOMER_LANDING') === 'index'
            ? 'index.php'
            : 'index.php?controller=my-account';

        Tools::redirect($landing);
    }
}
