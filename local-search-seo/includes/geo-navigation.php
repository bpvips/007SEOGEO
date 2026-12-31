<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/** Exclude navigation from both evidence and the opt-in AI excerpt. Do not remove ordinary inline citations. */
function geo_prune_navigation( \DOMXPath $xpath, \DOMNode $root ): void {
	$nodes = $xpath->query( './/nav | .//*[@* and (@role="navigation" or @aria-label or @class or @itemtype or @id)]', $root );
	foreach ( $nodes as $node ) {
		$hint = $node->getAttribute( 'class' ) . ' ' . $node->getAttribute( 'id' ) . ' ' . $node->getAttribute( 'aria-label' );
		if ( 'nav' !== $node->nodeName && 'navigation' !== $node->getAttribute( 'role' )
			&& ! preg_match( '~(?:^|[\s_-])(?:(?:bread-?)?crumbs?|pagination|table-of-contents|toc|navigation)(?:$|[\s_-])|面包屑~iu', $hint )
			&& ! preg_match( '~/BreadcrumbList/?$~iD', $node->getAttribute( 'itemtype' ) ) ) { continue; }
		if ( $node->parentNode ) { $node->parentNode->removeChild( $node ); }
	}
	// A sequence of links separated only by breadcrumb separators may lack semantic markup.
	foreach ( $xpath->query( './/p[count(.//a[@href]) >= 3]', $root ) as $p ) {
		$rest = '';
		foreach ( $xpath->query( './/text()[not(ancestor::a)]', $p ) as $text ) { $rest .= $text->nodeValue; }
		if ( preg_match( '~^[\s/›»>→|]+$~uD', $rest ) && trim( $rest ) && ! $xpath->query( './/cite | .//a[@rel="cite"]', $p )->length ) { $p->parentNode->removeChild( $p ); }
	}
}

/** Keep real prose pages eligible, even when they include a long directory of links. */
function geo_directory_size( \DOMXPath $xpath, \DOMNode $main, array $rows ): int {
	$links = $xpath->query( './/a[@href and normalize-space()]', $main )->length;
	if ( $links < 4 ) { return 0; }
	foreach ( $rows as $line ) {
		if ( ! $line['heading'] && ( ! $line['link'] || 'tr' === $line['tag'] ) ) { return 0; }
	}
	foreach ( $xpath->query( './/text()[normalize-space() and not(ancestor::a or ancestor::h1 or ancestor::h2 or ancestor::h3 or ancestor::h4 or ancestor::h5 or ancestor::h6)]', $main ) as $node ) {
		if ( preg_match( '/\p{L}/u', $node->nodeValue ) ) { return 0; }
	}
	return $links;
}

function geo_excerpt_without_navigation( string $html ): string {
	if ( ! class_exists( '\DOMDocument' ) || ! preg_match( '/<nav\b|navigation|crumb|面包屑|table-of-contents|<a\b.*?<a\b/is', $html ) ) { return $html; }
	$dom = new \DOMDocument();
	if ( ! @$dom->loadHTML( '<?xml encoding="UTF-8"?><body>' . $html . '</body>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING ) ) { return $html; }
	$xpath = new \DOMXPath( $dom );
	$body = $xpath->query( '//body' )->item( 0 );
	if ( ! $body ) { return $html; }
	geo_prune_navigation( $xpath, $body );
	return (string) $dom->saveHTML( $body );
}
