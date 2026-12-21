<?php
namespace Plugin\komfortkasse_jtl;

require_once __DIR__ . '/../includes/kk-lib/Komfortkasse.php';

/**
 * Creates a one-time pairing token and sends it to Komfortkasse with a form that submits itself.
 * The token proves that the connection was started in the shop admin.
 */
class Komfortkasse_Connect
{

    /**
     * Output the page with the form to Komfortkasse instead of the admin page, then exit.
     *
     * @return void
     */
    public static function sendConnectPage()
    {
        // Komfortkasse calls the plugin at <shop URL>/?kkapi&action=..., only over https
        $shopUrl = rtrim(\JTL\Shop::getURL(true), '/') . '/';

        $fields = array();
        if (stripos($shopUrl, 'https://') === 0) {
            $fields = array(
                'pairingtoken' => Komfortkasse_Config::createPairingToken(),
                'shopurl' => $shopUrl,
                'shopsystem' => 'jtlshop',
                'pluginversion' => Komfortkasse::PLUGIN_VER,
                'shopname' => (string) \JTL\Shop::getSettingValue(\CONF_GLOBAL, 'global_shopname')
            );
        }

        $html = self::getPage($fields, $shopUrl);

        // the admin page is buffered; send this page alone
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: text/html; charset=utf-8');
        // do not send the address of the shop admin to Komfortkasse, do not keep the token
        header('Referrer-Policy: no-referrer');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        echo $html;
        exit();
    }

    // end sendConnectPage()

    /**
     * @param array $fields
     *            form fields, empty if the shop cannot be connected
     * @param string $shopUrl
     *            Shop URL
     *
     * @return string
     */
    private static function getPage($fields, $shopUrl)
    {
        $h = '<!DOCTYPE html>' . "\n" . '<html lang="de">' . "\n" . '<head>' . "\n" . '<meta charset="utf-8">' . "\n";
        $h .= '<meta name="referrer" content="no-referrer">' . "\n" . '<meta name="robots" content="noindex">' . "\n";
        $h .= '<title>Mit Komfortkasse verbinden</title>' . "\n" . '</head>' . "\n" . '<body>' . "\n";
        if ($fields) {
            $h .= '<form id="komfortkasse_connect" method="post" action="' . self::escape(Komfortkasse_Config::CONNECT_URL) . '" accept-charset="UTF-8">' . "\n";
            foreach ($fields as $name => $value) {
                $h .= '<input type="hidden" name="' . self::escape($name) . '" value="' . self::escape($value) . '">' . "\n";
            }
            $h .= '<p>Sie werden zu Komfortkasse weitergeleitet. Melden Sie sich dort an und best&auml;tigen Sie die Verbindung.</p>' . "\n";
            $h .= '<button type="submit">Weiter zu Komfortkasse</button>' . "\n" . '</form>' . "\n";
            $h .= '<script>document.getElementById(\'komfortkasse_connect\').submit();</script>' . "\n";
        } else {
            $h .= '<p>Der Shop kann nicht verbunden werden, weil seine Adresse nicht mit https:// beginnt (' . self::escape($shopUrl) . '). ';
            $h .= 'Richten Sie f&uuml;r den Shop ein SSL-Zertifikat ein und tragen Sie die Adresse mit https:// in der Datei includes/config.JTL-Shop.ini.php bei URL_SHOP ein.</p>' . "\n";
        }
        $h .= '</body>' . "\n" . '</html>' . "\n";
        return $h;
    }

    // end getPage()

    /**
     * @param string $s
     *
     * @return string
     */
    private static function escape($s)
    {
        return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    // end escape()
}
