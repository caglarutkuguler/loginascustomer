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
 * The storefront session a member of staff opens as a customer: how long it lasts, how the
 * storefront recognises it, and the record that is kept of it.
 *
 * What marks such a session are four cookie values, signed with the module's secret and bound to
 * the customer, the employee, the end time and the record. A customer who signs in the ordinary
 * way never carries them, so the banner and the time limit never touch a real customer.
 *
 * The record holds who (employee), as whom (customer), in which shop, from when to when and how it
 * ended. No password, no address of the computer and nothing of what was looked at.
 */
class LoginAsCustomerSession
{
    const TABLE = 'loginascustomer_session';
    const DEFAULT_MINUTES = 30;
    const MIN_MINUTES = 5;
    const MAX_MINUTES = 240;
    const KEEP_DAYS = 180;

    /**
     * Minutes a session may last, inside the limits.
     *
     * @param mixed $value the setting
     *
     * @return int
     */
    public static function minutes($value)
    {
        $value = is_numeric($value) ? (int) $value : 0;
        if ($value < self::MIN_MINUTES || $value > self::MAX_MINUTES) {
            return self::DEFAULT_MINUTES;
        }

        return $value;
    }

    /**
     * Signature of a session.
     *
     * @return string 40 hex characters; '' without a secret
     */
    public static function sign($secret, $idCustomer, $idEmployee, $until, $idSession)
    {
        if (!is_string($secret) || strlen($secret) < 32) {
            return '';
        }

        return substr(hash_hmac(
            'sha256',
            'lac-session|' . (int) $idCustomer . '|' . (int) $idEmployee . '|' . (int) $until . '|' . (int) $idSession,
            $secret
        ), 0, 40);
    }

    /**
     * Key of the "End session" button: bound to the session, so no other page can end it.
     *
     * @return string
     */
    public static function endKey($secret, $idCustomer, $idSession)
    {
        if (!is_string($secret) || strlen($secret) < 32) {
            return '';
        }

        return substr(hash_hmac('sha256', 'lac-end|' . (int) $idCustomer . '|' . (int) $idSession, $secret), 0, 32);
    }

    /**
     * Constant-time comparison that also works on PHP 5.5.
     */
    public static function same($known, $given)
    {
        if (!is_string($known) || !is_string($given) || $known === '' || strlen($known) !== strlen($given)) {
            return false;
        }
        if (function_exists('hash_equals')) {
            return hash_equals($known, $given);
        }
        $diff = 0;
        for ($i = 0, $n = strlen($known); $i < $n; ++$i) {
            $diff |= ord($known[$i]) ^ ord($given[$i]);
        }

        return $diff === 0;
    }

    /**
     * The staff session carried by the cookie values, or null when there is none.
     *
     * @param array $values lac_until, lac_emp, lac_sid, lac_sig as the cookie holds them
     * @param string $secret
     * @param int $idCustomer the customer who is signed in now; 0 when nobody is
     * @param int $now Unix time
     *
     * @return array|null id_employee, id_session, until, expired
     */
    public static function read(array $values, $secret, $idCustomer, $now)
    {
        foreach (array('lac_until', 'lac_emp', 'lac_sid', 'lac_sig') as $key) {
            if (!isset($values[$key]) || !is_scalar($values[$key]) || (string) $values[$key] === '') {
                return null;
            }
        }
        if ((int) $idCustomer <= 0 || !preg_match('/^[0-9]{1,12}$/', (string) $values['lac_until'])
            || !preg_match('/^[0-9]{1,10}$/', (string) $values['lac_emp'])
            || !preg_match('/^[0-9]{1,10}$/', (string) $values['lac_sid'])) {
            return null;
        }
        $expected = self::sign($secret, $idCustomer, (int) $values['lac_emp'], (int) $values['lac_until'], (int) $values['lac_sid']);
        if (!self::same($expected, (string) $values['lac_sig'])) {
            return null;
        }

        return array(
            'id_employee' => (int) $values['lac_emp'],
            'id_session' => (int) $values['lac_sid'],
            'until' => (int) $values['lac_until'],
            'expired' => (int) $now >= (int) $values['lac_until'],
        );
    }

    public static function installSchema()
    {
        return (bool) Db::getInstance()->execute('CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . self::TABLE . '` (
                `id_session` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `id_employee` INT UNSIGNED NOT NULL DEFAULT 0,
                `id_customer` INT UNSIGNED NOT NULL DEFAULT 0,
                `id_shop` INT UNSIGNED NOT NULL DEFAULT 0,
                `date_start` DATETIME NOT NULL,
                `date_until` DATETIME NOT NULL,
                `date_end` DATETIME NULL,
                `ended_by` VARCHAR(12) NOT NULL DEFAULT \'\',
                PRIMARY KEY (`id_session`),
                KEY `date_start` (`date_start`)
            ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8');
    }

    public static function uninstallSchema()
    {
        return (bool) Db::getInstance()->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . self::TABLE . '`');
    }

    /**
     * Record the start of a session.
     *
     * @return int id of the record; 0 when it could not be written
     */
    public static function start($idEmployee, $idCustomer, $idShop, $now, $until)
    {
        $db = Db::getInstance();
        $ok = $db->insert(self::TABLE, array(
            'id_employee' => (int) $idEmployee,
            'id_customer' => (int) $idCustomer,
            'id_shop' => (int) $idShop,
            'date_start' => pSQL(date('Y-m-d H:i:s', (int) $now)),
            'date_until' => pSQL(date('Y-m-d H:i:s', (int) $until)),
            'ended_by' => '',
        ));

        return $ok ? (int) $db->Insert_ID() : 0;
    }

    /**
     * Record the end of a session, once.
     *
     * @param string $by staff, expired or signout
     */
    public static function end($idSession, $by, $now)
    {
        $by = in_array($by, array('staff', 'expired', 'signout'), true) ? $by : 'staff';

        return (bool) Db::getInstance()->execute('UPDATE `' . _DB_PREFIX_ . self::TABLE . '`
            SET `date_end` = \'' . pSQL(date('Y-m-d H:i:s', (int) $now)) . '\', `ended_by` = \'' . pSQL($by) . '\'
            WHERE `id_session` = ' . (int) $idSession . ' AND `date_end` IS NULL');
    }

    /**
     * The newest records, with the names that still exist.
     *
     * @return array
     */
    public static function recent($limit = 50)
    {
        $rows = Db::getInstance()->executeS('SELECT s.*, e.`firstname` AS e_first, e.`lastname` AS e_last,
                c.`firstname` AS c_first, c.`lastname` AS c_last, c.`email` AS c_email
            FROM `' . _DB_PREFIX_ . self::TABLE . '` s
            LEFT JOIN `' . _DB_PREFIX_ . 'employee` e ON e.`id_employee` = s.`id_employee`
            LEFT JOIN `' . _DB_PREFIX_ . 'customer` c ON c.`id_customer` = s.`id_customer`
            ORDER BY s.`id_session` DESC LIMIT ' . max(1, min(200, (int) $limit)));

        return is_array($rows) ? $rows : array();
    }

    public static function prune($now)
    {
        return (bool) Db::getInstance()->execute('DELETE FROM `' . _DB_PREFIX_ . self::TABLE . '`
            WHERE `date_start` < \'' . pSQL(date('Y-m-d H:i:s', (int) $now - self::KEEP_DAYS * 86400)) . '\'');
    }

    public static function schemaExists()
    {
        try {
            return (bool) Db::getInstance()->executeS('SHOW TABLES LIKE \'' . pSQL(_DB_PREFIX_ . self::TABLE) . '\'');
        } catch (Exception $e) {
            return false;
        }
    }
}
