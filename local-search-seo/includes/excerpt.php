<?php
/**
 * 改编自 Slim SEO 4.11.7 的 src/MetaTags/Helper.php（normalize 和 truncate 方法）。
 * 上游版权：Copyright (C) 2010-2025 Tran Ngoc Tuan Anh. 许可证：GNU GPL v3。
 * 2026-12-01 改编：直接从已保存内容提取摘要，跳过区块渲染、短代码执行和模板加载。
 * 字符截取可使用 WordPress 提供的 mbstring 兼容函数。
 */
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

function excerpt_text( string $raw ): string {
	$text = strip_shortcodes( $raw );
	// 用空格分隔相邻区块，剔除注释、脚本、样式和预格式化内容。
	$text = preg_replace( '@<!--.*?-->@s', ' ', $text );
	$text = preg_replace( '@<(script|style|pre)\b[^>]*>.*?</\1\s*>@si', ' ', $text );
	$text = preg_replace( '@</?[a-z][^>]*>@i', ' ', $text );
	$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$text = trim( (string) preg_replace( '/[\s\p{Z}]+/u', ' ', $text ) );
	// 沿用上游的 160 字符上限，仅用于自动生成的摘要。
	return mb_substr( $text, 0, 160, 'UTF-8' );
}
