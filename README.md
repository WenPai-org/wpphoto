# 文派图库（WPPhoto）

文派（WenPai）WordPress 视觉与媒体插件，提供可商用高清实拍零外链导入、文章大图渐进显影、站点图标工坊、浏览器本地图片批处理与上传前预处理、以及 SVG 白名单安全净化。

- **产品主页**：https://wpcy.com/photo
- **使用文档**：https://wpcy.com/document
- **更新通道**：`https://updates.wenpai.net`
- **当前版本**：`0.3.0-alpha`
- **后台界面架构**：Tier A（`wenpai-admin-ui` `v0.15.0`，4 主标签 `图库 / 图标 / 设置 / 工具` + 顶栏 `帮助 / 反馈`）

## 目录结构

```text
wpphoto/
├── wpphoto.php                             # 插件入口与加载引导
├── uninstall.php                           # 独立卸载清理脚本（删除配置与缓存，保留媒体附件）
├── includes/
│   ├── api.php                             # 公共 PHP 互操作 API
│   ├── class-wpphoto-svg-sanitizer.php     # 严格 SVG 标签与属性白名单净化器
│   ├── class-wpphoto-svg-upload.php        # SVG 角色授权与上传预过滤双闸
│   ├── class-wpphoto-motu-mapper.php       # 图库资产 18D 附件元数据与预览地址映射
│   ├── class-wpphoto-motu-client.php       # 图库检索、今日一图、选图器配置与离线保护
│   ├── class-wpphoto-media-importer.php    # 零外链本地媒体入库（1920px WebP、去重复用）
│   ├── class-wpphoto-cybercdn-reveal.php   # 文章大图（>=420px）渐进模糊显影
│   ├── class-wpphoto-preupload.php         # 媒体库上传前浏览器本地预处理配置
│   ├── class-wpphoto-editor-picker.php     # 区块与经典编辑器图库选图弹窗接入
│   ├── class-wpphoto-rest-site-icon.php    # 站点图标保存与矢量图标头部输出
│   ├── class-wpphoto-rest-gallery.php      # 图库检索、导入与本地批处理上传接口
│   ├── class-wpphoto-wpcy-bridge.php       # 文派套件协同（白标、统一站点诊断、服务状态）
│   └── admin/                              # Tier A 后台界面控制器与标签视图
│       ├── class-wpphoto-admin-schema.php
│       ├── class-wpphoto-admin.php
│       ├── class-wpphoto-admin-gallery.php
│       ├── class-wpphoto-admin-favicon.php
│       ├── class-wpphoto-admin-settings.php
│       └── class-wpphoto-admin-toolbox.php
├── assets/
│   ├── brand/                              # 自托管深浅底矢量字标
│   ├── css/                                # 后台补充样式与编辑器选图样式
│   ├── frontend/                           # 前台大图渐进显影样式与脚本
│   ├── js/                                 # 模块化后台脚本（admin / gallery / favicon / toolbox）
│   └── vendor/motu-tools-core/             # 共享前端渲染内核
├── lib/wenpai-admin-ui/                    # 官方 UI Kit v0.15.0（只读同步目录）
├── docs/README.md                          # 公开文档说明
└── tests/
    ├── smoke.php                           # 核心功能与安全冒烟测试（无需 WordPress 环境）
    └── smoke-admin-v015.php                # Tier A v0.15.0 后台、白标与跨插件总线回归测试
```

## 快速验证

```bash
find . -maxdepth 4 -name '*.php' -not -path './lib/*' -print0 | xargs -0 -n1 php -l
php tests/smoke.php
```
