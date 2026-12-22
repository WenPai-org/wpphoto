# WPPhoto 智能配图与生态联动实施计划（2026-12-22）

## 1. 设计边界（经业主 7 项校准）

1. **不做冗余版权凭证箱**：已写入墨图详情页直链、许可 SPDX 与署名，不增加额外的法务清单导出或证书字段。
2. **不越权修改区块裁剪焦点**：不自动覆写 `focalPoint`，构图与裁剪留给用户自主决定。
3. **GEO `ImageObject` 结构化数据联动（用户自选）**：默认关闭；用户在高级设置开启且装有文派心思（WPMind）时，通过 `wpmind_article_schema` 软注入配图 `ImageObject` 信息。
4. **单图多端封面衍生留在网页端**：不在插件内复刻公众号头图/小红书封面生成器，保持墨图网页端引流价值。
5. **WordPress Abilities 开放（用户自选 + 经济护栏）**：默认关闭；用户开启后注册受控 `wpphoto/search-photos`、`wpphoto/recommend-for-post`、`wpphoto/import-photo`，其中 `import-photo` **强制要求已配置有效 API Key** 且受单次上限与每日额度约束，防止无 Key 自动化刷图并衔接后续统一积分体系。
6. **本地轻量审美偏好记忆**：纯本地 WordPress option 记录最近 20 次入库/选用偏好（色调、画幅、分类、主色、关键词），零外部上报，自动软加权画像与推荐排序。
7. **站内缺图与外链裂图体检（WPCY 门禁）**：仅在安装并启用文派叶子（WPCY.COM）时生效（前端与 REST 双重门禁）；按需扫描缺特色图文章、外部热链图片及大体积本地附件，并自然联动文派智储（WPSSS）与文派心思智能选配。

## 2. 架构拆分（每文件严守 <= 500 行）

- `includes/class-wpphoto-mind-bridge.php`：
  - 严格软依赖检测（`wpmind_is_available()`，绝不写 `Requires Plugins`）；
  - 站点上下文收集（站点名/副标题 + 心思 GEO BrandEntity + 分类/标签/商品类目 + `theme.json`/笔笙主色 + 本地最近 20 条审美记忆）；
  - `get_site_profile()`（7 天 transient 缓存，支持手动刷新；调用 `wpmind_structured()`，异常或无心思时回落本地纯规则提取）；
  - `recommend_for_site()` / `recommend_for_post()`（翻译为墨图 32 维版位 `use`、`safeZone`、`tone`、`color` 与 `semantic-search` 请求，按内容哈希缓存 30 分钟）；
  - `record_preference()`（本地最近 20 次偏好记忆）；
  - `filter_wpmind_article_schema()`（仅当用户开启 `geo_image_schema` 开关时向心思 GEO 注入 `ImageObject`）。
- `includes/class-wpphoto-site-audit.php`：
  - WPCY 强门禁（`wpphoto_is_wpcy_active()`）；
  - 按需轻量扫描（上限 100 篇最新已发布文章 + 100 个最新图片附件，单次 < 200ms，零后台定时任务）：缺特色图文章、正文外部热链图片、超 2MB 大图附件与 WPSSS 同步状态。
- `includes/class-wpphoto-motu-mapper.php` & `class-wpphoto-motu-client.php`：
  - 修复并规范旧版简写版位映射（`hero` -> `web_hero`、`article` -> `web_inline`、`cover` -> `web_blog_cover`、`dark` -> `tone=dark`）；
  - 支持 `safeZone`、`textColor`、`useMin` 与 `get_siblings( $slug )`、`semantic_search( $args )`。
- `includes/class-wpphoto-rest-intelligence.php`：
  - `GET /wpphoto/v1/intelligence/profile` & `POST /wpphoto/v1/intelligence/profile/refresh`
  - `GET /wpphoto/v1/intelligence/site-picks`
  - `POST /wpphoto/v1/intelligence/recommend-post`
  - `GET /wpphoto/v1/intelligence/siblings/(?P<slug>...)`
  - `POST /wpphoto/v1/audit/scan`（严格校验 `manage_options` + `wpphoto_is_wpcy_active()`）
- `includes/class-wpphoto-abilities.php`：
  - 保持 `wpphoto/status` 始终可用；
  - 仅当用户开启 `enable_ai_abilities` 时注册 `wpphoto/search-photos`、`wpphoto/recommend-for-post`、`wpphoto/import-photo`（`import-photo` 强制 `has_api_key` 与单次限流）。
- UI 与交互（严守 `wenpai-admin-ui` v0.15.0 + D-55 + 零内部黑话）：
  - **图库页**：装有心思时新增「契合本站」子视图 + 顶部单行画像摘要与刷新按钮；修复筛选版位参数；
  - **概览页**：生态连接表新增「文派心思」状态行；
  - **编辑器选图器**：装有心思时新增「智能配图」模式（按当前文章标题/摘要 + 版位一键荐图 + 同系列套图）；
  - **设置页 → 高级 → 安全与入口**：新增「智能与生态扩展」卡片，放入「GEO 配图结构化数据」与「允许 AI 智能体调用图库」两个默认关闭开关；
  - **工具页**：新增「站内体检」子视图（未装文派叶子时显示门禁说明且不可执行，已装时支持一键体检与直达选配/智储）。

## 3. 验收标准

1. `php -l` 全量语法 0 错误，`node --check` 全量 JS 0 语法错误；
2. 现有 83 项 + 新增智能联动/门禁/经济护栏单测全绿；
3. `wenpai-admin-lint` 0 告警、`wenpai-admin-inventory` PASS、`wenpai-kit-vendor-check` MATCH、`check-clean-copy` 0 告警；
4. `http://localhost:8910` 真浏览器实测：概览、图库（契合本站 + 发现精选 + 筛选修复）、设置（两个默认关闭开关）、工具（站内体检）、文章编辑器智能配图，0 JS 报错 / 0 HTTP 4xx-5xx。
