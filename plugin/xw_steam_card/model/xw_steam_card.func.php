<?php

defined('DEBUG') OR exit('Access Denied');

define('XW_STEAM_CARD_MAX', 6);

function xw_steam_card_max() {
	return XW_STEAM_CARD_MAX;
}

function xw_steam_card_clean($s, $limit = 0) {
	$s = is_string($s) ? $s : '';
	$s = html_entity_decode(strip_tags($s), ENT_QUOTES, 'UTF-8');
	$s = trim(preg_replace('/\s+/u', ' ', $s));
	if($limit > 0 && function_exists('mb_strlen') && mb_strlen($s, 'UTF-8') > $limit) {
		$s = mb_substr($s, 0, $limit, 'UTF-8') . '...';
	}
	return $s;
}

function xw_steam_card_parse_appid($input) {
	$input = trim((string)$input);
	if($input === '') return 0;
	if(preg_match('#/app/(\d+)#i', $input, $m)) {
		$id = intval($m[1]);
		return $id > 0 ? $id : 0;
	}
	if(preg_match('/^\d{1,10}$/', $input)) {
		$id = intval($input);
		return $id > 0 ? $id : 0;
	}
	return 0;
}

function xw_steam_card_parse_appids($input) {
	$items = is_array($input) ? $input : preg_split('/[\s,]+/', (string)$input);
	$out = array();
	foreach((array)$items as $item) {
		$id = intval($item);
		if($id > 0 && !in_array($id, $out, true)) {
			$out[] = $id;
		}
		if(count($out) >= XW_STEAM_CARD_MAX) break;
	}
	return $out;
}

function xw_steam_card_img_url($url) {
	if(!is_string($url) || $url === '') return false;
	$p = @parse_url($url);
	if(empty($p['scheme']) || strtolower($p['scheme']) !== 'https' || empty($p['host'])) return false;
	$host = strtolower($p['host']);
	$allowed = array('steamstatic.com', 'akamaihd.net', 'steamusercontent.com', 'steampowered.com');
	foreach($allowed as $a) {
		if($host === $a || substr($host, -strlen($a) - 1) === '.' . $a) return true;
	}
	return false;
}

function xw_steam_card_http_get($url) {
	if(function_exists('curl_init')) {
		$ch = curl_init($url);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
		curl_setopt($ch, CURLOPT_MAXREDIRS, 3);
		curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
		curl_setopt($ch, CURLOPT_TIMEOUT, 20);
		curl_setopt($ch, CURLOPT_ENCODING, '');
		// 部分 Windows PHP/curl 环境默认走 IPv6 会连接超时，强制 IPv4 更稳定。
		defined('CURL_IPRESOLVE_V4') AND curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
		curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36');
		$body = curl_exec($ch);
		$code = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
		curl_close($ch);
		if($body !== false && $code >= 200 && $code < 300) return $body;
	}
	if(ini_get('allow_url_fopen')) {
		$ctx = stream_context_create(array(
			'http' => array(
				'timeout' => 20,
				'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36',
				'header' => "Accept: application/json,text/plain,*/*\r\nAccept-Language: zh-CN,zh;q=0.9\r\n",
			),
		));
		$body = @file_get_contents($url, false, $ctx);
		if($body !== false) return $body;
	}
	return false;
}

function xw_steam_card_cover_fallback($appid) {
	return 'https://steamcdn-a.akamaihd.net/steam/apps/' . intval($appid) . '/header.jpg';
}

function xw_steam_card_minimal($appid) {
	$appid = intval($appid);
	return array(
		'appid' => $appid,
		'name' => 'Steam App ' . $appid,
		'cover' => xw_steam_card_cover_fallback($appid),
		'price' => '',
		'price_old' => '',
		'discount' => 0,
		'release' => '',
		'developer' => '',
		'publisher' => '',
		'genres' => '',
		'desc' => '',
		'metacritic' => 0,
		'url' => 'https://store.steampowered.com/app/' . $appid . '/?cc=cn',
		'updated' => time(),
	);
}

function xw_steam_card_normalize($c) {
	$id = intval($c['appid'] ?? 0);
	if($id <= 0) return array();
	$cover = isset($c['cover']) ? (string)$c['cover'] : '';
	if(!xw_steam_card_img_url($cover)) $cover = xw_steam_card_cover_fallback($id);
	return array(
		'appid' => $id,
		'name' => xw_steam_card_clean($c['name'] ?? ('Steam App ' . $id), 80),
		'cover' => $cover,
		'price' => xw_steam_card_clean($c['price'] ?? '', 40),
		'price_old' => xw_steam_card_clean($c['price_old'] ?? '', 40),
		'discount' => intval($c['discount'] ?? 0),
		'release' => xw_steam_card_clean($c['release'] ?? '', 40),
		'developer' => xw_steam_card_clean($c['developer'] ?? '', 60),
		'publisher' => xw_steam_card_clean($c['publisher'] ?? '', 60),
		'genres' => xw_steam_card_clean($c['genres'] ?? '', 80),
		'desc' => xw_steam_card_clean($c['desc'] ?? '', 140),
		'metacritic' => intval($c['metacritic'] ?? 0),
		'url' => 'https://store.steampowered.com/app/' . $id . '/?cc=cn',
		'updated' => intval($c['updated'] ?? time()),
		'is_cover' => !empty($c['is_cover']) ? 1 : 0,
	);
}

function xw_steam_card_fetch($appid) {
	$appid = intval($appid);
	if($appid <= 0) return array();
	$key = 'xw_steam_card_app_v2_' . $appid . '_cn';
	$cached = cache_get($key);
	if(is_array($cached) && !empty($cached['appid'])) return xw_steam_card_normalize($cached);

	$url = 'https://store.steampowered.com/api/appdetails?appids=' . $appid . '&cc=cn&l=schinese';
	$raw = xw_steam_card_http_get($url);
	if($raw === false) return array();
	$json = json_decode($raw, true);
	if(!is_array($json) || empty($json[$appid]['success']) || empty($json[$appid]['data']) || !is_array($json[$appid]['data'])) {
		return array();
	}
	$d = $json[$appid]['data'];
	if(empty($d['name'])) return array();

	$price = '';
	$price_old = '';
	$discount = 0;
	if(!empty($d['is_free'])) {
		$price = '免费';
	} elseif(!empty($d['price_overview']) && is_array($d['price_overview'])) {
		$po = $d['price_overview'];
		$price = xw_steam_card_clean($po['final_formatted'] ?? '', 40);
		$price_old = xw_steam_card_clean($po['initial_formatted'] ?? '', 40);
		$discount = intval($po['discount_percent'] ?? 0);
		if($discount <= 0 || $price_old === $price) {
			$price_old = '';
			$discount = 0;
		}
	}

	$genres = array();
	if(!empty($d['genres']) && is_array($d['genres'])) {
		foreach(array_slice($d['genres'], 0, 3) as $g) {
			if(!empty($g['description'])) $genres[] = xw_steam_card_clean($g['description'], 20);
		}
	}
	$cover = !empty($d['header_image']) ? (string)$d['header_image'] : '';
	if(!xw_steam_card_img_url($cover)) $cover = xw_steam_card_cover_fallback($appid);

	$card = array(
		'appid' => $appid,
		'name' => xw_steam_card_clean($d['name'], 80),
		'cover' => $cover,
		'price' => $price,
		'price_old' => $price_old,
		'discount' => $discount,
		'release' => !empty($d['release_date']['date']) ? xw_steam_card_clean($d['release_date']['date'], 40) : '',
		'developer' => !empty($d['developers'][0]) ? xw_steam_card_clean($d['developers'][0], 60) : '',
		'publisher' => !empty($d['publishers'][0]) ? xw_steam_card_clean($d['publishers'][0], 60) : '',
		'genres' => implode(' / ', $genres),
		'desc' => xw_steam_card_clean($d['short_description'] ?? '', 140),
		'metacritic' => !empty($d['metacritic']['score']) ? intval($d['metacritic']['score']) : 0,
		'url' => 'https://store.steampowered.com/app/' . $appid . '/?cc=cn',
		'updated' => time(),
	);
	cache_set($key, $card, 86400);
	return $card;
}

function xw_steam_card_search($term) {
	$term = xw_steam_card_clean($term, 80);
	if($term === '') return array();
	$key = 'xw_steam_card_search_' . md5($term);
	$cached = cache_get($key);
	if(is_array($cached)) return $cached;

	$url = 'https://store.steampowered.com/api/storesearch/?term=' . rawurlencode($term) . '&l=schinese&cc=CN';
	$raw = xw_steam_card_http_get($url);
	if($raw === false) return false;
	$json = json_decode($raw, true);
	if(!is_array($json) || !isset($json['items']) || !is_array($json['items'])) return false;

	$out = array();
	foreach(array_slice($json['items'], 0, 8) as $it) {
		$id = intval($it['id'] ?? 0);
		if($id <= 0) continue;
		$img = !empty($it['tiny_image']) ? (string)$it['tiny_image'] : '';
		if(!xw_steam_card_img_url($img)) $img = xw_steam_card_cover_fallback($id);
		$price = '';
		$price_old = '';
		$discount = 0;
		if(!empty($it['price']) && is_array($it['price'])) {
			$final = intval($it['price']['final'] ?? 0);
			$initial = intval($it['price']['initial'] ?? 0);
			if($final > 0) $price = '¥' . number_format($final / 100, 2, '.', ',');
			if($initial > $final && $final > 0) {
				$price_old = '¥' . number_format($initial / 100, 2, '.', ',');
				$discount = intval(round(($initial - $final) * 100 / $initial));
			}
		}
		$out[] = array(
			'appid' => $id,
			'name' => xw_steam_card_clean($it['name'] ?? '', 80),
			'cover' => $img,
			'price' => $price,
			'price_old' => $price_old,
			'discount' => $discount,
		);
	}
	cache_set($key, $out, 3600);
	return $out;
}

function xw_steam_card_get_thread_cards($thread) {
	if(!is_array($thread) || empty($thread['steam_cards'])) return array();
	$data = json_decode($thread['steam_cards'], true);
	if(!is_array($data)) return array();
	$out = array();
	foreach($data as $c) {
		if(!is_array($c)) continue;
		$c = xw_steam_card_normalize($c);
		if(!empty($c['appid'])) $out[] = $c;
		if(count($out) >= XW_STEAM_CARD_MAX) break;
	}
	if($out) {
		$cover_found = false;
		foreach($out as $k => $card) {
			if($cover_found || empty($card['is_cover'])) {
				$out[$k]['is_cover'] = 0;
			} else {
				$out[$k]['is_cover'] = 1;
				$cover_found = true;
			}
		}
		if(!$cover_found) $out[0]['is_cover'] = 1;
	}
	return $out;
}

function xw_steam_card_get_thread_cover($thread) {
	$cards = xw_steam_card_get_thread_cards($thread);
	if(!$cards) return array();
	foreach($cards as $card) {
		if(!empty($card['is_cover'])) return $card;
	}
	return $cards[0];
}

function xw_steam_card_save_thread($tid, $appids, $existing = array(), $cover_appid = 0) {
	$tid = intval($tid);
	if($tid <= 0) return false;
	$appids = xw_steam_card_parse_appids($appids);
	$cover_appid = intval($cover_appid);
	if($cover_appid <= 0 || !in_array($cover_appid, $appids, true)) {
		$cover_appid = !empty($appids) ? intval($appids[0]) : 0;
	}
	$map = array();
	foreach((array)$existing as $c) {
		$n = xw_steam_card_normalize($c);
		if(!empty($n['appid'])) $map[$n['appid']] = $n;
	}
	$cards = array();
	foreach($appids as $id) {
		if(isset($map[$id])) {
			$card = $map[$id];
		} else {
			$card = xw_steam_card_fetch($id);
			if(empty($card)) $card = xw_steam_card_minimal($id);
		}
		$card['is_cover'] = ($id == $cover_appid) ? 1 : 0;
		$cards[] = $card;
	}
	$value = empty($cards) ? '' : xn_json_encode($cards);
	thread__update($tid, array('steam_cards' => $value));
	return true;
}

function xw_steam_card_esc($s) {
	return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function xw_steam_card_render_card($card) {
	$card = xw_steam_card_normalize($card);
	if(empty($card['appid'])) return '';
	$id = intval($card['appid']);
	$url = xw_steam_card_esc($card['url']);
	$name = xw_steam_card_esc($card['name']);
	$html = '<div class="xw-sc-steam">';
	$html .= '<div class="xw-sc-steam-top">';
	$html .= '<div class="xw-sc-steam-links">';
	$html .= '<span class="xw-sc-steam-disc" aria-hidden="true">S</span>';
	$links = array(
		array('查看depot', 'https://steamdb.info/app/' . $id . '/depots/'),
		array('查看DLC', 'https://store.steampowered.com/dlc/' . $id . '/'),
		array('存档位置', 'https://www.pcgamingwiki.com/w/index.php?search=' . rawurlencode($card['name'])),
		array('全球价格', 'https://steamdb.info/app/' . $id . '/'),
		array('更新记录', 'https://steamdb.info/app/' . $id . '/patchnotes/'),
	);
	foreach($links as $link) {
		$html .= '<a href="' . xw_steam_card_esc($link[1]) . '" target="_blank" rel="noopener nofollow">' . xw_steam_card_esc($link[0]) . '</a>';
	}
	$html .= '</div>';
	$html .= '<div class="xw-sc-steam-news">';
	$html .= '<span class="xw-sc-steam-disc" aria-hidden="true">S</span>';
	$html .= '<a href="https://store.steampowered.com/news/app/' . $id . '/?l=schinese" target="_blank" rel="noopener nofollow">游戏新闻</a>';
	$html .= '<a href="https://steamcommunity.com/app/' . $id . '/' . '" target="_blank" rel="noopener nofollow">游戏社区</a>';
	$html .= '<span class="xw-sc-steam-id">#' . $id . '</span>';
	$html .= '</div>';
	$html .= '</div>';
	$html .= '<div class="xw-sc-steam-main">';
	$html .= '<a class="xw-sc-steam-cover" href="' . $url . '" target="_blank" rel="noopener nofollow">';
	$html .= '<img src="' . xw_steam_card_esc($card['cover']) . '" alt="' . $name . '" loading="lazy">';
	$html .= '</a>';
	$html .= '<div class="xw-sc-steam-info">';
	$html .= '<a class="xw-sc-steam-title" href="' . $url . '" target="_blank" rel="noopener nofollow">' . $name . '</a>';
	if($card['desc'] !== '') {
		$html .= '<div class="xw-sc-steam-desc">' . xw_steam_card_esc($card['desc']) . '</div>';
	}
	if($card['genres'] !== '') {
		$html .= '<div class="xw-sc-steam-genres">' . xw_steam_card_esc($card['genres']) . '</div>';
	}
	if($card['developer'] !== '') {
		$html .= '<div class="xw-sc-steam-meta">' . xw_steam_card_esc($card['developer']) . ' 开发</div>';
	}
	if($card['release'] !== '') {
		$html .= '<div class="xw-sc-steam-meta">' . xw_steam_card_esc($card['release']) . ' 发行</div>';
	}
	$html .= '<div class="xw-sc-steam-foot">';
	if(intval($card['metacritic']) > 0) {
		$html .= '<span class="xw-sc-steam-score" title="Metacritic 评分">' . intval($card['metacritic']) . '</span>';
	}
	if($card['price'] !== '') {
		$html .= '<span class="xw-sc-steam-price">';
		$html .= '<span class="xw-sc-steam-current">' . xw_steam_card_esc($card['price']) . '</span>';
		if($card['price_old'] !== '' && $card['price_old'] !== $card['price']) {
			$html .= '<span class="xw-sc-steam-old">' . xw_steam_card_esc($card['price_old']) . '</span>';
		}
		$html .= '</span>';
	}
	$html .= '<a class="xw-sc-steam-buy" href="' . $url . '" target="_blank" rel="noopener nofollow">去steam购买</a>';
	$html .= '</div>';
	$html .= '</div>';
	$html .= '</div>';
	$html .= '</div>';
	return $html;
}

function xw_steam_card_render_section($cards) {
	if(!is_array($cards) || !$cards) return '';
	$html = '<div class="xw-sc-section">';
	foreach($cards as $card) {
		$html .= xw_steam_card_render_card($card);
	}
	$html .= '</div>';
	return $html;
}

function xw_steam_card_render_list($cards) {
	if(!is_array($cards) || !$cards) return '';
	$html = '<span class="xw-sc-list">';
	$i = 0;
	foreach($cards as $card) {
		$card = xw_steam_card_normalize($card);
		if(empty($card['appid'])) continue;
		if($i >= 3) break;
		$html .= '<a class="xw-sc-chip" href="' . xw_steam_card_esc($card['url']) . '" target="_blank" rel="noopener nofollow">';
		$html .= '<img src="' . xw_steam_card_esc($card['cover']) . '" alt="" loading="lazy">';
		$html .= '<span class="xw-sc-chip-name">' . xw_steam_card_esc($card['name']) . '</span></a>';
		$i++;
	}
	if(count($cards) > 3) $html .= '<span class="xw-sc-chip-more">+' . (count($cards) - 3) . '</span>';
	$html .= '</span>';
	return $html;
}
