<?php
/**
 * Main Tier A admin controller for WPPhoto (文派图库).
 *
 * Implements the approved Scheme A layout (`prototypes/wpphoto/APPROVAL.md`,
 * 2026-12-21) built on vendored `wenpai-admin-ui` v0.15.0:
 * 4 top-bar horizontal tabs (`图库` · `图标` · `设置` · `工具`) + right `帮助` / `反馈`.
 *
 * @package WPPhoto
 * @since   0.3.0-alpha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPPHOTO_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_Admin', false ) ) {

	/**
	 * Registers menus, assets, declarative settings, and dispatches admin tabs.
	 */
	class WPPhoto_Admin {

		const MENU_SLUG      = 'wpphoto';
		const OPTION_KEY     = 'wpphoto_settings';
		const AJAX_TEST_CONN = 'wpphoto_test_motu_connection';

		/**
		 * Hook suffix returned when registering the admin page.
		 *
		 * @var string
		 */
		private static $hook_suffix = '';

		/**
		 * Cached Wenpai_Admin_Settings instance.
		 *
		 * @var Wenpai_Admin_Settings|null
		 */
		private static $settings = null;

		/**
		 * Register all admin hooks.
		 *
		 * @return void
		 */
		public static function register_hooks() {
			add_action( 'init', array( __CLASS__, 'register_settings' ), 10 );
			add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
			add_action( 'admin_init', array( __CLASS__, 'register_plugin_links' ), 20 );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
			add_action( 'update_option_' . self::OPTION_KEY, array( __CLASS__, 'sync_core_options' ), 10, 2 );
			add_action( 'add_option_' . self::OPTION_KEY, array( __CLASS__, 'sync_core_options_on_add' ), 10, 2 );
			add_action( 'wp_ajax_' . self::AJAX_TEST_CONN, array( __CLASS__, 'handle_ajax_test_connection' ) );
		}

		/**
		 * Register standardized WordPress Plugins list (`plugins.php`) action links and row meta.
		 *
		 * @return void
		 */
		public static function register_plugin_links() {
			if ( ! class_exists( 'Wenpai_Admin_Shell', false ) || ! defined( 'WPPHOTO_FILE' ) ) {
				return;
			}

			$display = WPPhoto_WPCY_Bridge::display_meta();
			Wenpai_Admin_Shell::register_plugin_links(
				WPPHOTO_FILE,
				array(
					'slug'           => self::MENU_SLUG,
					'menu_slug'      => self::MENU_SLUG,
					'settings_url'   => self::tab_url( 'settings' ),
					'settings_label' => '设置',
					'extra_actions'  => array(
						array(
							'label' => '图库',
							'url'   => self::tab_url( 'gallery' ),
						),
					),
					'homepage_url'   => $display['help_url'],
					'docs_url'       => $display['docs_url'],
					'support_url'    => $display['feedback_url'],
				)
			);
		}

		/**
		 * Register the submenu under Media (`upload.php?page=wpphoto`) or WenPai unified menu.
		 *
		 * Layer 1 display-names contract: left WP menu label is strictly 2-char pure Chinese `图库`.
		 *
		 * @return void
		 */
		public static function register_menu() {
			$display      = WPPhoto_WPCY_Bridge::display_meta();
			$menu_label   = '图库';
			$menu_args    = array(
				'slug'       => self::MENU_SLUG,
				'label'      => $menu_label,
				'title'      => $display['brand'],
				'capability' => 'manage_options',
				'parent'     => 'upload.php',
				'render'     => array( __CLASS__, 'render_page' ),
			);
			$suite_parent = function_exists( 'apply_filters' )
				? sanitize_key( (string) apply_filters( 'wenpai_admin_ui_suite_parent_slug', '', self::MENU_SLUG, $menu_args ) )
				: '';

			if ( '' !== $suite_parent && class_exists( 'Wenpai_Admin_Menu', false ) ) {
				self::$hook_suffix = (string) Wenpai_Admin_Menu::register( $menu_args );
			} elseif ( function_exists( 'add_media_page' ) ) {
				self::$hook_suffix = (string) add_media_page(
					$display['brand'],
					$menu_label,
					'manage_options',
					self::MENU_SLUG,
					array( __CLASS__, 'render_page' )
				);
			}

			// Optional Tools menu shortcut when enabled in settings.
			$opts = self::get_all_options();
			if ( ! array_key_exists( 'shortcut_tools_menu', $opts ) || ! empty( $opts['shortcut_tools_menu'] ) ) {
				if ( function_exists( 'add_management_page' ) ) {
					add_management_page(
						$display['brand'] . '工具箱',
						'图库工具',
						'manage_options',
						self::MENU_SLUG . '-tools',
						array( __CLASS__, 'redirect_tools_shortcut' )
					);
				}
			}
		}

		/**
		 * Redirect Tools shortcut cleanly to the plugin's Tools tab.
		 *
		 * @return void
		 */
		public static function redirect_tools_shortcut() {
			$url = self::tab_url( 'toolbox' );
			if ( function_exists( 'wp_safe_redirect' ) && ! headers_sent() ) {
				wp_safe_redirect( $url );
				exit;
			}
			echo '<div class="wrap"><p><a href="' . esc_url( $url ) . '">前往文派图库工具箱</a></p></div>';
		}

		/**
		 * Register declarative settings via `Wenpai_Admin_Settings` and `Wenpai_Admin_Tools`.
		 *
		 * @return Wenpai_Admin_Settings|null
		 */
		public static function register_settings() {
			if ( null !== self::$settings ) {
				return self::$settings;
			}
			if ( ! class_exists( 'Wenpai_Admin_Settings', false ) ) {
				return null;
			}

			$webp_supported = wpphoto_host_supports_webp();
			$webp_field     = array(
				'type'    => 'toggle',
				'layout'  => 'row',
				'tab'     => array( 'simple', 'preupload' ),
				'default' => $webp_supported,
				'label'   => '上传前自动转为 WebP',
				'tip'     => '在浏览器本地转码并校验 WebP 编码，自动跳过动图 GIF、矢量 SVG 与小于 15KB 的极小图。',
			);
			if ( ! $webp_supported ) {
				$webp_field['disabled'] = true;
				$webp_field['desc']     = '当前主机 PHP GD / Imagick 环境不支持 WebP 缩略图生成，已自动停用；其余本地压缩、去 EXIF 与图标工坊功能不受影响。';
			}

			$fields = array(
				'default_variant'      => array(
					'type'         => 'radio',
					'presentation' => 'seg',
					'layout'       => 'row',
					'tab'          => array( 'simple', 'gallery' ),
					'default'      => 'preview_1920',
					'label'        => '默认导入规格',
					'tip'          => '推荐使用 1920px 超清 WebP：直走 CyberCDN 边缘缓存，体积较 4K 原图减少约 85% 且入库文件名统一规范为 motu- 前缀。',
					'choices'      => array(
						'preview_1920' => '1920px（推荐）',
						'preview_1280' => '1280px 中图',
						'original'     => '4K 原图',
					),
				),
				'commercial_safe_only' => array(
					'type'    => 'toggle',
					'layout'  => 'row',
					'tab'     => array( 'simple', 'gallery' ),
					'default' => true,
					'label'   => '默认仅展示可商用安全素材',
					'tip'     => '检索墨图图库时自动排除含可识别人物肖像或商标的编辑类图片，保障企业站与文章配图商用合规。',
				),
				'cybercdn_reveal'      => array(
					'type'    => 'toggle',
					'layout'  => 'row',
					'tab'     => array( 'simple', 'gallery' ),
					'default' => true,
					'label'   => '大图启用 CyberCDN 渐进式模糊加载',
					'tip'     => '对文章内宽度不小于 420px 的导入大图启用方案 A 零偏移模糊显影与 180ms 快速退场；自动跳过小缩略图，零外部字体依赖。',
				),
				'include_attribution'  => array(
					'type'    => 'toggle',
					'layout'  => 'row',
					'tab'     => array( 'simple', 'gallery' ),
					'default' => true,
					'label'   => '导入时自动写入署名与替代文本',
					'tip'     => '同步填充附件标题、alt 文本与 CC BY 规范署名说明，入库后可直接插入古腾堡或经典编辑器。',
				),
				'reuse_existing'       => array(
					'type'    => 'toggle',
					'layout'  => 'row',
					'tab'     => array( 'simple', 'gallery' ),
					'default' => true,
					'label'   => '自动复用媒体库已入库素材',
					'tip'     => '按墨图素材编号去重：当站点重复选用同一作品时直接返回已有附件 ID，不重复拉取与占用磁盘空间。',
				),
				'motu_api_key'         => array(
					'type'        => 'secret',
					'layout'      => 'row',
					'tab'         => array( 'gallery' ),
					'mode'        => 'advanced',
					'default'     => '',
					'label'       => '墨图开发者密钥（可选）',
					'placeholder' => 'mp_live_…',
					'desc'        => '留空保持现有密钥不变；不填写即可免费使用默认检索与入库能力，填写 mp_live_ 密钥可提升高频站点并发上限。',
					'validate'    => array( __CLASS__, 'validate_motu_api_key' ),
					'actions'     => array(
						array(
							'id'      => 'test_motu',
							'label'   => '测试连接',
							'ajax'    => self::AJAX_TEST_CONN,
							'nonce'   => self::AJAX_TEST_CONN,
							'busy'    => '检测中…',
							'variant' => 'secondary',
						),
					),
				),
				'preupload_webp'       => $webp_field,
				'preupload_max_edge'   => array(
					'type'    => 'toggle',
					'layout'  => 'row',
					'tab'     => array( 'simple', 'preupload' ),
					'default' => true,
					'label'   => '限制最大边长并智能压缩',
					'tip'     => '上传前在浏览器端将长边超出上限的大图等比缩放；遇到超过 25MP 的超大原图自动直传，不阻断发文。',
				),
				'preupload_strip_exif' => array(
					'type'    => 'toggle',
					'layout'  => 'row',
					'tab'     => array( 'simple', 'preupload' ),
					'default' => true,
					'label'   => '清除拍摄 GPS 与 EXIF 元数据',
					'tip'     => '通过本地 Canvas 重编码抹除经纬度与相机型号信息，图片全程在当前浏览器处理，不经过第三方服务器。',
				),
				'preupload_watermark'  => array(
					'type'    => 'toggle',
					'layout'  => 'row',
					'tab'     => array( 'simple', 'preupload' ),
					'default' => false,
					'label'   => '上传前自动叠加防盗水印',
					'tip'     => '开启后按高级设置中的文案与版位在本地实时绘制水印。',
				),
				'max_edge_px'          => array(
					'type'        => 'number',
					'layout'      => 'row',
					'tab'         => array( 'preupload' ),
					'mode'        => 'advanced',
					'depends_on'  => array(
						'field' => 'preupload_max_edge',
						'value' => true,
					),
					'default'     => 2560,
					'min'         => 640,
					'max'         => 8192,
					'label'       => '最大边长上限（px）',
					'placeholder' => '2560',
					'tip'         => '长边超出此像素时等比缩小，建议设在 1920 至 2560 之间。',
				),
				'quality_pct'          => array(
					'type'        => 'number',
					'layout'      => 'row',
					'tab'         => array( 'preupload' ),
					'mode'        => 'advanced',
					'depends_on'  => array(
						'field' => 'preupload_max_edge',
						'value' => true,
					),
					'default'     => 82,
					'min'         => 1,
					'max'         => 100,
					'label'       => '压缩画质（1–100）',
					'placeholder' => '82',
					'tip'         => '数值越高画质越接近原图、文件越大，文章配图推荐 80 至 85。',
				),
				'watermark_text'       => array(
					'type'        => 'text',
					'layout'      => 'row',
					'tab'         => array( 'preupload' ),
					'mode'        => 'advanced',
					'depends_on'  => array(
						'field' => 'preupload_watermark',
						'value' => true,
					),
					'default'     => '',
					'label'       => '水印文字内容',
					'placeholder' => '站点名称或版权声明',
					'tip'         => '静态版权文案，仅在开启上传前水印后生效。',
				),
				'watermark_mode'       => array(
					'type'         => 'radio',
					'presentation' => 'seg',
					'layout'       => 'row',
					'tab'          => array( 'preupload' ),
					'mode'         => 'advanced',
					'depends_on'   => array(
						'field' => 'preupload_watermark',
						'value' => true,
					),
					'default'      => 'corner',
					'label'        => '水印版位',
					'choices'      => array(
						'corner' => '右下角标',
						'tile'   => '斜向平铺',
						'center' => '居中半透',
					),
				),
				'skip_formats'         => array(
					'type'    => 'multicheck',
					'layout'  => 'row',
					'tab'     => array( 'preupload' ),
					'mode'    => 'advanced',
					'default' => array( 'gif', 'svg' ),
					'label'   => '跳过预处理格式',
					'tip'     => '默认跳过动图 GIF 与矢量 SVG，避免破坏帧动画或矢量路径。',
					'choices' => array(
						'gif' => 'GIF 动图',
						'svg' => 'SVG 矢量图',
						'png' => '含透明通道 PNG',
					),
				),
				'svg_upload_enabled'   => array(
					'type'    => 'toggle',
					'layout'  => 'row',
					'tab'     => array( 'simple', 'security' ),
					'default' => true,
					'label'   => '允许受控上传 SVG 矢量图',
					'tip'     => '前端预清洗配合后端 PHP DOMDocument 白名单二次净化，自动拦截 script、iframe、foreignObject 与 on* 事件属性。',
				),
				'svg_allowed_roles'    => array(
					'type'       => 'multicheck',
					'layout'     => 'row',
					'tab'        => array( 'simple', 'security' ),
					'depends_on' => array(
						'field' => 'svg_upload_enabled',
						'value' => true,
					),
					'default'    => array( 'administrator' ),
					'label'      => '允许上传 SVG 的角色',
					'desc'       => '安全边界：默认仅管理员可用；访客与投稿者永久禁止上传 SVG。多站点模式下网络管理员可锁定此项。',
					'choices'    => array(
						'administrator' => '管理员',
						'editor'        => '编辑',
						'author'        => '作者',
					),
				),
				'api_motuicons'        => array(
					'type'    => 'toggle',
					'layout'  => 'row',
					'tab'     => array( 'gallery' ),
					'mode'    => 'advanced',
					'default' => true,
					'label'   => '启用墨图商用图标库',
					'tip'     => '仅在站点图标工坊主动检索时按需拉取宽松商用矢量图标；前台访问零运行时外链。',
				),
				'api_cravatar_probe'   => array(
					'type'    => 'toggle',
					'layout'  => 'row',
					'tab'     => array( 'gallery' ),
					'mode'    => 'advanced',
					'default' => true,
					'label'   => '允许手动触发 Cravatar 图标检测',
					'tip'     => '仅在管理员点击检测按钮时发起一次只读查询，平时后台零静默轮询。',
				),
				'shortcut_general'     => array(
					'type'    => 'toggle',
					'layout'  => 'row',
					'tab'     => array( 'security' ),
					'mode'    => 'advanced',
					'default' => true,
					'label'   => '常规设置站点图标旁显示入口',
					'tip'     => '在「设置 → 常规」站点图标下方追加安静链接，并遵循文派叶子白标品牌名。',
				),
				'shortcut_media_bar'   => array(
					'type'    => 'toggle',
					'layout'  => 'row',
					'tab'     => array( 'security' ),
					'mode'    => 'advanced',
					'default' => true,
					'label'   => '媒体上传页显示单行预处理状态条',
					'tip'     => '在上传媒体弹窗顶部展示当前本地预处理摘要，支持单次临时切换。',
				),
				'shortcut_media_row'   => array(
					'type'    => 'toggle',
					'layout'  => 'row',
					'tab'     => array( 'security' ),
					'mode'    => 'advanced',
					'default' => true,
					'label'   => '媒体库列表追加快捷操作项',
					'tip'     => '为图片附件追加「设为站点图标」行操作链接。',
				),
				'shortcut_tools_menu'  => array(
					'type'    => 'toggle',
					'layout'  => 'row',
					'tab'     => array( 'security' ),
					'mode'    => 'advanced',
					'default' => true,
					'label'   => '在「工具」菜单挂载离线工具箱',
					'tip'     => '提供直达入口，不新增顶级左侧菜单项。',
				),
				'shortcut_admin_bar'   => array(
					'type'    => 'toggle',
					'layout'  => 'row',
					'tab'     => array( 'security' ),
					'mode'    => 'advanced',
					'default' => false,
					'label'   => '顶部工具栏显示快捷菜单',
					'tip'     => '默认关闭，供高频选图与修图编辑按需开启。',
				),
			);

			self::$settings = Wenpai_Admin_Settings::register(
				self::OPTION_KEY,
				$fields,
				array(
					'tab_param' => 'tab',
					'tools'     => array(
						'plugin'         => self::MENU_SLUG,
						'plugin_version' => defined( 'WPPHOTO_VERSION' ) ? WPPHOTO_VERSION : '0.3.0-alpha',
					),
				)
			);

			// If register_settings() was invoked lazily during/after admin_init, ensure WP Settings API registers the group immediately.
			if ( function_exists( 'did_action' ) && did_action( 'admin_init' ) && method_exists( self::$settings, 'register_setting' ) ) {
				self::$settings->register_setting();
			}

			return self::$settings;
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
				return '开发者密钥格式不正确，必须以 mp_live_ 开头或留空不填。';
			}
			return true;
		}

		/**
		 * Return merged admin + core gallery options safely.
		 *
		 * @return array<string, mixed>
		 */
		public static function get_all_options() {
			$gallery = WPPhoto_Motu_Client::get_settings();
			$saved   = function_exists( 'get_option' ) ? get_option( self::OPTION_KEY, array() ) : array();
			if ( ! is_array( $saved ) ) {
				$saved = array();
			}
			return array_merge( $saved, $gallery );
		}

		/**
		 * Sync gallery keys & API key from `wpphoto_settings` into core options.
		 *
		 * @param mixed $old_value Previous option value.
		 * @param mixed $new_value New option value.
		 * @return void
		 */
		public static function sync_core_options( $old_value, $new_value ) {
			unset( $old_value );
			self::sync_core_options_on_add( self::OPTION_KEY, $new_value );
		}

		/**
		 * Sync core options on first `add_option`.
		 *
		 * @param string $option Option name.
		 * @param mixed  $value  Saved option array.
		 * @return void
		 */
		public static function sync_core_options_on_add( $option, $value ) {
			unset( $option );
			if ( ! is_array( $value ) || ! function_exists( 'update_option' ) ) {
				return;
			}

			$gallery = WPPhoto_Motu_Client::get_settings();
			$keys    = array(
				'default_variant',
				'commercial_safe_only',
				'cybercdn_reveal',
				'include_attribution',
				'reuse_existing',
			);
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
		 * AJAX handler for testing connectivity to `photos.motucloud.com`.
		 *
		 * @return void
		 */
		public static function handle_ajax_test_connection() {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( array( 'message' => '权限不足。' ), 403 );
			}
			check_ajax_referer( self::AJAX_TEST_CONN, '_wpnonce' );

			if ( WPPhoto_Motu_Client::is_offline_mode() ) {
				wp_send_json_error( array( 'message' => '站点已启用 WENPAI_OFFLINE_MODE 离线模式，已跳过外网探测。' ), 503 );
			}

			$res = WPPhoto_Motu_Client::get_daily_pick();
			if ( is_wp_error( $res ) ) {
				wp_send_json_error( array( 'message' => $res->get_error_message() ), 502 );
			}

			$title = '';
			if ( isset( $res['today']['asset']['titleZh'] ) && is_string( $res['today']['asset']['titleZh'] ) ) {
				$title = $res['today']['asset']['titleZh'];
			} elseif ( isset( $res['photo']['title'] ) && is_string( $res['photo']['title'] ) ) {
				$title = $res['photo']['title'];
			}
			$suffix = '' !== $title ? '（今日一图：' . $title . '）' : '';
			wp_send_json_success(
				array(
					'message' => '连接正常，墨图图库接口响应通畅' . $suffix . '。',
				)
			);
		}

		/**
		 * Enqueue vendored kit and WPPhoto admin assets exclusively on the WPPhoto screen.
		 *
		 * @param string $hook Current admin screen hook suffix.
		 * @return void
		 */
		public static function enqueue_assets( $hook ) {
			if ( '' === self::$hook_suffix || $hook !== self::$hook_suffix ) {
				return;
			}

			if ( class_exists( 'Wenpai_Admin_Loader', false ) ) {
				Wenpai_Admin_Loader::enqueue(
					array(
						'full' => true,
						'page' => self::MENU_SLUG,
					)
				);
			}

			$ver = defined( 'WPPHOTO_VERSION' ) ? WPPHOTO_VERSION : '0.3.0-alpha';
			$url = defined( 'WPPHOTO_URL' ) ? rtrim( WPPHOTO_URL, '/' ) : '';
			if ( '' === $url ) {
				return;
			}

			wp_enqueue_style(
				'wpphoto-admin',
				$url . '/assets/css/wpphoto-admin.css',
				array( 'wenpai-admin-ui' ),
				$ver
			);

			wp_enqueue_script(
				'wpphoto-admin',
				$url . '/assets/js/wpphoto-admin.js',
				array( 'wenpai-admin-ui' ),
				$ver,
				true
			);

			$gallery = WPPhoto_Motu_Client::get_settings();
			$opts    = self::get_all_options();
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only attachment prefill id.
			$prefill_att_id  = isset( $_GET['attachment_id'] ) ? absint( $_GET['attachment_id'] ) : 0;
			$prefill_att_url = '';
			if ( $prefill_att_id > 0 && function_exists( 'wp_get_attachment_url' ) && wp_attachment_is_image( $prefill_att_id ) ) {
				$prefill_att_url = (string) wp_get_attachment_url( $prefill_att_id );
			}
			wp_localize_script(
				'wpphoto-admin',
				'wpphotoAdminConfig',
				array(
					'restBase'           => esc_url_raw( rest_url( 'wpphoto/v1' ) ),
					'restNonce'          => wp_create_nonce( 'wp_rest' ),
					'ajaxUrl'            => esc_url_raw( admin_url( 'admin-ajax.php' ) ),
					'testConnAction'     => self::AJAX_TEST_CONN,
					'testConnNonce'      => wp_create_nonce( self::AJAX_TEST_CONN ),
					'offlineMode'        => WPPhoto_Motu_Client::is_offline_mode(),
					'defaultVariant'     => (string) $gallery['default_variant'],
					'commercialSafe'     => ! empty( $gallery['commercial_safe_only'] ),
					'apiMotuicons'       => ! array_key_exists( 'api_motuicons', $opts ) || ! empty( $opts['api_motuicons'] ),
					'apiCravatarProbe'   => ! array_key_exists( 'api_cravatar_probe', $opts ) || ! empty( $opts['api_cravatar_probe'] ),
					'siteName'           => (string) get_bloginfo( 'name' ),
					'siteUrl'            => esc_url_raw( home_url( '/' ) ),
					'mediaEditBase'      => esc_url_raw( admin_url( 'post.php?action=edit&post=' ) ),
					'motuIconsApi'       => 'https://api.motucloud.com/api/v1/search',
					'motuBaseUrl'        => WPPhoto_Motu_Client::base_url(),
					'prefillAttachment'  => $prefill_att_url,
					'pillDailyHtml'      => class_exists( 'Wenpai_Admin_UI', false )
						? Wenpai_Admin_UI::pill_html( array( 'text' => '今日一图', 'state' => 'ok' ) )
						: '',
					'pillSizeHtml'       => class_exists( 'Wenpai_Admin_UI', false )
						? Wenpai_Admin_UI::pill_html( array( 'text' => '1920px', 'state' => 'mute' ) )
						: '',
				)
			);
		}

		/**
		 * Resolve active admin tab from query string.
		 *
		 * @return string One of gallery|favicon|settings|toolbox|help.
		 */
		public static function current_tab() {
			$allowed = array( 'gallery', 'favicon', 'settings', 'toolbox', 'help' );
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin tab switch.
			$raw = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'gallery';
			return in_array( $raw, $allowed, true ) ? $raw : 'gallery';
		}

		/**
		 * Build URL for a specific WPPhoto admin tab.
		 *
		 * @param string               $tab   Target tab id.
		 * @param array<string,string> $extra Extra query arguments.
		 * @return string
		 */
		public static function tab_url( $tab, array $extra = array() ) {
			if ( class_exists( 'Wenpai_Admin_Menu', false ) && Wenpai_Admin_Menu::is_top_level( self::MENU_SLUG ) ) {
				$base = Wenpai_Admin_Menu::url( self::MENU_SLUG );
			} elseif ( isset( $GLOBALS['_parent_pages'][ self::MENU_SLUG ] ) && class_exists( 'Wenpai_Admin_Menu', false ) ) {
				$base = Wenpai_Admin_Menu::plugin_url( self::MENU_SLUG );
			} else {
				$base = admin_url( 'upload.php?page=' . self::MENU_SLUG );
			}

			$args = array();
			if ( 'gallery' !== $tab ) {
				$args['tab'] = sanitize_key( $tab );
			}
			foreach ( $extra as $k => $v ) {
				if ( '' !== (string) $v ) {
					$args[ sanitize_key( (string) $k ) ] = (string) $v;
				}
			}
			return empty( $args ) ? $base : add_query_arg( $args, $base );
		}

		/**
		 * Monochrome brand mark SVG (18x18, currentColor).
		 *
		 * @return string
		 */
		public static function brand_mark_svg() {
			return '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
				. '<rect x="3" y="4" width="18" height="16" rx="3.5"/>'
				. '<circle cx="9" cy="10" r="1.75"/>'
				. '<path d="M21 15.5l-4.5-4.5-5.5 5.5-2.5-2.5L3 19"/>'
				. '</svg>';
		}

		/**
		 * Build shell arguments matching the approved 4-tab Scheme A prototype.
		 *
		 * @param string $current Active tab id.
		 * @return array<string, mixed>
		 */
		public static function shell_args( $current ) {
			$display = WPPhoto_WPCY_Bridge::display_meta();
			$ico     = static function ( $name ) {
				return class_exists( 'Wenpai_Admin_Icons', false ) ? Wenpai_Admin_Icons::svg( $name ) : '';
			};

			return array(
				'slug'               => self::MENU_SLUG,
				'name'               => $display['brand'],
				'mark_html'          => self::brand_mark_svg(),
				'home_url'           => self::tab_url( 'gallery' ),
				'current'            => $current,
				'row_icon_style'     => 'bare',
				'tabs'               => array(
					array( 'id' => 'gallery', 'label' => '图库', 'url' => self::tab_url( 'gallery' ), 'icon_html' => $ico( 'image' ) ),
					array( 'id' => 'favicon', 'label' => '图标', 'url' => self::tab_url( 'favicon' ), 'icon_html' => $ico( 'sparkle' ) ),
					array( 'id' => 'settings', 'label' => '设置', 'url' => self::tab_url( 'settings' ), 'icon_html' => $ico( 'settings' ) ),
					array( 'id' => 'toolbox', 'label' => '工具', 'url' => self::tab_url( 'toolbox' ), 'icon_html' => $ico( 'tools' ) ),
				),
				'help_url'           => self::tab_url( 'help' ),
				'help_label'         => '帮助',
				'help_icon_html'     => $ico( 'help' ),
				'feedback_url'       => $display['feedback_url'],
				'feedback_label'     => '反馈',
				'feedback_icon_html' => $ico( 'feedback' ),
				'version'            => $display['plugin_name'] . ' ' . ( defined( 'WPPHOTO_VERSION' ) ? WPPHOTO_VERSION : '0.3.0-alpha' ),
				'links'              => array(
					array( 'label' => '使用文档', 'url' => $display['docs_url'] ),
					array( 'label' => '墨图图库', 'url' => WPPhoto_Motu_Client::base_url() ),
				),
			);
		}

		/**
		 * Render the active WPPhoto Tier A admin screen.
		 *
		 * @return void
		 */
		public static function render_page() {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}

			$display = WPPhoto_WPCY_Bridge::display_meta();
			if ( ! class_exists( 'Wenpai_Admin_Shell', false ) || ! class_exists( 'Wenpai_Admin_UI', false ) ) {
				echo '<div class="wrap"><h1>' . esc_html( $display['brand'] ) . '</h1><p>未检测到 wenpai-admin-ui 后台组件库。</p></div>';
				return;
			}

			$current  = self::current_tab();
			$shell    = self::shell_args( $current );
			$settings = self::register_settings();

			Wenpai_Admin_Shell::open( $shell );

			switch ( $current ) {
				case 'favicon':
					WPPhoto_Admin_Favicon::render();
					break;
				case 'settings':
					WPPhoto_Admin_Settings::render( $settings );
					break;
				case 'toolbox':
					WPPhoto_Admin_Toolbox::render( $settings );
					break;
				case 'help':
					WPPhoto_Admin_Toolbox::render_help();
					break;
				case 'gallery':
				default:
					WPPhoto_Admin_Gallery::render();
					break;
			}

			Wenpai_Admin_Shell::close( $shell );
		}
	}
}
