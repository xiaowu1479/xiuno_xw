<?php

// hook admin_func_start.php

// 有部分用户
define('XN_ADMIN_BIND_IP', array_value($conf, 'admin_bind_ip'));

function admin_token_check() {
	global $longip, $time, $useragent, $conf;
	$useragent_md5 = md5($useragent);
	
	//$key = md5($longip.$useragent_md5.$conf['auth_key']); // 有些环境是动态 IP
	$key = md5((XN_ADMIN_BIND_IP ? $longip : '').$useragent_md5.xn_key());
	
	// hook admin_token_check_start.php
	
	$admin_token = param('bbs_admin_token');
	if(empty($admin_token)) {
		$_REQUEST[0] = 'index';
		$_REQUEST[1] = 'login';
	} else {
		$s = xn_decrypt($admin_token, $key);
		if(empty($s)) {
			setcookie('bbs_admin_token', '', 0, '', '', '', TRUE);
			//message(-1, lang('admin_token_error'));
			message(-1, lang('admin_token_expiry'));
		}
		list($_ip, $_time) = explode("\t", $s);
		
		// 后台超过 3600 秒无操作自动退出；开启「后台绑定 IP」时 IP 不符同样退出。
		// 原写法 (绑定IP && IP不符 || 未绑定) && 超时 受运算符优先级影响，实际等价于只看超时，
		// IP 不符时不一定会退出（是否退出取决于解密结果），这里按注释里的原始意图改为显式分组。
		if($time - $_time > 3600 || (XN_ADMIN_BIND_IP && $_ip != $longip)) {
			setcookie('bbs_admin_token', '', 0, '', '', '', TRUE);
			message(-1, lang('admin_token_expiry'));
		}
		
		// 超过半小时，重新发新令牌，防止过期
		// More than half an hour, reset a new token, prevent expired
		if($time - $_time > 1800) {
			admin_token_set();
		}
	}
	// hook admin_token_check_end.php
}

function admin_token_set() {
	global $longip, $time, $useragent, $conf;
	$useragent_md5 = md5($useragent);
	//$key = md5($longip.$useragent_md5.$conf['auth_key']);
	$key = md5((XN_ADMIN_BIND_IP ? $longip : '').$useragent_md5.xn_key());
	
	// hook admin_token_set_start.php
	
	$admin_token = param('bbs_admin_token');
	$s = "$longip	$time";
	
	$admin_token = xn_encrypt($s, $key);
	setcookie('bbs_admin_token', $admin_token, $time + 3600, '',  '', 0, TRUE);
	
	// hook admin_token_set_end.php
}

function admin_token_clean() {
	global $time;
	setcookie('bbs_admin_token', '', $time - 86400, '', '', 0, TRUE);
	
	// hook admin_token_clean_start.php
}

// bootstrap style
function admin_tab_active($arr, $active) {
	// hook admin_tab_active_start.php
	$s = '';
	foreach ($arr as $k=>$v) {
		$s .= '<a role="button" class="btn btn-secondary'.($active == $k ? ' active' : '').'" href="'.$v['url'].'">'.$v['text'].'</a>';
	}
	// hook admin_tab_active_end.php
	return $s;
}

// 检测远程最新版本 (XIUNO XW)
// 首选 GitHub Release（附件 = 成品安装包）；仓库没有 Release 时退化为 tags 接口，
// 按 version_compare 取最高版本 tag，下载该 tag 的源码包（安装时按排除清单过滤）。
function admin_update_check($force = FALSE) {
	global $conf;
	$key = 'admin_update_check';
	if(!$force) {
		$cache = cache_get($key);
		if($cache !== NULL) return $cache;
	}
	$result = array(
		'error' => 0,
		'latest' => 0,
		'tag' => '',
		'name' => '',
		'body' => '',
		'published_at' => '',
		'html_url' => '',
		'zipball_url' => '',
		'download_url' => '',	// 实际更新下载地址：附件优先，源码包兜底
		'asset_name' => '',		// 命中的附件名（附件优先时非空）
		'asset_size' => 0,		// 附件字节数（用于下载后完整性校验）
		'source' => '',			// release = 发行版附件；source = tags/源码包
	);
	$url = empty($conf['update_check_url']) ? 'https://api.github.com/repos/xiaowu1479/xiuno_xw/releases/latest' : $conf['update_check_url'];
	$arr = admin_update_http_json($url);
	empty($arr) AND $arr = array();
	// 无 Release 时（404 / 仓库还没建过发行版），回退到 tags 接口取最高版本
	if(empty($arr['tag_name']) && strpos($url, 'releases/latest') !== FALSE) {
		$tags_url = substr($url, 0, strpos($url, '/releases/latest')).'/tags';
		$tag = admin_update_latest_tag($tags_url);
		if(!empty($tag['name'])) {
			$arr = array(
				'tag_name' => $tag['name'],
				'name' => '',
				'body' => '',
				'published_at' => '',
				'html_url' => 'https://github.com/xiaowu1479/xiuno_xw/tags',
				'zipball_url' => $tag['zipball_url'],
			);
		}
	}
	if(empty($arr['tag_name'])) {
		$result['error'] = 1;
	} else {
		$tag = trim($arr['tag_name'], 'vV ');
		$result['tag'] = $tag;
		$result['name'] = empty($arr['name']) ? '' : $arr['name'];
		$result['body'] = empty($arr['body']) ? '' : $arr['body'];
		$result['published_at'] = empty($arr['published_at']) ? '' : substr($arr['published_at'], 0, 10);
		$result['html_url'] = empty($arr['html_url']) ? '' : $arr['html_url'];
		$result['zipball_url'] = empty($arr['zipball_url']) ? '' : $arr['zipball_url'];
		$result['latest'] = version_compare($tag, $conf['version'], '>') ? 1 : 0;
		// 下载源选择：附件（zip/tar.gz）优先，无附件则回退源码包
		$result['download_url'] = $result['zipball_url'];
		$result['source'] = 'source';
		if(!empty($arr['assets']) && is_array($arr['assets'])) {
			foreach($arr['assets'] as $_asset) {
				$_name = empty($_asset['name']) ? '' : $_asset['name'];
				if(preg_match('#\.(zip|tar\.gz|tgz)$#i', $_name) && !empty($_asset['browser_download_url'])) {
					$result['download_url'] = $_asset['browser_download_url'];
					$result['asset_name'] = $_name;
					$result['asset_size'] = empty($_asset['size']) ? 0 : intval($_asset['size']);
					$result['source'] = 'release';
					break;
				}
			}
		}
	}
	cache_set($key, $result, 3600);
	return $result;
}

// 请求 GitHub API 并解析 JSON（失败返回 NULL；超时与旧行为一致，5 秒）
function admin_update_http_json($url, $timeout = 5) {
	$opts = array(
		'http' => array(
			'method' => 'GET',
			'timeout' => $timeout,
			'header' => "User-Agent: XIUNO XW-Update-Check\r\nAccept: application/vnd.github+json\r\n",
		),
	);
	$s = @file_get_contents($url, FALSE, stream_context_create($opts));
	if($s === FALSE || trim($s) === '') return NULL;
	$arr = json_decode($s, TRUE);
	return is_array($arr) ? $arr : NULL;
}

// 只认 vX.Y.Z / X.Y.Z 这类版本 tag，忽略实验性或分支式 tag
function admin_update_is_version_tag($name) {
	return (bool)preg_match('/^v?\d+(?:\.\d+){1,3}$/i', trim($name));
}

// 从 tags 列表里挑最高版本（纯函数，便于单测；不依赖接口返回顺序）
function admin_update_pick_tag($tags) {
	$best = NULL;
	$bestver = NULL;
	foreach($tags as $t) {
		if(empty($t['name']) || !admin_update_is_version_tag($t['name'])) continue;
		$ver = trim($t['name'], 'vV ');
		if($bestver === NULL || version_compare($ver, $bestver, '>')) {
			$bestver = $ver;
			$best = array('name' => $t['name'], 'zipball_url' => empty($t['zipball_url']) ? '' : $t['zipball_url']);
		}
	}
	return $best;
}

// 分页拉取 tags（每页 100 条，最多 $maxpages 页），交给 admin_update_pick_tag 取最高版本
// 返回 array('name'=>tag 名, 'zipball_url'=>源码包地址)；取不到返回 NULL
function admin_update_latest_tag($tags_url, $maxpages = 10) {
	$all = array();
	$sep = strpos($tags_url, '?') === FALSE ? '?' : '&';
	for($page = 1; $page <= $maxpages; $page++) {
		$arr = admin_update_http_json($tags_url.$sep.'per_page=100&page='.$page);
		if(empty($arr)) break;
		$all = array_merge($all, $arr);
		if(count($arr) < 100) break;	// 不足一页 = 最后一页
	}
	return admin_update_pick_tag($all);
}

// 读取当前站点插件 conf.json 的安装/启用状态。
// 发行包内的 plugin/*/conf.json 统一是未安装状态，更新覆盖前必须先记下站点原状态。
function admin_update_plugin_states_read() {
	$states = array();
	$files = glob(APP_PATH.'plugin/*/conf.json');
	if(empty($files)) return $states;
	foreach($files as $file) {
		$s = @file_get_contents($file);
		if($s === FALSE) continue;
		$arr = xn_json_decode($s);
		if(!is_array($arr)) continue;
		$states[basename(dirname($file))] = array(
			'installed' => isset($arr['installed']) ? intval($arr['installed']) : 0,
			'enable' => isset($arr['enable']) ? intval($arr['enable']) : 0,
			'installing' => isset($arr['installing']) ? intval($arr['installing']) : 0,
		);
	}
	return $states;
}

// 覆盖新版本后恢复站点原插件状态；返回恢复失败的插件目录列表。
function admin_update_plugin_states_restore($states) {
	$failed = array();
	if(empty($states)) return $failed;
	foreach($states as $dir => $state) {
		$file = APP_PATH.'plugin/'.$dir.'/conf.json';
		if(!is_file($file)) continue;
		$s = @file_get_contents($file);
		if($s === FALSE) {
			$failed[] = $dir;
			continue;
		}
		$new = preg_replace('#("installed"\s*:\s*)\d+#', '${1}'.intval($state['installed']), $s);
		$new = preg_replace('#("enable"\s*:\s*)\d+#', '${1}'.intval($state['enable']), $new);
		$new = preg_replace('#("installing"\s*:\s*)\d+#', '${1}'.intval($state['installing']), $new);
		if($new === NULL || !is_array(xn_json_decode($new))) {
			$failed[] = $dir;
			continue;
		}
		if(@file_put_contents($file, $new) === FALSE) {
			$failed[] = $dir;
		}
	}
	return $failed;
}

// 一键自动更新 (XIUNO XW)：下载 -> 校验 -> 备份 -> 解压 -> 覆盖 -> 清缓存
function admin_update_do() {
	global $conf, $db, $time;

	// CSRF 校验
	csrf_check();

	// 防并发锁（120 秒超时）
	!xn_lock_start('admin_update', 120) AND message(-1, lang('admin_update_locked'));

	set_time_limit(0);
	@ini_set('memory_limit', '256M');

	// 1. 强制检测更新
	$upinfo = admin_update_check(TRUE);
	if(!empty($upinfo['error'])) {
		xn_lock_end('admin_update');
		message(-1, lang('admin_update_error'));
	}
	if(empty($upinfo['latest'])) {
		xn_lock_end('admin_update');
		message(0, lang('admin_update_latest'));
	}
	$download_url = empty($upinfo['download_url']) ? '' : $upinfo['download_url'];
	if(empty($download_url)) {
		xn_lock_end('admin_update');
		message(-1, lang('admin_update_no_download'));
	}

	// 2. 下载更新包到 tmp
	$tmpfile = $conf['tmp_path'].'update_'.md5($download_url).'.tmp';
	$s = http_get_full($download_url, 120);
	if(empty($s)) {
		xn_lock_end('admin_update');
		message(-1, lang('admin_update_download_failed'));
	}
	file_put_contents($tmpfile, $s);
	unset($s);

	// 2.5 完整性校验：比对 GitHub 返回的附件字节数，防止半包/损坏包被装上站点
	if(!empty($upinfo['asset_size'])) {
		$got = filesize($tmpfile);
		if($got != $upinfo['asset_size']) {
			xn_lock_end('admin_update');
			@xn_unlink($tmpfile);
			message(-1, lang('admin_update_package_incomplete', array('got'=>$got, 'expect'=>$upinfo['asset_size'])));
		}
	}

	// 3. 判断压缩格式：zip / tar.gz / tgz
	$isfile = file_get_contents($tmpfile, FALSE, NULL, 0, 2);
	$is_zip = $isfile == 'PK';
	$is_gz = !$is_zip && (bin2hex(substr($isfile, 0, 2)) == '1f8b');
	if(!$is_zip && !$is_gz) {
		xn_lock_end('admin_update');
		@xn_unlink($tmpfile);
		message(-1, lang('admin_update_bad_package'));
	}

	// 4. 备份主程序（可回滚）：备份到独立 backup/ 目录，不被临时目录清理删除
	$backupdir = admin_update_backup_create($upinfo['tag']);

	// 5. 解压到临时目录
	$extdir = $conf['tmp_path'].'update_ext_'.md5($download_url).'/';
	@xn_unlink($extdir);
	$ok = FALSE;
	if($is_zip) {
		xn_unzip($tmpfile, $extdir);
		$ok = is_dir($extdir);
	} elseif($is_gz) {
		$ok = admin_update_untgz($tmpfile, $extdir);
	}
	if(!$ok) {
		xn_lock_end('admin_update');
		@xn_unlink($tmpfile);
		@rmdir_recusive($extdir, 1);
		message(-1, lang('admin_update_unzip_failed'));
	}
	// 6. 定位源码根目录（解压可能多一层包裹目录）
	list($srcdir, $wrapdir) = admin_update_find_root($extdir);
	if(empty($srcdir) || !is_file($srcdir.'index.php')) {
		xn_lock_end('admin_update');
		@xn_unlink($tmpfile);
		@rmdir_recusive($extdir, 1);
		message(-1, lang('admin_update_bad_package'));
	}

	// 发行包内插件 conf 都是未安装状态；覆盖前记录站点原状态，覆盖后恢复。
	$plugin_states = admin_update_plugin_states_read();

	// 7. 覆盖主程序文件（保留配置/上传/临时/日志；插件目录：发行版含插件才覆盖）
	//    排除清单（tool/、AGENTS.md、开发用资源等）一律不落地：源码包里会带这些文件，
	//    发行版附件本身已剔除，这里再兜一层，防止以后出现带源码包的发行版。
	$skip_dirs = array('conf', 'upload', 'tmp', 'log', 'backup');
	// 发行版 plugin 为空目录（无插件）时跳过，避免删除服务器已有插件
	$_src_plugin = $srcdir.'plugin/';
	if(!is_dir($_src_plugin) || empty(glob($_src_plugin.'*'))) {
		$skip_dirs[] = 'plugin';
	}
	$update_ignore = xw_update_ignore_list();
	$cover_stat = admin_update_cover($srcdir, APP_PATH, $skip_dirs, $update_ignore);
	// 7.1 有文件写入失败：自动回滚到更新前的备份，绝不把站点留在半新半旧的状态
	if(!empty($cover_stat['failed'])) {
		admin_update_auto_rollback($backupdir, $cover_stat['added']);
		@xn_unlink($tmpfile);
		@rmdir_recusive($extdir, 1);
		xn_lock_end('admin_update');
		message(-1, lang('admin_update_cover_failed', array(
			'count' => count($cover_stat['failed']),
			'files' => implode('<br>', array_slice($cover_stat['failed'], 0, 20)).(count($cover_stat['failed']) > 20 ? '<br>……' : ''),
		)));
	}

	// 7.2 源码包安装（没有发行版附件）：清掉站点上旧包遗留的排除路径（tool/ 等）
	if(empty($upinfo['asset_name'])) {
		admin_update_purge_ignore(APP_PATH, $update_ignore);
	}

	// 7.3 保留站点已有的插件安装/启用状态，避免更新后插件全变回未安装
	$plugin_state_failed = admin_update_plugin_states_restore($plugin_states);

	// 7.5 执行数据库升级脚本
	$db_upgrade = admin_update_run_db_upgrade($srcdir);

	// 7.6 版本号由 index.php:40 的 $conf['version'] 权威定义，不再写 conf/conf.php
	// （移除此步骤：旧代码的 preg_replace('$1'.版本号) 会触发 PCRE $1+数字 解析 bug，
	//   例如 $11.7.1 → 组11 不存在 → .7.1' 残渣，导致站点 500）

	// 8. 清理（保留 backup/ 目录，回滚用）
	@xn_unlink($tmpfile);
	@rmdir_recusive($extdir, 1);
	rmdir_recusive($conf['tmp_path'], 1);		// 清编译缓存
	cache_truncate();							// 清缓存
	// 重置 OPcache 字节码缓存：线上开了 OPcache 时，只删磁盘文件不够，
	// 内存里的旧编译结果仍会被命中，表现为"更新了但不生效"（未启用时函数不存在，自动跳过）
	function_exists('opcache_reset') AND @opcache_reset();
	admin_update_backup_rotate();				// 只保留最近 2 份备份

	xn_lock_end('admin_update');

	$msg = lang('admin_update_success', array('version'=>$upinfo['tag']));
	$backupshown = str_replace(APP_PATH, '', $backupdir);
	$msg .= '<br>'.lang('admin_update_backup_done', array('dir'=>$backupshown));
	$msg .= '<br>'.lang('admin_update_cover_stat', array('count'=>count($cover_stat['copied']) + count($cover_stat['added']), 'added'=>count($cover_stat['added'])));
	if(!empty($plugin_state_failed)) {
		$msg .= '<br>插件状态恢复失败：'.implode(', ', $plugin_state_failed).'（请在插件管理中重新启用）';
	}
	if(isset($db_upgrade['msg'])) $msg .= '<br>'.$db_upgrade['msg'];
	message(0, $msg);
}

// 校验 conf.php 内容是否为合法 PHP（防止更新时写坏配置文件导致站点全挂）
// 返回 TRUE 表示合法；返回字符串表示错误原因
function AdminUpdateValidateConf($content) {
	global $conf;
	if(empty($content)) return '内容为空';
	// 用 PHP CLI 校验语法（最可靠），失败则拒绝写入
	$tmpfile = $conf['tmp_path'].'conf_validate_'.md5($content).'.php';
	if(@file_put_contents($tmpfile, $content) === FALSE) return '无法写入临时校验文件';
	$output = array();
	$code = 0;
	$php_bin = PHP_BINARY;
	if($php_bin && is_file($php_bin)) {
		exec(escapeshellarg($php_bin).' -l '.escapeshellarg($tmpfile).' 2>&1', $output, $code);
		@unlink($tmpfile);
		if($code != 0) {
			return trim(implode("\n", $output));
		}
		return TRUE;
	}
	// PHP CLI 不可用时，用 token 检测数组语法完整性（括号平衡兜底）
	@unlink($tmpfile);
	$tokens = @token_get_all($content);
	$depth = 0;
	foreach($tokens as $tok) {
		$t = is_array($tok) ? $tok[0] : $tok;
		if($t == '(' || $t == '[' || $t == '{') $depth++;
		if($t == ')' || $t == ']' || $t == '}') $depth--;
		if($depth < 0) return '数组括号不匹配';
	}
	if($depth > 0) return '数组括号未闭合';
	return TRUE;
}

// 下载大文件（不限制 4MB）
function http_get_full($url, $timeout = 120) {
	$opts = array(
		'http' => array(
			'method' => 'GET',
			'timeout' => $timeout,
			'header' => "User-Agent: XIUNO XW-Update\r\nAccept: application/vnd.github+json\r\n",
		),
		'ssl' => array(
			'verify_peer' => FALSE,
			'verify_peer_name' => FALSE,
		),
	);
	$ctx = stream_context_create($opts);
	return @file_get_contents($url, FALSE, $ctx);
}

// 解压 tar.gz / tgz（优先系统 tar，回退 PharData）
function admin_update_untgz($tmpfile, $extdir) {
	@mkdir($extdir, 0777, TRUE);
	// 优先使用系统 tar 命令（Linux 服务器必备，能正确处理 ./ 顶层条目）
	if(function_exists('exec')) {
		$cmd = "tar -xzf ".escapeshellarg($tmpfile)." -C ".escapeshellarg($extdir)." 2>&1";
		@exec($cmd, $output, $ret);
		if($ret === 0 && is_dir($extdir) && !empty(glob($extdir.'*'))) {
			return TRUE;
		}
	}
	// 回退 PharData
	if(class_exists('PharData')) {
		try {
			$phar = new PharData($tmpfile);
			$phar->extractTo($extdir, NULL, TRUE);
			return is_dir($extdir) && !empty(glob($extdir.'*'));
		} catch (Exception $e) {
			return FALSE;
		}
	}
	return FALSE;
}

// 定位解压后的源码根目录
function admin_update_find_root($extdir) {
	substr($extdir, -1) != '/' AND $extdir .= '/';
	$arr = glob($extdir.'*');
	if(empty($arr)) return array('', '');
	// 直接就是源码根
	if(is_file($extdir.'index.php')) return array($extdir, '');
	// 仅一个目录且含 index.php -> 剥一层
	if(count($arr) == 1 && is_dir($arr[0])) {
		$inner = $arr[0].'/';
		if(is_file($inner.'index.php')) return array($inner, basename($arr[0]));
	}
	return array($extdir, '');
}

// 检查 SQL 语句是否已应用（预检查，避免重复执行报错）
function admin_update_check_applied($stmt) {
	global $db;
	// ADD COLUMN → 检查列是否已存在
	if(preg_match('/ALTER\s+TABLE\s+(\S+)\s+ADD\s+COLUMN\s+(\S+)/i', $stmt, $m)) {
		$r = db_sql_find_one("SHOW COLUMNS FROM `{$m[1]}` LIKE '{$m[2]}'");
		return $r !== false;
	}
	// ADD KEY/INDEX → 检查索引是否已存在
	if(preg_match('/ALTER\s+TABLE\s+(\S+)\s+ADD\s+(?:KEY|INDEX)\s+(\w+)/i', $stmt, $m)) {
		$r = db_sql_find_one("SHOW KEYS FROM `{$m[1]}` WHERE Key_name='{$m[2]}'");
		return $r !== false;
	}
	// DROP KEY/INDEX → 检查索引是否已不存在
	if(preg_match('/ALTER\s+TABLE\s+(\S+)\s+DROP\s+(?:KEY|INDEX)\s+(\w+)/i', $stmt, $m)) {
		$r = db_sql_find_one("SHOW KEYS FROM `{$m[1]}` WHERE Key_name='{$m[2]}'");
		return $r === false;
	}
	// CREATE TABLE IF NOT EXISTS → 永远不跳过（安全语句）
	if(preg_match('/CREATE\s+TABLE\s+IF\s+NOT\s+EXISTS/i', $stmt)) return false;
	return false;
}

// 判断数据库错误是否无害（重复执行导致，不影响功能）
function admin_update_is_harmless_error($err) {
	$patterns = array(
		'/Duplicate column name/i',
		'/Duplicate key name/i',
		'/already exists/i',
		'/Key .* does not exist/i',
		'/doesn\'t have a key/i',
		'/Can\'t DROP/i',
		'/check that column\/key exists/i',
		'/Unknown column|Unknown key/i',
	);
	foreach($patterns as $p) {
		if(preg_match($p, $err)) return true;
	}
	return false;
}

// 从 SQL 语句中提取简短描述（表名 + 操作）
function admin_update_describe_sql($stmt) {
	if(preg_match('/ALTER\s+TABLE\s+(\S+)\s+ADD\s+COLUMN\s+(\S+)/i', $stmt, $m)) return "ADD COLUMN {$m[1]}.{$m[2]}";
	if(preg_match('/ALTER\s+TABLE\s+(\S+)\s+ADD\s+(?:KEY|INDEX)\s+(\w+)/i', $stmt, $m)) return "ADD KEY {$m[1]}.{$m[2]}";
	if(preg_match('/ALTER\s+TABLE\s+(\S+)\s+DROP\s+(?:KEY|INDEX)\s+(\w+)/i', $stmt, $m)) return "DROP KEY {$m[1]}.{$m[2]}";
	if(preg_match('/ALTER\s+TABLE\s+(\S+)\s+DROP\s+COLUMN\s+(\S+)/i', $stmt, $m)) return "DROP COLUMN {$m[1]}.{$m[2]}";
	if(preg_match('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?(\S+)/i', $stmt, $m)) return "CREATE TABLE {$m[1]}";
	return substr(trim($stmt), 0, 60);
}

// 执行数据库升级脚本（智能检查 + 分类结果）
function admin_update_run_db_upgrade($srcdir) {
	global $db;
	$upgrade_file = $srcdir.'install/upgrade.sql';
	if(!is_file($upgrade_file)) return array('ok' => true, 'msg' => '无升级脚本');

	$sql_content = @file_get_contents($upgrade_file);
	if(empty($sql_content)) return array('ok' => true, 'msg' => '升级脚本为空');

	// 分割 SQL 语句（简单按 ; 分割，去除注释和空行）
	$statements = array();
	$lines = explode("\n", $sql_content);
	$current = '';
	foreach($lines as $line) {
		$line = trim($line);
		if($line === '' || strpos($line, '#') === 0 || strpos($line, '--') === 0) continue;
		$current .= ' '.$line;
		if(substr($line, -1) === ';') {
			$stmt = trim($current);
			if($stmt !== ';') $statements[] = $stmt;
			$current = '';
		}
	}

	$executed = 0;
	$skipped = 0;
	$errors = array();
	$details = array();

	foreach($statements as $stmt) {
		$desc = admin_update_describe_sql($stmt);

		// 预检查：是否已应用
		if(admin_update_check_applied($stmt)) {
			$skipped++;
			$details[] = array('status' => 'skip', 'desc' => $desc, 'msg' => '已应用，无需执行');
			continue;
		}

		// 执行
		try {
			$r = $db->exec($stmt);
			if($r !== FALSE) {
				$executed++;
				$details[] = array('status' => 'ok', 'desc' => $desc, 'msg' => '执行成功');
				continue;
			}
			$err = $db->errstr;
		} catch(Exception $e) {
			$err = $e->getMessage();
		}

		// 判断错误是否无害
		if(admin_update_is_harmless_error($err)) {
			$skipped++;
			$details[] = array('status' => 'skip', 'desc' => $desc, 'msg' => '已存在，无需重复执行');
		} else {
			$errors[] = $err . " | SQL: " . substr($stmt, 0, 100);
			$details[] = array('status' => 'error', 'desc' => $desc, 'msg' => $err);
		}
	}

	// 构建消息
	$total = count($statements);
	$msg = "数据库升级完成：共 $total 条语句";
	if($executed > 0) $msg .= "，执行 $executed 条";
	if($skipped > 0) $msg .= "，跳过 $skipped 条（已应用）";
	if($errors) $msg .= "，错误 " . count($errors) . " 条";
	$msg .= "\n";
	foreach($details as $d) {
		$icon = $d['status'] === 'ok' ? '✓' : ($d['status'] === 'skip' ? '○' : '✗');
		$msg .= "$icon {$d['desc']}（{$d['msg']}）\n";
	}

	return array('ok' => empty($errors), 'msg' => $msg, 'executed' => $executed, 'skipped' => $skipped, 'errors' => $errors, 'details' => $details);
}

// 更新安装时一律排除的站点相对路径（末尾 / 表示整棵目录）
// 源码包（GitHub zipball）不遵守 .gitattributes 的 export-ignore，里面带着
// tool/ 迁移脚本、AGENTS.md、开发用静态资源，安装时必须剔除，避免装进线上可访问目录。
function xw_update_ignore_list() {
	return array(
		// 开发/维护脚本与仓库元数据：绝不应该出现在线上
		'tool/',
		'AGENTS.md',
		'.gitignore',
		'.gitattributes',
		// 装完即无用的安装残留
		'install/gen_post.php',
		'install/alter.sql',
		// 未被引用的静态资源（与 .gitattributes 的 export-ignore 清单保持一致）
		'view/js/jquery-3.3.1.js',
		'view/js/vue.js',
		'view/js/bootstrap.bundle.js',
		'view/js/upload.js',
		'view/font/FontAwesome.otf',
		'view/img/logo1.png',
		'view/img/water-small-xiuno.png',
		'view/img/water-small-xiuno.psd',
		'view/img/favicon1.ico',
		'view/css/bootstrap-umeditor.css',
	);
}

// 判断站点相对路径是否命中排除清单（目录规则按其前缀匹配）
function admin_update_ignore_match($relpath, $ignore) {
	$relpath = ltrim(str_replace('\\', '/', $relpath), '/');
	foreach($ignore as $rule) {
		if(substr($rule, -1) == '/') {
			$dir = substr($rule, 0, -1);
			if($relpath === $dir || strpos($relpath, $dir.'/') === 0) return TRUE;
		} elseif($relpath === $rule) {
			return TRUE;
		}
	}
	return FALSE;
}

// 清除站点根下命中的排除路径（只在源码包安装时调用）：
// 以前用源码包更新过的站点可能残留 tool/ 等，留着会被 HTTP 直接访问到。
function admin_update_purge_ignore($dstdir, $ignore) {
	$dstdir = rtrim(str_replace('\\', '/', $dstdir), '/').'/';
	$removed = array();
	foreach($ignore as $rule) {
		$path = $dstdir.$rule;
		if(is_dir($path)) {
			rmdir_recusive($path, 0);
			$removed[] = $rule;
		} elseif(is_file($path)) {
			@xn_unlink($path);
			$removed[] = $rule;
		}
	}
	return $removed;
}

// 递归覆盖目录：$srcdir 下的文件合并到 $dstdir，跳过 $skip 目录（名）；
// $ignore 为站点相对路径排除清单（见 xw_update_ignore_list），$rel 为当前层相对路径
// 返回 array('copied'=>被覆盖的文件, 'added'=>新增的文件, 'failed'=>写入失败的文件)
// failed 为空表示全部成功；调用方应据此判断是否需要回滚
function admin_update_cover($srcdir, $dstdir, $skip = array(), $ignore = array(), $rel = '') {
	$stat = array('copied' => array(), 'added' => array(), 'failed' => array());
	substr($srcdir, -1) != '/' AND $srcdir .= '/';
	substr($dstdir, -1) != '/' AND $dstdir .= '/';
	$dir = @opendir($srcdir);
	if(!$dir) return $stat;
	while(FALSE !== ($file = readdir($dir))) {
		if($file == '.' || $file == '..') continue;
		if(in_array($file, $skip)) continue;
		$relpath = $rel.$file;
		if(!empty($ignore) && admin_update_ignore_match($relpath, $ignore)) continue;
		$src = $srcdir.$file;
		$dst = $dstdir.$file;
		if(is_dir($src)) {
			if(!is_dir($dst) && !@mkdir($dst, 0777, TRUE)) {
				$stat['failed'][] = $dst.'/';
				continue;
			}
			$sub = admin_update_cover($src, $dst, $skip, $ignore, $relpath.'/');
			foreach($sub as $k => $v) $stat[$k] = array_merge($stat[$k], $v);
		} else {
			$isnew = !is_file($dst);
			// 抑制 copy() 原生 Warning：失败会记入 failed 并由调用方统一上报/回滚
			if(@xn_copy($src, $dst)) {
				$isnew ? ($stat['added'][] = $dst) : ($stat['copied'][] = $dst);
			} else {
				$stat['failed'][] = $dst;
			}
		}
	}
	closedir($dir);
	return $stat;
}

// 更新失败时自动回滚：用 $backupdir 恢复主程序，删掉本次新增的文件（备份里没有、无法靠覆盖恢复），并清缓存
function admin_update_auto_rollback($backupdir, $added = array()) {
	global $conf;
	if(empty($backupdir) || !is_dir($backupdir)) return FALSE;
	substr($backupdir, -1) != '/' AND $backupdir .= '/';
	// 备份目录自身不应包含这些条目，防御性跳过
	$skip = array('conf', 'upload', 'log', 'tmp', 'backup', 'update_info.txt', 'index.html', '.htaccess');
	admin_update_cover($backupdir, APP_PATH, $skip);
	foreach($added as $f) {
		is_file($f) AND @xn_unlink($f);
	}
	rmdir_recusive($conf['tmp_path'], 1);
	cache_truncate();
	function_exists('opcache_reset') AND @opcache_reset();
	return TRUE;
}

// ==================== 更新备份 / 回滚 (XIUNO XW) ====================

// 备份根目录（独立于 tmp/，不会被清临时文件删除）
function admin_update_backup_dir() {
	return APP_PATH.'backup/';
}

// 备份目录防 Web 访问：写入拒绝规则 + 空 index.html，防止备份内容（含程序/配置）被直接下载
function admin_update_backup_protect($dir) {
	!is_file($dir.'index.html') AND @file_put_contents($dir.'index.html', '');
	!is_file($dir.'.htaccess') AND @file_put_contents($dir.'.htaccess', "Order allow,deny\nDeny from all\nRequire all denied\n");
}

// 备份当前主程序：复制 APP_PATH 下除数据/缓存/配置目录外的全部文件到 backup/update_YYYYmmdd_HHMMSS/
function admin_update_backup_create($tag = '') {
	global $conf, $time;
	$dir = admin_update_backup_dir();
	!is_dir($dir) AND mkdir($dir, 0777, TRUE);
	admin_update_backup_protect($dir);
	$backupdir = $dir.'update_'.date('Ymd_His').'/';
	mkdir($backupdir, 0777, TRUE);
	// 备份主程序（插件 / 模板 / 主文件），跳过数据、缓存、配置目录（update 从不覆盖 conf/upload/log）
	$skip = array('conf', 'upload', 'log', 'tmp', 'backup');
	admin_update_cover(APP_PATH, $backupdir, $skip);
	// 记录本次备份信息，便于回滚定位与展示
	file_put_contents($backupdir.'update_info.txt', "version={$conf['version']}\ntime={$time}\ntag={$tag}\n");
	return $backupdir;
}

// 备份目录列表（按时间倒序，新的在前）
function admin_update_backup_list() {
	$dir = admin_update_backup_dir();
	$arr = glob($dir.'update_*');
	$list = array();
	if($arr) foreach($arr as $dir1) {
		if(!is_dir($dir1) || strpos(basename($dir1), 'update_') !== 0) continue;
		$info = array('version'=>'', 'time'=>0, 'tag'=>'');
		$infile = $dir1.'/update_info.txt';
		if(is_file($infile)) {
			foreach(file($infile, FILE_IGNORE_NEW_LINES) as $line) {
				if(strpos($line, '=') === FALSE) continue;
				list($k, $v) = explode('=', $line, 2);
				$info[$k] = $v;
			}
		}
		$list[] = array(
			'dir' => basename($dir1),
			'path' => $dir1,
			'version' => $info['version'],
			'time' => empty($info['time']) ? @filemtime($dir1) : intval($info['time']),
			'tag' => $info['tag'],
		);
	}
	usort($list, function($a, $b) { return $b['time'] - $a['time']; });
	return $list;
}

// 只保留最近 $keep 份备份，删除更早的
function admin_update_backup_rotate($keep = 2) {
	$list = admin_update_backup_list();
	foreach(array_slice($list, $keep) as $backup) {
		rmdir_recusive($backup['path']);
	}
}

// 删除指定备份目录
function admin_update_backup_delete($dirname) {
	$dirname = preg_replace('#[^\w-]#', '', $dirname);
	if(strpos($dirname, 'update_') !== 0) message(-1, lang('admin_update_backup_invalid'));
	$path = admin_update_backup_dir().$dirname;
	if(!is_dir($path)) message(-1, lang('admin_update_backup_not_exists'));
	rmdir_recusive($path);
	message(0, lang('admin_update_backup_deleted'));
}

// 回滚到指定备份目录
function admin_update_rollback($dirname) {
	global $conf;
	csrf_check();
	$dirname = preg_replace('#[^\w-]#', '', $dirname);
	if(strpos($dirname, 'update_') !== 0) message(-1, lang('admin_update_backup_invalid'));
	$backupdir = admin_update_backup_dir().$dirname.'/';
	if(!is_dir($backupdir) || !is_file($backupdir.'update_info.txt')) message(-1, lang('admin_update_backup_not_exists'));

	set_time_limit(0);
	@ini_set('memory_limit', '256M');

	// 回滚前先备份当前状态，防止误操作（并入最近 2 份保留机制）
	$curdir = admin_update_backup_create('rollback_before');

	// 恢复备份：跳过数据/缓存/备份目录，防止覆盖用户数据
	$skip = array('upload', 'log', 'tmp', 'backup');
	$rollback_stat = admin_update_cover($backupdir, APP_PATH, $skip);

	// 清编译缓存 + 缓存 + OPcache
	rmdir_recusive($conf['tmp_path'], 1);
	cache_truncate();
	function_exists('opcache_reset') AND @opcache_reset();
	admin_update_backup_rotate();

	$msg = lang('admin_update_rollback_success', array('dir'=>$dirname));
	if(!empty($rollback_stat['failed'])) {
		$msg .= '<br>'.lang('admin_update_cover_failed', array(
			'count' => count($rollback_stat['failed']),
			'files' => implode('<br>', array_slice($rollback_stat['failed'], 0, 20)),
		));
	}
	message(0, $msg);
}

// ==================== 数据库健康检查 (XIUNO XW) ====================

// 解析 upgrade.sql 为结构化步骤
function admin_db_parse_upgrade_sql($srcdir = '') {
	if(empty($srcdir)) $srcdir = APP_PATH;
	$upgrade_file = $srcdir.'install/upgrade.sql';
	if(!is_file($upgrade_file)) return array();

	$sql_content = @file_get_contents($upgrade_file);
	if(empty($sql_content)) return array();

	$statements = array();
	$lines = explode("\n", $sql_content);
	$current = '';
	foreach($lines as $line) {
		$line = trim($line);
		if($line === '' || strpos($line, '#') === 0 || strpos($line, '--') === 0) continue;
		$current .= ' '.$line;
		if(substr($line, -1) === ';') {
			$stmt = trim($current);
			if($stmt !== ';') $statements[] = $stmt;
			$current = '';
		}
	}

	$steps = array();
	foreach($statements as $stmt) {
		$desc = admin_update_describe_sql($stmt);
		$check = admin_db_build_check($stmt);
		$fix = $stmt;
		$steps[] = array(
			'sql' => $stmt,
			'desc' => $desc,
			'check' => $check,
			'fix' => $fix,
		);
	}
	return $steps;
}

// 根据 SQL 语句生成检查语句
function admin_db_build_check($stmt) {
	global $db;
	// ADD COLUMN → 检查列是否存在
	if(preg_match('/ALTER\s+TABLE\s+(\S+)\s+ADD\s+COLUMN\s+(\S+)/i', $stmt, $m)) {
		return array(
			'type' => 'column',
			'table' => $m[1],
			'name' => $m[2],
			'sql' => "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$m[1]}' AND COLUMN_NAME = '{$m[2]}'",
		);
	}
	// ADD KEY/INDEX → 检查索引是否存在
	if(preg_match('/ALTER\s+TABLE\s+(\S+)\s+ADD\s+(?:KEY|INDEX)\s+(\w+)/i', $stmt, $m)) {
		return array(
			'type' => 'index',
			'table' => $m[1],
			'name' => $m[2],
			'sql' => "SELECT INDEX_NAME FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$m[1]}' AND INDEX_NAME = '{$m[2]}'",
		);
	}
	// DROP KEY/INDEX → 检查索引是否已不存在
	if(preg_match('/ALTER\s+TABLE\s+(\S+)\s+DROP\s+(?:KEY|INDEX)\s+(\S+)/i', $stmt, $m)) {
		return array(
			'type' => 'index_absent',
			'table' => $m[1],
			'name' => $m[2],
			'sql' => "SELECT INDEX_NAME FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$m[1]}' AND INDEX_NAME = '{$m[2]}'",
		);
	}
	// DROP COLUMN → 检查列是否已不存在
	if(preg_match('/ALTER\s+TABLE\s+(\S+)\s+DROP\s+COLUMN\s+(\S+)/i', $stmt, $m)) {
		return array(
			'type' => 'column_absent',
			'table' => $m[1],
			'name' => $m[2],
			'sql' => "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$m[1]}' AND COLUMN_NAME = '{$m[2]}'",
		);
	}
	// CREATE TABLE → 检查表是否存在
	if(preg_match('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?(\S+)/i', $stmt, $m)) {
		$tbl = preg_replace('/^`?(\w+)`?.*$/', '$1', $m[1]);
		return array(
			'type' => 'table',
			'table' => $tbl,
			'name' => $tbl,
			'sql' => "SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$tbl}'",
		);
	}
	return null;
}

// 检查单条 SQL 是否已应用
function admin_db_check_step($step) {
	global $db;
	$check = $step['check'];
	if(!$check) return array('applied' => false, 'reason' => '无法自动检查');

	$r = db_sql_find_one($check['sql']);
	switch($check['type']) {
		case 'column':
			return array('applied' => !empty($r), 'reason' => !empty($r) ? '字段已存在' : '字段缺失');
		case 'index':
			return array('applied' => !empty($r), 'reason' => !empty($r) ? '索引已存在' : '索引缺失');
		case 'index_absent':
			return array('applied' => empty($r), 'reason' => empty($r) ? '索引已删除' : '索引仍存在');
		case 'column_absent':
			return array('applied' => empty($r), 'reason' => empty($r) ? '字段已删除' : '字段仍存在');
		case 'table':
			return array('applied' => !empty($r), 'reason' => !empty($r) ? '表已存在' : '表缺失');
		default:
			return array('applied' => false, 'reason' => '未知检查类型');
	}
}

// 执行数据库健康检查
function admin_db_check() {
	$steps = admin_db_parse_upgrade_sql();
	$results = array();
	$ok_count = 0;
	$fix_count = 0;
	$fail_count = 0;

	foreach($steps as $i => $step) {
		$check_result = admin_db_check_step($step);
		$applied = $check_result['applied'];
		$results[] = array(
			'index' => $i + 1,
			'desc' => $step['desc'],
			'sql' => $step['sql'],
			'applied' => $applied,
			'reason' => $check_result['reason'],
			'needs_fix' => !$applied && $step['check'] !== null,
		);
		if($applied) {
			$ok_count++;
		} elseif($step['check'] !== null) {
			$fix_count++;
		} else {
			$fail_count++;
		}
	}

	// 检查已启用插件所需的数据表
	$plugin_tables = admin_db_check_plugin_tables();
	$results = array_merge($results, $plugin_tables['results']);
	$ok_count += $plugin_tables['ok'];
	$fix_count += $plugin_tables['need_fix'];

	return array(
		'ok' => true,
		'results' => $results,
		'summary' => array(
			'total' => count($results),
			'ok' => $ok_count,
			'need_fix' => $fix_count,
			'unknown' => $fail_count,
		),
	);
}

// 扫描已启用插件的 install.php，提取 CREATE TABLE 并检查表是否存在
function admin_db_check_plugin_tables() {
	global $db;
	$plugin_dir = APP_PATH.'plugin/';
	$results = array();
	$ok = 0;
	$need_fix = 0;

	if(!is_dir($plugin_dir)) return array('results' => $results, 'ok' => 0, 'need_fix' => 0);

	$dirs = glob($plugin_dir.'*', GLOB_ONLYDIR);
	if(!$dirs) return array('results' => $results, 'ok' => 0, 'need_fix' => 0);

	foreach($dirs as $dir) {
		$name = basename($dir);
		$conf_file = $dir.'/conf.json';
		if(!is_file($conf_file)) continue;
		$conf = @json_decode(file_get_contents($conf_file), true);
		if(!$conf || empty($conf['enable'])) continue;

		$install_file = $dir.'/install.php';
		if(!is_file($install_file)) continue;

		$content = file_get_contents($install_file);
		// 提取所有 CREATE TABLE 语句中的表名
		if(preg_match_all('/CREATE\s+TABLE\s+IF\s+NOT\s+EXISTS\s+\{?\$tablepre\}?\s*(\w+)/i', $content, $m)) {
			foreach($m[1] as $tbl) {
				$r = db_sql_find_one("SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$db->tablepre}{$tbl}'");
				$exists = !empty($r);
				$results[] = array(
					'index' => count($results) + 1,
					'desc' => "插件 {$name} 表 {$tbl}",
					'sql' => '',
					'applied' => $exists,
					'reason' => $exists ? '表已存在' : '表缺失',
					'needs_fix' => !$exists,
				);
				if($exists) {
					$ok++;
				} else {
					$need_fix++;
				}
			}
		}
	}

	return array('results' => $results, 'ok' => $ok, 'need_fix' => $need_fix);
}

// 一键修复数据库（只执行缺失的部分）
function admin_db_fix() {
	$steps = admin_db_parse_upgrade_sql();
	$executed = 0;
	$skipped = 0;
	$errors = array();
	$details = array();

	foreach($steps as $i => $step) {
		$desc = $step['desc'];

		// 检查是否已应用
		if($step['check']) {
			$check_result = admin_db_check_step($step);
			if($check_result['applied']) {
				$skipped++;
				$details[] = array('status' => 'skip', 'desc' => $desc, 'msg' => $check_result['reason']);
				continue;
			}
		}

		// 执行
		try {
			$r = db_exec($step['fix']);
			if($r !== FALSE) {
				$executed++;
				$details[] = array('status' => 'ok', 'desc' => $desc, 'msg' => '修复成功');
				continue;
			}
			$err = $db->errstr;
		} catch(Exception $e) {
			$err = $e->getMessage();
		}

		if(admin_update_is_harmless_error($err)) {
			$skipped++;
			$details[] = array('status' => 'skip', 'desc' => $desc, 'msg' => '已存在，无需重复执行');
		} else {
			$errors[] = $err;
			$details[] = array('status' => 'error', 'desc' => $desc, 'msg' => $err);
		}
	}

	// 修复缺失的插件表
	$plugin_fix = admin_db_fix_plugin_tables();
	$executed += $plugin_fix['executed'];
	$skipped += $plugin_fix['skipped'];
	$errors = array_merge($errors, $plugin_fix['errors']);
	$details = array_merge($details, $plugin_fix['details']);

	$msg = "修复完成：共 " . count($steps) . " 条";
	if($executed > 0) $msg .= "，执行 $executed 条";
	if($skipped > 0) $msg .= "，跳过 $skipped 条";
	if($errors) $msg .= "，错误 " . count($errors) . " 条";

	return array(
		'ok' => empty($errors),
		'msg' => $msg,
		'executed' => $executed,
		'skipped' => $skipped,
		'errors' => $errors,
		'details' => $details,
	);
}

// 修复缺失的插件表：从 install.php 提取 CREATE TABLE 并执行
function admin_db_fix_plugin_tables() {
	global $db;
	$plugin_dir = APP_PATH.'plugin/';
	$executed = 0;
	$skipped = 0;
	$errors = array();
	$details = array();

	if(!is_dir($plugin_dir)) return array('executed' => 0, 'skipped' => 0, 'errors' => array(), 'details' => array());

	$dirs = glob($plugin_dir.'*', GLOB_ONLYDIR);
	if(!$dirs) return array('executed' => 0, 'skipped' => 0, 'errors' => array(), 'details' => array());

	foreach($dirs as $dir) {
		$name = basename($dir);
		$conf_file = $dir.'/conf.json';
		if(!is_file($conf_file)) continue;
		$conf = @json_decode(file_get_contents($conf_file), true);
		if(!$conf || empty($conf['enable'])) continue;

		$install_file = $dir.'/install.php';
		if(!is_file($install_file)) continue;

		$content = file_get_contents($install_file);
		// 逐行提取 CREATE TABLE 语句
		$lines = explode("\n", $content);
		$capturing = false;
		$sql = '';
		$tbl = '';
		foreach($lines as $line) {
			if(!$capturing) {
				if(preg_match('/CREATE\s+TABLE\s+IF\s+NOT\s+EXISTS\s+\{?\$tablepre\}?\s*(\w+)/i', $line, $m)) {
					$capturing = true;
					$tbl = $m[1];
					// 清理行内 PHP 赋值前缀和尾部引号/分号
					$line = preg_replace('/^\s*\$sql\s*=\s*["\']/', '', $line);
					$line = preg_replace('/["\'];?\s*$/', '', $line);
					$sql = $line . "\n";
				}
			} else {
				// 检测建表语句结束（ENGINE= 行）
				if(preg_match('/ENGINE\s*=/i', $line)) {
					$line = preg_replace('/["\'];?\s*$/', '', $line);
					$sql .= $line;
					$capturing = false;

					// 检查表是否已存在
					$r = db_sql_find_one("SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$db->tablepre}{$tbl}'");
					if(!empty($r)) {
						$skipped++;
						$details[] = array('status' => 'skip', 'desc' => "插件 {$name} 表 {$tbl}", 'msg' => '表已存在');
						$sql = '';
						$tbl = '';
						continue;
					}

					// 替换表前缀并执行
					$sql = str_replace('{$tablepre}', $db->tablepre, $sql);
					try {
						$r = db_exec($sql);
						if($r !== FALSE) {
							$executed++;
							$details[] = array('status' => 'ok', 'desc' => "插件 {$name} 表 {$tbl}", 'msg' => '创建成功');
						} else {
							$err = $db->errstr;
							$errors[] = $err;
							$details[] = array('status' => 'error', 'desc' => "插件 {$name} 表 {$tbl}", 'msg' => $err);
						}
					} catch(Exception $e) {
						$err = $e->getMessage();
						$errors[] = $err;
						$details[] = array('status' => 'error', 'desc' => "插件 {$name} 表 {$tbl}", 'msg' => $err);
					}
					$sql = '';
					$tbl = '';
				} else {
					$sql .= $line . "\n";
				}
			}
		}
	}

	return array('executed' => $executed, 'skipped' => $skipped, 'errors' => $errors, 'details' => $details);
}

// hook admin_func_end.php

?>
