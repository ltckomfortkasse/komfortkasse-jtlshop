<?php
namespace Plugin\komfortkasse_jtl;

global $oPlugin;

require_once __DIR__ . '/../includes/controller.php';
require_once __DIR__ . '/../includes/kk-lib/Komfortkasse_Config.php';
require_once __DIR__ . '/connect.php';

// "Mit Komfortkasse verbinden": the button posts to this page in a new tab, protected by the admin's CSRF token.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['kk_connect'])) {
	if (\JTL\Helpers\Form::validateToken()) {
		Komfortkasse_Connect::sendConnectPage(); // exits
	}
	$smarty->assign('kk_connect_error', true);
}

$smarty->assign('kk_connected', Komfortkasse_Config::hasAccessCode());

// connection data, only shown: init sets them, the settings form does not contain them
$kkConnection = array();
foreach (array(
	Komfortkasse_Config::encryption => 'Verschl&uuml;sselung',
	Komfortkasse_Config::accesscode => 'Access Code',
	Komfortkasse_Config::apikey => 'API Key',
	Komfortkasse_Config::publickey => 'Public Key',
	Komfortkasse_Config::privatekey => 'Private Key'
) as $kkKey => $kkLabel) {
	$kkValue = Komfortkasse_Config::getStoredValue($kkKey);
	$kkConnection[] = array(
		'id' => 'komfortkasse_' . $kkKey,
		'label' => $kkLabel,
		'value' => Komfortkasse_Config::hasValue($kkValue) ? $kkValue : '',
		// keys can span several lines (PEM)
		'multiline' => $kkKey === Komfortkasse_Config::publickey || $kkKey === Komfortkasse_Config::privatekey
	);
}
$smarty->assign('kk_connection', $kkConnection);

echo $smarty->fetch($oPlugin->getPaths()->getAdminPath() . "status/templates/status.tpl");
