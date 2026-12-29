<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/entry-suggestions.php';
require_once __DIR__ . '/archive-pagination.php';

/** Only public, replayable source URLs are shown or retained. Never store query tokens. */
function public_source_url( string $url ): bool {
	if ( '' === $url || strlen( $url ) > 2048 || ! inspection_scope( $url ) ) { return false; }
	$path = rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) );
	if ( preg_match( '~(?:^|/)(?:logout|log-out|customer-logout|checkout|cart|add-to-cart|remove-item|lost-password|unsubscribe|wp-content|wp-includes|feed|trackback|wp-[^/]+\.php)(?:/|$)|\.(?:xml|rss|pdf|json|zip|gz|jpg|svg|png|webp)/?$~i', $path ) ) { return false; }
	$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
	if ( '' === $query || preg_match( '/^(?:p|page_id|cat)=[1-9][0-9]{0,9}$/iD', $query ) ) { return true; }
	return (bool) public_paging_parts( $url );
}

/** Only the next page of the same listing. Never spider arbitrary links or forms. */
function public_paging_parts( string $url ): array {
	global $wp_rewrite;
	$base = preg_quote( $wp_rewrite->pagination_base ?? 'page', '~' );
	$path = archive_listing_path_key( rtrim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' ) );
	$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
	if ( '' !== $query ) {
		if ( preg_match( '~/' . $base . '/[0-9]+$~D', $path )
			|| ! preg_match( '/^([a-zA-Z0-9_-]{1,64})=([1-9][0-9]{0,5})$/D', $query, $found )
			|| ! pagination_parameter( $found[1] ) ) { return array(); }
		return array( $path, $found[1], (int) $found[2] );
	}
	if ( preg_match( '~^(.*)/' . $base . '/([1-9][0-9]{0,5})$~D', $path, $found ) ) {
		return array( $found[1], '/', (int) $found[2] );
	}
	return array( $path, '', 1 );
}

/** Only an observed link can connect pages. Never infer adjacent pages from their numbers. */
function public_forward_page( array $from, string $target ): array {
	$to = public_paging_parts( $target );
	return $from && $to && $from[0] === $to[0] && $to[1] && $to[2] > $from[2]
		&& public_source_url( $target ) ? $to : array();
}

function public_next_page( string $url, string $target ): bool {
	$from = public_paging_parts( $url );
	$to = public_forward_page( $from, $target );
	return $to && ( ! $from[1] || $from[1] === $to[1] ) && $to[2] === $from[2] + 1;
}

/** A location is a hint based on HTML landmarks. Multiple anchors count as one source. */
function public_anchor_region( \DOMElement $anchor, bool $archive ): string {
	$region = $archive ? '列表' : '页面';
	for ( $node = $anchor; $node instanceof \DOMElement; $node = $node->parentNode ) {
		$role = strtolower( $node->getAttribute( 'role' ) );
		if ( in_array( $node->nodeName, array( 'template', 'noscript', 'script', 'form' ), true )
			|| $node->hasAttribute( 'hidden' ) || 'true' === strtolower( $node->getAttribute( 'aria-hidden' ) )
			|| preg_match( '/display\s*:\s*none|visibility\s*:\s*hidden/i', $node->getAttribute( 'style' ) ) ) { return ''; }
		if ( in_array( $node->nodeName, array( 'nav', 'footer', 'header' ), true ) || 'navigation' === $role ) {
			$region = '导航';
		} elseif ( '导航' !== $region && preg_match( '/\b(?:related|recommendations|upsells|cross-sells)\b/i', $node->getAttribute( 'class' ) ) ) {
			$region = '相关推荐';
		} elseif ( ! in_array( $region, array( '导航', '相关推荐' ), true ) && preg_match( '/\b(?:products|wp-block-query|post-list|product-list|product-grid|product-loop|elementor-loop-container|catalog|archive|directory)\b/i', $node->getAttribute( 'class' ) ) ) {
			$region = '列表';
		} elseif ( '页面' === $region && ( 'article' === $node->nodeName || preg_match( '/\b(?:entry-content|wp-block-post-content)\b/', $node->getAttribute( 'class' ) ) ) ) {
			$region = '正文';
		}
	}
	return $region;
}

function public_link_sample( \DOMXPath $xpath, string $url, array $context, bool $fresh, array $fields = array(), string $cache_state = '' ): array {
	if ( ! public_source_url( $url ) || ! $xpath->query( '//body' )->length ) { return array(); }
	$archive = in_array( $context['kind'] ?? '', array( 'category', 'taxonomy', 'tag', 'post_type_archive', 'posts_archive' ), true );
	$base = $xpath->query( '//head/base[@href]' )->item( 0 );
	$root = $base ? \WP_Http::make_absolute_url( $base->getAttribute( 'href' ), $url ) : $url;
	$source = audit_link_key( $url, $url );
	$keys = $next = $pages = array();
	$from = public_paging_parts( $url );
	$family = $from[1] ?? '';
	$ambiguous = false;
	$limited = false;
	$seen = 0;
	foreach ( $xpath->query( '//body//a[@href]' ) as $anchor ) {
		if ( ++$seen > 1500 ) { $limited = true; break; }
		$href = trim( explode( '#', $anchor->getAttribute( 'href' ), 2 )[0] );
		if ( '' === $href || strlen( $href ) > 2048 || preg_match( '~^(?!https?:)[a-z][a-z0-9+.-]*:~i', $href ) ) { continue; }
		$target = '?' === $href[0] ? explode( '?', $root, 2 )[0] . $href : \WP_Http::make_absolute_url( $href, $root );
		if ( ! is_string( $target ) || strlen( $target ) > 2048 ) { continue; }
		$key = audit_link_key( $target, $url );
		if ( ! $key || $source === $key ) { continue; }
		$region = public_anchor_region( $anchor, $archive );
		if ( ! $region ) { continue; }
		$to = public_forward_page( $from, $target );
		if ( $to ) {
			if ( $family && $family !== $to[1] ) { $ambiguous = true; }
			$family = $to[1];
			if ( count( $pages ) < 20 || isset( $pages[$key] ) ) { $pages[$key] = $target; }
			else { $limited = true; }
			if ( $to[2] === $from[2] + 1 ) { $next[$key] = $target; continue; }
		}
		if ( ! inspection_scope( $target ) ) { continue; }
		if ( count( $keys ) >= 200 && ! isset( $keys[$key] ) ) { $limited = true; continue; }
		$keys[$key][$region] = true;
	}
	$ambiguous = $ambiguous || count( $next ) > 1;
	$next_url = ! $ambiguous && $next ? reset( $next ) : '';
	$observation = pagination_observation( $fields, $url );
	$copy = array();
	if ( $fresh && ( $pages || $observation ) ) {
		foreach ( array( 'title', 'description' ) as $field ) {
			$value = $fields[$field][0]['value'] ?? '';
			if ( 1 !== count( $fields[$field] ?? array() ) || false !== strpos( $value, '（展示已截断' ) ) { continue; }
			$normalized = seo_title_key( $value );
			if ( '' !== $normalized ) { $copy[$field] = hash( 'sha256', $normalized ); }
		}
	}
	return array(
		'copy' => $copy,
		'pages' => $ambiguous ? array() : array_values( $pages ), 'cache_state' => $cache_state,
		'noindex' => $fields && inspection_robot_limits( array_merge( $fields['robots'] ?? array(), $fields['X-Robots-Tag'] ?? array() ) )[0],
		'alternate' => ! empty( $observation['canonical'] ) && $observation['canonical'] !== inspection_canonical_key( $url, '' ),
		'pagination' => array_intersect_key( $observation, array( 'number' => true, 'notes' => true ) ),
		'url' => $url, 'time' => time(), 'fresh' => $fresh, 'links' => $keys, 'limited' => $limited,
		'next' => $next_url, 'ambiguous' => $ambiguous, 'post' => (int) ( $context['content_id'] ?? 0 ),
	);
}

/** Historical observations can help choose what to recheck, never certify current output. */
function public_link_history( bool $include_history = false ): array {
	$rows = get_transient( 'llq_inspection_links_' . get_current_user_id() );
	$now = time();
	$records = array();
	foreach ( is_array( $rows ) ? $rows : array() as $key => $row ) {
		if ( ! is_array( $row ) || ! is_int( $row['time'] ?? null ) || $row['time'] <= $now - 7 * DAY_IN_SECONDS || $row['time'] > $now
			|| ! is_string( $row['url'] ?? null ) || ! is_array( $row['links'] ?? null ) || ! public_source_url( $row['url'] ) ) { continue; }
		$prior = ! empty( $row['failed_at'] ) || $row['time'] <= $now - HOUR_IN_SECONDS;
		if ( $prior && ! $include_history ) { continue; }
		if ( ! empty( $row['post'] ) && ! route_public_post( (int) $row['post'] ) ) { continue; }
		$records[$key] = array_merge( $row, array( 'historical' => $prior ) );
	}
	return $records;
}

function remember_link_sample( string $requested, array $sample ): bool {
	if ( ! public_source_url( $requested ) ) { return false; }
	$records = public_link_history( true );
	$before = $records;
	$original = audit_link_key( $requested, $requested );
	if ( $sample ) {
		$key = audit_link_key( $sample['url'], $sample['url'] );
		unset( $records[$original], $records[$key] );
		$sample['redirected'] = ! same_url( $requested, $sample['url'] );
		$records[$key] = $sample + array( 'historical' => false );
	} elseif ( isset( $records[$original] ) ) {
		$records[$original]['failed_at'] = time();
	}
	while ( count( $records ) > 40 || ( count( $records ) > 1 && strlen( serialize( $records ) ) > 650000 ) ) { array_shift( $records ); }
	return $before === $records || set_transient( 'llq_inspection_links_' . get_current_user_id(), $records, 7 * DAY_IN_SECONDS );
}

/** A target with both kinds of evidence belongs to the recent group only. */
function public_entry_groups( array $orphans, array $sources, array $records ): array {
	$recent = $history = array();
	foreach ( array_intersect_key( $orphans, $sources ) as $id => $unused ) {
		foreach ( $sources[$id] as $key => $regions ) {
			if ( ! isset( $records[$key] ) ) { continue; }
			if ( ! empty( $records[$key]['historical'] ) ) { $history[$id] = true; continue; }
			$recent[$id] = true;
			unset( $history[$id] );
			break;
		}
	}
	return array( 'linked' => $recent, 'historical' => $history, 'unseen' => array_diff_key( $orphans, $recent, $history ) );
}

/** Match both the permalink and the plain ?p=ID key from the completed local index. */
function public_link_sources( int $run, array $records ) {
	global $wpdb;
	if ( ! $records ) { return array(); }
	$index = $sources = array();
	foreach ( $records as $source => $record ) {
		foreach ( $record['links'] as $key => $regions ) { $index[$key][$source] = $regions; }
	}
	$table = $wpdb->prefix . 'local_search_seo_links';
	foreach ( array_chunk( array_keys( $index ), 400 ) as $keys ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 在当前自有快照按哈希批量定位公开链接，单页重查可更新同一快照。
		$rows = $wpdb->get_results( $wpdb->prepare(
			'SELECT source_id,link_key FROM %i WHERE run_id=%d AND wanted=3 AND link_key IN (' . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ')',
			array_merge( array( $table, $run ), $keys )
		), ARRAY_A );
		if ( $wpdb->last_error ) { return audit_db_error(); }
		foreach ( $rows as $row ) {
			$id = (int) $row['source_id'];
			foreach ( $index[$row['link_key']] as $source => $regions ) {
				if ( $id === $records[$source]['post'] ) { continue; }
				$sources[$id][$source] = ( $sources[$id][$source] ?? array() ) + $regions;
			}
		}
	}
	return $sources;
}

function render_public_sources( array $sources, array $records ): void {
	echo '<h3>公开页面里的入口</h3>';
	if ( ! $sources ) {
		echo '<p>' . ( $records ? '本次抽样未见其他页面链接到这里。' : '尚无公开入口记录。' ) . '可补查栏目页。未查到不代表页面无法访问。</p>';
		return;
	}
	$history = count( array_filter( array_intersect_key( $records, $sources ), static function ( $row ) { return ! empty( $row['historical'] ); } ) );
	echo '<p>在 ' . count( $sources ) . ' 个公开来源页观察到本页链接。' . ( $history ? '其中 ' . (int) $history . ' 页仅有历史证据，请重新检查。' : '' ) . '同一来源只计一次。</p><ul class="llq-audit-evidence-items">';
	foreach ( $sources as $key => $regions ) {
		$row = $records[$key];
		$label = ! empty( $row['historical'] ) ? ( ! empty( $row['failed_at'] ) ? '历史记录，最近一次读取失败' : '历史记录，建议重查' ) : ( ! empty( $row['fresh'] ) ? '已验证' : '已观测，时效未验证' );
		echo '<li><strong>' . esc_html( implode( '、', array_keys( $regions ) ) ) . '</strong> · ' . esc_html( wp_date( 'm-d H:i', $row['time'] ) ) . ' · ' . esc_html( $label );
		echo '<br><a href="' . esc_url( $row['url'] ) . '" target="_blank" rel="noopener">' . esc_html( $row['url'] ) . '</a></li>';
	}
	echo '</ul>';
}

/** Compare single nonempty fields only across consecutive responses of this traversal. */
function public_page_fingerprints( array $fields ): array {
	$hashes = array();
	foreach ( array( 'title', 'description' ) as $key ) {
		$items = $fields[$key] ?? array();
		if ( 1 !== count( $items ) ) { continue; }
		$text = seo_title_key( (string) ( $items[0]['value'] ?? '' ) );
		if ( '' !== $text && false === strpos( $text, '（展示已截断' ) ) { $hashes[$key] = hash( 'sha256', $text ); }
	}
	return $hashes;
}

function public_page_repetition( array $previous, array $current, string $url, bool $fresh ): array {
	if ( empty( $previous['url'] ) || ! public_next_page( $previous['url'], $url ) ) { return array(); }
	$matches = array_intersect_assoc( $current, $previous['hashes'] ?? array() );
	if ( ! $matches ) { return array(); }
	$labels = array_intersect_key( array( 'title' => '标题', 'description' => '描述' ), $matches );
	$note = implode( '和', $labels ) . '与上一页相同。若两页用途不同，可补充页码或本页特点。';
	return array( $fresh && ! empty( $previous['fresh'] ) ? $note : '时效未确认 · ' . $note );
}

/** Each step loads one anonymous source, with a short-lived continuation bound to this admin. */
function public_link_step(): void {
	if ( ! current_user_can( 'manage_options' ) || 'POST' !== request_http_method() ) { wp_send_json_error( '需要管理员权限。', 403 ); }
	check_ajax_referer( 'llq_link_scan', 'nonce' );
	$key = 'llq_inspection_run_' . get_current_user_id();
	$token = maintenance_input( $_POST, 'token' );
	$previous = $hashes = array();
	if ( '' === $token ) {
		$url = maintenance_input( $_POST, 'url' );
		delete_transient( $key );
		$limit = '1' === maintenance_input( $_POST, 'follow' ) ? 20 : 1;
		$visited = array();
	} else {
		$state = get_transient( $key );
		if ( ! is_array( $state ) || ! is_string( $state['token'] ?? null ) || ! hash_equals( $state['token'], $token ) ) { wp_send_json_error( '这轮抽查已过期或已由另一个窗口接续，请重新开始。', 409 ); }
		$url = $state['url'];
		$limit = $state['limit'];
		$visited = $state['visited'];
		$previous = $state['previous'] ?? array();
	}
	if ( ! public_source_url( $url ) || isset( $visited[$url] ) ) { wp_send_json_error( '请使用本站公开网址，避免私有参数和循环分页。', 400 ); }
	$result = inspection_fetch( $url, microtime( true ) + 6, true );
	$sample = array();
	if ( isset( $result['body'] ) && class_exists( '\DOMDocument' ) ) {
		$final = end( $result['chain'] );
		$xpath = null;
		list( $fields ) = inspection_parse( $result['body'], $result['headers'], $final, $xpath );
		if ( $xpath ) {
			$sample = public_link_sample( $xpath, $final, inspection_context_for_url( $final ), '已验证' === $result['status'], $fields, $result['cache_state'] ?? '' );
			if ( $sample ) {
				$sample['entry_scan'] = true;
				$hashes = public_page_fingerprints( $fields );
				if ( $previous && $url === $final ) {
					$sample['pagination']['notes'] = array_merge(
						$sample['pagination']['notes'] ?? array(), public_page_repetition( $previous, $hashes, $final, $sample['fresh'] )
					);
				}
			}
		}
	}
	if ( ! remember_link_sample( $url, $sample ) ) { wp_send_json_error( '未能保存本次样本，请重新检查。', 500 ); }
	if ( ! $sample ) {
		delete_transient( $key );
		$message = isset( $result['body'] ) ? '无法解析页面正文，请核对 HTML 和 PHP DOM 扩展。' : $result['note'];
		wp_send_json_error( '未验证。' . $message, 422 );
	}
	$visited[$url] = true;
	$visited[$sample['url']] = true;
	$next = $sample['next'];
	$stop = $sample['ambiguous'] ? '存在多个分页入口，请分别检查。' : '';
	if ( 'cached' === $sample['cache_state'] ) { $stop = '响应来自缓存，未合并本页路径。请核对缓存后重查。'; }
	if ( $next && ( isset( $visited[$next] ) || ( $url !== $sample['url'] && count( $visited ) > 2 ) ) ) { $stop = '遇到重复分页或地址跳转，已停止。'; }
	elseif ( $next && count( $visited ) >= $limit ) { $stop = '仍有后续分页，可从下一页继续。'; }
	$continue = '';
	if ( $next && ! $stop ) {
		$continue = wp_generate_uuid4();
		$last = array( 'url' => $sample['url'], 'fresh' => $sample['fresh'], 'hashes' => $hashes );
		if ( ! set_transient( $key, array( 'url' => $next, 'token' => $continue, 'visited' => $visited, 'limit' => $limit, 'previous' => $last ), 10 * MINUTE_IN_SECONDS ) ) {
			wp_send_json_error( '无法保存分页进度。', 500 );
		}
	} else {
		delete_transient( $key );
	}
	wp_send_json_success( array(
		'sampled' => wp_date( 'm-d H:i:s', $sample['time'] ),
		'evidence' => $sample['fresh'] ? '' : freshness_note( $result ),
		'url' => $sample['url'], 'count' => count( $sample['links'] ), 'fresh' => $sample['fresh'], 'limited' => $sample['limited'],
		'next' => $next, 'token' => $continue, 'note' => trim( $stop . ' ' . ( ! empty( $sample['pagination']['notes'] ) ? '第 ' . $sample['pagination']['number'] . ' 页 · ' . implode( ' ', $sample['pagination']['notes'] ) : '' ) ), 'canonical' => ! empty( $fields['canonical'][0]['value'] ),
	) );
}

function render_link_sampler( array $records, bool $open, string $report_url = '', string $start = '' ): void {
	$old = count( array_filter( $records, static function ( $row ) { return ! empty( $row['historical'] ); } ) );
	$latest = $records ? max( array_column( $records, 'time' ) ) : 0;
	?>
	<details id="llq-public-entries" class="llq-link-sampler"<?php echo $open ? ' open' : ''; ?>>
		<summary>检查公开入口 · 已采样 <?php echo count( $records ); ?> 页<?php if ( $latest ) { echo esc_html( ' · 最近 ' . wp_date( 'm-d H:i', $latest ) . ( $old ? ' · 含 ' . $old . ' 页历史记录' : '' ) ); } ?></summary>
		<?php if ( $old ) : ?><p class="description">历史记录保留最长 7 天，可在下方逐页重查。</p><?php endif; ?>
		<?php render_entry_suggestions( $records ); ?>
		<noscript><p>检查入口需要浏览器支持 JavaScript。也可以使用「公开页面复检」逐个查看。</p></noscript>
		<form data-llq-links data-recheck="<?php echo esc_url( inspection_url() ); ?>" action="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" method="post">
			<input type="hidden" name="action" value="llq_link_scan">
			<?php wp_nonce_field( 'llq_link_scan', 'nonce', false ); ?>
			<label>自填网址 <input type="url" name="url" required maxlength="2048" value="<?php echo esc_attr( $start ?: home_url( '/' ) ); ?>"></label>
			<label><input type="checkbox" name="follow" value="1" <?php checked( (bool) $report_url, true ); ?>> 跟随同一目录的下一页（最多 20 页）</label>
			<button type="submit" class="button">开始抽查</button>
			<button type="button" data-stop hidden class="button">本页完成后停止</button>
		</form>
		<p class="description">入口抽查根据响应头判断时效，单页复检还会尝试核对当次页头凭据。缺少证据时保留链接线索，不必关闭缓存。</p>
		<p role="status" aria-live="polite" tabindex="-1"></p>
		<a hidden class="button button-primary" data-link-results href="<?php echo esc_url( $report_url ?: audit_screen_url( array( 'audit_issue' => 'orphan' ) ) ); ?>">刷新并查看入链结果 →</a>
		<ol></ol>
		<details class="llq-sample-history"><summary>检查范围与记录保留<?php echo $old ? ' · 上次的入口可重新检查' : ''; ?></summary>
			<p>只查本站公开 HTML，不执行脚本。每页最多 200 个目标，每位管理员最多保留 40 页、7 天。超过 1 小时或重查失败列为历史。清理缓存可能提前移除记录。</p>
			<?php foreach ( array_reverse( $records ) as $record ) :
				$state = ! empty( $record['failed_at'] ) ? '最近读取失败，保留旧记录' : ( $record['historical'] ? '历史' : ( ! empty( $record['fresh'] ) ? '近期' : '近期，时效未验证' ) ); ?>
				<?php if ( ! empty( $record['pagination']['notes'] ) ) : ?>
					<p><?php echo esc_html( '第 ' . (int) $record['pagination']['number'] . ' 页 · ' . implode( ' ', $record['pagination']['notes'] ) ); ?></p>
				<?php endif; ?>
				<div class="llq-entry-log"><span><?php echo esc_html( wp_date( 'm-d H:i:s', $record['time'] ) . ( ! empty( $record['entry_scan'] ) ? ' · 入口抽查' : '' ) . ' · ' . $state ); ?></span>
					<a target="_blank" rel="noopener" href="<?php echo esc_url( $record['url'] ); ?>"><?php echo esc_html( $record['url'] ); ?></a>
					<?php if ( empty( $record['fresh'] ) || $record['historical'] ) : ?>
						<a class="button button-small" href="<?php echo esc_url( inspection_url( array( 'target' => rawurlencode( $record['url'] ) ) ) ); ?>">单页复检</a>
					<?php endif; ?>
					<button type="button" class="button button-small" data-entry-retry="<?php echo esc_attr( $record['url'] ); ?>">重查此页</button></div>
				<?php if ( empty( $record['fresh'] ) ) : ?><small><?php echo esc_html( freshness_note( $record ) ); ?></small><?php endif; ?>
			<?php endforeach; ?>
		</details>
	</details>
	<?php
}
