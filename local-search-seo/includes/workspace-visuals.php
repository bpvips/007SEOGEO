<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/**
 * Show the path in local content lists. Keep external URLs, encoded separators
 * and control characters as-is. The link target always uses the original URL.
 */
function ui_page_path( string $url ): string {
	if ( 0 !== strpos( $url, home_url( '/' ) ) ) { return $url; }
	$path = wp_make_link_relative( $url );
	return (string) preg_replace_callback(
		'/(?:%[89a-f][0-9a-f])+/i',
		static function ( $match ) {
			$text = rawurldecode( $match[0] );
			return preg_match( '/^[\p{L}\p{N}\p{M}]+$/u', $text ) ? $text : $match[0];
		},
		$path
	);
}

/** Decorative glyphs only. Labels, state and button names stay in the HTML. */
function ui_icon_elements(): array {
	return array(
		'svg' => array_fill_keys( array( 'width', 'height', 'viewbox', 'class', 'aria-hidden', 'focusable', 'fill', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin' ), true ),
		'path' => array( 'd' => true ),
	);
}

function ui_icon( string $key ): string {
	static $lines = array(
		'ai'          => 'M9 3v4m6-4v4M6 7h12v4a6 6 0 0 1-12 0V7Zm-2 0h16m-8 10v4',
		'pulse'       => 'M2 12h4l3-8 5 16 3-8h5',
		'still'       => 'M5 7h14M5 12h14M5 17h14',
		'overview'    => 'M3 3h7v8H3zM14 3h7v5h-7zM3 15h7v6H3zM14 12h7v9h-7z',
		'focus'       => 'M4 8V5a1 1 0 0 1 1-1h3m8 0h3a1 1 0 0 1 1 1v3m0 8v3a1 1 0 0 1-1 1h-3m-8 0H5a1 1 0 0 1-1-1v-3M8 12l3 3 5-6',
		'arrow-up'    => 'M6 18 18 6H8m10 0v10',
		'guide'       => 'M12 6C9 4 5 4 2 5v14c3-1 7-1 10 1 3-2 7-2 10-1V5c-3-1-7-1-10 1Zm0 0v14',
		'flag'        => 'M5 21V4c5-4 9 4 15 0v10c-6 4-10-4-15 0',
		'audit'       => 'M9 3h6v4H9zM9 5H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-3m-7 9 3 3 5-6',
		'inspect'     => 'M18 10.5a7.5 7.5 0 1 1-15 0 7.5 7.5 0 1 1 15 0ZM16 16l5.2 5.2M7 11l2.3 2.2 4.6-5',
		'bulk'        => 'M2 7l10-5 10 5-10 5L2 7Zm0 5 10 5 10-5M2 17l10 5 10-5',
		'paths'       => 'M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.8 1.8m2.3 5.7a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.8-1.8',
		'geo'         => 'M12 9a3 3 0 1 0 0-6 3 3 0 1 0 0 6ZM6 21a3 3 0 1 0 0-6 3 3 0 1 0 0 6Zm12 0a3 3 0 1 0 0-6 3 3 0 1 0 0 6ZM10.7 9l-3.3 6.2M13.3 9l3.3 6.2M9 18h6',
		'image'       => 'M3 4h18v16H3zM3 16l5-5 4 4 3-3 6 6M16 8a1 1 0 1 0 0 .01',
		'home'        => 'M2 11 12 3l10 8m-17-2v11a1 1 0 0 0 1 1h4v-7h4v7h4a1 1 0 0 0 1-1V9',
		'output'      => 'M12 3v12m-5-7 5-5 5 5M5 11H3v9h18v-9h-2',
		'profile'     => 'M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z',
		'organization'=> 'M3 21h18M5 21V5l10-3v19m0-12h5v12M9 8h2m-2 4h2m-2 4h2',
		'sitemap'     => 'M9 3h6v5H9zm3 5v4m-7 4v-4h14v4M2 16h6v5H2zm14 0h6v5h-6z',
		'data'        => 'M4 5a8 3 0 1 0 16 0 8 3 0 1 0-16 0Zm0 0v14c0 4 16 4 16 0V5M4 12c0 4 16 4 16 0',
		'settings'    => 'M3 7h3m6 0h9M3 17h9m6 0h3M12 7a3 3 0 1 1-6 0 3 3 0 1 1 6 0Zm6 10a3 3 0 1 1-6 0 3 3 0 1 1 6 0Z',
		'setup'       => 'M12 2 4 5v7c0 5 4 8 8 10 4-2 8-5 8-10V5l-8-3Zm-4 10 3 3 5-6',
		'globe'       => 'M22 12a10 10 0 1 1-20 0 10 10 0 1 1 20 0ZM2 12h20M12 2c5.5 5 5.5 15 0 20-5.5-5-5.5-15 0-20Z',
		'file'        => 'M5 2h9l5 5v15H5zM14 2v6h5M9 12h6m-6 4h5',
		'product'     => 'M3 7l9-5 9 5v10l-9 5-9-5zM3 7l9 5 9-5m-9 5v10M7.5 4.5l9 5v4',

		'alert'       => 'M10.4 4a1.8 1.8 0 0 1 3.2 0l8.2 14a1.8 1.8 0 0 1-1.6 2.7H3.8A1.8 1.8 0 0 1 2.2 18zM12 9v4m0 3.6h.01',
		'unknown'     => 'M22 12a10 10 0 1 1-20 0 10 10 0 1 1 20 0ZM9 9a3 3 0 1 1 4.5 2.6c-1.2.7-1.5 1.2-1.5 2.4m0 3h.01',
		'clock'       => 'M22 12a10 10 0 1 1-20 0 10 10 0 1 1 20 0ZM12 6v6l4 2',
		'play'        => 'M6 4v16l14-8Z',
		'refresh'     => 'M3 11a9 9 0 0 1 15-5l3 3M21 3v6h-6m6 4a9 9 0 0 1-15 5l-3-3m0 6v-6h6',
		'chevron'     => 'm9 5 7 7-7 7',
		'arrow'       => 'M4 12h16m-6-6 6 6-6 6',
		'qa'          => 'M3 5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H9l-6 3V5ZM8 9h8m-8 4h5',
		'code'        => 'm7 7-5 5 5 5m10-10 5 5-5 5m-4-13-3 16',
		'check'       => 'm5 12 4 4L19 6',
	);
	if ( ! isset( $lines[$key] ) ) { return ''; }
	return '<svg width="18" height="18" viewBox="0 0 24 24" class="llq-icon llq-icon-' . esc_attr( $key ) . '" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="' . esc_attr( $lines[$key] ) . '"/></svg>';
}

/** Static vector artwork. Each scene has its own paint IDs, including when multiple samples appear together. */
function ui_figure( string $scene ): void {
	static $serial = 0;
	$prefix = 'llq-scene-' . ++$serial . '-';
	$ink = 'geo' === $scene ? array( '#c1baff', '#897bee', '#5744bf', '#382792' ) : array( '#9adfff', '#448eff', '#1459dc', '#163b9f' );
	$paint = static function ( $key ) use ( $prefix ) { return 'url(#' . $prefix . $key . ')'; };
	?>
	<svg class="llq-figure llq-figure-<?php echo esc_attr( $scene ); ?>" viewBox="0 0 340 196" aria-hidden="true" focusable="false" fill="none" xmlns="http://www.w3.org/2000/svg">
		<defs>
			<linearGradient id="<?php echo esc_attr( $prefix ); ?>ink" x2=".9" y2=".8">
				<stop stop-color="<?php echo esc_attr( $ink[0] ); ?>"/><stop offset=".46" stop-color="<?php echo esc_attr( $ink[1] ); ?>"/><stop offset=".9" stop-color="<?php echo esc_attr( $ink[2] ); ?>"/><stop offset="1" stop-color="<?php echo esc_attr( $ink[3] ); ?>"/>
			</linearGradient>
			<linearGradient id="<?php echo esc_attr( $prefix ); ?>glass" x1=".15" x2=".85" y2="1">
				<stop stop-color="white"/><stop offset=".6" stop-color="white" stop-opacity=".86"/><stop offset="1" stop-color="<?php echo esc_attr( $ink[0] ); ?>" stop-opacity=".55"/>
			</linearGradient>
			<radialGradient id="<?php echo esc_attr( $prefix ); ?>floor">
				<stop stop-color="<?php echo esc_attr( $ink[2] ); ?>" stop-opacity=".27"/><stop offset="1" stop-color="<?php echo esc_attr( $ink[2] ); ?>" stop-opacity="0"/>
			</radialGradient>
			<pattern id="<?php echo esc_attr( $prefix ); ?>dots" width="13" height="13" patternUnits="userSpaceOnUse">
				<circle cx="2" cy="2" r=".9" fill="<?php echo esc_attr( $ink[1] ); ?>" opacity=".32"/>
			</pattern>
		</defs>
		<ellipse cx="178" cy="165" rx="126" ry="25" fill="<?php echo esc_attr( $paint( 'floor' ) ); ?>"/>
		<ellipse cx="183" cy="103" rx="151" ry="93" fill="<?php echo esc_attr( $paint( 'dots' ) ); ?>"/>
		<?php if ( 'geo' === $scene ) : ?>
			<g stroke="#988bde" stroke-width="1.4" stroke-dasharray="4 5">
				<path d="M44 112 103 37l76 48 82-55 43 82-59 35-152 8Z"/>
				<path d="M45 112l136-27 121 27"/>
			</g>
			<g stroke-linejoin="round">
				<path d="m65 90 109 23 111-32 8 46-110 49-112-37Z" fill="<?php echo esc_attr( $paint( 'ink' ) ); ?>" stroke="#6152c3" stroke-width="3"/>
				<path d="m69 81 107 15 106-32 4 57-104 47-109-35Z" fill="#b1a8fa" stroke="#fff" stroke-width="2"/>
				<path d="M80 49q58 0 95 36l7 77q-46-38-104-39Z" fill="<?php echo esc_attr( $paint( 'glass' ) ); ?>" stroke="white" stroke-width="2"/>
				<path d="M175 85q30-41 92-49l10 78q-54 11-95 48Z" fill="#f8f7ff" stroke="#fff" stroke-width="2"/>
				<path d="M175 85q10-14 21-20l-2 87-12 10Z" fill="#897dee" opacity=".16"/>
				<g stroke-linecap="round">
					<path d="M97 74q30 3 57 19M97 88q30 3 57 19M97 102q23 2 41 12" stroke="#b5b3ed" stroke-width="5"/>
					<path d="M202 102q26-19 54-24m-53 38q24-18 43-21" stroke="#b5b3ed" stroke-width="5"/>
					<path d="M201 86q25-19 52-24" stroke="#8267e7" stroke-width="7"/>
				</g>
				<path d="m244 123 3 25 9-10 11 2-4-26Z" fill="<?php echo esc_attr( $paint( 'ink' ) ); ?>"/>
			</g>
			<g class="llq-geo-nodes" fill="<?php echo esc_attr( $paint( 'ink' ) ); ?>" stroke="#fff" stroke-width="3">
				<circle cx="44" cy="112" r="8"/><circle cx="103" cy="37" r="9"/><circle cx="261" cy="30" r="8"/><circle cx="304" cy="112" r="7"/>
				<circle cx="176" cy="37" r="23"/>
			</g>
			<path d="M166 41l10-11 11 11m-21 0h21" stroke="white" stroke-width="1.8"/>
			<g fill="white"><circle cx="166" cy="41" r="3.5"/><circle cx="187" cy="41" r="3.5"/><circle cx="176" cy="30" r="3.5"/></g>
		<?php elseif ( 'globe' === $scene ) : ?>
			<g transform="rotate(16 175 98)">
				<circle cx="175" cy="98" r="74" fill="<?php echo esc_attr( $paint( 'ink' ) ); ?>"/>
				<g stroke="#fff" stroke-opacity=".7" stroke-width="2">
					<ellipse cx="175" cy="98" rx="40" ry="74"/>
					<path d="M101 98h148M175 24v148M112 59q63-23 126 0M112 137q63 23 126 0"/>
				</g>
			</g>
			<path d="M96 106c-88 72 122 14 173-53q19-30-33-13" stroke="#1863df" stroke-width="3" stroke-linecap="round"/>
			<path d="m215 49 73-27-31 60-11-23Z" fill="white" stroke="#246ce3" stroke-linejoin="round" stroke-width="3"/>
			<path d="m246 59 42-37-52 32Z" fill="#70affd"/>
		<?php else : ?>
			<g stroke="#85aff5" stroke-width="1.2" opacity=".67">
				<ellipse cx="170" cy="98" rx="156" ry="44" transform="rotate(-20 170 98)" stroke-dasharray="4 5"/>
				<circle cx="38" cy="117" r="3.2" fill="white"/><circle cx="309" cy="54" r="4" fill="white"/>
			</g>
			<g transform="translate(73 38) rotate(-10 90 60) skewX(5)">
				<rect x="9" y="18" width="172" height="106" rx="13" fill="#5088df" opacity=".19"/>
				<rect x="5" y="10" width="172" height="106" rx="13" fill="<?php echo esc_attr( $paint( 'ink' ) ); ?>" stroke="#8dbbfc"/>
				<rect width="172" height="106" rx="13" fill="<?php echo esc_attr( $paint( 'glass' ) ); ?>" stroke="#fff" stroke-width="2"/>
				<path d="M0 23h172" stroke="#c3d8fb" stroke-width="1.3"/>
				<g fill="#7baaf2"><circle cx="14" cy="12" r="3"/><circle cx="25" cy="12" r="3" opacity=".7"/><circle cx="36" cy="12" r="3" opacity=".5"/></g>
				<rect x="15" y="37" width="56" height="52" rx="7" fill="<?php echo esc_attr( $paint( 'ink' ) ); ?>"/>
				<path d="m29 75 10-13 8 5 12-17m-9 1 9-1v9" stroke="white" stroke-width="3.8" stroke-linecap="round" stroke-linejoin="round"/>
				<path d="M87 43h56" stroke="#6699e7" stroke-width="7" stroke-linecap="round"/>
				<path d="M87 59h64M87 72h55M87 85h30" stroke="#afcffa" stroke-width="5" stroke-linecap="round"/>
			</g>
			<g class="llq-lens" transform="rotate(-7 236 105)">
				<path d="m261 136 35 39" stroke="#2445a1" stroke-opacity=".2" stroke-width="20" stroke-linecap="round"/>
				<path d="m257 127 21 22" stroke="#597cc8" stroke-width="11"/>
				<path d="m270 141 27 29" stroke="<?php echo esc_attr( $paint( 'ink' ) ); ?>" stroke-width="18" stroke-linecap="round"/>
				<path d="m273 138 25 27" stroke="#bde7ff" stroke-opacity=".6" stroke-width="3" stroke-linecap="round"/>
				<circle cx="234" cy="106" r="42" fill="#2e56ae"/>
				<circle cx="234" cy="101" r="42" fill="<?php echo esc_attr( $paint( 'ink' ) ); ?>" stroke="#fff" stroke-width="1.5"/>
				<circle cx="234" cy="101" r="34" fill="#d6edff" stroke="#2d6ad7" stroke-width="1.6"/>
				<circle cx="234" cy="101" r="32" fill="<?php echo esc_attr( $paint( 'glass' ) ); ?>" stroke="#fff" stroke-width="2"/>
				<path d="m218 101 10 10 20-21" stroke="#195cd7" stroke-width="6" stroke-linecap="round" stroke-linejoin="round"/>
				<path d="M208 97q5-21 25-22" stroke="white" stroke-width="4" stroke-linecap="round"/>
			</g>
		<?php endif; ?>
	</svg>
	<?php
}
