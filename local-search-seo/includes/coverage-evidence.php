<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/** Keep factual observations available without turning every valid timestamp into a task. */
function coverage_quality_record( array &$row, array $checks ): void {
	$row['quality_version'] = 2;
	foreach ( $checks as $check ) {
		$key = $check['rule'] ?? '';
		if ( 0 !== strpos( $key, 'quality_' ) ) { continue; }
		$message = $check['label'] . ' · ' . $check['detail'];
		$action = in_array( $check['status'], array( '待核对', '待处理' ), true );
		if ( ! $action && in_array( $key, array( 'quality_dates', 'quality_pager' ), true ) ) {
			$row['observations'][] = $message;
			continue;
		}
		$row['quality'][] = $message;
		if ( $action ) { $row['quality_review'] = true; }
	}
}

/** Older transient rows have no per-finding severity. Never suppress a row that required review. */
function coverage_legacy_evidence( array &$row ): void {
	if ( ! empty( $row['quality_version'] ) || empty( $row['quality'] ) || ! empty( $row['quality_review'] ) ) { return; }
	foreach ( $row['quality'] as $index => $detail ) {
		if ( is_string( $detail ) && 0 === strpos( $detail, '日期来源 · ' ) ) {
			$row['observations'][] = $detail;
			unset( $row['quality'][$index] );
		}
	}
}

/** Zero published direct assignments can still leave useful child categories or custom template content. */
function empty_archive_note( array $context ): string {
	if ( empty( $context['taxonomy'] ) || empty( $context['object_id'] ) || ( $context['paged'] ?? 1 ) > 1 ) { return ''; }
	$term = get_term( (int) $context['object_id'], $context['taxonomy'] );
	if ( ! ( $term instanceof \WP_Term ) || ! isset( $term->count ) || 0 !== (int) $term->count ) { return ''; }
	return '该分类或标签没有直接关联的已发布内容。子分类或模板仍可能提供内容，请检查访客能看到什么，再决定是否保留入口。';
}

function archive_outline_check( \DOMXPath $xpath ): ?array {
	$root = $xpath->query( '//body//main[not(@hidden)] | //body//*[@role="main" and not(@hidden)]' )->item( 0 );
	if ( ! $root ) { $root = $xpath->query( '//body' )->item( 0 ); }
	if ( ! $root ) { return null; }
	$check = public_outline_check( $xpath, $root );
	if ( ! $check ) { return null; }
	$check['rule'] = 'archive_headings';
	$check['label'] = '归档模板标题层级';
	$check['detail'] = '请先核对目录模板和列表卡片。' . $check['detail'];
	return $check;
}

/** Group repeated template evidence, while preserving the per-page example and destination. */
function coverage_archive_groups( array &$rows, array $finals ): array {
	$sets = array();
	foreach ( $finals as $id ) {
		$row = $rows[$id];
		if ( ! empty( $row['noindex'] ) || empty( $row['object'] ) ) { continue; }
		$tax = $row['review']['taxonomy'] ?? '';
		if ( $tax && ! empty( $row['review']['term_heading'] ) ) {
			$key = $tax . ':' . seo_title_key( $row['review']['term_heading'] );
			$sets['shared:' . $key][$row['object']] = $id;
		}
		if ( ! empty( $row['review']['archive_gap'] ) ) {
			$sets['gap:' . ( $tax ? 'term:' . $tax : $row['object'] )][$row['object']] = $id;
		}
	}
	$groups = array();
	foreach ( $sets as $key => $members ) {
		if ( count( $members ) < 2 ) { continue; }
		$shared = 0 === strpos( $key, 'shared:' );
		$first = $rows[reset( $members )];
		$label = $shared ? '共用 H1「' . $first['review']['term_heading'] . '」' : '存在标题层级跳级';
		$groups[] = array( 'label' => $label, 'members' => array_values( $members ) );
		foreach ( $members as $id ) {
			$note = '同类归档中有 ' . count( $members ) . ' 页' . $label . '。请先核对共用模板。';
			if ( $shared ) { $note .= '建议让主标题显示具体分类名。'; }
			$rows[$id]['review']['heading'] = $note . ( $rows[$id]['review']['heading'] ?? '' );
			$rows[$id]['review']['heading_label'] = '归档模板待核对';
		}
	}
	return $groups;
}

function render_archive_groups( array $groups, array $rows ): void {
	if ( ! $groups ) { return; }
	echo '<details class="llq-coverage-help"><summary>归档模板线索 · ' . count( $groups ) . ' 组</summary>';
	echo '<p>这些页面可能共用模板。先核对一页，再决定是否调整模板。每组最多显示 5 页。</p>';
	foreach ( array_slice( $groups, 0, 12 ) as $group ) {
		echo '<p><strong>' . esc_html( $group['label'] ) . ' · ' . count( $group['members'] ) . ' 页</strong></p>';
		foreach ( array_slice( $group['members'], 0, 5 ) as $id ) {
			$url = $rows[$id]['final'];
			echo '<a class="llq-coverage-url" href="' . esc_url( inspection_url( array( 'target' => $url ) ) ) . '">' . esc_html( $url ) . '</a>';
		}
	}
	echo '</details>';
}
