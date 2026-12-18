<?php exit;

include_once APP_PATH.'plugin/xw_steam_card/model/xw_steam_card.func.php';

if(!empty($tid) && isset($_POST['steam_cards'])) {
	$appids = xw_steam_card_parse_appids(param('steam_cards', '', FALSE));
	xw_steam_card_save_thread($tid, $appids, array(), param('steam_cover', 0));
}
