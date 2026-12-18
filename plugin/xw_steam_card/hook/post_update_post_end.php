<?php exit;

include_once APP_PATH.'plugin/xw_steam_card/model/xw_steam_card.func.php';

if(!empty($isfirst) && !empty($tid) && isset($_POST['steam_cards'])) {
	$existing = array();
	if(isset($thread) && is_array($thread)) {
		$existing = xw_steam_card_get_thread_cards($thread);
	} else {
		$row = db_find_one('thread', array('tid' => intval($tid)));
		$existing = xw_steam_card_get_thread_cards($row);
	}
	$appids = xw_steam_card_parse_appids(param('steam_cards', '', FALSE));
	xw_steam_card_save_thread($tid, $appids, $existing, param('steam_cover', 0));
}
