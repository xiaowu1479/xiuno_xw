<?php
defined('DEBUG') OR exit('Forbidden');
$tablepre = $db->tablepre;
// 幂等：列不存在时跳过
$col = db_sql_find_one("SHOW COLUMNS FROM `{$tablepre}thread` LIKE 'cover'");
if(!empty($col)) {
    db_exec("ALTER TABLE `{$tablepre}thread` DROP COLUMN `cover`");
}
setting_delete('till_thread_cover_setting');