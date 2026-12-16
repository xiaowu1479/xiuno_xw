include _include(APP_PATH.'plugin/till_thread_cover/model/till_thread_cover.func.php');

// 设置缺失时给默认值，避免模板里 $till_thread_cover_setting['max_size_mb'] 报 Notice
$till_thread_cover_setting = till_thread_cover_get_setting();
