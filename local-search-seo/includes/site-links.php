<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/pagination.php';
require_once __DIR__ . '/link-pagination.php';

/** Resolve visible anchor URLs without fetching them. Strip fragments and tracking values before storage. */
function site_link_address( string $href, string $base ): string {
	$href = trim( explode( '#', $href, 2 )[0] );
	if ( '' === $href || strlen( $href ) > 2048 || preg_match( '~^(?!https?:)[a-z][a-z0-9+.-]*:|[\x00-\x20\x7f\\\\]~i', $href ) ) { return ''; }
	// Use the same dot-segment and origin rules as Canonical comparison.
	$url = inspection_canonical_key( $href, $base );
	if ( '' === $url ) { return ''; }
	$url = preg_replace( '~^(https://[^/]+):443/|^(http://[^/]+):80/~i', '$1$2/', $url );
	$parts = explode( '?', $url, 2 );
	if ( isset( $parts[1] ) ) {
		$keep = array();
		foreach ( explode( '&', $parts[1] ) as $pair ) {
			if ( '' !== $pair && ! preg_match( '/^(utm_[^=]*|gclid|fbclid)=/i', $pair ) ) { $keep[] = $pair; }
		}
		$url = $parts[0] . ( $keep ? '?' . implode( '&', $keep ) : '' );
	}
	if ( coverage_safe_url( $url ) ) { return $url; }
	// Store a single numeric pager as graph evidence. Do not widen GET eligibility.
	return isset( $parts[1] ) && public_source_url( $url ) && public_paging_parts( $url )
		&& coverage_safe_url( $parts[0] ) ? $url : '';
}

/** One compact record per destination, including every observed landmark. No response bodies retained. */
function site_link_sample( \DOMXPath $dom, string $url, array $context ): array {
	$archive = in_array( $context['kind'], array( 'category', 'tag', 'taxonomy', 'post_type_archive', 'posts_archive', 'home' ), true );
	$base = $dom->query( '//head/base[@href]' )->item( 0 );
	$root = $base ? inspection_canonical_key( trim( $base->getAttribute( 'href' ) ) ?: $url, $url ) : $url;
	$links = array();
	$limited = false;
	$bytes = $seen = 0;
	foreach ( $dom->query( '//body//a[@href]' ) as $anchor ) {
		if ( ++$seen > 1500 ) { $limited = true; break; }
		$region = public_anchor_region( $anchor, $archive );
		if ( ! $region ) { continue; }
		$target = site_link_address( $anchor->getAttribute( 'href' ), (string) $root );
		if ( '' === $target || same_url( $url, $target ) ) { continue; }
		if ( ! isset( $links[$target] ) ) {
			$text = geo_text( $anchor->textContent );
			if ( '' === $text ) {
				$image = $dom->query( './/img[@alt]', $anchor )->item( 0 );
				$text = $anchor->getAttribute( 'aria-label' ) ?: ( $image ? $image->getAttribute( 'alt' ) : '' );
			}
			$text = mb_substr( $text, 0, 64 );
			$bytes += strlen( $target ) + strlen( $text ) + 64;
			if ( count( $links ) >= 200 || $bytes > 49152 ) { $limited = true; break; }
			$links[$target] = array( 'text' => $text, 'areas' => array() );
		}
		$links[$target]['areas'][$region] = true;
	}
	return array( 'data' => wp_json_encode( $links, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), 'limited' => $limited );
}

/** Only public, queryless content paths qualify for the optional extra GETs. */
function site_link_probe_path( string $url ): string {
	if ( ! coverage_safe_url( $url ) || false !== strpos( $url, '?' ) ) { return ''; }
	$path = maintenance_path( (string) wp_parse_url( $url, PHP_URL_PATH ) );
	if ( preg_match( '~(?:^|/)(?:logout|log-out|customer-logout|checkout|cart|add-to-cart|remove-item|lost-password|unsubscribe|wp-[^/]+\.php)(?:/|$)|\.(?!html?/?$)[a-z0-9]{1,8}/?$~i', rawurldecode( $path ) ) ) { return ''; }
	return $path;
}

/** Shortest observed path in clicks, counting distinct pages rather than HTTP redirect hops. */
function site_link_depths( array $adjacent, int $start, array &$parents ): array {
	$depths = array( $start => 0 );
	$queue = array( $start );
	for ( $i = 0; isset( $queue[$i] ); ++$i ) {
		$source = $queue[$i];
		foreach ( $adjacent[$source] ?? array() as $target ) {
			if ( isset( $depths[$target] ) ) { continue; }
			$depths[$target] = $depths[$source] + 1;
			$parents[$target] = $source;
			$queue[] = $target;
		}
	}
	return $depths;
}

/** Process the stored pages in chunks, without re-reading public URLs or loading every anchor at once. */
function site_link_rows( array $state ): \Generator {
	$prime = function_exists( __NAMESPACE__ . '\coverage_prime_parts' );
	for ( $i = 0; $i < $state['cursor']; $i += coverage_block_size( $state ) ) {
		if ( $prime ) { coverage_prime_parts( $state, $i ); }
		$part = get_transient( coverage_part( $state, $i ) );
		if ( ! is_array( $part ) ) { continue; }
		foreach ( $part as $id => $row ) {
			if ( $id < $state['cursor'] ) { yield $id => $row; }
		}
	}
}

/** A path/title hint, not a claim about the template or the XML provider. */
function site_link_map_hint( array $source ): bool {
	$path = (string) wp_parse_url( $source['final'], PHP_URL_PATH );
	$slug = rawurldecode( basename( $path ) );
	return empty( $source['home'] ) && ( preg_match( '/^(?:html[-_]?sitemap|site[-_]?map|网站地图|站点地图)(?:\.html?)?$/iuD', $slug )
		|| preg_match( '/^(?:HTML\s*)?(?:site\s*map|网站地图|站点地图)(?:$|\s*[-–—|｜])/iu', $source['title'] ?? '' ) );
}

/** Only fold percent-encoded UTF-8 path bytes, not slashes, queries or trailing slash policy. */
function site_link_path_key( string $key ): string {
	$parts = explode( '?', $key, 2 );
	$parts[0] = preg_replace_callback( '/%[89a-f][a-f0-9]/i', static function ( $match ) {
		return rawurldecode( $match[0] );
	}, $parts[0] );
	return implode( '?', $parts );
}

function site_link_report( array $state ): array {
	$rows = $aliases = $requests = $nodes = $adjacent = $targets = $queue = array();
	$records = public_link_history();
	$pagers = array();
	$home = null;
	$limited = $unverified = $edges = $missing = 0;
	$reads = array( 'uncertain' => 0, 'failed' => 0, 'skipped' => 0, 'verified' => 0 );
	foreach ( site_link_rows( $state ) as $id => $row ) {
		$rows[$id] = array_intersect_key( $row, array_flip( array( 'url', 'final', 'object', 'label', 'home', 'noindex', 'alternate', 'time', 'fresh', 'cache_state', 'empty_term' ) ) );
		if ( isset( $row['title'] ) ) { $rows[$id]['title'] = mb_substr( $row['title']['value'], 0, 120 ) ?: $row['label']; }
		if ( ! empty( $row['fresh'] ) ) {
			$rows[$id]['copy'] = array_filter( array( 'title' => $row['title']['key'] ?? '', 'description' => $row['description']['key'] ?? '' ) );
		}
		// Coverage persists a compact note, not the DOM or the original public_checks array.
		if ( isset( $row['empty_term'] ) && ( ! is_string( $row['empty_term'] ) || 200 !== ( $row['first_code'] ?? $row['code'] ?? 0 ) || $row['url'] !== $row['final'] ) ) {
			unset( $rows[$id]['empty_term'] );
		}
		++$reads[public_read_state( $row )];
		if ( ! $row['fresh'] ) { ++$unverified; }
		if ( $row['url'] ) { $requests[inspection_canonical_key( $row['url'], '' )] = array( $row['first_code'] ?? $row['code'], $row['time'] ); }
	}
	$missing = $state['cursor'] - count( $rows );
	$finals = coverage_finals( $rows );
	foreach ( $rows as $row ) {
		if ( ! $row['final'] ) { continue; }
		$final = inspection_canonical_key( $row['final'], '' );
		if ( ! isset( $finals[$final] ) ) { continue; }
		$id = $finals[$final];
		$aliases[audit_link_key( $row['url'], $row['url'] )] = $id;
		if ( ! empty( $row['home'] ) ) { $home = $id; }
	}
	foreach ( $finals as $id ) {
		$page = $rows[$id];
		$aliases[audit_link_key( $page['final'], $page['final'] )] = $id;
		$post = 0;
		if ( preg_match( '/^content:(\d+)$/D', $page['object'], $m ) ) {
			$post = (int) $m[1];
			$aliases[hash( 'sha256', 'post:' . $post )] = $id;
		}
		$nodes[$id] = $page + array( 'post' => $post, 'in' => 0, 'map_in' => 0, 'out' => 0, 'areas' => array(), 'sources' => array() );
	}
	foreach ( site_link_rows( $state ) as $id => $row ) {
		if ( ! isset( $nodes[$id] ) ) { continue; }
		$sample = $row['anchors'] ?? array();
		$links = json_decode( $sample['data'] ?? '', true );
		if ( ! is_array( $links ) ) { ++$missing; continue; }
		if ( ! empty( $sample['limited'] ) ) { ++$limited; }
		$seen = array();
		$map = site_link_map_hint( $nodes[$id] );
		$from = public_paging_parts( $row['final'] );
		foreach ( $links as $url => $link ) {
			if ( ++$edges > 40000 ) { ++$limited; break 2; }
			$key = inspection_canonical_key( $url, '' );
			$hash = audit_link_key( $url, $row['final'] );
			$to = $finals[$key] ?? $aliases[$hash] ?? null;
			if ( null === $to && public_forward_page( $from, $url ) ) {
				site_paging_hint( $pagers, $id, $from, $url, $link['text'] );
				// Missing pagers are sampled through the explicit, serial listing control.
				if ( ! isset( $requests[$key] ) ) { ++$nodes[$id]['out']; continue; }
			}
			if ( $to === $id ) { continue; }
			$evidence = array( 'source' => $id, 'text' => $link['text'], 'areas' => $link['areas'] );
			if ( null !== $to ) {
				if ( ! isset( $seen[$to] ) ) {
					$adjacent[$id][] = $to;
					++$nodes[$to]['in'];
					if ( $map ) { ++$nodes[$to]['map_in']; }
					$seen[$to] = true;
				}
				$nodes[$to]['areas'] += $link['areas'];
				if ( isset( $nodes[$to]['sources'][$id] ) ) {
					$nodes[$to]['sources'][$id]['areas'] += $link['areas'];
				} elseif ( count( $nodes[$to]['sources'] ) < 5 ) {
					$nodes[$to]['sources'][$id] = $evidence;
				}
			}
			++$nodes[$id]['out'];
			list( $code, $time ) = $requests[$key] ?? array( null, 0 );
			if ( null === $code && null !== $to && site_link_path_key( $key ) === site_link_path_key( inspection_canonical_key( $nodes[$to]['final'], '' ) ) ) { continue; }
			if ( ( $code >= 200 && $code < 300 ) || ( null === $code && isset( $finals[$key] ) ) ) { continue; }
			if ( ! isset( $targets[$key] ) ) {
				if ( count( $targets ) >= 500 ) { ++$limited; continue; }
				$probe = null === $code && count( $queue ) < 100 && site_link_probe_path( $url );
				if ( $probe ) { $queue[] = $url; }
				$targets[$key] = array( 'url' => $url, 'code' => $code, 'probe' => $probe, 'time' => $time, 'sources' => array(), 'count' => 0 );
			}
			++$targets[$key]['count'];
			if ( count( $targets[$key]['sources'] ) < 5 ) { $targets[$key]['sources'][] = $evidence; }
		}
	}
	$paging = site_merge_pagers( $home, $nodes, $adjacent, $aliases, $records, $pagers, $edges, $limited );
	$parents = array();
	$depths = null === $home ? array() : site_link_depths( $adjacent, $home, $parents );
	$audit = audit_state();
	$orphans = relation_ready( $audit ) ? relation_orphans( $audit['snapshot'] ) : null;
	$saved = array();
	$ready = false;
	if ( is_array( $orphans ) ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 按自有链接快照核对当前参与分析的页面，复查后编号集合可能变化。
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT source_id FROM {$wpdb->prefix}local_search_seo_links WHERE run_id=%d AND wanted=3", $audit['snapshot'] ) );
		if ( ! $wpdb->last_error ) {
			$saved = array_fill_keys( $ids, true );
			$ready = true;
		}
	}
	$posts_page = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_for_posts' ) : 0;
	foreach ( $nodes as $id => &$node ) {
		$post = $node['post'];
		$node['map_only'] = $node['in'] > 0 && $node['map_in'] === $node['in'];
		$node['depth'] = $depths[$id] ?? null;
		$node['parent'] = $parents[$id] ?? null;
		$node['indexed'] = $post && isset( $saved[$post] ) && $id !== $home && $post !== $posts_page;
		$node['body_in'] = $node['indexed'] && ! isset( $orphans[$post] );
		$node['candidate'] = null !== $home && $node['indexed'] && isset( $orphans[$post] ) && ! $node['in'] && $id !== $home
			&& ! $node['noindex'] && ! $node['alternate'] && ! $missing && ! $state['notes'] && ! $limited && ! $paging['incomplete'];
	}
	unset( $node );
	return compact( 'nodes', 'targets', 'queue', 'limited', 'missing', 'unverified', 'reads', 'home', 'ready', 'paging' );
}

function link_health_state( array $state ): array {
	$data = get_transient( coverage_cache_key() . '_health' );
	return is_array( $data ) && ( $data['parent'] ?? '' ) === ( $state['run'] ?? null ) ? $data : array();
}

/** Read an already fetched link response, never a second request. Keep only a compact note, not the response body. */
function site_link_archive_check( string $url, $response ): array {
	$context = inspection_context_for_url( $url );
	if ( ( empty( $context['taxonomy'] ) && 'post_type_archive' !== $context['kind'] ) || ( $context['paged'] ?? 1 ) > 1 ) { return array(); }
	$body = wp_remote_retrieve_body( $response );
	$type = wp_remote_retrieve_header( $response, 'content-type' );
	if ( ! is_string( $type ) || ! preg_match( '~^text/html(?:\s*;|$)~i', $type )
		|| ! is_string( $body ) || '' === $body || preg_match( '/\bid=["\x27]loginform["\x27]|name=["\x27]post_password["\x27]/i', $body ) ) { return array(); }
	$dom = null;
	if ( strlen( $body ) <= 131072 && class_exists( '\DOMDocument' ) ) {
		$doc = new \DOMDocument();
		if ( @$doc->loadHTML( '<?xml encoding="UTF-8"?>' . $body, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING ) ) {
			$dom = new \DOMXPath( $doc );
		}
	}
	$note = empty_archive_note( $context, $dom );
	if ( '' === $note ) { return array(); }
	return array( 'empty_term' => $note, 'object' => $context['key'] );
}

function link_health_step( array $state, string $command, string $run, int $cursor ) {
	$stored = link_health_state( $state );
	if ( empty( $state['links_version'] ) || $state['cursor'] !== count( $state['queue'] )
		|| $run !== ( $stored['run'] ?? '' ) || $cursor !== ( $stored['cursor'] ?? 0 ) ) {
		return new \WP_Error( 'stale', '采样已更新或已过期，请刷新页面。' );
	}
	if ( 'start' === $command ) {
		$report = site_link_report( $state );
		if ( $report['missing'] ) { return new \WP_Error( 'missing', '部分记录失效，请重新检查公开网址。' ); }
		$stored = array( 'parent' => $state['run'], 'run' => wp_generate_uuid4(), 'cursor' => 0, 'queue' => $report['queue'], 'checked' => array() );
	} elseif ( 'next' === $command && isset( $stored['queue'][$cursor] ) ) {
		foreach ( array_slice( $stored['queue'], $cursor, 2 ) as $url ) {
			$path = site_link_probe_path( $url );
			if ( ! $path ) { return new \WP_Error( 'scope', '目标已不在允许范围，请重新采样。' ); }
			$response = public_probe_get( $url, 3, 131072, array(
				'Cache-Control' => 'no-cache', 'X-LLQ-Link-Check' => link_probe_stamp( $path, intdiv( time(), 60 ) ),
			) );
			$code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
			$probe = array( 'code' => $code, 'time' => time() );
			if ( 200 === $code ) {
				$probe += site_link_archive_check( $url, $response );
			}
			$stored['checked'][inspection_canonical_key( $url, '' )] = $probe;
			++$stored['cursor'];
		}
	} else { return new \WP_Error( 'invalid', '检查已完成或操作无效。' ); }
	$now = coverage_state();
	$other = link_health_state( $now );
	if ( ( $now['run'] ?? '' ) !== $state['run'] || ( $other['run'] ?? '' ) !== $run || ( $other['cursor'] ?? 0 ) !== $cursor ) {
		return new \WP_Error( 'stale', '另一窗口已更新报告，请刷新页面。' );
	}
	if ( ! set_transient( coverage_cache_key() . '_health', $stored, max( 1, $state['expires'] - time() ) ) ) {
		return new \WP_Error( 'store', '检查结果保存失败，请刷新重试。' );
	}
	return array( 'run' => $stored['run'], 'cursor' => $stored['cursor'], 'total' => count( $stored['queue'] ) );
}

function link_health_submit(): void {
	if ( 'POST' !== request_http_method() || ! current_user_can( 'manage_options' ) ) { wp_send_json_error( '需要站点管理员权限。', 403 ); }
	check_admin_referer( 'llq_link_health', '_llq_health_nonce' );
	$state = coverage_state();
	$cursor = audit_screen_value( $_POST, 'cursor' );
	if ( ! $state || ! ctype_digit( $cursor ) || audit_screen_value( $_POST, 'parent' ) !== $state['run'] ) {
		wp_send_json_error( '报告已过期，请重新采样。', 409 );
	}
	$result = link_health_step( $state, audit_screen_value( $_POST, 'command' ), audit_screen_value( $_POST, 'run' ), (int) $cursor );
	if ( wp_doing_ajax() ) {
		if ( is_wp_error( $result ) ) { wp_send_json_error( $result->get_error_message(), 409 ); }
		wp_send_json_success( $result );
	}
	if ( is_wp_error( $result ) ) { wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 409, 'back_link' => true ) ); }
	wp_safe_redirect( site_links_url( 'health' ), 303 );
	exit;
}
