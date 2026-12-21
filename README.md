# 文派图库（WPPhoto）

文派（WenPai）WordPress 视觉与媒体插件，接入墨图图库可商用高清实拍、CyberCDN 方案 A 渐进式模糊加载、站点图标工坊、上传前浏览器本地预处理与 SVG 双闸安全净化。

- **产品主页**：https://wpcy.com/photo
- **更新通道**：`https://updates.wenpai.net`
- **当前版本**：`0.3.0-alpha`
- **后台 UI 档位**：Tier A（`wenpai-admin-ui` `v0.15.0`，方案 A 图库即首页：4 主标签 `图库 · 图标 · 设置 · 工具` + 右侧 `帮助 · 反馈`，已签批 `prototypes/wpphoto/APPROVAL.md`）

## 目录结构

```text
wpphoto/
├── wpphoto.php                             # 插件入口与加载引导
├── includes/
│   ├── api.php                             # 公共 PHP 互操作 API（PLUGIN-INTEROP.md）
│   ├── class-wpphoto-svg-sanitizer.php     # 严格 DOMDocument SVG 白名单净化器
│   ├── class-wpphoto-motu-client.php       # 墨图图库只读检索、今日一图、选图器配置与 offline 保护
│   ├── class-wpphoto-media-importer.php    # 零外链本地媒体入库（1920px WebP、motu- 命名、去重）
│   ├── class-wpphoto-cybercdn-reveal.php   # CyberCDN 方案 A 大图渐进式模糊显影（>=420px）
│   ├── class-wpphoto-rest-site-icon.php    # POST /wp-json/wpphoto/v1/site-icon + wp_head 矢量输出
│   ├── class-wpphoto-rest-gallery.php      # wpphoto/v1/{search,collections,daily,picker-config,import,settings}
│   ├── class-wpphoto-wpcy-bridge.php       # WPCY 4.0 / 白标 / WPSSS / 常规设置快捷入口桥接
│   └── admin/                              # Tier A 完整后台模板（方案 A，4 主标签 + 帮助）
│       ├── class-wpphoto-admin.php
│       ├── class-wpphoto-admin-gallery.php
│       ├── class-wpphoto-admin-favicon.php
│       ├── class-wpphoto-admin-settings.php
│       └── class-wpphoto-admin-toolbox.php
├── assets/
│   ├── brand/                              # 自托管 CyberCDN 官方 SVG 字标（深/浅底双版）
│   ├── css/                                # 后台补充样式与前台 CyberCDN 渐进显影样式
│   ├── js/                                 # 后台交互脚本与前台渐进显影脚本
│   └── vendor/motu-tools-core/             # 共享前端渲染内核
├── lib/wenpai-admin-ui/                    # 由 vendor-into-plugin.sh 同步的官方 UI Kit v0.15.0（勿手改）
├── docs/README.md                          # 公开文档指引
└── tests/smoke.php                         # 独立 PHP CLI 冒烟测试（无需 WordPress 环境）
```

## 快速验证

```bash
find . -maxdepth 4 -name '*.php' -not -path './lib/*' -print0 | xargs -0 -n1 php -l
php tests/smoke.php
```
