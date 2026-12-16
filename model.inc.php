<?php

!defined('DEBUG') AND exit('Forbidden');

// 可以合并成一个文件，加快速度
// merge to one file.

// hook model_inc_start.php

$include_model_files = array (
	APP_PATH.'model/kv.func.php',
	APP_PATH.'model/queue.func.php',
	APP_PATH.'model/group.func.php',
	APP_PATH.'model/user.func.php',
	APP_PATH.'model/forum.func.php',
	APP_PATH.'model/forum_access.func.php',
	APP_PATH.'model/thread.func.php',
	APP_PATH.'model/thread_top.func.php',
	APP_PATH.'model/post.func.php',
	APP_PATH.'model/attach.func.php',
	APP_PATH.'model/check.func.php',
	APP_PATH.'model/mythread.func.php',
	APP_PATH.'model/runtime.func.php',
	APP_PATH.'model/table_day.func.php',
	APP_PATH.'model/cron.func.php',
	APP_PATH.'model/form.func.php',
	APP_PATH.'model/misc.func.php',
	APP_PATH.'model/session.func.php',
	APP_PATH.'model/nav.func.php',
	
	// hook model_inc_file.php
	
);

// hook model_inc_include_before.php

if(DEBUG) {
	foreach ($include_model_files as $model_files) {
		include _include($model_files);
	}
} else {
	
	$model_min_file = $conf['tmp_path'].'model.min.php';
	// 任一 model 源文件比编译产物新时自动重建，避免“改了代码不生效”（XIUNO XW）。
	// 注意：改插件钩子（plugin/*/hook/）仍需清空 tmp。
	$model_mtime = 0;
	foreach($include_model_files as $model_files) {
		$t = @filemtime($model_files);
		$t > $model_mtime AND $model_mtime = $t;
	}
	$isfile = is_file($model_min_file) && @filemtime($model_min_file) >= $model_mtime;
	if(!$isfile) {
		$s = '';
		foreach($include_model_files as $model_files) {
			
			// 压缩后不利于调试，有时候碰到未结束的 php 标签，会暴 500 错误
			//$s .= php_strip_whitespace(_include($model_files));

			$t = file_get_contents(_include($model_files));
			$t = trim($t);
			$t = ltrim($t, '<?php');
			$t = rtrim($t, '?>');
			$s .= "<?php\r\n".$t."\r\n?>";

		}
		// 安全：禁止直接经 URL 访问 model.min.php（未定义 DEBUG 时返回 403）
		$s = "<?php\r\n!defined('DEBUG') AND http_response_code(403) AND exit('Forbidden');\r\n?>\r\n".$s;
		$r = file_put_contents($model_min_file, $s);
		unset($s);
	}
	include $model_min_file;
}

// hook model_inc_end.php









/*
function xn_php_strip_whitespace($file) {
	$s = php_strip_whitespace($file);
	if(substr($s, 0, 5) == '<?php') {
		$s = substr($s, 5);
	}
	if(substr($s, -2) == '?>') {
		$s = substr($s, 0, -2);
	}
	return $s;
}*/

?>