<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/** Only the public listing's explicit notice is evidence. A short page or class name alone is insufficient. */
function archive_empty_message( \DOMXPath $dom ): string {
	$root = $dom->query( '//body//main[not(@hidden)] | //body//*[@role="main" and not(@hidden)]' )->item( 0 );
	if ( ! $root ) { $root = $dom->query( '//body' )->item( 0 ); }
	if ( ! $root || $dom->query( '//form[@id="loginform"] | //input[@name="post_password"]' )->length ) { return ''; }

	// Avoid retaining arbitrary body text. Only return a bounded, recognized phrase.
	$pattern = '/^(?:(?:当前|该|本)?(?:栏目|分类|标签|目录|列表|页面)?下?(?:目前|暂时|当前)?'
		. '(?:暂无|没有|未找到)(?:可展示的|可用的|相关的?|符合条件的?|任何)?(?:产品|商品|内容|文章|条目|项目|课程|结果)'
		. '|no (?:products?|items?|posts?|articles?|courses?|results?)(?: (?:were |are )?(?:found|available)(?: matching your selection)?| yet)?'
		. '|nothing found)(?=$|[，。！,.!：:])/iu';
	$skip = 'ancestor::*[self::nav or self::header or self::footer or self::aside or self::article or self::form or self::script or self::style'
		. ' or self::template or self::noscript or self::pre or self::code or self::blockquote or self::a or self::button or self::svg'
		. ' or @hidden or @inert or @aria-hidden="true" or @role="navigation" or @role="complementary" or @role="contentinfo"'
		. ' or contains(translate(@style,"ABCDEFGHIJKLMNOPQRSTUVWXYZ ","abcdefghijklmnopqrstuvwxyz"),"display:none")'
		. ' or contains(translate(@style,"ABCDEFGHIJKLMNOPQRSTUVWXYZ ","abcdefghijklmnopqrstuvwxyz"),"visibility:hidden")]';
	$limit = 0;
	foreach ( $dom->query( './/text()[normalize-space()]', $root ) as $node ) {
		if ( ++$limit > 500 ) { break; }
		if ( strlen( $node->nodeValue ) > 600 ) { continue; }
		$text = trim( (string) preg_replace( '/[\s\p{Z}]+/u', ' ', $node->nodeValue ) );
		if ( ! preg_match( $pattern, $text, $match ) || $dom->query( $skip, $node )->length ) { continue; }
		// Prefer a false negative to calling a secondary widget the primary listing.
		if ( $dom->query( './/article[.//a[@href]] | .//*[contains(concat(" ",normalize-space(@class)," ")," wp-block-post ")]', $root )->length ) { return ''; }
		return $match[0];
	}
	return '';
}
