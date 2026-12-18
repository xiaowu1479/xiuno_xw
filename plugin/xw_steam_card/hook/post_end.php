<?php exit;

include_once APP_PATH.'plugin/xw_steam_card/model/xw_steam_card.func.php';

if($action == 'xw_steam_card') {
	empty($user) AND message(-1, '请登录后再操作');
	if($method != 'POST') message(-1, '请求方式错误');
	csrf_check();

	$op = param('op', '');
	if($op == 'search') {
		$term = trim((string)param('term', '', FALSE));
		if($term === '') message(1, '请输入要搜索的游戏名');
		$items = xw_steam_card_search($term);
		if($items === false) message(1, 'Steam 数据获取失败，请稍后重试');
		message(0, array('items' => $items));
	} elseif($op == 'lookup') {
		$appid = xw_steam_card_parse_appid(param('appid', ''));
		if($appid <= 0) message(1, '请输入正确的 Steam AppID 或商店链接');
		$card = xw_steam_card_fetch($appid);
		if(empty($card)) message(1, 'Steam 数据获取失败，请稍后重试');
		message(0, array('card' => $card));
	}
	message(1, '未知操作');
}
