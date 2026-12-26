<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/** Keep only observed forward edges for a single unambiguous pager. No URL synthesis. */
function site_paging_hint( array &$pagers, int $id, array $from, string $url, string $text = '' ): void {
	$to = public_forward_page( $from, $url );
	if ( ! $to ) { return; }
	$family = $pagers[$id]['family'] ?? $from[1];
	if ( $family && $family !== $to[1] ) { $pagers[$id]['ambiguous'] = true; return; }
	$pagers[$id]['family'] = $to[1];
	$key = audit_link_key( $url, $url );
	if ( count( $pagers[$id]['links'] ?? array() ) >= 20 && ! isset( $pagers[$id]['links'][$key] ) ) {
		$pagers[$id]['limited'] = true;
		return;
	}
	$pagers[$id]['links'][$key] = $text ?: '第 ' . $to[2] . ' 页';
}

/** A recent timestamp alone cannot rehabilitate an old cached or redirected response. */
function site_usable_listing( array $record ): bool {
	return empty( $record['failed_at'] ) && empty( $record['historical'] ) && empty( $record['redirected'] )
		&& ( $record['time'] ?? 0 ) > time() - HOUR_IN_SECONDS && $record['time'] <= time()
		&& 'cached' !== ( $record['cache_state'] ?? '' )
		&& ( ! empty( $record['fresh'] ) || 'unknown' === ( $record['cache_state'] ?? '' ) );
}

/** One incoming count per source, even for repeated aliases of a single product. */
function site_paging_edge( array &$nodes, array &$adjacent, int $source, int $dest, array $areas, string $text ): void {
	if ( $source === $dest ) { return; }
	if ( ! in_array( $dest, $adjacent[$source] ?? array(), true ) ) {
		$adjacent[$source][] = $dest;
		++$nodes[$dest]['in'];
	}
	$nodes[$dest]['areas'] += $areas;
	if ( isset( $nodes[$dest]['sources'][$source] ) ) {
		$nodes[$dest]['sources'][$source]['areas'] += $areas;
	} elseif ( count( $nodes[$dest]['sources'] ) < 5 ) {
		$nodes[$dest]['sources'][$source] = array( 'source' => $source, 'areas' => $areas, 'text' => $text );
	}
}

/**
 * Expand only from pages reachable through real anchors. Reading a page manually is
 * never an edge from home. Negative IDs are local to this report, not post IDs.
 */
function site_merge_pagers( ?int $home, array &$nodes, array &$adjacent, array $aliases, array $records, array $pagers, int &$edges, int &$limited ): array {
	$summary = array( 'added' => 0, 'incomplete' => false, 'uncertain' => 0, 'gaps' => array() );
	if ( null === $home ) { return $summary; }
	$queue = array( $home );
	$visited = $supplement = array();
	for ( $i = 0; isset( $queue[$i] ); ++$i ) {
		$id = $queue[$i];
		if ( isset( $visited[$id] ) ) { continue; }
		$visited[$id] = true;
		$url = $nodes[$id]['final'];
		$from = public_paging_parts( $url );
		$record = $records[audit_link_key( $url, $url )] ?? array();
		// Include a later entry recheck of a covered directory (also works for old coverage reports).
		if ( $record && $record['time'] >= $nodes[$id]['time'] && site_usable_listing( $record ) ) {
			// Do not keep a stale forward edge if the new page no longer links there.
			if ( $record['time'] > $nodes[$id]['time'] && ! empty( $record['fresh'] )
				&& isset( $record['pages'] ) && empty( $record['limited'] ) ) { unset( $pagers[$id] ); }
			if ( ! empty( $record['ambiguous'] ) ) { $pagers[$id]['ambiguous'] = true; }
			foreach ( array_merge( $record['pages'] ?? array(), array( $record['next'] ?? '' ) ) as $next ) {
				if ( $next && ! isset( $aliases[audit_link_key( $next, $url )] ) ) { site_paging_hint( $pagers, $id, $from, $next ); }
			}
		}
		if ( $id < 0 ) {
			$nodes[$id]['out'] = count( $record['links'] ) + (int) ! empty( $record['next'] );
			foreach ( $record['links'] as $hash => $areas ) {
				if ( ++$edges > 40000 ) { ++$limited; break 2; }
				if ( isset( $aliases[$hash] ) ) {
					site_paging_edge( $nodes, $adjacent, $id, $aliases[$hash], $areas, '分页样本 · 本站链接' );
				}
			}
		}
		$pager = $pagers[$id] ?? array();
		$reason = '';
		if ( $pager && 'cached' === ( $nodes[$id]['cache_state'] ?? '' ) && ! site_usable_listing( $record ) ) {
			$reason = '入口来自缓存，请重新抽查目录';
		} elseif ( ! empty( $pager['ambiguous'] ) ) {
			$reason = '多个分页入口，请分别核对';
		} else {
			if ( ! empty( $pager['limited'] ) ) { $reason = '已达分页链接上限'; }
			foreach ( $pager['links'] ?? array() as $key => $text ) {
				if ( ++$edges > 40000 ) { ++$limited; break 2; }
				$page = $records[$key] ?? array();
				if ( ! $page || ! site_usable_listing( $page ) || ! public_forward_page( $from, $page['url'] ) ) {
					$reason = '缺少可用分页样本，或样本已过期、跳转、命中缓存';
					continue;
				}
				if ( ! isset( $supplement[$key] ) ) {
					$number = public_paging_parts( $page['url'] )[2];
					$target = -( ++$summary['added'] );
					$previous = $nodes[$id]['copy'] ?? array();
					if ( site_usable_listing( $record ) && $record['time'] >= $nodes[$id]['time'] ) { $previous = $record['copy'] ?? array(); }
					$shared = array_intersect_assoc( $page['copy'] ?? array(), $previous );
					if ( $shared ) {
						$labels = array_intersect_key( array( 'title' => '标题', 'description' => '描述' ), $shared );
						$page['pagination']['notes'][] = sprintf( '%s与第 %d 页样本相同。可按需为独立目录增加页码。', implode( '、', $labels ), $from[2] );
					}
					$supplement[$key] = $target;
					if ( empty( $page['fresh'] ) ) { ++$summary['uncertain']; }
					if ( ! empty( $page['limited'] ) ) { ++$limited; }
					$nodes[$target] = array(
						'url' => $page['url'], 'final' => $page['url'], 'object' => '', 'home' => false, 'post' => 0,
						'title' => '目录第 ' . $number . ' 页', 'label' => '公开入口抽样', 'time' => $page['time'],
						'fresh' => ! empty( $page['fresh'] ), 'copy' => $page['copy'] ?? array(), 'pagination' => $page['pagination'] ?? array(),
						'noindex' => ! empty( $page['noindex'] ), 'alternate' => ! empty( $page['alternate'] ),
						'in' => 0, 'map_in' => 0, 'out' => 0, 'areas' => array(), 'sources' => array(),
					);
				}
				site_paging_edge( $nodes, $adjacent, $id, $supplement[$key], array( '分页' => true ), $text );
			}
		}
		if ( $reason && count( $summary['gaps'] ) < 5 ) { $summary['gaps'][$url] = $reason; }
		foreach ( $adjacent[$id] ?? array() as $dest ) {
			if ( ! isset( $visited[$dest] ) ) { $queue[] = $dest; }
		}
	}
	$summary['incomplete'] = ! empty( $summary['gaps'] ) || $summary['uncertain'] > 0;
	return $summary;
}
