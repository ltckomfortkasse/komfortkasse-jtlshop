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

echo $smarty->fetch($oPlugin->getPaths()->getAdminPath() . "status/templates/status.tpl");
