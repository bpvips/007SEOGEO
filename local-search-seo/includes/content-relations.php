<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/** Unicode character shingles work without language dictionaries. Never store the text. */
function relation_shingles( string $text ): array {
	$text = (string) preg_replace( '/[^\p{L}\p{N}]+/u', '', $text );
	$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	$length = mb_strlen( $text, 'UTF-8' );
	if ( $length < 120 ) { return array(); }
	$chunks = $length > 6000 ? array(
		mb_substr( $text, 0, 2000 ), mb_substr( $text, (int) ( $length / 2 ) - 1000, 2000 ), mb_substr( $text, -2000 ),
	) : array( $text );
	$set = array();
	foreach ( $chunks as $chunk ) {
		preg_match_all( '/(?=(.{5}))/u', $chunk, $grams );
		foreach ( $grams[1] as $gram ) { $set[ hash( 'crc32b', $gram ) ] = true; }
	}
	return $set;
}

/** Four compact 64-character keys in the existing run, not a full document-by-document join. */
function relation_signature( string $text ): array {
	$set = relation_shingles( $text );
	if ( count( $set ) < 32 ) { return array(); }
	ksort( $set, SORT_STRING );
	return str_split( implode( '', array_slice( array_keys( $set ), 0, 32 ) ), 64 );
}

function relation_score( array $left, array $right ): int {
	$union = $left + $right;
	return $union ? (int) floor( 100 * count( array_intersect_key( $left, $right ) ) / count( $union ) ) : 0;
}

function relation_candidates( array $signatures, array $exact ): array {
	$buckets = $pairs = array();
	foreach ( $signatures as $id => $signature ) {
		if ( 256 !== strlen( $signature ) ) { continue; }
		$keys = str_split( $signature, 8 );
		$candidates = array();
		foreach ( array_slice( $keys, 0, 8 ) as $key ) {
			// Bound the cost of highly repetitive boilerplate.
			if ( count( $buckets[$key] ?? array() ) >= 24 ) { continue; }
			foreach ( $buckets[$key] ?? array() as $other ) {
				$candidates[$other] = ( $candidates[$other] ?? 0 ) + 1;
			}
			$buckets[$key][] = $id;
		}
		arsort( $candidates );
		$left = array_fill_keys( $keys, true );
		foreach ( array_slice( $candidates, 0, 12, true ) as $other => $votes ) {
			if ( $votes < 2 || ( isset( $exact[$id] ) && $exact[$id] === ( $exact[$other] ?? '' ) ) ) { continue; }
			$right = array_fill_keys( str_split( $signatures[$other], 8 ), true );
			$union = $left + $right;
			ksort( $union, SORT_STRING );
			$sample = array_slice( $union, 0, 32, true );
			$percent = (int) floor( 100 * count( array_intersect_key( $sample, $left, $right ) ) / 32 );
			if ( $percent < 75 ) { continue; }
			$pairs[$id][$other] = $pairs[$other][$id] = $percent;
		}
	}
	foreach ( $pairs as $id => $matches ) {
		arsort( $matches );
		$pairs[$id] = array_slice( $matches, 0, 3, true );
	}
	return $pairs;
}

function relation_orphans( int $run, array $subset = array() ) {
	global $wpdb;
	$table = $wpdb->prefix . 'local_search_seo_links';
	// Keep a valid IN list even when no segment filter is needed.
	$ids_to_match = $subset ? array_map( 'absint', $subset ) : array( 0 );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 从最新链接索引反查正文入链，来源允许跨报告分段。
	$ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT t.source_id FROM %i t LEFT JOIN %i l
		ON l.run_id=t.run_id AND l.wanted=0 AND l.link_key=t.link_key AND l.source_id<>t.source_id
		WHERE t.run_id=%d AND t.wanted=3 AND ( %d=0 OR t.source_id IN (" . implode( ',', array_fill( 0, count( $ids_to_match ), '%d' ) ) . ") )
		GROUP BY t.source_id HAVING COUNT(l.source_id)=0",
		array_merge( array( $table, $table, $run, (int) (bool) $subset ), $ids_to_match )
	) ) );
	if ( $wpdb->last_error ) { return audit_db_error(); }
	$skip = array( 0 );
	if ( 'page' === get_option( 'show_on_front' ) ) {
		$skip[] = (int) get_option( 'page_on_front' );
		$skip[] = (int) get_option( 'page_for_posts' );
	}
	return array_fill_keys( array_diff( $ids, $skip ), true );
}

/**
 * Recheck a bounded set of candidate pairs. Keep below-threshold matches out of
 * the primary count. Unchecked pairs remain available for on-demand comparison.
 */
function relation_refine( array $pairs, array $texts, array $exact ): array {
	$result = array( 'near' => array(), 'near_pending' => array(), 'below' => array() );
	$seen = array();
	foreach ( $pairs as $id => $others ) {
		foreach ( $others as $other => $estimate ) {
			$key = min( $id, $other ) . ':' . max( $id, $other );
			if ( ! isset( $seen[$key] ) ) {
				$group = 'near_pending';
				$score = null;
				if ( isset( $texts[$id], $texts[$other] ) && hash( 'sha256', $texts[$id] ) === $exact[$id] && hash( 'sha256', $texts[$other] ) === $exact[$other] ) {
					$score = relation_score( relation_shingles( $texts[$id] ), relation_shingles( $texts[$other] ) );
					$group = $score >= 75 ? 'near' : 'below';
				}
				$seen[$key] = array( $group, $score );
			}
			list( $group, $score ) = $seen[$key];
			$result[$group][$id][$other] = $score ?? $estimate;
		}
	}
	return $result;
}

function relation_neighbours( int $run ) {
	global $wpdb;
	$table = $wpdb->prefix . 'local_search_seo_links';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 取同一批的指纹核对缓存摘要，单页复查可改变原批次内容。
	$keys = $wpdb->get_results( $wpdb->prepare(
		"SELECT source_id, MAX(CASE WHEN wanted=2 THEN link_key END) AS body_hash,
		 MAX(CASE WHEN wanted=4 THEN link_key END) AS a, MAX(CASE WHEN wanted=5 THEN link_key END) AS b,
		 MAX(CASE WHEN wanted=6 THEN link_key END) AS c, MAX(CASE WHEN wanted=7 THEN link_key END) AS d
		 FROM %i WHERE run_id=%d AND wanted BETWEEN 2 AND 7 AND wanted<>3
		 GROUP BY source_id ORDER BY source_id LIMIT 5000", $table, $run
	), ARRAY_A );
	if ( $wpdb->last_error ) { return audit_db_error(); }
	$signatures = $exact = array();
	foreach ( $keys as $row ) {
		$id = (int) $row['source_id'];
		$exact[$id] = $row['body_hash'];
		if ( isset( $row['a'], $row['b'], $row['c'], $row['d'] ) ) {
			$signatures[$id] = $row['a'] . $row['b'] . $row['c'] . $row['d'];
		}
	}
	if ( count( $signatures ) < 2 ) {
		return new \WP_Error( 'samples', '可供对比的正文样本不足两篇。升级后请先重新检查全站，过短或重复片段过多的正文会跳过。' );
	}
	$digest = hash( 'sha256', serialize( array( $run, $exact, array_keys( $signatures ) ) ) );
	$cache = 'llq_inspection_near_' . get_current_user_id();
	$prior = get_transient( $cache );
	if ( ( $prior['digest'] ?? '' ) === $digest && isset( $prior['groups'] ) ) { return $prior['groups']; }
	$pairs = relation_candidates( $signatures, $exact );
	$ids = array();
	foreach ( $pairs as $id => $others ) {
		$ids[$id] = true;
		foreach ( $others as $other => $estimate ) { $ids[$other] = true; }
		if ( count( $ids ) >= 120 ) { break; }
	}
	$texts = array();
	foreach ( array_chunk( array_slice( array_keys( $ids ), 0, 120 ), 20 ) as $chunk ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 直接限制正文长度与当前可见性，避免载入超大文章和元数据。
		$posts = $wpdb->get_results( $wpdb->prepare( "SELECT ID,post_content FROM {$wpdb->posts}
			WHERE ID IN (" . implode( ',', array_fill( 0, count( $chunk ), '%d' ) ) . ") AND post_status='publish' AND post_password='' AND LENGTH(post_content)<=65536", $chunk ) );
		if ( $wpdb->last_error ) { return audit_db_error(); }
		foreach ( $posts as $post ) { $texts[(int) $post->ID] = entity_text( strip_shortcodes( $post->post_content ) ); }
	}
	$groups = relation_refine( $pairs, $texts, $exact );
	set_transient( $cache, compact( 'digest', 'groups' ), HOUR_IN_SECONDS );
	return $groups;
}

/** Return literal, linkable phrases only, never an automatic edit. */
function relation_phrases( string $title, string $focus, array $identifiers = array() ): array {
	$words = array();
	foreach ( array_merge( array( $focus ), $identifiers, array( $title ) ) as $phrase ) {
		$phrase = trim( wp_strip_all_tags( $phrase ) );
		if ( mb_strlen( $phrase ) > 80 || ! preg_match( '/[\p{L}]/u', $phrase ) ) { continue; }
		$minimum = preg_match( '/[\p{Han}\p{Hiragana}\p{Katakana}]/u', $phrase ) ? 2 : 4;
		if ( mb_strlen( $phrase ) >= $minimum ) { $words[] = $phrase; }
	}
	return array_values( array_unique( $words ) );
}

function relation_snippet( string $html, string $phrase ): string {
	if ( ! $phrase || ! class_exists( '\DOMDocument' ) || strlen( $html ) > 1048576 ) { return ''; }
	$dom = new \DOMDocument();
	if ( ! @$dom->loadHTML( '<?xml encoding="UTF-8"?>' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING ) ) { return ''; }
	$xpath = new \DOMXPath( $dom );
	$body = $xpath->query( '//body' )->item( 0 );
	if ( ! $body ) { return ''; }
	remove_noncontent_nodes( $xpath, $body );
	foreach ( $xpath->query( './/text()[not(ancestor::a or ancestor::pre or ancestor::code or ancestor::button or ancestor::h1)]', $body ) as $node ) {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $node->nodeValue ) );
		if ( ! entity_contains( $text, $phrase ) ) { continue; }
		if ( ! preg_match( '/' . preg_quote( $phrase, '/' ) . '/iu', $text, $found, PREG_OFFSET_CAPTURE ) ) { continue; }
		$offset = mb_strlen( substr( $text, 0, $found[0][1] ) );
		$start = max( 0, $offset - 32 );
		$size = mb_strlen( $phrase ) + 64;
		return ( $start ? '…' : '' ) . mb_substr( $text, $start, $size ) . ( mb_strlen( $text ) > $start + $size ? '…' : '' );
	}
	return '';
}

function relation_suggestions( int $id, array $incoming ) {
	global $wpdb;
	if ( ! route_public_post( $id ) ) { return array(); }
	$identifiers = array();
	if ( 'product' === entity_kind( $id ) && optional_module( 'product', $id ) ) {
		$product = product_record( get_post( $id ) );
		if ( ! $product['conflicts'] ) { $identifiers = array( $product['model'], $product['sku'] ); }
	}
	$phrases = relation_phrases( get_post_field( 'post_title', $id, 'raw' ), meta_value( $id, 'focus' ), array_merge( $identifiers, topic_related( meta_value( $id, 'related' ) ) ) );
	if ( ! $phrases ) { return array(); }
	$conditions = array();
	foreach ( $phrases as $phrase ) {
		$conditions[] = '%' . $wpdb->esc_like( $phrase ) . '%';
	}
	$table = $wpdb->prefix . 'local_search_seo_links';
	$state = $wpdb->prefix . 'local_search_seo_audit_state';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- 仅取当前快照可见页面的候选编号，每个短语均由 esc_like 处理并绑定一个 %s。
	$ids = $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p
		INNER JOIN %i s ON s.id=1 INNER JOIN %i t ON t.run_id=s.snapshot AND t.source_id=p.ID AND t.wanted=2
		WHERE p.ID<>%d AND p.post_status='publish' AND p.post_password='' AND (" . implode( ' OR ', array_fill( 0, count( $conditions ), 'p.post_content LIKE %s' ) ) . ")
		ORDER BY p.post_modified_gmt DESC,p.ID DESC LIMIT 40", array_merge( array( $state, $table, $id ), $conditions ) ) );
	if ( $wpdb->last_error ) { return audit_db_error(); }
	$suggestions = array();
	foreach ( array_diff( array_map( 'intval', $ids ), $incoming ) as $source ) {
		if ( ! route_public_post( $source ) || ! current_user_can( 'edit_post', $source ) || is_layout_type( get_post_type( $source ) ) ) { continue; }
		$html = get_post_field( 'post_content', $source, 'raw' );
		foreach ( $phrases as $phrase ) {
			$snippet = relation_snippet( $html, $phrase );
			if ( ! $snippet ) { continue; }
			$suggestions[] = compact( 'source', 'phrase', 'snippet' );
			break;
		}
		if ( count( $suggestions ) >= 5 ) { break; }
	}
	return $suggestions;
}

function relation_labels(): array {
	return array( 'orphan' => '保存正文未见入链', 'linked' => '近期已见入口', 'historical' => '仅有历史入口', 'unseen' => '待查公开入口', 'near' => '近似正文', 'near_pending' => '近似候选待复核' );
}

function relation_ready( array $state ): bool {
	return $state['snapshot'] && ! $state['stale'] && ! $state['pending'] && ! $state['run'];
}

function relation_groups( int $run, array $records, array $subset = array() ): array {
	$orphans = relation_orphans( $run, $subset );
	$sources = public_link_sources( $run, $records );
	$near = relation_neighbours( $run );
	$error = is_wp_error( $orphans ) ? $orphans : ( is_wp_error( $sources ) ? $sources : null );
	$groups = array( 'orphan' => $orphans, 'sources' => $sources );
	$groups += $error ? array_fill_keys( array( 'linked', 'unseen', 'historical' ), $error ) : public_entry_groups( $orphans, $sources, $records );
	return $groups + ( is_wp_error( $near ) ? array( 'near' => $near, 'near_pending' => $near, 'below' => array() ) : $near );
}

function render_relation_tools( string $selected, array $groups, array $records ): void {
	if ( ! $groups ) { return; }
	$labels = relation_labels();
	echo '<section class="llq-analysis"><nav aria-label="正文分析" class="llq-relations"><strong>正文分析</strong>';
	foreach ( array( '' => '全部检查' ) + $labels as $key => $label ) {
		if ( in_array( $key, array( 'near_pending', 'historical' ), true ) && ( is_wp_error( $groups[$key] ) || ! $groups[$key] ) && $selected !== $key ) { continue; }
		$active = $selected === $key || ( ! $key && ! isset( $labels[$selected] ) );
		$count = $key ? ( is_wp_error( $groups[$key] ) ? ' —' : ' ' . count( $groups[$key] ) ) : '';
		echo '<a ' . ( $active ? 'aria-current="page" ' : '' ) . 'href="' . esc_url( audit_screen_url( $key ? array( 'audit_issue' => $key ) : array() ) ) . '">' . esc_html( $label . $count ) . '</a>';
	}
	echo '<a class="llq-photo-bulk" href="' . esc_url( maintenance_url( 'bulk', array( 'mode' => 'images' ) ) ) . '">' . wp_kses( ui_icon( 'image' ), ui_icon_elements() ) . '批量补图片说明</a></nav>';
	$entry = in_array( $selected, array( 'orphan', 'linked', 'historical', 'unseen' ), true );
	if ( $entry ) {
		echo '<p>正文没有入链的页面，仍可能从栏目或菜单进入。</p>';
	} elseif ( in_array( $selected, array( 'near', 'near_pending' ), true ) ) {
		echo '<p>复核相似度达到 75% 才列为近似正文。请核对型号与用途。</p>';
		echo '<details><summary>比较范围和限制</summary><p>按编号分析前 5,000 篇有正文索引的页面，每篇至少 120 个有效字符和 32 个不同五字片段。长文取首、中、尾共 6,000 字。每页最多比较 3 个候选。自动复核最多 120 页，每页原文不超过 64 KB，超出范围可打开详情逐页核对。完全相同的正文按原规则单列。</p></details>';
	}
	render_link_sampler( $records, $entry || 'links' === query_value( 'show' ) );
	echo '</section>';
}

/**
 * Locate the first different Unicode character in the saved plain text.
 * An equal sketch is not proof that the whole texts match.
 */
function relation_difference( string $left, string $right ): array {
	if ( $left === $right ) { return array(); }
	$limit = min( strlen( $left ), strlen( $right ) );
	$byte = 0;
	while ( $byte < $limit && $left[$byte] === $right[$byte] ) { ++$byte; }
	while ( $byte && $byte < $limit && 128 === ( ord( $left[$byte] ) & 192 ) ) { --$byte; }
	$offset = mb_strlen( substr( $left, 0, $byte ), 'UTF-8' );
	$start = max( 0, $offset - 28 );
	$snippets = array();
	foreach ( array( $left, $right ) as $text ) {
		$snippets[] = ( $start ? '…' : '' ) . mb_substr( $text, $start, 102, 'UTF-8' )
			. ( mb_strlen( $text, 'UTF-8' ) > $start + 102 ? '…' : '（结束）' );
	}
	return $snippets;
}

function render_relation_detail( $post, array $row, array $connections ): void {
	$id = (int) $post->ID;
	$state = audit_state();
	if ( ! relation_ready( $state ) || ! isset( $connections[3] ) || ! route_public_post( $id ) ) { return; }
	$sources = $row['entries'] ?? array();
	$records = $row['entry_records'] ?? array();
	if ( is_wp_error( $sources ) ) { echo '<p>' . esc_html( $sources->get_error_message() ) . '</p>'; }
	else {
		render_public_sources( $sources, $records );
		foreach ( array_keys( $sources ) as $source ) {
			if ( empty( $records[$source]['historical'] ) && ! empty( $records[$source]['post'] ) ) { $connections[3][] = $records[$source]['post']; }
		}
	}
	echo '<h3 id="llq-link-advice">可从哪些页面添加内链</h3>';
	$matches = relation_suggestions( $id, $connections[3] );
	if ( is_wp_error( $matches ) ) {
		echo '<p>' . esc_html( $matches->get_error_message() ) . '</p>';
	} elseif ( ! class_exists( '\DOMDocument' ) ) {
		echo '<p>服务器缺少 PHP DOM 扩展，无法定位可添加链接的段落。</p>';
	} elseif ( ! $matches ) {
		echo '<p>未找到合适的来源段落。可补充目标词后重查。</p>';
	} else {
		echo '<p>从最近 40 个匹配页面中筛选，已排除已知来源。</p>';
		echo '<label>本页网址 <input class="large-text" readonly value="' . esc_attr( get_permalink( $id ) ) . '"></label> <button type="button" class="button" data-llq-copy-destination>复制本页网址</button> <span role="status"></span>';
		foreach ( $matches as $match ) {
			echo '<div class="llq-relation-row"><strong>' . esc_html( get_the_title( $match['source'] ) ) . '</strong> · 建议链接文字「' . esc_html( $match['phrase'] ) . '」';
			echo '<p>' . esc_html( $match['snippet'] ) . '</p><a target="_blank" rel="noopener" href="' . esc_url( get_edit_post_link( $match['source'], 'raw' ) ) . '">编辑来源页</a>';
			maintenance_form( 'link_preview', array( 'source' => $match['source'], 'target' => $id, 'phrase' => $match['phrase'] ) );
			echo '<button class="button">检查目标并预览内链</button></form></div>';
		}
	}
	echo '<h3>近似正文复核</h3>';
	if ( ! empty( $row['near_notice'] ) ) { echo '<p>' . esc_html( $row['near_notice'] ) . '</p>'; return; }
	if ( ! isset( $row['near'] ) ) {
		echo '<p><a href="' . esc_url( audit_screen_url( array( 'audit_item' => $id, 'audit_issue' => 'near' ) ) ) . '">查找与本页近似的内容</a></p>';
		return;
	}
	if ( ! $row['near'] ) { echo '<p>暂无候选，短文可能样本不足。</p>'; return; }
	$current = entity_text( strip_shortcodes( $post->post_content ) );
	$left = relation_shingles( $current );
	$lower = array();
	$parts = 'product' === entity_kind( $id ) && optional_module( 'product', $id ) ? product_record( $post ) : array();
	foreach ( array_keys( $row['near'] ) as $other ) {
		if ( ! route_public_post( $other ) ) { continue; }
		$text = entity_text( strip_shortcodes( get_post_field( 'post_content', $other, 'raw' ) ) );
		$right = relation_shingles( $text );
		if ( ! $left || ! $right ) { echo '<p>正文已变化或过短，请复查。</p>'; continue; }
		$score = relation_score( $left, $right );
		if ( $score < 75 ) {
			$lower[] = '<li><a href="' . esc_url( get_permalink( $other ) ) . '">' . esc_html( get_the_title( $other ) ) . '</a> · ' . $score . '%</li>';
			continue;
		}
		echo '<div class="llq-relation-row"><a target="_blank" rel="noopener" href="' . esc_url( get_permalink( $other ) ) . '">' . esc_html( get_the_title( $other ) ) . '</a>';
		echo esc_html( sprintf( ' · 复核相似度 %d%% · 共有 %d 个五字片段', $score, count( array_intersect_key( $left, $right ) ) ) );
		if ( $parts && ! $parts['conflicts'] && 'product' === entity_kind( $other ) ) {
			$compare = product_record( get_post( $other ) );
			foreach ( array( 'model' => '型号', 'sku' => '货号' ) as $field => $label ) {
				if ( $compare['conflicts'] || '' === $parts[$field] || '' === $compare[$field] || $parts[$field] === $compare[$field] ) { continue; }
				echo '<p><strong>' . esc_html( $label ) . '不同</strong> · ' . esc_html( $parts[$field] . ' / ' . $compare[$field] ) . '。请优先核对具体规格与用途，避免合并不同产品。</p>';
				break;
			}
		}
		$differences = relation_difference( $current, $text );
		if ( $differences ) {
			echo '<p>第一处文字差异附近</p><ul class="llq-audit-evidence-items"><li><strong>本页</strong>　' . esc_html( $differences[0] ) . '</li>';
			echo '<li><strong>对照页</strong>　' . esc_html( $differences[1] ) . '</li></ul>';
		} else {
			echo '<p>当前保存的正文文字已经相同，请重新检查。</p>';
		}
		if ( current_user_can( 'edit_post', $other ) ) { echo '<a target="_blank" rel="noopener" href="' . esc_url( get_edit_post_link( $other, 'raw' ) ) . '">编辑对照页</a>'; }
		echo '</div>';
	}
	if ( $lower ) {
		echo '<details><summary>初筛命中但复核低于 75% · ' . count( $lower ) . ' 项，不计入近似正文</summary><ul>' . wp_kses_post( implode( '', $lower ) ) . '</ul></details>';
	}
	echo '<p>相似度按两份样本的共有片段占比计算，模板也会影响结果。不同型号或用途可保留独立页面。</p>';
}
