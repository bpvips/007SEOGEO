<?php
namespace LocalSearchSEO;
defined( 'ABSPATH' ) || exit;

/** Inspect the sample already in memory. No query strings or parameter values are stored. */
function crawl_observations( \DOMXPath $dom, array $fields, string $url, array $chain ): array {
	$out = array();
	if ( count( $chain ) > 2 ) { $out[] = '经历多次跳转，建议把站内链接改为最终有效地址。'; }
	$counts = array();
	$seen = 0;
	foreach ( $dom->query( '//body//a[contains(@href,"?")]' ) as $a ) {
		if ( ++$seen > 500 ) { $out[] = '只查看了前 500 个含参数的链接。'; break; }
		$href = $a->getAttribute( 'href' );
		if ( strlen( $href ) > 2048 ) { continue; }
		$abs = \WP_Http::make_absolute_url( $href, $url );
		if ( ! $abs || ! inspection_scope( explode( '?', $abs, 2 )[0] ) ) { continue; }
		$kinds = array();
		foreach ( explode( '&', (string) wp_parse_url( $abs, PHP_URL_QUERY ) ) as $pair ) {
			$key = strtolower( rawurldecode( explode( '=', $pair, 2 )[0] ) );
			if ( 's' === $key ) { $kinds['站内搜索'] = true; }
			elseif ( preg_match( '/^(?:orderby$|order$|sort$|filter_|min_price$|max_price$|attribute_)/', $key ) ) { $kinds['筛选或排序'] = true; }
			elseif ( preg_match( '/^(?:utm_|gclid$|fbclid$)/', $key ) ) { $kinds['跟踪参数'] = true; }
			elseif ( pagination_parameter( $key ) ) { $kinds['分页参数'] = true; }
		}
		foreach ( $kinds as $kind => $yes ) { $counts[$kind] = 1 + ( $counts[$kind] ?? 0 ); }
	}
	foreach ( $counts as $kind => $count ) {
		$out[] = $kind . '链接 ' . $count . ' 处。' . ( '分页参数' === $kind ? '请核对下一页是否可达及规范网址是否正确。' : '请核对这些入口是否产生重复内容。' );
	}
	if ( ! empty( $fields['canonical'] ) && inspection_robot_limits( array_merge( $fields['robots'], $fields['X-Robots-Tag'] ) )[0] ) {
		foreach ( $fields['canonical'] as $canonical ) {
			if ( inspection_canonical_key( $canonical['value'], $url ) !== inspection_canonical_key( $url, '' ) ) {
				$out[] = '同时观察到 noindex 与指向其他页面的规范网址，请核对索引意图。';
				break;
			}
		}
	}
	return $out;
}

function render_coverage_actions( array $rows, array $selection, int $page ): void {
	$fields = coverage_fact_labels();
	$stats = array();
	foreach ( $rows as $row ) {
		foreach ( $row['review']['fields'] ?? array() as $key ) {
			if ( ! isset( $fields[$key] ) ) { continue; }
			$label = $row['label'] . ' · ' . $fields[$key];
			$stats[$label] = 1 + ( $stats[$label] ?? 0 );
		}
	}
	if ( $stats ) {
		arsort( $stats );
		echo '<details class="llq-question"><summary>按页面类型核对结构化资料</summary><p>统计本轮样本中的可选资料提示，可能重叠。询盘页可省略价格和库存。</p>';
		foreach ( $stats as $label => $count ) { echo '<p>' . esc_html( $label . '　' . $count . ' 页' ) . '</p>'; }
		echo '<a href="' . esc_url( admin_url( 'admin.php?page=local-search-seo-settings#llq-profile' ) ) . '">检查类型和商品字段映射</a>　<a href="' . esc_url( coverage_url( array( 'scope' => 'facts' ) ) ) . '">逐页核对</a></details>';
	}
	if ( 'sharing' !== query_value( 'scope' ) || output_seo_provider() ) { return; }
	$items = array();
	foreach ( array_slice( $selection, ( $page - 1 ) * 20, 20 ) as $offset ) {
		$row = $rows[$offset] ?? array();
		if ( empty( $row['review']['sharing'] ) || count( $row['chain'] ?? array() ) !== 1 ) { continue; }
		if ( ! preg_match( '/^content:(\d+)$/D', $row['object'] ?? '', $match ) && empty( $row['home'] ) ) { continue; }
		$id = absint( $match[1] ?? 0 );
		if ( $id && ! bulk_eligible( $id ) ) { continue; }
		$items[$id] = $row['url'];
	}
	if ( ! $items ) { return; }
	echo '<details class="llq-question" open><summary>按组复检本页的分享候选</summary><p>每组最多 3 页，复检后再预览和确认。保留已有标签，不自动更改分工。</p>';
	foreach ( array_chunk( $items, 3, true ) as $i => $group ) {
		echo '<div class="llq-action-line"><span>' . esc_html( implode( '、', array_map( 'wp_make_link_relative', $group ) ) ) . '</span>';
		render_public_recheck( array( 'ids' => implode( ',', array_keys( $group ) ) ), '复检第 ' . ( $i + 1 ) . ' 组' );
		echo '</div>';
	}
	echo '</details>';
}

function save_coverage_summary( array $state, array $ids ): void {
	if ( empty( $state['run'] ) || ! $state['cursor'] || $state['cursor'] !== count( $state['queue'] ) ) { return; }
	$counts = array_map( 'count', array_intersect_key( $ids, array_flip( array( 'action','review','optional','retry','uncertain','all','sharing','crawl','facts','same','changed' ) ) ) );
	if ( count( $state['queue'] ) !== $counts['all'] ) { return; }
	$key = 'llq_inspection_digest_' . get_current_user_id();
	$record = array( 'run' => $state['run'], 'counts' => $counts );
	if ( $record !== get_transient( $key ) ) { set_transient( $key, $record, max( 1, $state['expires'] - time() ) ); }
}

// Use only the current administrator's completed window, never a previous scan's totals.
function overview_coverage(): array {
	$state = coverage_state();
	if ( ! $state || ! is_array( $state['queue'] ) ) { return array( 'label' => coverage_empty_label() ); }
	$total = count( $state['queue'] );
	if ( ! $total ) { return array( 'label' => '本段暂无网址' ); }
	if ( $state['cursor'] !== $total ) {
		return array( 'label' => sprintf( '已采样 %d / %d 项', $state['cursor'], $total ) );
	}
	$digest = get_transient( 'llq_inspection_digest_' . get_current_user_id() );
	$c = $digest['counts'] ?? array();
	if ( ( $digest['run'] ?? '' ) !== $state['run'] || ( $c['all'] ?? 0 ) !== $total ) {
		return array( 'label' => '打开报告核对' );
	}
	foreach ( array( 'action', 'retry', 'review', 'uncertain' ) as $key ) {
		if ( ! isset( $c[$key] ) || ! is_int( $c[$key] ) || $c[$key] < 0 || $c[$key] > $total ) {
			return array( 'label' => '打开报告核对' );
		}
	}
	return array( 'label' => sprintf( '第 %d 段 · %d 项', 1 + (int) ( $state['window'] ?? 0 ), $total ), 'counts' => $c );
}

function render_next_actions( array $coverage ): void {
	$c = $coverage['counts'] ?? array();
	if ( ! array_filter( array_intersect_key( $c, array_flip( array( 'same', 'changed', 'crawl', 'facts', 'sharing' ) ) ) ) ) { return; }
	echo '<section class="llq-panel llq-next-actions"><h2>' . wp_kses( ui_icon( 'focus' ), ui_icon_elements() ) . '公开网址专项核对</h2>';
	if ( ! empty( $c['same'] ) || ! empty( $c['changed'] ) ) {
		echo '<p>' . esc_html( sprintf( '较上次一致 %d 页，变化 %d 页。不能据此确认回源。', $c['same'] ?? 0, $c['changed'] ?? 0 ) ) . '</p>';
	}
	foreach ( array( 'crawl'=>'检查抓取线索','facts'=>'核对结构化资料','sharing'=>'检查分享资料' ) as $scope => $label ) {
		if ( empty( $c[$scope] ) ) { continue; }
		echo '<a class="llq-action-line" href="' . esc_url( coverage_url( array( 'scope' => $scope ) ) ) . '"><span>' . esc_html( $label ) . '</span><b>' . (int) $c[$scope] . ' →</b></a>';
	}
	echo '<p><a href="' . esc_url( coverage_url() ) . '">查看全部公开样本</a></p>';
	echo '</section>';
}
