<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset=".wordpress-org/og-1200x630-dark.png">
    <source media="(prefers-color-scheme: light)" srcset=".wordpress-org/og-1200x630.png">
    <img alt="文派图库（WPPhoto）" src=".wordpress-org/og-1200x630.png" width="100%">
  </picture>
</p>

# 文派图库（WPPhoto）

文派（WenPai）WordPress 视觉与媒体插件，提供可商用高清实拍零外链导入、WordPress 7.2 原生开源矢量图标库、墨图站点图标包与工具压缩包识别入库、上传前浏览器端压缩与双模式防盗水印、SVG 安全过滤，以及与文派心思联动的智能荐图与文派叶子联动的站内图片体检。

- **产品主页**：https://wpcy.com/photo
- **使用文档**：https://wpcy.com/document
- **更新通道**：`https://updates.wenpai.net`
- **当前版本**：`0.3.0`
- **后台界面架构**：Tier A（`wenpai-admin-ui` `v0.18.1` + `wenpai-plugin-core` `v0.3.0`，5 主标签 `概览 / 图库 / 图标 / 设置 / 工具` + 顶栏 `帮助 / 反馈`）

## 目录结构

```text
wpphoto/
├── wpphoto.php                               # 插件入口、WP 6.7+ init 延迟翻译加载与服务启动
├── uninstall.php                             # 独立卸载清理脚本（单站与多站点清理，保留媒体与站点图标）
├── wenpai-plugin.json                        # 插件元数据与发行白名单真源
├── includes/
│   ├── api.php                               # 公共 PHP 互操作 API
│   ├── class-wpphoto-svg-sanitizer.php       # 严格 SVG 标签与属性白名单净化器
│   ├── class-wpphoto-svg-upload.php          # SVG 角色授权与上传预过滤双闸
│   ├── class-wpphoto-motu-mapper.php         # 图库资产元数据、版位规范化与预览地址映射
│   ├── class-wpphoto-discover-cache.php      # 发现精选首屏精简 SWR 缓存与后台预热
│   ├── class-wpphoto-quota.php               # 分级额度（免密钥 / 文派叶子 / 免费 API 密钥）
│   ├── class-wpphoto-motu-client.php         # 图库检索、今日推荐图与离线模式保护
│   ├── class-wpphoto-media-importer.php      # 零外链本地媒体入库（motu- 命名、去重复用）
│   ├── class-wpphoto-cybercdn-reveal.php     # 文章大图（>=420px）渐进模糊加载
│   ├── class-wpphoto-preupload.php           # 上传前浏览器端压缩、去位置信息与防盗水印配置
│   ├── class-wpphoto-editor-picker.php       # 区块与经典编辑器图库选图弹窗接入
│   ├── class-wpphoto-icons-registry.php      # WordPress 7.2 原生矢量图标库注册与路径规范化
│   ├── class-wpphoto-package-importer.php    # 墨图工具 ZIP 压缩包安全校验与解析入库
│   ├── class-wpphoto-mind-bridge.php         # 文派心思软依赖桥接、本地偏好记忆与 GEO Schema
│   ├── class-wpphoto-mind-recommender.php    # 站点/文章智能荐图与同系列套图推荐
│   ├── class-wpphoto-site-audit.php          # 文派叶子联动站内图片体检
│   ├── class-wpphoto-abilities.php           # WP 6.9+ Abilities API 与生态服务护栏
│   ├── class-wpphoto-updater.php             # updates.wenpai.net 双轨自更新器
│   ├── class-wpphoto-wpcy-bridge.php         # 文派套件协同（白标、诊断、服务状态与文派智储联动）
│   ├── class-wpphoto-rest-*.php              # 图库 / 图标 / 压缩包 / 站点图标 / 智能荐图 REST 接口
│   └── admin/                                # Tier A 五标签后台控制器与设置 Schema
├── assets/
│   ├── css/                                  # 后台与编辑器补充样式
│   ├── frontend/                             # 前台大图渐进加载样式与脚本
│   └── js/                                   # 模块化后台与编辑器脚本
├── languages/wpphoto.pot                     # 翻译模板
├── lib/wenpai-admin-ui/                      # 官方双核底座（只读同步目录）
├── scripts/                                  # gate.sh / build-candidate.py / plugin-check.sh
└── tests/                                    # 离线单测、发行与双核回归套件（php tests/run.php）
```

## 快速验证

```bash
bash scripts/gate.sh verify-all
php tests/run.php
```
