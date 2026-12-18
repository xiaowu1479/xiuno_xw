<?php

defined('DEBUG') OR exit('Forbidden');

$tablepre = $db->tablepre;
$col = db_sql_find_one("SHOW COLUMNS FROM `{$tablepre}thread` LIKE 'steam_cards'");
if(empty($col)) {
	db_exec("ALTER TABLE `{$tablepre}thread` ADD COLUMN `steam_cards` TEXT NULL COMMENT 'Steam游戏卡快照'");
}
