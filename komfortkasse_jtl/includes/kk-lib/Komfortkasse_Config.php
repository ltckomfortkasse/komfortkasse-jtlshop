<?php
namespace Plugin\komfortkasse_jtl;

use stdClass;

/**
 * Komfortkasse
 * Config Class
 *
 * @version 1.0.0-JTL
 */
class Komfortkasse_Config
{

    const activate_export = 'export';

    const activate_update = 'update';

    const payment_methods = 'payment_methods';

    const status_open = 'status_open';

    const status_paid = 'status_paid';

    const status_cancelled = 'status_cancelled';

    const payment_methods_invoice = 'payment_methods_invoice';

    const status_open_invoice = 'status_open_invoice';

    const status_paid_invoice = 'status_paid_invoice';

    const status_cancelled_invoice = 'status_cancelled_invoice';

    const payment_methods_cod = 'payment_methods_cod';

    const status_open_cod = 'status_open_cod';

    const status_paid_cod = 'status_paid_cod';

    const status_cancelled_cod = 'status_cancelled_cod';

    const encryption = 'encryption';

    const accesscode = 'accesscode';

    const apikey = 'apikey';

    const publickey = 'publickey';

    const privatekey = 'privatekey';

    // One-time pairing token: only its hash and the expiry time are stored, as plugin settings without a definition
    // in info.xml. JTL-Shop neither shows nor loads them; only the token functions below read them.
    const pairingtoken_hash = 'pairingtoken_hash';

    const pairingtoken_expires = 'pairingtoken_expires';

    const PAIRINGTOKEN_LIFETIME = 3600;

    const CONNECT_URL = 'https://ssl.komfortkasse.eu/public/shop-connect';

    /**
     * Create a new one-time pairing token. It replaces an older one.
     *
     * @return string the token; only its hash is stored
     */
    public static function createPairingToken()
    {
        $token = bin2hex(random_bytes(32));
        self::setStoredValue(self::pairingtoken_expires, (string) (time() + self::PAIRINGTOKEN_LIFETIME));
        self::setStoredValue(self::pairingtoken_hash, hash('sha256', $token));
        return $token;
    }

    // end createPairingToken()

    /**
     * Check a pairing token without using it up.
     *
     * @param string $token
     *            Token
     *
     * @return bool
     */
    public static function isPairingTokenValid($token)
    {
        $hash = self::getStoredValue(self::pairingtoken_hash);
        $expires = self::getStoredValue(self::pairingtoken_expires);
        if (! self::hasValue($hash) || ! self::hasValue($expires) || (int) $expires <= time()) {
            return false;
        }
        return hash_equals($hash, hash('sha256', (string) $token));
    }

    // end isPairingTokenValid()

    /**
     * Use up a pairing token. Only one request can succeed, even if several arrive at the same time.
     *
     * @param string $token
     *            Token
     *
     * @return bool
     */
    public static function consumePairingToken($token)
    {
        if (! self::isPairingTokenValid($token)) {
            return false;
        }
        $db = \JTL\Shop::Container()->getDB();
        $deleted = $db->delete('tplugineinstellungen', array(
            'kPlugin',
            'cName',
            'cWert'
        ), array(
            self::getPluginId(),
            self::pairingtoken_hash,
            hash('sha256', (string) $token)
        ));
        if ($deleted < 1) {
            return false;
        }
        $db->delete('tplugineinstellungen', array(
            'kPlugin',
            'cName'
        ), array(
            self::getPluginId(),
            self::pairingtoken_expires
        ));
        return true;
    }

    // end consumePairingToken()

    /**
     * Is an access code stored? Read from the database, past the plugin cache of JTL-Shop.
     *
     * @return bool
     */
    public static function hasAccessCode()
    {
        return self::hasValue(self::getStoredValue(self::accesscode));
    }

    // end hasAccessCode()

    /**
     * Is this a real value? Old versions stored 'undefined'.
     *
     * @param mixed $value
     *            Value
     *
     * @return bool
     */
    public static function hasValue($value)
    {
        return $value !== null && $value !== false && $value !== '' && $value !== 'undefined';
    }

    // end hasValue()

    /**
     * Read a plugin setting directly from the database, past the plugin cache of JTL-Shop.
     *
     * @param string $name
     *            Name of the setting
     *
     * @return string|null
     */
    public static function getStoredValue($name)
    {
        $row = \JTL\Shop::Container()->getDB()->select('tplugineinstellungen', array(
            'kPlugin',
            'cName'
        ), array(
            self::getPluginId(),
            $name
        ));
        return isset($row->cWert) ? (string) $row->cWert : null;
    }

    // end getStoredValue()

    /**
     * Write a plugin setting directly to the database.
     *
     * @param string $name
     *            Name of the setting
     * @param string $value
     *            Value
     *
     * @return void
     */
    private static function setStoredValue($name, $value)
    {
        $id = self::getPluginId();
        $db = \JTL\Shop::Container()->getDB();
        $db->delete('tplugineinstellungen', array(
            'kPlugin',
            'cName'
        ), array(
            $id,
            $name
        ));
        $db->insert('tplugineinstellungen', (object) array(
            'kPlugin' => $id,
            'cName' => $name,
            'cWert' => $value
        ));
    }

    // end setStoredValue()

    /**
     * @return \JTL\Plugin\PluginInterface
     */
    private static function getPlugin()
    {
        $oPlugin = KK_Controller::getInstance()->get_oPlugin();
        if (! isset($oPlugin)) {
            global $oPlugin;
        }
        return $oPlugin;
    }

    // end getPlugin()

    /**
     * @return int
     */
    private static function getPluginId()
    {
        return (int) self::getPlugin()->getID();
    }

    // end getPluginId()

    /**
     * Set Config.
     *
     * @param string $constantKey
     *            Constant Key
     * @param string $value
     *            Value
     *            
     * @return void
     */
    public static function setConfig($constantKey, $value)
    {
        $oPlugin = self::getPlugin();
        $id = self::getPluginId();

        self::setStoredValue($constantKey, $value);

        $options = $oPlugin->getConfig()->getOptions();
        foreach ($options as $o) {
            if ($o->valueID == $constantKey) {
                $o->value = $value;
            }
        }

        // JTL-Shop caches the plugin with its settings; later requests must see the new value
        \JTL\Shop::Container()->getCache()->flushTags(array(
            \CACHING_GROUP_PLUGIN . '_' . $id
        ));

        /*
         * $found = false;
         * foreach (self::$configData as $i => $o) {
         * if ($o->cName == $constantKey) {
         * $found = true;
         * $o->cWert = $value;
         * self::$configData[$i] = $o;
         * break;
         * }
         * }
         * if (! $found) {
         * $o = new stdClass();
         * $o->cName = $constantKey;
         * $o->cWert = $value;
         * self::$configData[] = $o;
         * }
         */
    }

    // end setConfig()

    /**
     * Get Config.
     *
     *
     * @param string $constantKey
     *            Constant Key
     *            
     * @return mixed
     */
    public static function getConfig($constantKey, $order = null)
    {
        $oPlugin = KK_Controller::getInstance()->get_oPlugin();
        if (! isset($oPlugin)) {
            global $oPlugin;
        }
        $option = $oPlugin->getConfig()->getOption($constantKey);
        if (!isset($option))
            return null;
        $ret = $option->value;
        if (is_array($ret)) {
            return implode(',', $ret);
        } else {
            return $ret;
        }
    }

    // end getConfig()

    /**
     * Get Request Parameter.
     *
     * @param string $key
     *            Key
     *            
     * @return string
     */
    public static function getRequestParameter($key)
    {
        return KK_Controller::getInstance()->getRequestParameter($key);
    }

    // end getRequestParameter()

    /**
     * Get JTL Version.
     *
     * @return string
     */
    public static function getVersion()
    {
        return APPLICATION_VERSION;
    }

    // end getVersion()
    public static function output($s)
    {
        return $s;
    }
    
    public static function log($s)
    {
        // do nothing
    }
    
}//end class