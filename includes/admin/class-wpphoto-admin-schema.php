<?php
/**
 * Declarative settings schema, option sync, and connection test handler for WPPhoto (文派图库).
 *
 * Enforces D-51 (`row_icon_style => 'bare'` semantic icons on every row, `?` tip
 * popovers for general explanations, strict 4-category `desc` whitelist <= 26 chars,
 * explicit zero-checked behavior on all `multicheck` fields) and `copy.md` rules.
 *
 * @package WPPhoto
 * @since   0.3.0-alpha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPPHOTO_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_Admin_Schema', false ) ) {

	/**
	 * Builds, validates, and syncs the `wpphoto_settings` field schema.
	 */
	class WPPhoto_Admin_Schema {

		/**
		 * Return full declarative field schema for `Wenpai_Admin_Settings::register()`.
		 *
		 * @param string $ajax_test_action AJAX action slug for connection testing.
		 * @return array<string, array<string, mixed>>
		 */
		public static function fields( $ajax_test_action ) {
			$webp_supported = wpphoto_host_supports_webp();
			$webp_field     = array(
				'type'    => 'toggle',
				'icon'    => 'image',
				'layout'  => 'row',
				'tab'     => array( 'simple', 'preupload' ),
				'default' => $webp_supported,
				'label'   => __( '上传前自动转 WebP', 'wpphoto' ),
				'tip'     => __( '图片上传前在当前浏览器完成 WebP 转换，自动跳过动图、矢量图与小于 15KB 的小图标。', 'wpphoto' ),
			);
			if ( ! $webp_supported ) {
				$webp_field['disabled'] = true;
				$webp_field['desc']     = __( '当前主机不支持 WebP 缩略图，启用扩展后可开启。', 'wpphoto' );
			}

			$wpmind_ready     = wpphoto_is_wpmind_active();
			$wpmind_installed = wpphoto_is_wpmind_installed();
			$geo_field        = array(
				'type' => 'toggle', 'icon' => 'search', 'layout' => 'row', 'tab' => array( 'security' ), 'default' => false,
				'label' => __( '配图结构化数据联动', 'wpphoto' ),
				'tip' => __( '开启后，将墨图配图的描述与许可信息同步至文派心思文章结构化数据，便于搜索引擎理解配图。', 'wpphoto' ),
				'requires_plugin' => 'wpmind',
				'requires_plugin_args' => array(
					'caller_slug' => 'wpphoto', 'requires_ready' => $wpmind_ready,
					'feature_desc' => __( '启用文派心思后解锁配图结构化数据与荐图。', 'wpphoto' ),
					'active_desc' => $wpmind_ready ? __( '已联动文派心思，配图结构化数据已就绪。', 'wpphoto' ) : __( '文派心思尚未配置模型，完成配置后可开启。', 'wpphoto' ),
					'active_status_label' => $wpmind_ready ? __( '已联动', 'wpphoto' ) : __( '待配置', 'wpphoto' ),
					'active_status_state' => $wpmind_ready ? 'ok' : 'warn',
					'manage_label' => __( '打开设置', 'wpphoto' ),
				),
			);
			if ( $wpmind_installed && ! $wpmind_ready ) {
				$geo_field['disabled'] = true;
				$geo_field['desc']     = __( '文派心思尚未配置模型，完成配置后可开启。', 'wpphoto' );
			}

			$abilities_supported = function_exists( 'wp_register_ability' ) || ( defined( 'WPPHOTO_TESTING' ) && WPPHOTO_TESTING );
			$abilities_field     = array(
				'type'    => 'toggle',
				'icon'    => 'plug',
				'layout'  => 'row',
				'tab'     => array( 'security' ),
				'default' => false,
				'label'   => __( '允许 AI 工具调用图库', 'wpphoto' ),
				'desc'    => __( '默认关闭；自动入库需已配置 API 密钥并计入当日额度。', 'wpphoto' ),
				'tip'     => __( '开启后允许站内或外部 AI 工具按版位检索配图。', 'wpphoto' ),
			);
			if ( ! $abilities_supported ) {
				$abilities_field['disabled'] = true;
				$abilities_field['desc']     = __( '当前系统暂不支持工具调用，升级后可开启。', 'wpphoto' );
			}

			return array(
				'default_variant'      => array(
					'type' => 'radio', 'presentation' => 'seg', 'icon' => 'download', 'layout' => 'row',
					'tab' => array( 'simple', 'gallery' ), 'default' => 'preview_1280',
					'label' => __( '默认导入尺寸', 'wpphoto' ),
					'tip' => __( '1280px 标清兼顾正文配图清晰度与加载速度；站内直接导入 4K 原图需配置 API 密钥，在墨图拾光网页下载原图不受影响。', 'wpphoto' ),
					'choices' => array( 'preview_1280' => __( '1280px 标清', 'wpphoto' ), 'preview_1920' => __( '1920px 高清', 'wpphoto' ), 'original' => __( '4K 原图', 'wpphoto' ) ),
					'validate' => array( __CLASS__, 'validate_default_variant' ),
				),
				'commercial_safe_only' => array(
					'type'    => 'toggle',
					'icon'    => 'shield-check',
					'layout'  => 'row',
					'tab'     => array( 'gallery' ),
					'default' => true,
					'label'   => __( '仅展示可商用素材', 'wpphoto' ),
					'tip'     => __( '检索在线图库时自动排除含人物肖像或品牌的编辑类图片，降低商用配图版权风险。', 'wpphoto' ),
				),
				'cybercdn_reveal'      => array(
					'type'    => 'toggle',
					'icon'    => 'eye',
					'layout'  => 'row',
					'tab'     => array( 'gallery' ),
					'default' => true,
					'label'   => __( '大图渐进加载', 'wpphoto' ),
					'tip'     => __( '对文章内宽度不小于 420 像素的导入大图呈现柔和模糊过渡，加载完成后平滑清晰显示，自动跳过小缩略图。', 'wpphoto' ),
				),
				'include_attribution'  => array(
					'type'    => 'toggle',
					'icon'    => 'copy',
					'layout'  => 'row',
					'tab'     => array( 'gallery' ),
					'default' => true,
					'label'   => __( '自动写入署名与替代文本', 'wpphoto' ),
					'tip'     => __( '导入媒体库时同步填写图片标题、替代文本与来源说明，方便直接插入文章页面。', 'wpphoto' ),
				),
				'reuse_existing'       => array(
					'type'    => 'toggle',
					'icon'    => 'refresh',
					'layout'  => 'row',
					'tab'     => array( 'gallery' ),
					'default' => true,
					'label'   => __( '复用媒体库已有素材', 'wpphoto' ),
					'tip'     => __( '再次选用同一张在线图片时直接复用本站已有附件，避免重复下载与占用存储空间。', 'wpphoto' ),
				),
				'api_motuicons'        => array(
					'type'    => 'toggle',
					'icon'    => 'sparkle',
					'layout'  => 'row',
					'tab'     => array( 'gallery' ),
					'default' => true,
					'label'   => __( '在线商用图标检索', 'wpphoto' ),
					'tip'     => __( '仅在站点图标页主动输入关键词检索时按需查询在线矢量图标，网站前台无外部请求。', 'wpphoto' ),
				),
				'api_cravatar_probe'   => array(
					'type'    => 'toggle',
					'icon'    => 'search',
					'layout'  => 'row',
					'tab'     => array( 'gallery' ),
					'default' => true,
					'label'   => __( '初认图标在线检测', 'wpphoto' ),
					'tip'     => __( '仅在站点图标页手动点击检测按钮时查询一次初认（Cravatar）图标镜像同步状态，平时后台不会自动发请求。', 'wpphoto' ),
				),
				'motu_api_key'         => array(
					'type'        => 'secret',
					'icon'        => 'plug',
					'layout'      => 'row',
					'tab'         => array( 'gallery' ),
					'default'     => '',
					'label'       => __( '图库接口密钥', 'wpphoto' ),
					'placeholder' => 'mp_live_…',
					'desc'        => __( '留空保持原密钥不变；不填也可正常检索与导入。', 'wpphoto' ),
					'tip'         => __( '高频多编辑站点可填写以 mp_live_ 开头的专属密钥，获得更高的并发检索上限。', 'wpphoto' ),
					'validate'    => array( __CLASS__, 'validate_motu_api_key' ),
					'actions'     => array(
						array(
							'id'      => 'test_motu',
							'label'   => __( '测试连接', 'wpphoto' ),
							'ajax'    => $ajax_test_action,
							'nonce'   => $ajax_test_action,
							'busy'    => __( '正在检测', 'wpphoto' ),
							'variant' => 'secondary',
						),
					),
				),
				'preupload_webp'       => $webp_field,
				'preupload_max_edge'   => array(
					'type'    => 'toggle',
					'icon'    => 'equalizer',
					'layout'  => 'row',
					'tab'     => array( 'simple', 'preupload' ),
					'default' => true,
					'label'   => __( '限制大图最大边长', 'wpphoto' ),
					'tip'     => __( '上传前在当前浏览器将超宽大图等比缩小并适度压缩，超过 2500 万像素的原图自动直传不中断上传。', 'wpphoto' ),
				),
				'preupload_strip_exif' => array(
					'type'    => 'toggle',
					'icon'    => 'map',
					'layout'  => 'row',
					'tab'     => array( 'simple', 'preupload' ),
					'default' => true,
					'label'   => __( '清除拍摄位置与相机信息', 'wpphoto' ),
					'tip'     => __( '上传前在浏览器本地重新编码图片，抹除照片附带的拍摄地理位置与设备型号记录。', 'wpphoto' ),
				),
				'preupload_watermark'  => array(
					'type'    => 'toggle',
					'icon'    => 'feather',
					'layout'  => 'row',
					'tab'     => array( 'preupload' ),
					'default' => false,
					'label'   => __( '上传前自动添加水印', 'wpphoto' ),
					'tip'     => __( '在浏览器本地为新上传图片叠加文字或 Logo 版权水印，不占用服务器算力，下方可实时预览效果。', 'wpphoto' ),
				),
				'max_edge_px'          => array(
					'type'        => 'number',
					'icon'        => 'layout',
					'layout'      => 'row',
					'tab'         => array( 'preupload' ),
					'depends_on'  => array( 'field' => 'preupload_max_edge', 'value' => true ),
					'default'     => 2560,
					'min'         => 640,
					'max'         => 8192,
					'label'       => __( '最大边长像素', 'wpphoto' ),
					'placeholder' => '2560',
					'tip'         => __( '图片长边超过该像素值时自动等比缩小，常规文章配图可设在 1920 至 2560 之间。', 'wpphoto' ),
				),
				'quality_pct'          => array(
					'type'        => 'number',
					'icon'        => 'settings',
					'layout'      => 'row',
					'tab'         => array( 'preupload' ),
					'depends_on'  => array( 'field' => 'preupload_max_edge', 'value' => true ),
					'default'     => 82,
					'min'         => 1,
					'max'         => 100,
					'label'       => __( '图片压缩画质', 'wpphoto' ),
					'placeholder' => '82',
					'tip'         => __( '取值范围 1 至 100，数值越高画质越细腻、文件越大，日常网页配图填 80 至 85 较均衡。', 'wpphoto' ),
				),
				'watermark_type'       => array(
					'type'         => 'radio',
					'presentation' => 'seg',
					'icon'         => 'sparkle',
					'layout'       => 'row',
					'tab'          => array( 'preupload' ),
					'depends_on'   => array( 'field' => 'preupload_watermark', 'value' => true ),
					'default'      => 'text',
					'label'        => __( '水印类型', 'wpphoto' ),
					'choices'      => array(
						'text' => __( '文字水印', 'wpphoto' ),
						'logo' => __( '图片 Logo', 'wpphoto' ),
					),
				),
				'watermark_text'       => array(
					'type'        => 'text',
					'icon'        => 'feather',
					'layout'      => 'row',
					'tab'         => array( 'preupload' ),
					'depends_on'  => array( 'field' => 'preupload_watermark', 'value' => true ),
					'default'     => '',
					'label'       => __( '水印文字内容', 'wpphoto' ),
					'placeholder' => __( '站点名称或版权署名', 'wpphoto' ),
					'tip'         => __( '留空时自动使用当前网站标题作为水印文字。', 'wpphoto' ),
				),
				'watermark_logo_url'   => array(
					'type'        => 'url',
					'icon'        => 'image',
					'layout'      => 'row',
					'tab'         => array( 'preupload' ),
					'depends_on'  => array( 'field' => 'preupload_watermark', 'value' => true ),
					'default'     => '',
					'label'       => __( '水印 Logo 地址', 'wpphoto' ),
					'placeholder' => 'https://…/logo.png',
					'tip'         => __( '建议使用本站透明底 PNG 或 SVG 图标；留空时自动复用当前站点图标，也可在下方预览区直接从媒体库选取。', 'wpphoto' ),
				),
				'watermark_mode'       => array(
					'type'         => 'radio',
					'presentation' => 'seg',
					'icon'         => 'layout',
					'layout'       => 'row',
					'tab'          => array( 'preupload' ),
					'depends_on'   => array( 'field' => 'preupload_watermark', 'value' => true ),
					'default'      => 'corner',
					'label'        => __( '水印摆放位置', 'wpphoto' ),
					'choices'      => array(
						'corner' => __( '右下角标', 'wpphoto' ),
						'tile'   => __( '斜向平铺', 'wpphoto' ),
						'center' => __( '居中半透', 'wpphoto' ),
					),
				),
				'watermark_opacity'    => array(
					'type'        => 'number',
					'icon'        => 'equalizer',
					'layout'      => 'row',
					'tab'         => array( 'preupload' ),
					'depends_on'  => array( 'field' => 'preupload_watermark', 'value' => true ),
					'default'     => 38,
					'min'         => 10,
					'max'         => 85,
					'suffix'      => '%',
					'label'       => __( '水印不透明度', 'wpphoto' ),
					'placeholder' => '38',
					'tip'         => __( '取值 10 至 85，日常防盗建议设为 25 至 45，既可辨识又不遮挡主体。', 'wpphoto' ),
				),
				'skip_formats'         => array(
					'type'    => 'multicheck',
					'icon'    => 'upload',
					'layout'  => 'row',
					'tab'     => array( 'preupload' ),
					'default' => array( 'gif', 'svg' ),
					'label'   => __( '跳过处理格式', 'wpphoto' ),
					'desc'    => __( '全不勾选时对所有支持的图片格式执行本地预处理。', 'wpphoto' ),
					'tip'     => __( '保持勾选动图与矢量图可避免转换过程中丢失动画帧或矢量缩放特性。', 'wpphoto' ),
					'choices' => array(
						'gif' => __( 'GIF 动图', 'wpphoto' ),
						'svg' => __( 'SVG 矢量图', 'wpphoto' ),
						'png' => __( '透明背景 PNG', 'wpphoto' ),
					),
				),
				'svg_upload_enabled'   => array(
					'type'    => 'toggle',
					'icon'    => 'shield-check',
					'layout'  => 'row',
					'tab'     => array( 'simple', 'security' ),
					'default' => true,
					'label'   => __( 'SVG 矢量图上传', 'wpphoto' ),
					'tip'     => __( '仅对已授权后台角色开放，访客与投稿者始终禁止上传；上传时自动清理危险脚本与事件属性。', 'wpphoto' ),
				),
				'svg_allowed_roles'    => array(
					'type'       => 'multicheck',
					'icon'       => 'user',
					'layout'     => 'row',
					'tab'        => array( 'security' ),
					'depends_on' => array( 'field' => 'svg_upload_enabled', 'value' => true ),
					'default'    => array( 'administrator' ),
					'label'      => __( '允许上传 SVG 的角色', 'wpphoto' ),
					'desc'       => __( '全不勾选时所有角色均禁止上传 SVG 矢量图。', 'wpphoto' ),
					'tip'        => __( '建议仅授权受信任的站点管理员或资深编辑角色。', 'wpphoto' ),
					'choices'    => array(
						'administrator' => __( '管理员', 'wpphoto' ),
						'editor'        => __( '编辑', 'wpphoto' ),
						'author'        => __( '作者', 'wpphoto' ),
					),
				),
				'shortcut_general' => array( 'type' => 'toggle', 'icon' => 'link', 'layout' => 'row', 'tab' => array( 'security' ), 'default' => true,
					'label' => __( '常规设置站点图标快捷入口', 'wpphoto' ), 'tip' => __( '在 WordPress「设置 → 常规」站点图标旁显示直达图标制作页的文字链接。', 'wpphoto' ) ),
				'shortcut_media_bar' => array( 'type' => 'toggle', 'icon' => 'upload', 'layout' => 'row', 'tab' => array( 'security' ), 'default' => true,
					'label' => __( '媒体上传页处理规则提示条', 'wpphoto' ), 'tip' => __( '在「媒体 → 添加新媒体文件」页面显示单行当前图片处理规则，并支持当次临时关闭。', 'wpphoto' ) ),
				'shortcut_media_row' => array( 'type' => 'toggle', 'icon' => 'image', 'layout' => 'row', 'tab' => array( 'security' ), 'default' => true,
					'label' => __( '媒体库列表设为站点图标操作', 'wpphoto' ), 'tip' => __( '在媒体库列表模式下为图片附件追加「设为站点图标」快捷操作项。', 'wpphoto' ) ),
				'shortcut_admin_bar' => array( 'type' => 'toggle', 'icon' => 'overview', 'layout' => 'row', 'tab' => array( 'security' ), 'default' => false,
					'label' => __( '顶部管理栏快捷菜单', 'wpphoto' ), 'tip' => __( '在后台顶部管理栏显示图库选图与站点图标入口，适合日常高频配图站点开启。', 'wpphoto' ) ),
				'wpmind_status'        => array(
					'type'   => 'status',
					'icon'   => 'sparkle',
					'layout' => 'row',
					'tab'    => array( 'security' ),
					'label'  => __( '文派心思状态', 'wpphoto' ),
					'status' => static function () {
						if ( class_exists( 'Wenpai_Admin_Capability', false ) && class_exists( 'WPPhoto_Mind_Bridge', false ) ) {
							return Wenpai_Admin_Capability::status( WPPhoto_Mind_Bridge::capability_spec( 'wpphoto-wpmind-settings' ) );
						}
						return array( 'level' => 'mute', 'text' => __( '未安装', 'wpphoto' ) );
					},
				),
				'wpcy_suite_audit_quota' => array(
					'type' => 'toggle', 'icon' => 'shield-check', 'layout' => 'row', 'tab' => array( 'security' ), 'default' => false,
					'label' => __( '站内图片体检与每日额度协同', 'wpphoto' ), 'requires_plugin' => 'wp-china-yes',
					'requires_plugin_args' => array( 'caller_slug' => 'wpphoto', 'feature_desc' => __( '启用文派叶子后解锁图片体检与每日额度提升。', 'wpphoto' ), 'active_desc' => __( '已联动文派叶子，图片体检与额度已就绪。', 'wpphoto' ), 'manage_label' => __( '打开设置', 'wpphoto' ) ),
				),
				'geo_image_schema'     => $geo_field,
				'enable_ai_abilities'  => $abilities_field,
			);
		}

		/**
		 * Require a valid `mp_live_` API key before allowing `original` (4K) default variant to be saved.
		 *
		 * @param mixed $value Submitted variant choice.
		 * @return true|string
		 */
		public static function validate_default_variant( $value ) {
			if ( 'original' !== (string) $value ) {
				return true;
			}
			$existing = WPPhoto_Motu_Client::get_api_key();
			if ( '' !== $existing ) {
				return true;
			}
			// Also allow if the user is saving a valid key in the same POST request (advanced -> gallery).
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Sanitize callback runs inside WP Settings API nonce-verified POST.
			$posted = isset( $_POST[ WPPhoto_Admin::OPTION_KEY ]['motu_api_key'] ) ? trim( (string) wp_unslash( $_POST[ WPPhoto_Admin::OPTION_KEY ]['motu_api_key'] ) ) : '';
			if ( '' !== $posted && 0 === strpos( $posted, 'mp_live_' ) && strlen( $posted ) >= 16 ) {
				return true;
			}
			return __( '站内直接导入「4K 原图」需先配置有效的 API 密钥，在墨图拾光网页下载原图不受影响。', 'wpphoto' );
		}

		/**
		 * Validate optional `mp_live_*` MotuPhotos developer key.
		 *
		 * @param mixed $value Raw input value.
		 * @return true|string True when valid, Chinese error message otherwise.
		 */
		public static function validate_motu_api_key( $value ) {
			$raw = is_scalar( $value ) ? trim( (string) $value ) : '';
			if ( '' === $raw ) {
				return true;
			}
			if ( 0 !== strpos( $raw, 'mp_live_' ) || strlen( $raw ) < 16 ) {
				return __( '暂时无法保存密钥，请填写以 mp_live_ 开头的有效密钥或留空。', 'wpphoto' );
			}
			return true;
		}

		/**
		 * Return merged admin + core gallery options safely.
		 *
		 * @param string $option_key Primary option key.
		 * @return array<string, mixed>
		 */
		public static function get_all_options( $option_key ) {
			$gallery = WPPhoto_Motu_Client::get_settings();
			$saved   = function_exists( 'get_option' ) ? get_option( $option_key, array() ) : array();
			if ( ! is_array( $saved ) ) {
				$saved = array();
			}
			return array_merge( $saved, $gallery );
		}

		/**
		 * Sync gallery keys & API key from `wpphoto_settings` into core options.
		 *
		 * @param mixed $value Saved option array.
		 * @return void
		 */
		public static function sync_core_options( $value ) {
			if ( ! is_array( $value ) || ! function_exists( 'update_option' ) ) {
				return;
			}
			$gallery = WPPhoto_Motu_Client::get_settings();
			$keys    = array( 'default_variant', 'commercial_safe_only', 'cybercdn_reveal', 'include_attribution', 'reuse_existing' );
			foreach ( $keys as $key ) {
				if ( array_key_exists( $key, $value ) ) {
					$gallery[ $key ] = 'default_variant' === $key ? (string) $value[ $key ] : (bool) $value[ $key ];
				}
			}
			update_option( WPPhoto_Motu_Client::OPTION_SETTINGS, $gallery, false );

			if ( array_key_exists( 'motu_api_key', $value ) ) {
				$api_key = trim( (string) $value['motu_api_key'] );
				if ( '' === $api_key ) {
					delete_option( WPPhoto_Motu_Client::OPTION_API_KEY );
				} elseif ( 0 === strpos( $api_key, 'mp_live_' ) ) {
					update_option( WPPhoto_Motu_Client::OPTION_API_KEY, $api_key, false );
				}
			}
		}

		/**
		 * Handle AJAX connectivity test to `photos.motucloud.com`.
		 *
		 * @param string $ajax_action Nonce & AJAX action slug.
		 * @return void
		 */
		public static function handle_ajax_test_connection( $ajax_action ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( array( 'message' => __( '暂时无法执行检测，当前账号缺少管理员权限。', 'wpphoto' ) ), 403 );
			}
			check_ajax_referer( $ajax_action, '_wpnonce' );

			if ( WPPhoto_Motu_Client::is_offline_mode() ) {
				wp_send_json_error( array( 'message' => __( '当前站点处于离线模式，已跳过在线连接检测。', 'wpphoto' ) ), 503 );
			}

			$res = WPPhoto_Motu_Client::get_daily_pick();
			if ( is_wp_error( $res ) ) {
				wp_send_json_error( array( 'message' => WPPhoto_REST_Gallery::friendly_network_error( $res ) ), 502 );
			}

			$title = '';
			if ( isset( $res['today']['asset']['titleZh'] ) && is_string( $res['today']['asset']['titleZh'] ) ) {
				$title = $res['today']['asset']['titleZh'];
			} elseif ( isset( $res['photo']['title'] ) && is_string( $res['photo']['title'] ) ) {
				$title = $res['photo']['title'];
			}
			$msg = '' !== $title
				? sprintf( /* translators: %s: daily featured photo title. */ __( '连接正常，今日精选图片：%s。', 'wpphoto' ), $title )
				: __( '连接正常，在线图库响应通畅。', 'wpphoto' );
			wp_send_json_success( array( 'message' => $msg ) );
		}

	}
}
