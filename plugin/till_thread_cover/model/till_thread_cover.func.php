<?php
function till_thread_cover_remove($file){
    if(!empty($file)){
        return xn_unlink('./' . $file);
    }
}

function till_thread_cover_default_setting() {
    return array(
        'max_size_mb' => 2,
        'show_on_thread_page' => true,
        'use_preset_css' => true,
    );
}

function till_thread_cover_get_setting() {
    $setting = setting_get('till_thread_cover_setting');
    if(!is_array($setting)) {
        $setting = array();
    }
    return array_merge(till_thread_cover_default_setting(), $setting);
}
