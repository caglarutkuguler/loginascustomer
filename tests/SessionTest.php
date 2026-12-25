<?php
/**
 * @author    MEG Venture <info@megventure.com>
 * @copyright 2019-2026 MEG Venture & Consulting Ltd.
 * @license   https://opensource.org/licenses/MIT MIT License
 *
 * Guards the 1.2.0 staff session. Runs without PrestaShop: `php tests/SessionTest.php`.
 * What it is here to catch: only signed cookie values made for this very customer count as a
 * staff session, a changed value never does, the session expires at its time, and an ordinary
 * customer session is never taken for one.
 */
if (!defined('_PS_VERSION_')) {
    if (PHP_SAPI !== 'cli') {
        exit;
    }
    define('_PS_VERSION_', 'test');
}

require_once dirname(__FILE__) . '/../classes/LoginAsCustomerSession.php';

$pass = 0;
$fail = 0;
function check($label, $ok)
{
    global $pass, $fail;
    if ($ok) {
        ++$pass;
    } else {
        ++$fail;
        echo 'FAIL ' . $label . PHP_EOL;
    }
}
$S = 'LoginAsCustomerSession';
$secret = str_repeat('k', 64);
$now = 1800000000;
$until = $now + 1800;

// --- minutes
check('default', $S::minutes(false) === 30 && $S::minutes('') === 30 && $S::minutes('abc') === 30);
check('limits', $S::minutes(5) === 5 && $S::minutes('240') === 240 && $S::minutes(4) === 30 && $S::minutes(241) === 30 && $S::minutes(0) === 30 && $S::minutes(-10) === 30);
check('a session can never be unlimited', $S::minutes(999999) === 30 && $S::minutes('0') === 30);

// --- signature
$sig = $S::sign($secret, 7, 3, $until, 12);
check('signature form', preg_match('/^[0-9a-f]{40}$/', $sig) === 1);
check('no signature without a secret', $S::sign('', 7, 3, $until, 12) === '' && $S::sign('short', 7, 3, $until, 12) === '' && $S::sign(null, 7, 3, $until, 12) === '');
check('bound to the customer', $S::sign($secret, 8, 3, $until, 12) !== $sig);
check('bound to the employee', $S::sign($secret, 7, 4, $until, 12) !== $sig);
check('bound to the end time', $S::sign($secret, 7, 3, $until + 1, 12) !== $sig);
check('bound to the record', $S::sign($secret, 7, 3, $until, 13) !== $sig);
check('bound to the secret', $S::sign(str_repeat('x', 64), 7, 3, $until, 12) !== $sig);

// --- read
$good = array('lac_until' => $until, 'lac_emp' => 3, 'lac_sid' => 12, 'lac_sig' => $sig);
$state = $S::read($good, $secret, 7, $now);
check('valid session', $state === array('id_employee' => 3, 'id_session' => 12, 'until' => $until, 'expired' => false));
check('strings from the cookie', $S::read(array('lac_until' => (string) $until, 'lac_emp' => '3', 'lac_sid' => '12', 'lac_sig' => $sig), $secret, 7, $now) === $state);
$late = $S::read($good, $secret, 7, $until);
check('expired exactly at its time', $late !== null && $late['expired'] === true);
$after = $S::read($good, $secret, 7, $until + 99999);
check('expired later', $after !== null && $after['expired'] === true);
check('one second before: still open', $S::read($good, $secret, 7, $until - 1)['expired'] === false);
check('ordinary customer session: no marks', $S::read(array(), $secret, 7, $now) === null);
check('another customer signed in: not a staff session', $S::read($good, $secret, 8, $now) === null);
check('nobody signed in', $S::read($good, $secret, 0, $now) === null);
foreach (array('lac_until' => $until + 86400, 'lac_emp' => 4, 'lac_sid' => 13) as $key => $changed) {
    check('changed ' . $key . ' is refused', $S::read(array($key => $changed) + $good, $secret, 7, $now) === null);
}
check('longer life cannot be claimed', $S::read(array('lac_until' => 9999999999) + $good, $secret, 7, $now) === null);
check('wrong signature', $S::read(array('lac_sig' => str_repeat('0', 40)) + $good, $secret, 7, $now) === null);
check('empty signature', $S::read(array('lac_sig' => '') + $good, $secret, 7, $now) === null);
check('missing value', $S::read(array('lac_until' => $until, 'lac_emp' => 3, 'lac_sig' => $sig), $secret, 7, $now) === null);
check('array value', $S::read(array('lac_emp' => array(3)) + $good, $secret, 7, $now) === null);
check('non-numeric value', $S::read(array('lac_until' => '1800001800 OR 1') + $good, $secret, 7, $now) === null);
check('no secret: nothing is a session', $S::read($good, '', 7, $now) === null);

// --- end key
$key = $S::endKey($secret, 7, 12);
check('end key form', preg_match('/^[0-9a-f]{32}$/', $key) === 1);
check('end key bound to customer and record', $S::endKey($secret, 8, 12) !== $key && $S::endKey($secret, 7, 13) !== $key);
check('end key is not the signature', strpos($sig, $key) === false);
check('same: equal', $S::same($key, $key));
check('same: different, empty, other types', !$S::same($key, substr($key, 0, 31) . 'x') && !$S::same('', '') && !$S::same($key, null) && !$S::same($key, array($key)) && !$S::same($key, $key . 'a'));

// --- source: the rules that only the shop can run
$root = dirname(__FILE__) . '/..';
$module = str_replace("\r\n", "\n", file_get_contents($root . '/loginascustomer.php'));
$login = str_replace("\r\n", "\n", file_get_contents($root . '/controllers/front/login.php'));
$end = str_replace("\r\n", "\n", file_get_contents($root . '/controllers/front/end.php'));
$class = file_get_contents($root . '/classes/LoginAsCustomerSession.php');
$banner = file_get_contents($root . '/views/templates/hook/banner.tpl');
check('marks are written only after the link was redeemed', strpos($login, "\$redeem['status'] !== 'consumed'") < strpos($login, 'lac_sig') && strpos($login, 'lac_sig') > 0);
check('session length comes from the limited setting', strpos($login, "LoginAsCustomerSession::minutes(Configuration::get('LOGINASCUSTOMER_SESSION'))") !== false);
check('staff session needs a signed-in customer', strpos($module, '!$customer->isLogged()') !== false);
check('expired session is ended before the page', preg_match('/function hookDisplayHeader.*?\$state\[\'expired\'\].*?endStaffSession\(\$state, \'expired\'\);\s+Tools::redirect/s', $module) === 1);
check('ending signs the customer out and removes the marks', strpos($module, 'unset($cookie->{$key});') !== false && strpos($module, '$this->context->customer->logout();') !== false);
check('banner only inside a staff session', preg_match('/function renderStaffBanner.*?if \(\$shown \|\| \$state === null \|\| \$state\[\'expired\'\]\) \{\s+return \'\';/s', $module) === 1);
check('banner escapes its text', strpos($banner, "{\$lac_banner_text|escape:'html':'UTF-8'}") !== false && strpos($banner, 'nofilter') === false);
check('end: POST and the key of the session', strpos($end, "\$_SERVER['REQUEST_METHOD'] === 'POST'") !== false && strpos($end, 'LoginAsCustomerSession::same($key,') !== false);
check('end does nothing for an ordinary session', strpos($end, '$state !== null &&') !== false);
check('record holds no password, address or page', preg_match('/passw|ip_address|remote_addr|user_agent|url/i', substr($class, strpos($class, 'CREATE TABLE'), 700)) === 0);
check('record is ended once', strpos($class, "AND `date_end` IS NULL") !== false);
check('records are pruned', strpos($module, 'LoginAsCustomerSession::prune(time());') !== false);
check('uninstall drops the record table and the setting', strpos($module, 'LoginAsCustomerSession::uninstallSchema();') !== false && strpos($module, "'LOGINASCUSTOMER_SESSION',") !== false);
check('no Tools::getBytes (gone from PrestaShop 9)', strpos($module . $login . $end . $class, 'Tools::getBytes') === false);
check('version 1.2.0', strpos($module, "\$this->version = '1.2.0';") !== false);

echo $pass . ' passed, ' . $fail . ' failed' . PHP_EOL;
exit($fail ? 1 : 0);
