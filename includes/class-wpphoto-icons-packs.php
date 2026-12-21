<?php
/**
 * Curated commercial-safe Motuicons packs and WordPress 7.2 SVG primitive normalizer.
 *
 * Extracted from `WPPhoto_Icons_Registry` so every module stays well below 500 lines.
 *
 * @package WPPhoto
 * @since   0.3.0-alpha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPPHOTO_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_Icons_Packs', false ) ) {

	/**
	 * Provides curated SPDX-safe icon pack definitions and WP 7.2 SVG normalization.
	 */
	class WPPhoto_Icons_Packs {

		/**
		 * Return the curated commercial-safe icon packs for one-click WP 7.2 registration.
		 *
		 * @return array<string, array<string, mixed>>
		 */
		public static function curated_packs() {
			return array(
				'lucide' => array(
					'slug'        => 'lucide',
					'collection'  => 'motu-lucide',
					'label'       => __( 'Lucide 线性常用集', 'wpphoto' ),
					'description' => __( '干净克制的 24px 线性界面图标，适合导航、卡片与功能说明。', 'wpphoto' ),
					'license'     => 'ISC',
					'icons'       => array(
						'house'          => array( 'label' => __( '首页', 'wpphoto' ), 'keywords' => array( 'home', '首页', '主页' ) ),
						'search'         => array( 'label' => __( '搜索', 'wpphoto' ), 'keywords' => array( 'search', '查找', '搜索' ) ),
						'rocket'         => array( 'label' => __( '火箭', 'wpphoto' ), 'keywords' => array( 'rocket', '启动', '加速' ) ),
						'sparkles'       => array( 'label' => __( '星芒', 'wpphoto' ), 'keywords' => array( 'ai', '智能', '亮点' ) ),
						'shield-check'   => array( 'label' => __( '安全认证', 'wpphoto' ), 'keywords' => array( 'security', '安全', '合规' ) ),
						'globe'          => array( 'label' => __( '全球网络', 'wpphoto' ), 'keywords' => array( 'globe', '国际', '网站' ) ),
						'layers'         => array( 'label' => __( '图层架构', 'wpphoto' ), 'keywords' => array( 'layers', '架构', '组件' ) ),
						'compass'        => array( 'label' => __( '指南针', 'wpphoto' ), 'keywords' => array( 'compass', '导航', '探索' ) ),
						'camera'         => array( 'label' => __( '摄影相机', 'wpphoto' ), 'keywords' => array( 'camera', '拍照', '图库' ) ),
						'cloud'          => array( 'label' => __( '云存储', 'wpphoto' ), 'keywords' => array( 'cloud', '对象存储', '云端' ) ),
						'zap'            => array( 'label' => __( '极速响应', 'wpphoto' ), 'keywords' => array( 'fast', '闪电', '性能' ) ),
						'circle-check'   => array( 'label' => __( '完成勾选', 'wpphoto' ), 'keywords' => array( 'done', '通过', '确认' ) ),
						'mail'           => array( 'label' => __( '电子邮箱', 'wpphoto' ), 'keywords' => array( 'email', '邮件', '联系' ) ),
						'phone'          => array( 'label' => __( '联系电话', 'wpphoto' ), 'keywords' => array( 'phone', '客服', '电话' ) ),
						'map-pin'        => array( 'label' => __( '坐标定位', 'wpphoto' ), 'keywords' => array( 'location', '地址', '地图' ) ),
						'arrow-right'    => array( 'label' => __( '向右箭头', 'wpphoto' ), 'keywords' => array( 'arrow', '前往', '链接' ) ),
					),
				),
				'ri'     => array(
					'slug'        => 'ri',
					'collection'  => 'motu-remix',
					'label'       => __( 'Remix 商务界面集', 'wpphoto' ),
					'description' => __( '线条均衡的中文企业官网与文档界面常用矢量图标。', 'wpphoto' ),
					'license'     => 'Apache-2.0',
					'icons'       => array(
						'building-line'           => array( 'label' => __( '企业机构', 'wpphoto' ), 'keywords' => array( 'company', '公司', '企业' ) ),
						'customer-service-2-line' => array( 'label' => __( '在线客服', 'wpphoto' ), 'keywords' => array( 'support', '客服', '售后' ) ),
						'file-text-line'          => array( 'label' => __( '文档资料', 'wpphoto' ), 'keywords' => array( 'docs', '文档', '说明' ) ),
						'bar-chart-box-line'      => array( 'label' => __( '数据报表', 'wpphoto' ), 'keywords' => array( 'analytics', '统计', '数据' ) ),
						'shopping-bag-3-line'     => array( 'label' => __( '商城购物', 'wpphoto' ), 'keywords' => array( 'shop', '电商', '订单' ) ),
						'award-line'              => array( 'label' => __( '荣誉资质', 'wpphoto' ), 'keywords' => array( 'award', '认证', '奖项' ) ),
						'team-line'               => array( 'label' => __( '团队协作', 'wpphoto' ), 'keywords' => array( 'team', '协作', '成员' ) ),
						'lock-2-line'             => array( 'label' => __( '安全加密', 'wpphoto' ), 'keywords' => array( 'lock', '安全', '权限' ) ),
						'global-line'             => array( 'label' => __( '多语言站点', 'wpphoto' ), 'keywords' => array( 'i18n', '全球', '语言' ) ),
						'code-s-slash-line'       => array( 'label' => __( '开发接口', 'wpphoto' ), 'keywords' => array( 'code', 'api', '开发' ) ),
						'palette-line'            => array( 'label' => __( '视觉设计', 'wpphoto' ), 'keywords' => array( 'design', '设计', '主题' ) ),
						'flashlight-line'         => array( 'label' => __( '高效工作流', 'wpphoto' ), 'keywords' => array( 'speed', '效率', '工具' ) ),
					),
				),
				'tabler' => array(
					'slug'        => 'tabler',
					'collection'  => 'motu-tabler',
					'label'       => __( 'Tabler 极简工具集', 'wpphoto' ),
					'description' => __( '像素对齐的轻量线条图标，适合 SaaS 控制台与产品特性区。', 'wpphoto' ),
					'license'     => 'MIT',
					'icons'       => array(
						'bolt'          => array( 'label' => __( '即时加速', 'wpphoto' ), 'keywords' => array( 'bolt', '加速', '性能' ) ),
						'cpu'           => array( 'label' => __( '算力引擎', 'wpphoto' ), 'keywords' => array( 'cpu', '芯片', '智能' ) ),
						'database'      => array( 'label' => __( '数据库', 'wpphoto' ), 'keywords' => array( 'database', '存储', '数据' ) ),
						'device-laptop' => array( 'label' => __( '桌面端', 'wpphoto' ), 'keywords' => array( 'desktop', '电脑', '终端' ) ),
						'device-mobile' => array( 'label' => __( '移动端', 'wpphoto' ), 'keywords' => array( 'mobile', '手机', '适配' ) ),
						'palette'       => array( 'label' => __( '品牌配色', 'wpphoto' ), 'keywords' => array( 'color', '配色', '设计' ) ),
						'puzzle'        => array( 'label' => __( '插件扩展', 'wpphoto' ), 'keywords' => array( 'plugin', '扩展', '模块' ) ),
						'rocket'        => array( 'label' => __( '快速上线', 'wpphoto' ), 'keywords' => array( 'launch', '发布', '上线' ) ),
						'shield-lock'   => array( 'label' => __( '安全防护', 'wpphoto' ), 'keywords' => array( 'shield', '防护', '合规' ) ),
						'world'         => array( 'label' => __( '全球节点', 'wpphoto' ), 'keywords' => array( 'world', '网络', '节点' ) ),
					),
				),
				'ph'     => array(
					'slug'        => 'ph',
					'collection'  => 'motu-phosphor',
					'label'       => __( 'Phosphor 内容创作集', 'wpphoto' ),
					'description' => __( '柔和圆润的现代图标家族，适合博客、教程与知识库排版。', 'wpphoto' ),
					'license'     => 'MIT',
					'icons'       => array(
						'book-open'   => array( 'label' => __( '阅读文档', 'wpphoto' ), 'keywords' => array( 'book', '教程', '阅读' ) ),
						'article'     => array( 'label' => __( '文章排版', 'wpphoto' ), 'keywords' => array( 'article', '文章', '博客' ) ),
						'image'       => array( 'label' => __( '图片素材', 'wpphoto' ), 'keywords' => array( 'image', '配图', '相册' ) ),
						'lightbulb'   => array( 'label' => __( '创意灵感', 'wpphoto' ), 'keywords' => array( 'idea', '提示', '灵感' ) ),
						'pen-nib'     => array( 'label' => __( '内容创作', 'wpphoto' ), 'keywords' => array( 'write', '写作', '编辑' ) ),
						'chat-circle' => array( 'label' => __( '互动评论', 'wpphoto' ), 'keywords' => array( 'chat', '讨论', '留言' ) ),
						'compass'     => array( 'label' => __( '专栏导航', 'wpphoto' ), 'keywords' => array( 'guide', '导航', '目录' ) ),
						'star'        => array( 'label' => __( '精选推荐', 'wpphoto' ), 'keywords' => array( 'star', '收藏', '推荐' ) ),
					),
				),
			);
		}

		/**
		 * Normalize SVG markup so it survives WordPress 7.2 `WP_Icons_Registry::sanitize_icon_content()`.
		 *
		 * @param string $svg Raw SVG markup.
		 * @return string Normalized SVG markup or empty string if invalid.
		 */
		public static function normalize_svg_for_wp_core( $svg ) {
			$clean = WPPhoto_SVG_Sanitizer::sanitize( (string) $svg );
			if ( false === $clean || '' === trim( $clean ) ) {
				return '';
			}
			if ( ! class_exists( 'DOMDocument', false ) ) {
				return $clean;
			}

			$prev = libxml_use_internal_errors( true );
			$dom  = new DOMDocument( '1.0', 'UTF-8' );
			$ok   = $dom->loadXML( $clean, LIBXML_NONET );
			libxml_clear_errors();
			libxml_use_internal_errors( $prev );
			if ( ! $ok || ! $dom->documentElement || 'svg' !== strtolower( $dom->documentElement->localName ) ) {
				return '';
			}

			$root = $dom->documentElement;
			if ( ! $root->hasAttribute( 'xmlns' ) ) {
				$root->setAttribute( 'xmlns', 'http://www.w3.org/2000/svg' );
			}
			if ( ! $root->hasAttribute( 'viewBox' ) && ! $root->hasAttribute( 'viewbox' ) ) {
				$root->setAttribute( 'viewBox', '0 0 24 24' );
			}

			self::flatten_groups( $root );

			$to_convert = array();
			foreach ( array( 'line', 'polyline', 'ellipse' ) as $tag ) {
				$nodes = $dom->getElementsByTagName( $tag );
				for ( $i = 0; $i < $nodes->length; $i++ ) {
					$item = $nodes->item( $i );
					if ( $item instanceof DOMElement ) {
						$to_convert[] = $item;
					}
				}
			}

			foreach ( $to_convert as $el ) {
				$d   = self::primitive_to_path_d( $el );
				$par = $el->parentNode;
				if ( ! $par ) {
					continue;
				}
				if ( '' === $d ) {
					$par->removeChild( $el );
					continue;
				}
				$path = $dom->createElementNS( 'http://www.w3.org/2000/svg', 'path' );
				$path->setAttribute( 'd', $d );
				foreach ( array( 'fill', 'fill-rule', 'clip-rule', 'opacity', 'transform', 'style', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-miterlimit', 'vector-effect' ) as $attr ) {
					if ( $el->hasAttribute( $attr ) ) {
						$path->setAttribute( $attr, $el->getAttribute( $attr ) );
					}
				}
				$par->replaceChild( $path, $el );
			}

			$out = $dom->saveXML( $root );
			return is_string( $out ) ? trim( $out ) : '';
		}

		/**
		 * Unwrap `<g>` elements recursively while propagating inherited attributes.
		 *
		 * @param DOMElement $parent Container node.
		 * @return void
		 */
		private static function flatten_groups( DOMElement $parent ) {
			$inherited = array( 'fill', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'opacity', 'transform' );
			$idx       = 0;
			while ( $idx < $parent->childNodes->length ) {
				$child = $parent->childNodes->item( $idx );
				if ( ! $child instanceof DOMElement ) {
					$idx++;
					continue;
				}
				if ( 'g' === strtolower( $child->localName ) ) {
					self::flatten_groups( $child );
					while ( $child->firstChild ) {
						$moved = $child->firstChild;
						$child->removeChild( $moved );
						if ( $moved instanceof DOMElement ) {
							foreach ( $inherited as $attr ) {
								if ( $child->hasAttribute( $attr ) && ! $moved->hasAttribute( $attr ) ) {
									$moved->setAttribute( $attr, $child->getAttribute( $attr ) );
								}
							}
						}
						$parent->insertBefore( $moved, $child );
					}
					$parent->removeChild( $child );
					continue;
				}
				$idx++;
			}
		}

		/**
		 * Convert `<line>`, `<polyline>`, or `<ellipse>` to an SVG path `d` string.
		 *
		 * @param DOMElement $el Source primitive element.
		 * @return string
		 */
		private static function primitive_to_path_d( DOMElement $el ) {
			$tag = strtolower( $el->localName );
			if ( 'line' === $tag ) {
				return 'M' . (float) $el->getAttribute( 'x1' ) . ' ' . (float) $el->getAttribute( 'y1' )
					. 'L' . (float) $el->getAttribute( 'x2' ) . ' ' . (float) $el->getAttribute( 'y2' );
			}
			if ( 'polyline' === $tag ) {
				$nums = preg_split( '/[\s,]+/', trim( (string) $el->getAttribute( 'points' ) ), -1, PREG_SPLIT_NO_EMPTY );
				if ( ! is_array( $nums ) || count( $nums ) < 4 ) {
					return '';
				}
				$segs = array();
				for ( $i = 0; $i + 1 < count( $nums ); $i += 2 ) {
					$segs[] = ( 0 === $i ? 'M' : 'L' ) . $nums[ $i ] . ' ' . $nums[ $i + 1 ];
				}
				return implode( ' ', $segs );
			}
			if ( 'ellipse' === $tag ) {
				$cx = (float) $el->getAttribute( 'cx' );
				$cy = (float) $el->getAttribute( 'cy' );
				$rx = abs( (float) $el->getAttribute( 'rx' ) );
				$ry = abs( (float) $el->getAttribute( 'ry' ) );
				if ( $rx <= 0 || $ry <= 0 ) {
					return '';
				}
				return 'M' . ( $cx - $rx ) . ' ' . $cy . 'a' . $rx . ',' . $ry . ' 0 1,0 ' . ( 2 * $rx ) . ',0a' . $rx . ',' . $ry . ' 0 1,0 -' . ( 2 * $rx ) . ',0';
			}
			return '';
		}
	}
}
