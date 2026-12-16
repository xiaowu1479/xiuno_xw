<?php
/**
 * XIUNO XW 适配：主题里“允许填写 HTML”的设置项统一解码
 *
 * 主题模板原先只做一次 htmlspecialchars_decode()，但设置项经过
 * 后台表单保存时会被 htmlspecialchars() 转义；一旦保存过多次，
 * 库里的值就是多层转义（&amp;amp;copy; / &amp;lt;a），只解一层
 * 仍会把 <a>、<ul>、<p> 当普通文本输出。
 *
 * 这里循环解码到稳定为止（最多 5 层，兼容历史脏数据）。
 */
if (!function_exists('stately_html_decode')) {
	function stately_html_decode($s, $depth = 5) {
		if (!is_string($s) || $s === '') {
			return '';
		}
		for ($i = 0; $i < $depth; $i++) {
			$d = htmlspecialchars_decode($s, ENT_QUOTES);
			if ($d === $s) {
				break;
			}
			$s = $d;
		}
		return $s;
	}
}

if (!function_exists('stately_footer_html')) {
	function stately_footer_html($s) {
		return stately_html_decode($s);
	}
}