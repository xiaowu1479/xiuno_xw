<?php exit;
		// todo:
		
		$tagids = param('tagid', array(0));
		
		// XIUNO XW: 版块只要配置了标签分类，就强制要求至少绑定一个标签（分类勾了「强制」或有默认标签时按原逻辑走）
		if(!empty($forum['tagcatelist'])) {
			$alltagids = array();
			$hasdefault = FALSE;
			foreach($forum['tagcatelist'] as $cate) {
				$alltagids = array_merge($alltagids, array_keys($cate['tagmap']));
				if(!empty($cate['defaulttagid'])) $hasdefault = TRUE;
			}
			if(!$hasdefault && empty(array_intersect($alltagids, $tagids))) {
				message(-1, '请先选择标签再发布主题');
			}
		}
		
		if(!empty($forum['tagcatemap'])) {
			$tagcatemap = $forum['tagcatemap'];
			foreach($forum['tagcatemap'] as $cate) {
				$defaulttagid = $cate['defaulttagid'];
				$isforce = $cate['isforce'];
				$catetags = array_keys($cate['tagmap']);
				$intersect = array_intersect($catetags, $tagids);
				// 判断是否强制
				if($isforce) {
					if(empty($intersect)) {
						message(-1, '请选择'.$cate['name']);
					}
				}
				
			}
		}
		
?>