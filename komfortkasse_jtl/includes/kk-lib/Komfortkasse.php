<?php
namespace Plugin\komfortkasse_jtl;

require_once 'Komfortkasse_Config.php';
require_once 'Komfortkasse_Order.php';

/**
 * Komfortkasse
 * Main Class, multi-shop
 */
class Komfortkasse
{

    const PLUGIN_VER = '1.10.0';

    const MAXLEN_SSL = 117;

    /**
     * Read orders.
     *
     * @return void
     */
    public static function readorders()
    {
        return Komfortkasse::read(false);
    }

    // end readorders()

    /**
     * Read refunds.
     *
     * @return void
     */
    public static function readrefunds()
    {
        return Komfortkasse::read(true);
    }

    // end readrefunds()

    /**
     * Read orders/refunds.
     *
     * @param bool $refunds
     *            if refunds should be read.
     *            
     * @return void
     */
    public static function read($refunds)
    {
        if (! Komfortkasse_Config::getConfig(Komfortkasse_Config::activate_export)) {
            return;
        }

        if (Komfortkasse::check() === false) {
            return;
        }

        // Schritt 1: alle IDs ausgeben.
        $param = Komfortkasse_Config::getRequestParameter('o');
        $param = Komfortkasse::kkdecrypt($param);

        if ($param === 'all') {
            $o = '';
            if ($refunds === true) {
                $ids = Komfortkasse_Order::getRefundIDs();
            } else {
                $ids = Komfortkasse_Order::getOpenIDs();
            }

            foreach ($ids as $id) {
                $o = $o . Komfortkasse::kk_csv($id);
            }

            return Komfortkasse_Config::output(Komfortkasse::kkencrypt($o));
        } else {
            $o = '';
            $ex = explode(';', $param);
            foreach ($ex as $id) {
                $id = trim($id);
                // Schritt 2: details pro auftrag ausgeben.
                if ($refunds === true) {
                    $order = Komfortkasse_Order::getRefund($id);
                } else {
                    $order = Komfortkasse_Order::getOrder($id);
                    if ($order && ! empty($order['payment_method']))
                        $order['type'] = self::getOrderType($order);
                }

                if (! $order) {
                    continue;
                }

                $o = $o . http_build_query($order);
                $o = $o . "\n";
            }

            $cry = Komfortkasse::kkencrypt($o);
            if ($cry === false) {
                return Komfortkasse_Config::output(Komfortkasse::kkcrypterror());
            } else {
                return Komfortkasse_Config::output($cry);
            }
        }
        // end if
    }

    // end read()

    /**
     * Test.
     *
     * @return void
     */
    public static function test()
    {
        if (Komfortkasse::check() === false) {
            return;
        }

        $dec = Komfortkasse::kkdecrypt(Komfortkasse_Config::getRequestParameter('test'));

        $enc = Komfortkasse::kkencrypt($dec);

        return Komfortkasse_Config::output($enc);
    }

    // end test()

    /**
     * Init.
     *
     * Connects the shop with Komfortkasse. New connection data is accepted only with a valid one-time pairing
     * token, which is created in the shop admin (adminmenu/status.php). Without a token, only the stored access code
     * is accepted. Error messages contain neither stored nor given values.
     *
     * @return void
     */
    public static function init()
    {
        $ret = '';

        $ret .= 'connection:connectionsuccess|';

        $ret .= 'accesskey:';
        $hashed = md5((string) Komfortkasse_Config::getRequestParameter('accesscode'));
        $token = (string) Komfortkasse_Config::getRequestParameter('pairingtoken');

        // All checks come before anything is stored.
        if ($token !== '') {
            $error = Komfortkasse_Config::isPairingTokenValid($token) ? null : 'Pairing token invalid or expired!';
        } else {
            $error = Komfortkasse::checkInitWithoutToken($hashed);
        }
        if ($error === null && ! hash_equals($hashed, (string) Komfortkasse_Config::getRequestParameter('accesscode_hash'))) {
            $error = 'MD5 Hashes do not match!';
        }
        if ($error === null && $token !== '' && ! Komfortkasse_Config::consumePairingToken($token)) {
            // used by another request in the meantime
            $error = 'Pairing token invalid or expired!';
        }
        if ($error !== null) {
            return Komfortkasse_Config::output($ret . $error);
        }

        // Set access code.
        Komfortkasse_Config::setConfig(Komfortkasse_Config::accesscode, $hashed);
        $ret .= ('accesskeysuccess|');
        if ($token !== '') {
            // proves to Komfortkasse that the token has been checked (older versions ignore it)
            $ret .= ('pairingtoken:pairingtokensuccess|');
        }

        $ret .= ('apikey:');
        // Set API key.
        $apikey = (string) Komfortkasse_Config::getRequestParameter('apikey');
        $currentApikey = Komfortkasse_Config::getStoredValue(Komfortkasse_Config::apikey);
        if ($token === '' && Komfortkasse_Config::hasValue($currentApikey) && $currentApikey !== $apikey) {
            $ret .= ('API Key already set!');
            return Komfortkasse_Config::output($ret);
        }

        Komfortkasse_Config::setConfig(Komfortkasse_Config::apikey, $apikey);
        $ret .= ('apikeysuccess|');

        $ret .= ('encryption:');
        $encryptionstring = null;
        // Look for openssl encryption.

        if (extension_loaded('openssl') === true) {

            // Look for public&privatekey encryption.
            $kpriv = Komfortkasse_Config::getRequestParameter('privateKey');
            $kpub = Komfortkasse_Config::getRequestParameter('publicKey');
            Komfortkasse_Config::setConfig(Komfortkasse_Config::privatekey, $kpriv);
            Komfortkasse_Config::setConfig(Komfortkasse_Config::publickey, $kpub);

            // Try with rsa.
            $crypttest = Komfortkasse_Config::getRequestParameter('testSSLEnc');
            $decrypt = Komfortkasse::kkdecrypt($crypttest, 'openssl');
            if ($decrypt === 'Can you hear me?') {
                $encryptionstring = 'openssl#' . OPENSSL_VERSION_TEXT . '#' . OPENSSL_VERSION_NUMBER . '|';
                Komfortkasse_Config::setConfig(Komfortkasse_Config::encryption, 'openssl');
            }
        }

        if (! $encryptionstring && extension_loaded('mcrypt') === true) {
            // Look for mcrypt encryption.
            $sec = Komfortkasse_Config::getRequestParameter('mCryptSecretKey');
            $iv = Komfortkasse_Config::getRequestParameter('mCryptIV');
            Komfortkasse_Config::setConfig(Komfortkasse_Config::privatekey, $sec);
            Komfortkasse_Config::setConfig(Komfortkasse_Config::publickey, $iv);

            // Try with mcrypt.
            $crypttest = Komfortkasse_Config::getRequestParameter('testMCryptEnc');
            $decrypt = Komfortkasse::kkdecrypt($crypttest, 'mcrypt');
            if ($decrypt === 'Can you hear me?') {
                $encryptionstring = 'mcrypt|';
                Komfortkasse_Config::setConfig(Komfortkasse_Config::encryption, 'mcrypt');
            }
        }

        // Fallback: base64.
        if (! $encryptionstring) {
            // Try with base64 encoding.
            $crypttest = Komfortkasse_Config::getRequestParameter('testBase64Enc');
            $decrypt = Komfortkasse::kkdecrypt($crypttest, 'base64');
            if ($decrypt === 'Can you hear me?') {
                $encryptionstring = 'base64|';
                Komfortkasse_Config::setConfig(Komfortkasse_Config::encryption, 'base64');
            }
        }

        if (! $encryptionstring) {
            $encryptionstring = 'ERROR:no encryption possible|';
        }

        $ret .= ($encryptionstring);

        $ret .= ('decryptiontest:');

        $decrypt = Komfortkasse::kkdecrypt($crypttest, Komfortkasse_Config::getConfig(Komfortkasse_Config::encryption));
        if ($decrypt === 'Can you hear me?') {
            $ret .= ('ok');
        } else {
            $ret .= (Komfortkasse::kkcrypterror());
        }

        $ret .= ('|encryptiontest:');
        $encrypt = Komfortkasse::kkencrypt('Yes, I see you!', Komfortkasse_Config::getConfig(Komfortkasse_Config::encryption));
        if ($encrypt !== false) {
            $ret .= ($encrypt);
        } else {
            $ret .= (Komfortkasse::kkcrypterror());
        }

        return Komfortkasse_Config::output($ret);
    }

    // end init()

    /**
     * Check an init call without pairing token: only the stored access code is accepted.
     *
     * @param string $hashed
     *            Hashed access code from the request
     *
     * @return string|null error message, null if accepted
     */
    private static function checkInitWithoutToken($hashed)
    {
        $current = Komfortkasse_Config::getStoredValue(Komfortkasse_Config::accesscode);
        if (! Komfortkasse_Config::hasValue($current)) {
            return 'Pairing token missing!';
        }
        if (! hash_equals($current, $hashed)) {
            return 'Access Code already set!';
        }
        return null;
    }

    // end checkInitWithoutToken()

    /**
     * Update orders.
     *
     * @return void
     */
    public static function updateorders()
    {
        return Komfortkasse::update(false);
    }

    // end updateorders()

    /**
     * Update refunds.
     *
     * @return void
     */
    public static function updaterefunds()
    {
        return Komfortkasse::update(true);
    }

    // end updaterefunds()

    /**
     * Update refunds or order.
     *
     * @param bool $refunds
     *            if refunds should be updated.
     *            
     * @return void
     */
    public static function update($refunds)
    {
        if (! Komfortkasse_Config::getConfig(Komfortkasse_Config::activate_update)) {
            return;
        }

        if (Komfortkasse::check() === false) {
            return;
        }

        $param = Komfortkasse_Config::getRequestParameter('o');
        $param = Komfortkasse::kkdecrypt($param);

        if ($refunds === false) {
            $openids = Komfortkasse_Order::getOpenIDs();
        }

        $o = '';
        $lines = explode("\n", $param);

        foreach ($lines as $line) {
            $col = explode(';', $line);

            $count = Komfortkasse::mycount($col);
            $id = trim($col[0]);
            if ($count > 1) {
                $status = trim($col[1]);
            } else {
                $status = null;
            }

            if ($count > 2) {
                $callbackid = trim($col[2]);
            } else {
                $callbackid = null;
            }

            if (empty($id) === true || empty($status) === true) {
                continue;
            }

            if ($refunds === true) {
                Komfortkasse_Order::updateRefund($id, $status, $callbackid);
            } else {

                $order = Komfortkasse_Order::getOrder($id);
                if (! $order || $id != $order['number']) {
                    continue;
                }

                $newstatus = Komfortkasse::getNewStatus($status, $order);
                if (empty($newstatus) === true) {
                    if ($status == 'PAID' && method_exists('Komfortkasse_Order', 'setPaid')) {
                        Komfortkasse_Order::setPaid($order, $callbackid);
                        $o = $o . Komfortkasse::kk_csv($id);
                    }
                    continue;
                }

                // only update if order status update is necessary (dont update if order has been updated manually)
                if ($order['status'] == $newstatus) {
                    $o = $o . Komfortkasse::kk_csv($id);
                    continue;
                }

                // dont update if order is no longer relevant (will be marked as DISAPPEARED later on)
                $updateOk = in_array($order['number'], $openids);
                if ($updateOk === false) {
                    // setting from CANCELLED to PAID is allowed if not open
                    if ($status == 'PAID' && $order['status'] == Komfortkasse::getNewStatus('CANCELLED', $order))
                        $updateOk = true;
                }
                if ($updateOk === false)
                    continue;

                Komfortkasse_Order::updateOrder($order, $newstatus, $callbackid);
            }

            $o = $o . Komfortkasse::kk_csv($id);
        } // end foreach

        $cry = Komfortkasse::kkencrypt($o);
        if ($cry === false) {
            return Komfortkasse_Config::output(Komfortkasse::kkcrypterror());
        } else {
            return Komfortkasse_Config::output($cry);
        }
    }

    // end update()
    private static function isOpen($order)
    {
        $status = '';
        switch ($order['type']) {
            case 'PREPAYMENT':
                $status = Komfortkasse_Config::getConfig(Komfortkasse_Config::status_open, $order);
                break;
            case 'INVOICE':
                $status = Komfortkasse_Config::getConfig(Komfortkasse_Config::status_open_invoice, $order);
                break;
            case 'COD':
                $status = Komfortkasse_Config::getConfig(Komfortkasse_Config::status_open_cod, $order);
                break;
            default:
                return false;
        }

        return in_array($order['status'], explode(',', trim(str_replace('"', '', $status))));
    }

    /**
     * Notify order.
     *
     * @param unknown $id
     *            Order ID
     *            
     * @return void
     */
    public static function notifyorder($id)
    {
        Komfortkasse_Config::log('notifyorder BEGIN');
        if (! Komfortkasse_Config::getConfig(Komfortkasse_Config::activate_export)) {
            Komfortkasse_Config::log('notifyorder END: global config not active');
            return;
        }

        $order = Komfortkasse_Order::getOrder($id);
        if (! $order) {
            Komfortkasse_Config::log('notifyorder END: order not found');
            return;
        }
        $order['type'] = self::getOrderType($order);
        if (! $order['type'])
            return;
        if (! Komfortkasse_Config::getConfig(Komfortkasse_Config::activate_export, $order)) {
            Komfortkasse_Config::log('notifyorder END: order config not active');
            return;
        }
        // See if order is relevant.
        if (! self::isOpen($order)) {
            Komfortkasse_Config::log('notifyorder END: order not open (1)');
            return;
        }
        if (method_exists('Komfortkasse_Order', 'isOpen') && ! Komfortkasse_Order::isOpen($order)) {
            Komfortkasse_Config::log('notifyorder END: order not open (2)');
            return;
        }

        // API key and access code hash are sent with the request, so only ever use TLS.
        // Without the https stream wrapper (no openssl extension) skip the notification
        // instead of falling back to plain HTTP; Komfortkasse still picks the order up
        // on its regular sync.
        if (! in_array('https', stream_get_wrappers())) {
            Komfortkasse_Config::log('notifyorder END: https not available');
            return;
        }

        $queryRaw = http_build_query($order);

        $queryEnc = Komfortkasse::kkencrypt($queryRaw);

        $query = http_build_query(array(
            'q' => $queryEnc,
            'hash' => Komfortkasse_Config::getConfig(Komfortkasse_Config::accesscode, $order),
            'key' => Komfortkasse_Config::getConfig(Komfortkasse_Config::apikey, $order)
        ));

        // no redirects: a 307/308 would resend the POST body (incl. API key) elsewhere
        $contextData = array(
            'method' => 'POST',
            'timeout' => 2,
            'follow_location' => 0,
            'header' => "Connection: close\r\n" . 'Content-Length: ' . strlen($query) . "\r\n",
            'content' => $query
        );

        $sslData = array(
            'verify_peer' => true,
            'verify_peer_name' => true,
            'peer_name' => 'ssl.komfortkasse.eu'
        );

        $context = stream_context_create(array(
            'http' => $contextData,
            'ssl' => $sslData
        ));

        $result = @file_get_contents('https://ssl.komfortkasse.eu/api/shop/neworder.jsf', false, $context);
    }

    // end notifyorder()

    /**
     * Info.
     *
     * @return void
     */
    public static function info()
    {
        if (Komfortkasse::check() === false) {
            return;
        }

        $version = Komfortkasse_Config::getVersion();

        $o = '';
        $o = $o . Komfortkasse::kk_csv($version);
        $o = $o . Komfortkasse::kk_csv(Komfortkasse::PLUGIN_VER);

        $cry = Komfortkasse::kkencrypt($o);

        if ($cry === false) {
            return Komfortkasse_Config::output(Komfortkasse::kkcrypterror());
        } else {
            return Komfortkasse_Config::output($cry);
        }
    }

    // end info()

    /**
     * Retrieve new status.
     *
     * @param unknown $status
     *            Status
     *            
     * @return mixed
     */
    protected static function getNewStatus($status, $order)
    {
        $orderType = self::getOrderType($order);

        switch ($orderType) {
            case 'PREPAYMENT':
                switch ($status) {
                    case 'PAID':
                        return Komfortkasse_Config::getConfig(Komfortkasse_Config::status_paid, $order);
                    case 'CANCELLED':
                        return Komfortkasse_Config::getConfig(Komfortkasse_Config::status_cancelled, $order);
                }
                return null;
            case 'INVOICE':
                switch ($status) {
                    case 'PAID':
                        return Komfortkasse_Config::getConfig(Komfortkasse_Config::status_paid_invoice, $order);
                    case 'CANCELLED':
                        return Komfortkasse_Config::getConfig(Komfortkasse_Config::status_cancelled_invoice, $order);
                }
                return null;
            case 'COD':
                switch ($status) {
                    case 'PAID':
                        return Komfortkasse_Config::getConfig(Komfortkasse_Config::status_paid_cod, $order);
                    case 'CANCELLED':
                        return Komfortkasse_Config::getConfig(Komfortkasse_Config::status_cancelled_cod, $order);
                }
                return null;
        }
    }

    // end getNewStatus()

    /**
     * Check.
     *
     * @return boolean
     */
    public static function check()
    {
        $ac = Komfortkasse_Config::getRequestParameter('accesscode');
        if (! is_string($ac) || $ac === '') {
            return false;
        }

        $stored = (string) Komfortkasse_Config::getConfig(Komfortkasse_Config::accesscode);
        $given = md5($ac);
        if (function_exists('hash_equals')) {
            return hash_equals($stored, $given);
        }
        return $stored === $given;
    }

    // end check()

    /**
     * Encrypt.
     *
     * @param string $s
     *            String to encrypt
     * @param string $encryption
     *            encryption method
     * @param string $keystring
     *            key string
     *            
     * @return mixed
     *
     */
    protected static function kkencrypt($s, $encryption = null, $keystring = null)
    {
        if (! $encryption) {
            $encryption = Komfortkasse_Config::getConfig(Komfortkasse_Config::encryption);
        }
        if (! $keystring) {
            $keystring = Komfortkasse_Config::getConfig(Komfortkasse_Config::publickey);
        }
        if ($s === '') {
            return '';
        }

        switch ($encryption) {
            case 'openssl':
                return Komfortkasse::kkencrypt_openssl($s, $keystring);
            case 'base64':
                return Komfortkasse::kkencrypt_base64($s);
        }
    }

    // end kkencrypt()

    /**
     * Decrypt.
     *
     *
     * @param string $s
     *            String to decrypt
     * @param string $encryption
     *            encryption method
     * @param string $keystring
     *            key string
     *            
     * @return Ambigous <boolean, string>|string
     */
    public static function kkdecrypt($s, $encryption = null, $keystring = null)
    {
        if (! $encryption) {
            $encryption = Komfortkasse_Config::getConfig(Komfortkasse_Config::encryption);
        }
        if (! $keystring) {
            $keystring = Komfortkasse_Config::getConfig(Komfortkasse_Config::privatekey);
        }
        if ($s === '') {
            return '';
        }

        switch ($encryption) {
            case 'openssl':
                return Komfortkasse::kkdecrypt_openssl($s, $keystring);
            case 'base64':
                return Komfortkasse::kkdecrypt_base64($s);
        }
    }

    // end kkdecrypt()

    /**
     * Show encryption/decryption error.
     *
     * @param string $encryption
     *            encryption method
     *            
     * @return mixed
     */
    protected static function kkcrypterror($encryption = null)
    {
        if (! $encryption) {
            $encryption = Komfortkasse_Config::getConfig(Komfortkasse_Config::encryption);
        }

        switch ($encryption) {
            case 'openssl':
                return str_replace(':', ';', openssl_error_string());
        }
    }

    // end kkcrypterror()

    /**
     * Encrypt with base 64.
     *
     * @param string $s
     *            String to encrypt
     *            
     * @return string decrypted string
     */
    protected static function kkencrypt_base64($s)
    {
        return Komfortkasse::mybase64_encode($s);
    }

    // end kkencrypt_base64()

    /**
     * Decrypt with base 64.
     *
     * @param string $s
     *            String to decrypt
     *            
     * @return string decrypted string
     */
    protected static function kkdecrypt_base64($s)
    {
        return Komfortkasse::mybase64_decode($s);
    }

    // end kkdecrypt_base64()

    /**
     * Encrypt with open ssl.
     *
     * @param string $s
     *            String to encrypt
     * @param string $keystring
     *            Key string
     *            
     * @return string decrypted string
     */
    protected static function kkencrypt_openssl($s, $keystring)
    {
        $ret = '';

        $pubkey = "-----BEGIN PUBLIC KEY-----\n" . chunk_split($keystring, 64, "\n") . "-----END PUBLIC KEY-----\n";
        $key = openssl_get_publickey($pubkey);
        if ($key === false) {
            return false;
        }

        do {
            $current = substr($s, 0, Komfortkasse::MAXLEN_SSL);
            $s = substr($s, Komfortkasse::MAXLEN_SSL);
            if (openssl_public_encrypt($current, $encrypted, $key) === false) {
                return false;
            }

            $ret = $ret . "\n" . Komfortkasse::mybase64_encode($encrypted);
        } while ($s);

        openssl_free_key($key);
        return $ret;
    }

    // end kkencrypt_openssl()

    /**
     * Decrypt with open ssl.
     *
     * @param string $s
     *            String to decrypt
     * @param string $keystring
     *            Key string
     *            
     * @return string decrypted string
     */
    protected static function kkdecrypt_openssl($s, $keystring)
    {
        $ret = '';

        $privkey = "-----BEGIN RSA PRIVATE KEY-----\n" . chunk_split($keystring, 64, "\n") . "-----END RSA PRIVATE KEY-----\n";
        $key = openssl_get_privatekey($privkey);
        if ($key === false) {
            return false;
        }

        $parts = explode("\n", $s);
        foreach ($parts as $part) {
            if ($part) {
                if (openssl_private_decrypt(Komfortkasse::mybase64_decode($part), $decrypted, $key) === false) {
                    return false;
                }
                $ret = $ret . $decrypted;
            }
        }

        openssl_free_key($key);
        return $ret;
    }

    // end kkdecrypt_openssl()

    /**
     * Output CSV.
     *
     * @param string $s
     *            String to output
     *            
     * @return string CSV
     */
    protected static function kk_csv($s)
    {
        return '"' . str_replace('"', '', str_replace(';', ',', Komfortkasse_Order::latin1ToUtf8($s))) . '";';
    }

    // end kk_csv()

    /**
     * Count
     *
     * @param array $array
     *            Arrays
     *            
     * @return int count
     */
    protected static function mycount($array)
    {
        return count($array);
    }

    // end mycount()
    protected static function mybase64_decode($s)
    {
        return base64_decode($s);
    }

    // end mybase64_decode()
    protected static function mybase64_encode($s)
    {
        return base64_encode($s);
    }

    // end mybase64_encode()
    public static function getOrderType($order)
    {
        $payment_method = $order['payment_method'];
        $paycodes = preg_split('/,/', trim(str_replace('"', '', Komfortkasse_Config::getConfig(Komfortkasse_Config::payment_methods, $order))));
        if (in_array($payment_method, $paycodes))
            return 'PREPAYMENT';
        $paycodes = preg_split('/,/', trim(str_replace('"', '', Komfortkasse_Config::getConfig(Komfortkasse_Config::payment_methods_invoice, $order))));
        if (in_array($payment_method, $paycodes))
            return 'INVOICE';
        $paycodes = preg_split('/,/', trim(str_replace('"', '', Komfortkasse_Config::getConfig(Komfortkasse_Config::payment_methods_cod, $order))));
        if (in_array($payment_method, $paycodes))
            return 'COD';
        return '';
    }

    public static function readinvoicepdf()
    {
        Komfortkasse_Order::getInvoicePdfPrepare();

        if (! Komfortkasse_Config::getConfig(Komfortkasse_Config::activate_export)) {
            return;
        }

        if (Komfortkasse::check() === false) {
            return;
        }

        $invoiceNumber = Komfortkasse_Config::getRequestParameter('o');
        $invoiceNumber = Komfortkasse::kkdecrypt($invoiceNumber);
        $orderNumber = Komfortkasse_Config::getRequestParameter('order_id');
        $orderNumber = Komfortkasse::kkdecrypt($orderNumber);

        return Komfortkasse_Order::getInvoicePdf($invoiceNumber, $orderNumber);
    }

    public static function readconfig()
    {
        $key = Komfortkasse_Config::getRequestParameter('confkey');
        if (strpos($key, 'ACCESSCODE') !== false)
            return null;
        if (strpos($key, 'KEY') !== false)
            return null;

        $storeid = Komfortkasse_Config::getRequestParameter('storeid');

        $order = null;
        if ($storeid)
            $order['store_id'] = $storeid;

        Komfortkasse_Config::output(Komfortkasse_Config::getConfig($key, $order));
    }
}