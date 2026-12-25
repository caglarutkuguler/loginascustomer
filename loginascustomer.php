<?php
/**
 * Login As Customer - One-Click Support Access
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License (AFL 3.0)
 * that is bundled with this package in the file LICENSE.md.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/afl-3.0.php
 *
 * @author    MEG Venture <info@megventure.com>
 * @copyright 2019-2026 MEG Venture
 * @license   https://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__FILE__) . '/classes/LoginAsCustomerToken.php';
require_once dirname(__FILE__) . '/classes/LoginAsCustomerSession.php';
require_once dirname(__FILE__) . '/classes/MegVentureReviewNudge.php';

class LoginAsCustomer extends Module
{
    public function __construct()
    {
        $this->name = 'loginascustomer';
        $this->tab = 'administration';
        $this->version = '1.2.0';
        $this->author = 'MEG Venture';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->ps_versions_compliancy = array('min' => '1.6', 'max' => _PS_VERSION_);

        parent::__construct();

        $this->displayName = $this->l('Login As Customer - One-Click Support Access');
        $this->description = $this->l('Log in to your storefront as any customer with one click, straight from the order or customer page, to see exactly what they see and give faster support.');
        $this->confirmUninstall = $this->l('Are you sure you want to uninstall Login As Customer?');
    }

    public function install()
    {
        LoginAsCustomerToken::ensureSecret();

        return parent::install()
            && LoginAsCustomerToken::installSchema()
            && $this->registerHook('displayAdminCustomers')
            && $this->registerHook('displayAdminOrder')
            && $this->registerHook('actionGetAdminOrderButtons')
            && LoginAsCustomerSession::installSchema()
            && $this->registerHook('displayHeader')
            && $this->registerHook('displayBeforeBodyClosingTag')
            && $this->registerHook('displayFooter')
            && $this->registerHook('actionCustomerLogoutBefore')
            && Configuration::updateValue('LOGINASCUSTOMER_SESSION', LoginAsCustomerSession::DEFAULT_MINUTES)
            && Configuration::updateValue('LOGINASCUSTOMER_LANDING', 'my-account')
            && Configuration::updateValue('LOGINASCUSTOMER_TTL', 15)
            && Configuration::updateValue('LOGINASCUSTOMER_ON_CUSTOMER', 1)
            && Configuration::updateValue('LOGINASCUSTOMER_ON_ORDER', 1)
            && Configuration::updateValue('LOGINASCUSTOMER_NEWTAB', 1)
            && LoginAsCustomerReviewNudge::onInstall();
    }

    public function uninstall()
    {
        LoginAsCustomerReviewNudge::onUninstall();
        LoginAsCustomerToken::uninstallSchema();
        LoginAsCustomerSession::uninstallSchema();

        foreach (array(
            'LOGINASCUSTOMER_LANDING',
            'LOGINASCUSTOMER_TTL',
            'LOGINASCUSTOMER_SESSION',
            'LOGINASCUSTOMER_ON_CUSTOMER',
            'LOGINASCUSTOMER_ON_ORDER',
            'LOGINASCUSTOMER_NEWTAB',
            'LOGINASCUSTOMER_SECRET',
        ) as $key) {
            Configuration::deleteByName($key);
        }

        return parent::uninstall();
    }

    /**
     * One line pointing to the free MEG Venture Updates module, shown on the
     * configuration page until that module is installed. A static link only:
     * nothing is requested from megventure.com.
     */
    private function renderMvuNotice()
    {
        if (Module::isInstalled('megventureupdates')) {
            return '';
        }
        $iso = Tools::strtolower((string) $this->context->language->iso_code);
        if (!in_array($iso, array('en', 'tr', 'fr', 'es', 'de', 'it', 'nl', 'pl', 'pt'), true)) {
            $iso = 'en';
        }
        $this->context->smarty->assign(array(
            'mvu_notice_text' => $this->l('Get updates for this module in one click: install the free MEG Venture Updates module.'),
            'mvu_notice_link' => $this->l('How it works'),
            'mvu_notice_url' => 'https://megventure.com/' . $iso . '/content/17-module-updates',
        ));

        return $this->display(__FILE__, 'views/templates/admin/mvu_notice.tpl');
    }

    /**
     * Configuration page: settings form, a short how-it-works panel with live
     * health checks, the review-request line and the "more modules" promo strip.
     */
    public function getContent()
    {
        $output = LoginAsCustomerReviewNudge::handleRequest($this);
        $output .= $this->renderShopContextNotice();

        if (Tools::isSubmit('submitLoginAsCustomerRepairSchema')) {
            if (LoginAsCustomerToken::installSchema() && LoginAsCustomerToken::schemaExists()) {
                $output .= $this->displayConfirmation(
                    $this->l('The single-use token table was recreated. Connect links work again.')
                );
            } else {
                $output .= $this->displayError(
                    $this->l('Could not create the single-use token table. Check the database user permissions (CREATE TABLE) and try again.')
                );
            }
        }

        if (!LoginAsCustomerToken::schemaExists()) {
            $output .= $this->displayError(
                $this->l('The single-use token table (loginascustomer_used) is missing. Connect links will not work until it is recreated. Use the repair button below, or reset the module.')
            );
            $output .= $this->renderSchemaRepairForm();
        }

        if (Tools::isSubmit('submitLoginAsCustomer')) {
            $output .= $this->postProcess();
        }

        $output .= $this->renderInfoPanel();
        $output .= $this->renderForm();
        $output .= $this->renderSessionsPanel();

        $configureUrl = $this->context->link->getAdminLink('AdminModules', true) . '&configure=' . $this->name;
        $output .= LoginAsCustomerReviewNudge::render($this, $configureUrl);

        require_once dirname(__FILE__) . '/classes/MegVentureAdsWidget.php';
        $output .= $this->renderMvuNotice() . MegVentureAdsWidgetV2::render('https://megventure.com/index.php?fc=module&module=virtualproductcombination&controller=adswidget');

        return $output;
    }

    /**
     * Warning shown on the configuration page when multistore is active and the
     * merchant is in the All shops or shop group context. Empty otherwise, so a
     * single-shop installation sees nothing new.
     *
     * The module keeps no per-shop rows (the single-use ledger is installation-wide),
     * so nothing needs refusing here: the settings are plain Configuration values,
     * which PrestaShop itself lets you save in any context.
     *
     * @return string
     */
    private function renderShopContextNotice()
    {
        if (!Shop::isFeatureActive() || Shop::getContext() == Shop::CONTEXT_SHOP) {
            return '';
        }

        return '<div class="alert alert-warning">'
            . $this->l('You are viewing this page in the All shops or shop group context. Settings saved here become the default for every shop that has no value of its own. Connect links are always built for the shop the customer belongs to, whichever context you are in, and the signing secret and the single-use token ledger are shared by the whole installation. To give one shop settings of its own, select that shop in the shop selector first.')
            . '</div>';
    }

    /**
     * Shop scope (id_shop, id_shop_group) used to read the settings that belong to
     * a customer's own shop. Both null without multistore, which keeps every
     * Configuration lookup exactly as it was.
     *
     * @param Customer $customer
     *
     * @return array array(int|null $idShop, int|null $idShopGroup)
     */
    private function customerShopScope($customer)
    {
        if (!LoginAsCustomerToken::multistoreActive()) {
            return array(null, null);
        }
        $shop = new Shop((int) $customer->id_shop);
        if (!Validate::isLoadedObject($shop)) {
            return array(null, null);
        }

        return array((int) $shop->id, (int) $shop->id_shop_group);
    }

    /**
     * One-click recreate of the jti ledger when upgrade left the shop without it.
     *
     * @return string
     */
    private function renderSchemaRepairForm()
    {
        $action = AdminController::$currentIndex . '&configure=' . $this->name
            . '&token=' . Tools::getAdminTokenLite('AdminModules');

        return '<form method="post" action="' . htmlspecialchars($action, ENT_QUOTES, 'UTF-8') . '" class="form-horizontal">'
            . '<button type="submit" name="submitLoginAsCustomerRepairSchema" value="1" class="btn btn-warning">'
            . htmlspecialchars($this->l('Recreate single-use token table'), ENT_QUOTES, 'UTF-8')
            . '</button></form><br/>';
    }

    private function postProcess()
    {
        $landing = Tools::getValue('LOGINASCUSTOMER_LANDING') === 'index' ? 'index' : 'my-account';

        $ttl = (int) Tools::getValue('LOGINASCUSTOMER_TTL');
        if ($ttl < 5) {
            $ttl = 5;
        } elseif ($ttl > 1440) {
            $ttl = 1440;
        }

        Configuration::updateValue('LOGINASCUSTOMER_LANDING', $landing);
        Configuration::updateValue('LOGINASCUSTOMER_TTL', $ttl);
        Configuration::updateValue('LOGINASCUSTOMER_SESSION', LoginAsCustomerSession::minutes(Tools::getValue('LOGINASCUSTOMER_SESSION')));
        Configuration::updateValue('LOGINASCUSTOMER_ON_CUSTOMER', (int) (bool) Tools::getValue('LOGINASCUSTOMER_ON_CUSTOMER'));
        Configuration::updateValue('LOGINASCUSTOMER_ON_ORDER', (int) (bool) Tools::getValue('LOGINASCUSTOMER_ON_ORDER'));
        Configuration::updateValue('LOGINASCUSTOMER_NEWTAB', (int) (bool) Tools::getValue('LOGINASCUSTOMER_NEWTAB'));

        return $this->displayConfirmation($this->l('Settings updated.'));
    }

    private function renderInfoPanel()
    {
        $sslEnabled = (bool) Configuration::get('PS_SSL_ENABLED');

        $this->context->smarty->assign(array(
            'lac_ssl_enabled' => $sslEnabled,
            'lac_on_customer' => (bool) Configuration::get('LOGINASCUSTOMER_ON_CUSTOMER'),
            'lac_on_order' => (bool) Configuration::get('LOGINASCUSTOMER_ON_ORDER'),
            'lac_ttl' => (int) Configuration::get('LOGINASCUSTOMER_TTL'),
            'lac_schema_ok' => LoginAsCustomerToken::schemaExists(),
        ));

        return $this->display(__FILE__, 'views/templates/admin/configure.tpl');
    }

    /**
     * The session a member of staff opened in this browser, or null.
     *
     * Null for every ordinary customer session: only the cookie values written by the connect
     * link, signed for this customer, make one.
     *
     * @return array|null id_employee, id_session, until, expired
     */
    public function getStaffSession()
    {
        $cookie = isset($this->context->cookie) ? $this->context->cookie : null;
        $customer = isset($this->context->customer) ? $this->context->customer : null;
        if (!$cookie || !$customer || !$customer->id || !$customer->isLogged()) {
            return null;
        }
        $values = array();
        foreach (array('lac_until', 'lac_emp', 'lac_sid', 'lac_sig') as $key) {
            $values[$key] = isset($cookie->{$key}) ? $cookie->{$key} : '';
        }

        return LoginAsCustomerSession::read($values, LoginAsCustomerToken::readSecret(), (int) $customer->id, time());
    }

    /**
     * Ends a staff session: records the end, removes its marks and signs the customer out.
     *
     * @param array $state result of getStaffSession()
     * @param string $by staff or expired
     */
    public function endStaffSession(array $state, $by)
    {
        LoginAsCustomerSession::end((int) $state['id_session'], $by, time());
        if (class_exists('PrestaShopLogger')) {
            PrestaShopLogger::addLog(
                sprintf(
                    'Login As Customer: session of employee #%d as customer #%d ended (%s)',
                    (int) $state['id_employee'],
                    (int) $this->context->customer->id,
                    $by
                ),
                1,
                null,
                'Customer',
                (int) $this->context->customer->id,
                true,
                (int) $state['id_employee']
            );
        }
        $cookie = $this->context->cookie;
        foreach (array('lac_until', 'lac_emp', 'lac_sid', 'lac_sig') as $key) {
            unset($cookie->{$key});
        }
        $this->context->customer->logout();
    }

    /**
     * Every storefront page: a staff session past its time is ended before anything is shown.
     */
    public function hookDisplayHeader($params)
    {
        $state = $this->getStaffSession();
        if ($state !== null && $state['expired']) {
            $this->endStaffSession($state, 'expired');
            Tools::redirect('index.php');
        }

        return '';
    }

    /**
     * The ordinary "Sign out" of the theme, used inside a staff session: the record gets its end.
     */
    public function hookActionCustomerLogoutBefore($params)
    {
        $state = $this->getStaffSession();
        if ($state !== null) {
            LoginAsCustomerSession::end((int) $state['id_session'], 'signout', time());
        }
    }

    public function hookDisplayBeforeBodyClosingTag($params)
    {
        return $this->renderStaffBanner();
    }

    /** PrestaShop 1.6 themes have no hook before the closing body tag. */
    public function hookDisplayFooter($params)
    {
        return version_compare(_PS_VERSION_, '1.7.0.0', '<') ? $this->renderStaffBanner() : '';
    }

    /**
     * Banner of a staff session. Empty for everybody else.
     */
    private function renderStaffBanner()
    {
        static $shown = false;

        $state = $this->getStaffSession();
        if ($shown || $state === null || $state['expired']) {
            return '';
        }
        $shown = true;
        $customer = $this->context->customer;
        $this->context->smarty->assign(array(
            'lac_banner_text' => sprintf(
                $this->l('You are viewing the shop as %1$s (%2$s). The session ends at %3$s; the customer is then signed out.'),
                trim($customer->firstname . ' ' . $customer->lastname),
                $customer->email,
                date('H:i', (int) $state['until'])
            ),
            'lac_end_url' => $this->context->link->getModuleLink($this->name, 'end', array(), (bool) Configuration::get('PS_SSL_ENABLED')),
            'lac_end_key' => LoginAsCustomerSession::endKey(LoginAsCustomerToken::readSecret(), (int) $customer->id, (int) $state['id_session']),
        ));

        return $this->display(__FILE__, 'views/templates/hook/banner.tpl');
    }

    /**
     * The newest sessions, for the configuration page.
     */
    private function renderSessionsPanel()
    {
        if (!LoginAsCustomerSession::schemaExists()) {
            LoginAsCustomerSession::installSchema();
        }
        LoginAsCustomerSession::prune(time());
        $ended = array(
            'staff' => $this->l('ended by staff'),
            'expired' => $this->l('time ran out'),
            'signout' => $this->l('signed out'),
        );
        $rows = array();
        foreach (LoginAsCustomerSession::recent(50) as $row) {
            $rows[] = array(
                'start' => $row['date_start'],
                'employee' => trim($row['e_first'] . ' ' . $row['e_last']) !== '' ? trim($row['e_first'] . ' ' . $row['e_last']) : '#' . (int) $row['id_employee'],
                'customer' => trim($row['c_first'] . ' ' . $row['c_last']) !== '' ? trim($row['c_first'] . ' ' . $row['c_last']) . ' (' . $row['c_email'] . ')' : '#' . (int) $row['id_customer'],
                'end' => $row['date_end'] ? $row['date_end'] : '',
                'until' => $row['date_until'],
                'how' => $row['date_end'] && isset($ended[$row['ended_by']]) ? $ended[$row['ended_by']] : '',
            );
        }
        $this->context->smarty->assign(array(
            'lac_sessions' => $rows,
            'lac_keep_days' => LoginAsCustomerSession::KEEP_DAYS,
        ));

        return $this->display(__FILE__, 'views/templates/admin/sessions.tpl');
    }

    private function renderForm()
    {
        $fields_form = array(
            'form' => array(
                'legend' => array(
                    'title' => $this->l('Settings'),
                    'icon' => 'icon-cogs',
                ),
                'input' => array(
                    array(
                        'type' => 'select',
                        'label' => $this->l('Land on'),
                        'name' => 'LOGINASCUSTOMER_LANDING',
                        'desc' => $this->l('Where the storefront opens after you connect as the customer.'),
                        'options' => array(
                            'query' => array(
                                array('id' => 'my-account', 'name' => $this->l('The customer account page')),
                                array('id' => 'index', 'name' => $this->l('The homepage')),
                            ),
                            'id' => 'id',
                            'name' => 'name',
                        ),
                    ),
                    array(
                        'type' => 'text',
                        'label' => $this->l('Link lifetime (minutes)'),
                        'name' => 'LOGINASCUSTOMER_TTL',
                        'class' => 'fixed-width-sm',
                        'desc' => $this->l('How long a connect link stays valid after it is generated (5 to 1440). Shorter is safer.'),
                    ),
                    array(
                        'type' => 'switch',
                        'label' => $this->l('Show on customer pages'),
                        'name' => 'LOGINASCUSTOMER_ON_CUSTOMER',
                        'is_bool' => true,
                        'values' => array(
                            array('id' => 'oncust_on', 'value' => 1, 'label' => $this->l('Yes')),
                            array('id' => 'oncust_off', 'value' => 0, 'label' => $this->l('No')),
                        ),
                    ),
                    array(
                        'type' => 'switch',
                        'label' => $this->l('Show on order pages'),
                        'name' => 'LOGINASCUSTOMER_ON_ORDER',
                        'is_bool' => true,
                        'values' => array(
                            array('id' => 'onord_on', 'value' => 1, 'label' => $this->l('Yes')),
                            array('id' => 'onord_off', 'value' => 0, 'label' => $this->l('No')),
                        ),
                    ),
                    array(
                        'type' => 'text',
                        'label' => $this->l('Session length (minutes)'),
                        'name' => 'LOGINASCUSTOMER_SESSION',
                        'class' => 'fixed-width-sm',
                        'desc' => $this->l('How long the storefront session lasts once you are connected as the customer. After that the customer is signed out automatically and the storefront shows nothing of the account any more. Between 5 and 240 minutes; 30 by default.'),
                    ),
                    array(
                        'type' => 'switch',
                        'label' => $this->l('Open storefront in a new tab'),
                        'name' => 'LOGINASCUSTOMER_NEWTAB',
                        'is_bool' => true,
                        'values' => array(
                            array('id' => 'newtab_on', 'value' => 1, 'label' => $this->l('Yes')),
                            array('id' => 'newtab_off', 'value' => 0, 'label' => $this->l('No')),
                        ),
                    ),
                ),
                'submit' => array(
                    'title' => $this->l('Save'),
                ),
            ),
        );

        $helper = new HelperForm();
        $helper->module = $this;
        $helper->name_controller = $this->name;
        $helper->identifier = $this->identifier;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = AdminController::$currentIndex . '&configure=' . $this->name;
        $helper->submit_action = 'submitLoginAsCustomer';
        $helper->default_form_language = (int) $this->context->language->id;
        $helper->tpl_vars = array(
            'fields_value' => array(
                'LOGINASCUSTOMER_LANDING' => Configuration::get('LOGINASCUSTOMER_LANDING'),
                'LOGINASCUSTOMER_TTL' => (int) Configuration::get('LOGINASCUSTOMER_TTL'),
                'LOGINASCUSTOMER_SESSION' => LoginAsCustomerSession::minutes(Configuration::get('LOGINASCUSTOMER_SESSION')),
                'LOGINASCUSTOMER_ON_CUSTOMER' => (int) Configuration::get('LOGINASCUSTOMER_ON_CUSTOMER'),
                'LOGINASCUSTOMER_ON_ORDER' => (int) Configuration::get('LOGINASCUSTOMER_ON_ORDER'),
                'LOGINASCUSTOMER_NEWTAB' => (int) Configuration::get('LOGINASCUSTOMER_NEWTAB'),
            ),
            'languages' => $this->context->controller->getLanguages(),
            'id_language' => $this->context->language->id,
        );

        return $helper->generateForm(array($fields_form));
    }

    /**
     * Builds the signed, short-lived storefront link that logs the current
     * back-office employee in as the given customer.
     *
     * @param int $idCustomer
     *
     * @return string|null Absolute URL, or null when it cannot be built
     */
    private function buildConnectLink($idCustomer)
    {
        $idCustomer = (int) $idCustomer;
        if ($idCustomer <= 0) {
            return null;
        }

        $idEmployee = isset($this->context->employee->id) ? (int) $this->context->employee->id : 0;
        if ($idEmployee <= 0) {
            return null;
        }

        // Fail closed: without the jti ledger, a minted link could be replayed.
        if (!LoginAsCustomerToken::schemaExists()) {
            return null;
        }

        LoginAsCustomerToken::ensureSecret();

        if (LoginAsCustomerToken::multistoreActive()) {
            return $this->buildMultistoreConnectLink($idCustomer, $idEmployee);
        }

        $token = LoginAsCustomerToken::generate($idCustomer, $idEmployee);

        // Prefer absolute HTTPS when the shop has SSL — the connect URL is a
        // bearer credential; never emit it over cleartext when SSL is available.
        $ssl = (bool) Configuration::get('PS_SSL_ENABLED');

        return $this->context->link->getModuleLink(
            'loginascustomer',
            'login',
            array(
                'id_customer' => $idCustomer,
                'id_employee' => $idEmployee,
                'lac_token' => $token,
            ),
            $ssl
        );
    }

    /**
     * Whether the signed-in back-office employee may manage the customer's shop.
     * Always true without multistore (single shop: nothing changes).
     *
     * @param Customer $customer
     *
     * @return bool
     */
    private function employeeMayConnect($customer)
    {
        return LoginAsCustomerToken::employeeMayAccessShop(
            isset($this->context->employee) ? $this->context->employee : null,
            (int) $customer->id_shop
        );
    }

    /**
     * Audit-log line for a connect refused because the employee has no access to
     * the customer's shop.
     *
     * @param Customer $customer
     * @param int      $idEmployee
     */
    private function logRefusedConnect($customer, $idEmployee)
    {
        if (!class_exists('PrestaShopLogger')) {
            return;
        }
        PrestaShopLogger::addLog(
            sprintf(
                'Login As Customer: refused, employee #%d has no access to shop #%d of customer #%d',
                (int) $idEmployee,
                (int) $customer->id_shop,
                (int) $customer->id
            ),
            2,
            null,
            'Customer',
            (int) $customer->id,
            true,
            (int) $idEmployee > 0 ? (int) $idEmployee : null
        );
    }

    /**
     * Multistore variant of the connect link: built for the customer's own shop
     * (its domain, SSL setting and default language), not for the back-office
     * context shop, and bound to that shop inside the signed token.
     * Link::getModuleLink($module, $controller, $params, $ssl, $idLang, $idShop)
     * has this argument order on 1.6.1.24 and on 9.1.4 (checked in both cores).
     *
     * @param int $idCustomer
     * @param int $idEmployee
     *
     * @return string|null
     */
    private function buildMultistoreConnectLink($idCustomer, $idEmployee)
    {
        $customer = new Customer((int) $idCustomer);
        if (!Validate::isLoadedObject($customer)) {
            return null;
        }

        // A customer whose shop no longer exists cannot log in anywhere.
        $shop = new Shop((int) $customer->id_shop);
        if (!Validate::isLoadedObject($shop) || (int) $shop->id <= 0 || !empty($shop->deleted)) {
            return null;
        }
        $idShop = (int) $shop->id;
        $idGroup = (int) $shop->id_shop_group;

        // The employee must be allowed to manage the customer's shop.
        if (!$this->employeeMayConnect($customer)) {
            $this->logRefusedConnect($customer, $idEmployee);

            return null;
        }

        $token =LoginAsCustomerToken::generate($idCustomer, $idEmployee, $idShop, $idGroup);

        // SSL is a per-shop setting: read the customer's shop, not the context shop.
        $ssl = (bool) Configuration::get('PS_SSL_ENABLED', null, $idGroup, $idShop);
        $idLang = (int) Configuration::get('PS_LANG_DEFAULT', null, $idGroup, $idShop);

        $link = $this->context->link->getModuleLink(
            'loginascustomer',
            'login',
            array(
                'id_customer' => $idCustomer,
                'id_employee' => $idEmployee,
                'lac_token' => $token,
            ),
            $ssl,
            $idLang > 0 ? $idLang : null,
            $idShop
        );

        if ($ssl) {
            // Link decides http/https from the context shop; never send the bearer
            // link in clear when the customer's shop has SSL.
            $link = LoginAsCustomerToken::forceShopHttps($link, (string) $shop->domain, (string) $shop->domain_ssl);
        }

        return $link;
    }

    /**
     * Resolves the customer id from whatever a back-office hook happens to pass
     * (id_customer on customer pages, id_order on order pages).
     *
     * @param array $params
     *
     * @return int
     */
    private function resolveCustomerId(array $params)
    {
        if (!empty($params['id_customer'])) {
            return (int) $params['id_customer'];
        }

        if (!empty($params['id_order'])) {
            $order = new Order((int) $params['id_order']);
            if (Validate::isLoadedObject($order)) {
                return (int) $order->id_customer;
            }
        }

        if (isset($params['customer']) && Validate::isLoadedObject($params['customer'])) {
            return (int) $params['customer']->id;
        }

        if (isset($params['order']) && Validate::isLoadedObject($params['order'])) {
            return (int) $params['order']->id_customer;
        }

        return 0;
    }

    private function renderConnectCard($idCustomer)
    {
        $idCustomer = (int) $idCustomer;
        if ($idCustomer <= 0) {
            return '';
        }

        $customer = new Customer($idCustomer);
        if (!Validate::isLoadedObject($customer)) {
            return '';
        }

        // Multistore: an employee without access to the customer's shop gets an
        // explanation instead of a button (and no link is minted).
        if (LoginAsCustomerToken::multistoreActive() && !$this->employeeMayConnect($customer)) {
            $this->logRefusedConnect($customer, isset($this->context->employee->id) ? (int) $this->context->employee->id : 0);

            return '<div class="alert alert-warning" id="loginascustomer-denied">'
                . $this->l('You cannot log in as this customer: the customer belongs to a shop that your employee account is not allowed to manage.')
                . '</div>';
        }

        $link = $this->buildConnectLink($idCustomer);
        if ($link === null) {
            return '';
        }

        // The link lifetime is the customer's shop setting (the one used to mint it).
        $scope = $this->customerShopScope($customer);

        $this->context->smarty->assign(array(
            'lac_link' => $link,
            'lac_customer_name' => trim($customer->firstname . ' ' . $customer->lastname),
            'lac_customer_email' => $customer->email,
            'lac_ttl' => (int) Configuration::get('LOGINASCUSTOMER_TTL', null, $scope[1], $scope[0]),
            'lac_newtab' => (bool) Configuration::get('LOGINASCUSTOMER_NEWTAB'),
        ));

        return $this->display(__FILE__, 'views/templates/hook/connect.tpl');
    }

    public function hookDisplayAdminCustomers($params)
    {
        if (!Configuration::get('LOGINASCUSTOMER_ON_CUSTOMER')) {
            return '';
        }

        try {
            return $this->renderConnectCard($this->resolveCustomerId($params));
        } catch (\Throwable $e) {
            return '';
        }
    }

    public function hookDisplayAdminOrder($params)
    {
        if (!Configuration::get('LOGINASCUSTOMER_ON_ORDER')) {
            return '';
        }

        try {
            return $this->renderConnectCard($this->resolveCustomerId($params));
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * Adds a "Log in as customer" button to the order toolbar (PrestaShop 1.7.7+
     * only; on older versions the panel from displayAdminOrder is the entry point).
     */
    public function hookActionGetAdminOrderButtons(array $params)
    {
        if (!Configuration::get('LOGINASCUSTOMER_ON_ORDER')) {
            return;
        }
        if (empty($params['id_order']) || !isset($params['actions_bar_buttons_collection'])) {
            return;
        }

        // The button class moved namespaces in PrestaShop 8.1: it lived at
        // PrestaShopBundle\Controller\Admin\Sell\Order\ActionsBarButton on
        // 1.7.7-8.0, and at PrestaShop\PrestaShop\Core\Action\ActionsBarButton
        // on 8.1+ / 9. Pick whichever the running core actually ships; if the
        // API is absent (older cores) the displayAdminOrder panel is the entry
        // point, so we simply add no toolbar button.
        $buttonClass = null;
        if (class_exists('PrestaShop\\PrestaShop\\Core\\Action\\ActionsBarButton')) {
            $buttonClass = 'PrestaShop\\PrestaShop\\Core\\Action\\ActionsBarButton';
        } elseif (class_exists('PrestaShopBundle\\Controller\\Admin\\Sell\\Order\\ActionsBarButton')) {
            $buttonClass = 'PrestaShopBundle\\Controller\\Admin\\Sell\\Order\\ActionsBarButton';
        }
        if ($buttonClass === null) {
            return;
        }

        try {
            $order = new Order((int) $params['id_order']);
            if (!Validate::isLoadedObject($order)) {
                return;
            }

            $link = $this->buildConnectLink((int) $order->id_customer);
            if ($link === null) {
                return;
            }

            $attributes = array('href' => $link);
            if ((bool) Configuration::get('LOGINASCUSTOMER_NEWTAB')) {
                $attributes['target'] = '_blank';
            }

            $bar = $params['actions_bar_buttons_collection'];
            $bar->add(new $buttonClass('btn-secondary', $attributes, $this->l('Log in as customer')));
        } catch (\Throwable $e) {
            // Never let the toolbar button break the order page.
        }
    }
}
