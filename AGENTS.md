# AGENTS.md — XIUNO XW 开发 / 发行流程速查

仓库：`https://github.com/xiaowu1479/xiuno_xw.git`（本地在 `D:\local_php_build\phpstudy_pro\WWW\xiuluo11`，Windows + PowerShell 5.1）

## 一、改完代码/插件后要清编译缓存

Xiuno 会把带插件钩子的文件编译到 `tmp/`。源码或插件改动后，**不清理不生效**：

- 后台：其他 → 清理缓存 → 勾选「清空临时文件」提交
- 或直接删除对应编译文件，下次请求自动重编译：
  - `tmp/lang_zh-cn_bbs.php`（语言钩子）
  - `tmp/view_htm_header.inc.htm`（前台 header 覆盖）
  - `tmp/plugin_zaesky_theme_light_setting.php`、`tmp/_plugin_zaesky_theme_light_view_htm_settingItem_*.htm`（主题设置页）
- 主题/插件文件用 `php -l` 验证语法（本机 PHP：`D:\local_php_build\phpstudy_pro\Extensions\php\php7.4.3nts\php.exe`）
- ⚠️ **钩子文件格式规则**（编译器行为 `model/plugin.func.php:380-382`）：
  - `.php` 钩子文件须以 `<?php exit;` 开头，编译器用正则 `#^\s*<\?php\s*exit;(.*?)(?:\?>)?\s*$#is` 剥离后注入
  - **lang 钩子**（如 `lang_zh_cn_bbs.php`）：源文件是 `return array(...)` 数组定义，钩子点在数组内部。必须用**数组键值对**格式，不能用 `$lang['key']='val'` 赋值！正确：`'xw_chat_title'=>'聊天室',`  错误：`<?php $lang['xw_chat_title']='聊天室';`
  - **model 钩子**（如 `model_inc_file.php`）：钩子点在数组内，须用数组元素格式（不带 `<?php` 标签）
  - **view/htm 钩子**（如 `header_nav_forum_end.htm`）：直接输出 HTML/PHP，用 `<?php exit;` 开头即可
  - **route 钩子**（如 `index_route_case_end.php`）：钩子点在 `switch` 语句内，须用 `case 'xxx':` 格式

## 二、发行版发布流程（vX.Y.Z）

1. **改版本号**：`index.php` 第 40 行 `$conf['version'] = 'X.Y.Z';`
2. **CHANGELOG.md**：更新日志顶部新增 `### vX.Y.Z (日期)` 条目，格式见现有记录（README.md 只保留简介/使用/特点，不放大段日志）
3. **暂存/提交**（只加相关文件）：
   - `git add <改动文件>`
   - `git commit -m "vX.Y.Z: 一句话摘要"`（沿用历史风格）
4. **推送**：`git push origin main`
5. **打 tag 并推送**：
   - `git tag -a vX.Y.Z -m "vX.Y.Z: 摘要"`
   - `git push origin vX.Y.Z`
6. **打包发行版**（可选，推荐只给"最新版本"备一份成品包）：
   - `powershell -ExecutionPolicy Bypass -File tool\build_release.ps1 -Version X.Y.Z`
   - 脚本会 `git archive`、把归档内全部 `plugin/*/conf.json` 规范为 `installed=0` / `enable=0` 后再打包，产物为仓库根目录的 `xiuno_xw_vX.Y.Z.tar.gz`（已被 .gitignore 忽略，不会误提交）
   - 打包前工作区应干净（提交后再打包）；仅临时验证可加 `-AllowDirty -Ref HEAD`
   - 不要再用裸 `git archive` 直接出包，否则会把开发站当前已安装的插件状态带进发行版
   - `.gitattributes` 负责剔除 `tool/`、`AGENTS.md`、`.gitignore/.gitattributes`、`install/gen_post.php`、`install/alter.sql` 及未引用的静态资源
7. **创建 GitHub Release 并上传附件**（可选，见下节）

> 更新器（后台「其他 → 更新」）优先使用 Release 附件；某版本**只推 tag 不建 Release 也能发版**：
> 检测会退化为 `tags` 接口，分页拉全部 tag 后按 `version_compare` 取最高版本，下载该 tag 的
> 源码包安装（`admin_update_cover()` 按 `xw_update_ignore_list()` 过滤排除路径，并清理站点上
> 残留的 `tool/` 等）。Release 附件只是"成品包"来源，不影响 tag 发版。

## 三、创建 GitHub Release（gh 未安装，用 REST API）

Token 从 Windows 凭据管理器读取（无需用户再登录）：

```powershell
$cred = "protocol=https`nhost=github.com`n`n" | git credential fill
$token = (($cred -split "`n") | Where-Object { $_ -like "password=*" }) -replace "^password=",""
$headers = @{ Authorization = "Bearer $token"; "User-Agent" = "XIUNO-XW-release"; "Accept" = "application/vnd.github+json" }
```

1. 建 Release：

```powershell
$body = @{ tag_name="vX.Y.Z"; target_commitish="main"; name="vX.Y.Z"; body=<见下方编码注意>; draft=$false; prerelease=$false } | ConvertTo-Json
Invoke-RestMethod -Method Post -Uri "https://api.github.com/repos/xiaowu1479/xiuno_xw/releases" -Headers $headers -Body $body -ContentType "application/json"
# 记下返回的 id（release_id）和 upload_url
```

2. 上传附件：

```powershell
$uploadUrl = "https://uploads.github.com/repos/xiaowu1479/xiuno_xw/releases/<release_id>/assets?name=xiuno_xw_vX.Y.Z.tar.gz"
Invoke-RestMethod -Method Post -Uri $uploadUrl -Headers $headers -InFile "<tar.gz绝对路径>" -ContentType "application/gzip"
```

3. 改正文（如需修正）：

```powershell
Invoke-RestMethod -Method Patch -Uri "https://api.github.com/repos/xiaowu1479/xiuno_xw/releases/<release_id>" -Headers $headers -Body $json -ContentType "application/json; charset=utf-8"
```

### ⚠️ 编码坑（重要）

- **PowerShell 命令行里直接写中文会变乱码**（`?`/`????????`）。Release body 含中文时：
  1. **用 PHP 脚本写 UTF-8 JSON 文件**（Write/Edit 工具写 `.php` 文件，再用 `php.exe` 执行）
  2. **用 curl.exe 发请求**（curl 自动处理 UTF-8 编码），不要用 `Invoke-RestMethod` 的 `-Body` 参数传 string（会用系统默认编码 GBK）
  3. 正确做法：`curl.exe -X PATCH ... -d "@json文件路径"` 或 `-d @-` 从 stdin 读取
- 控制台回显中文乱码**不代表数据错误**，可能是控制台代码页问题；用 API GET 取回正文写文件即可验证是否正常。

## 四、注意点

- 未跟踪文件默认不纳入发行版（git archive 只含已提交文件）；如用户新增图标等资源，打包前确认是否 `git add`
- 插件状态约定：仓库/开发站 `plugin/*/conf.json` 可保持 `installed=1`；发行包由 `tool/build_release.ps1` 统一规范为 `installed=0`/`enable=0`。更新器 `admin_update_do()` 覆盖前记录站点状态、覆盖后恢复；旧更新器首次把全站插件置 0 时，`plugin_init()` 会从 `backup/update_*` 备份自愈一次（`conf/plugin_state_restore.txt` 记录已处理备份，已 `.gitignore`）。
- 后台「检测更新」的自动更新逻辑：下载 Release 附件（zip/tar.gz）→ 解压定位 index.php 根目录 → 覆盖主程序（备份 conf/upload/log），详见 `admin/admin.func.php`
- 修改主题（如 zaesky_theme_light）后，`plugin/zaesky_theme_light/conf.json` 保持 `enable:1`，新增覆盖模板放 `overwrite/` 下、设置项在 `setting.php` + `view/htm/settingItem/*.htm` + `hook/lang_zh_cn_bbs.php`
