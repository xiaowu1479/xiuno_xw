<?php
/**
 * XIUNO XW 兼容层：xn_nav_menu()
 *
 * 本主题原本基于 xiuno 4.0.4 + 菜单插件（xn_nav_menu API）开发。
 * 当前 XIUNO XW 核心没有该 API，只提供 model/nav.func.php 的 nav__find()（$navlist）。
 * 这里提供最小兼容实现，让主题的顶部导航 / 用户菜单能落到本系统的数据上。
 *
 * 只实现主题实际用到的菜单：primary_menu / tertiary_menu / quaternary_menu /
 * secondary_menu / appbar_menu / user_menu；其余菜单返回空字符串，走主题自身的 legacy 分支。
 */

if (!function_exists('xn_nav_compat_items')) {
	function xn_nav_compat_items($menu) {
		global $navlist, $user, $uid, $gid, $forumlist_show;

		$items = array();
		$is_login = !empty($uid);

		switch ($menu) {
			case 'primary_menu':
			case 'tertiary_menu':
			case 'quaternary_menu':
				$items[] = array('name' => lang('index_page'), 'url' => '.', 'icon' => 'la la-home');
				// 「导航 / 聊天室」等插件菜单由 header_nav_forum_end.htm 钩子注入，这里不再硬编码，避免重复。
				if ($menu === 'primary_menu' && !empty($forumlist_show) && is_array($forumlist_show)) {
					global $conf;
					foreach ($forumlist_show as $_forum) {
						if (empty($_forum['name'])) continue;
						$img = !empty($_forum['icon_url']) ? $_forum['icon_url'] : '';
						// 版块没有上传自定义图标时，用线性图标兜底，避免默认 forum.png 白底气泡在图标栏里显得突兀
						$icon = 'la la-comments';
						if ($img !== '') {
							$rel = preg_replace('/\?.*$/', '', $img);
							$full = APP_PATH . ltrim($rel, '/');
							if (is_file($full)) {
								$icon = '';
							} else {
								$img = '';
							}
						}
						$items[] = array(
							'name' => $_forum['name'],
							'url'  => url('forum-' . $_forum['fid']),
							'icon' => $icon,
							'img'  => $img,
						);
					}
				}
				if (is_array($navlist)) {
					foreach ($navlist as $nav) {
						if (empty($nav['name']) || empty($nav['url'])) continue;
						$items[] = array(
							'name' => $nav['name'],
							'url'  => $nav['url'],
							'icon' => !empty($nav['icon']) ? $nav['icon'] : '',
							'target' => !empty($nav['target']) ? '_blank' : '',
						);
					}
				}
				break;

			case 'secondary_menu':
				if ($is_login) {
					$items[] = array('name' => lang('my'), 'url' => url('my'), 'icon' => 'la la-user');
					if ($gid == 1) {
						$items[] = array('name' => lang('admin_page'), 'url' => 'admin/', 'icon' => 'la la-cog', 'target' => '_blank');
					}
					$items[] = array('name' => lang('logout'), 'url' => url('user-logout'), 'icon' => 'la la-sign-out');
				} else {
					$items[] = array('name' => lang('login'), 'url' => url('user-login'), 'icon' => '');
				}
				break;

			case 'appbar_menu':
				$items[] = array('name' => lang('index_page'), 'url' => url(''), 'icon' => 'la la-home');
				$items[] = array('name' => lang('search'), 'url' => url('search'), 'icon' => 'la la-search');
				if ($is_login) {
					$items[] = array('name' => lang('thread_create_new'), 'url' => url('thread-create-0'), 'icon' => 'la la-edit');
					$items[] = array('name' => lang('my'), 'url' => url('my'), 'icon' => 'la la-user');
					if ($gid == 1) {
						$items[] = array('name' => lang('admin_page'), 'url' => 'admin/', 'icon' => 'la la-cog', 'target' => '_blank');
					}
				} else {
					$items[] = array('name' => lang('login'), 'url' => url('user-login'), 'icon' => '');
				}
				break;

			case 'user_menu':
				if (!$is_login) break;
				$items[] = array('name' => lang('my'), 'url' => url('my'), 'icon' => 'la la-user');
				$items[] = array('name' => lang('my_thread'), 'url' => url('my-thread'), 'icon' => 'la la-list');
				$items[] = array('name' => lang('notice'), 'url' => url('notice'), 'icon' => 'la la-bell');
				if ($gid == 1) {
					$items[] = array('name' => lang('admin_page'), 'url' => url('admin'), 'icon' => 'la la-cog');
				}
				$items[] = array('name' => lang('logout'), 'url' => url('user-logout'), 'icon' => 'la la-sign-out');
				break;

			default:
				$items = array();
				break;
		}
		return $items;
	}
}

if (!function_exists('xn_nav_menu')) {
	/**
	 * 渲染一个菜单。返回 HTML（$args['echo'] === false 时），否则直接输出。
	 * 兼容主题用到的参数：menu / container / container_class / menu_class / menu_id /
	 * item_class / item_attr / link_class / link_id / link_attr / link_before / link_after /
	 * before / after / icon_class / desc / desc_class / no_ul / no_li / echo
	 */
	function xn_nav_menu($args = array()) {
		$defaults = array(
			'menu'            => 'primary_menu',
			'container'       => false,
			'container_class' => '',
			'menu_class'      => '',
			'menu_id'         => '',
			'item_class'      => '',
			'item_attr'       => '',
			'icon_class'      => '',
			'link_class'      => '',
			'link_id'         => '',
			'link_attr'       => '',
			'link_before'     => '',
			'link_after'      => '',
			'before'          => '',
			'after'           => '',
			'desc'            => false,
			'desc_class'      => '',
			'no_ul'           => false,
			'no_li'           => false,
			'echo'            => true,
		);
		$a = array_merge($defaults, is_array($args) ? $args : array());

		$items = xn_nav_compat_items($a['menu']);
		if (empty($items)) {
			return $a['echo'] ? null : '';
		}

		$html = '';
		if (!empty($a['container'])) {
			$ctag = (strtolower($a['container']) === 'nav') ? 'nav' : 'div';
			$html .= '<' . $ctag . (!empty($a['container_class']) ? ' class="' . htmlspecialchars($a['container_class'], ENT_QUOTES) . '"' : '') . '>';
		}
		if (empty($a['no_ul'])) {
			$html .= '<ul' . (!empty($a['menu_class']) ? ' class="' . htmlspecialchars($a['menu_class'], ENT_QUOTES) . '"' : '') . (!empty($a['menu_id']) ? ' id="' . htmlspecialchars($a['menu_id'], ENT_QUOTES) . '"' : '') . '>';
		}
		foreach ($items as $item) {
			$url = htmlspecialchars(isset($item['url']) ? $item['url'] : '#', ENT_QUOTES);
			$name = htmlspecialchars(isset($item['name']) ? $item['name'] : '', ENT_QUOTES);
			$icon = '';
			if (!empty($item['img'])) {
				$icon = '<img class="' . htmlspecialchars($a['icon_class'] ? $a['icon_class'] : 'menu-icon', ENT_QUOTES) . '" src="' . htmlspecialchars($item['img'], ENT_QUOTES) . '" alt="" loading="lazy"> ';
			} elseif (!empty($item['icon'])) {
				$icon = '<i class="' . htmlspecialchars($item['icon'], ENT_QUOTES) . '"></i> ';
			}
			$target = !empty($item['target']) ? ' target="' . htmlspecialchars($item['target'], ENT_QUOTES) . '"' : '';
			$link = '<a'
				. (!empty($a['link_class']) ? ' class="' . htmlspecialchars($a['link_class'], ENT_QUOTES) . '"' : '')
				. (!empty($a['link_id']) ? ' id="' . htmlspecialchars($a['link_id'], ENT_QUOTES) . '"' : '')
				. ' href="' . $url . '"' . $target . $a['link_attr'] . '>'
				. $a['link_before'] . $icon . $name . $a['link_after']
				. '</a>';
			$desc = '';
			if (!empty($item['desc']) && $a['desc']) {
				$dclass = !empty($a['desc_class']) ? ' class="' . htmlspecialchars($a['desc_class'], ENT_QUOTES) . '"' : '';
				$desc = '<span' . $dclass . '>' . htmlspecialchars($item['desc'], ENT_QUOTES) . '</span>';
			}
			if (empty($a['no_li'])) {
				$html .= '<li' . (!empty($a['item_class']) ? ' class="' . htmlspecialchars($a['item_class'], ENT_QUOTES) . '"' : '') . $a['item_attr'] . '>'
					. $a['before'] . $link . $desc . $a['after'] . '</li>';
			} else {
				$html .= $a['before'] . $link . $desc . $a['after'];
			}
		}
		if (empty($a['no_ul'])) {
			$html .= '</ul>';
		}
		if (!empty($a['container'])) {
			$html .= '</' . $ctag . '>';
		}

		if ($a['echo']) {
			echo $html;
			return null;
		}
		return $html;
	}
}