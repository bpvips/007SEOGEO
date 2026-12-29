<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/** Match saved HTML in the audit, editor locator and bulk writer without changing image ordinals. */
function image_alt_excluded( \WP_HTML_Tag_Processor $tags, array &$skip, bool $editable = false ): bool {
	$tag = $tags->get_tag();
	if ( ! $tag ) { return false; }
	if ( $skip ) {
		if ( $tag === $skip[0] && ! $tags->has_self_closing_flag() ) {
			$skip[1] += $tags->is_tag_closer() ? -1 : 1;
			if ( ! $skip[1] ) { $skip = array(); }
		}
		return true;
	}
	if ( $tags->is_tag_closer() ) { return false; }
	$role = strtolower( trim( (string) $tags->get_attribute( 'role' ) ) );
	$exclude = in_array( $tag, array( 'BUTTON', 'TEMPLATE', 'NOSCRIPT', 'SVG', 'FORM', 'SCRIPT', 'STYLE' ), true )
		|| in_array( $role, array( 'button', 'link', 'tab', 'option', 'menuitem' ), true )
		|| ( 'IMG' === $tag && in_array( $role, array( 'presentation', 'none' ), true ) )
		|| ( 'A' === $tag && ( trim( (string) $tags->get_attribute( 'aria-label' ) ) || trim( (string) $tags->get_attribute( 'aria-labelledby' ) ) || trim( (string) $tags->get_attribute( 'title' ) ) ) )
		|| ( $editable && ( null !== $tags->get_attribute( 'hidden' ) || null !== $tags->get_attribute( 'inert' )
		|| 'true' === strtolower( trim( (string) $tags->get_attribute( 'aria-hidden' ) ) )
		|| preg_match( '/(?:^|;)\s*(?:display\s*:\s*none|visibility\s*:\s*(?:hidden|collapse))\s*(?:!important)?\s*(?:;|$)/i', (string) $tags->get_attribute( 'style' ) ) ) );
	if ( $exclude && ! in_array( $tag, array( 'IMG', 'INPUT', 'BR', 'HR', 'AREA', 'LINK', 'SOURCE', 'WBR', 'META', 'BASE', 'COL', 'EMBED', 'PARAM', 'TRACK', 'SCRIPT', 'STYLE', 'TEXTAREA', 'TITLE', 'IFRAME', 'NOEMBED', 'NOFRAMES', 'XMP' ), true )
		&& ! $tags->has_self_closing_flag() ) {
		$skip = array( $tag, 1 );
	}
	return $exclude;
}
