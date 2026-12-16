if($isfirst){
    // 注意：param() 的第二参数必须传字符串，否则会按 intval 处理（传 null/false 会把封面变成 0）
    if(!isset($_REQUEST['cover'])){
        // 表单没带 cover 字段（例如快速编辑），保持原封面不动
        return;
    }
    $cover = trim(param('cover', '', FALSE));
    if(!empty($thread['cover']) && !empty($cover) && $thread['cover'] != $cover){
        till_thread_cover_remove($thread['cover']);
    }
    thread__update($tid, array('cover' => $cover));
}