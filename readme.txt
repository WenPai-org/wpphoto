=== WPPhoto ===
Contributors: wenpai
Tags: photos, gallery, favicon, site icon, webp, svg, motucloud, cybercdn
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 0.3.0-alpha
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

文派图库（WPPhoto）：可商用高清图库零外链入库、CyberCDN 渐进显影、站点图标工坊、上传前本地预处理与 SVG 双闸安全净化。

== Description ==

文派图库（WPPhoto）是文派生态的 WordPress 视觉与媒体插件，采用「零外链本地入库 + 浏览器端本地预处理 + 轻量只读云端资源」设计：

* **图库选图与零外链入库**：内置可商用安全过滤与今日一图，默认采用 1920px 超清 WebP 边缘直取并自动规范 `motu-` 文件名、写入署名与媒体库去重复用。
* **CyberCDN 渐进式模糊加载**：对文章内宽度不小于 420px 的导入大图启用方案 A 模糊显影与 180ms 清晰退场，自动跳过小缩略图。
* **站点图标工坊**：浏览器端本地生成 512×512 PNG 与矢量 `favicon.svg`，一键写入 WordPress `site_icon`。
* **SVG 上传安全双闸**：后端 PHP `DOMDocument` 严格白名单清洗，阻断 `<script>`、`<iframe>`、`<object>`、`<embed>`、`<foreignObject>`、`on*` 事件与 `javascript:` 协议。
* **WPCY 4.0 联动与文派智储协同**：完整接入 `wenpai_plugin_display` 与 `wpcy_service_status`，支持 `WENPAI_OFFLINE_MODE` 完全离线运行。
* **文派自有更新渠道**：通过 `https://updates.wenpai.net` 分发更新。

== Changelog ==

= 0.3.0-alpha =
* 正式定名为「文派图库（WPPhoto）」，同步升级内嵌 `wenpai-admin-ui` 至 `v0.15.0`。
* 完成 Tier A 方案 A 完整后台界面实现（4 主标签：`图库 · 图标 · 设置 · 工具` + 右侧 `帮助 · 反馈`，支持简单/高级设置模式与配置导出导入重置）。
* 新增 1920px 超清 WebP 默认入库、`motu-` 规范命名、可商用/用途/排序过滤、`WENPAI_OFFLINE_MODE` 保护与 CyberCDN 方案 A 渐进式模糊加载。

= 0.1.0-alpha =
* 初始化插件非 UI 核心骨架与公共互操作 API（`includes/api.php`）。
* 实现后端 PHP `DOMDocument` SVG 严格白名单清洗器（`WPPhoto_SVG_Sanitizer`）。
* 实现站点图标 REST 接口（`POST /wp-json/wpphoto/v1/site-icon`）及 `wp_head` 矢量图标补充输出。
* 接入 WPCY 4.0 `wpcy_service_status`、`wenpai_plugin_display` 白标与 WPSSS 协同探测。
