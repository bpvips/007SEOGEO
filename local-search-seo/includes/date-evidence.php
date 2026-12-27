<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/** A date without a time is a calendar day. Never invent a timezone for it. */
function evidence_date_state( string $raw ): string {
	if ( ! preg_match( '/^([1-9]\d{3})-(\d\d)-(\d\d)(?:T(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d(?:\.\d{1,9})?)?(?:Z|[+-](?:(?:0\d|1[0-3]):[0-5]\d|14:00)))?$/D', $raw, $matches )
		|| ! checkdate( (int) $matches[2], (int) $matches[3], (int) $matches[1] ) ) { return 'invalid'; }
	if ( 10 === strlen( $raw ) ) { return $raw > wp_date( 'Y-m-d', time() ) ? 'future' : 'valid'; }
	$stamp = strtotime( $raw );
	if ( false === $stamp ) { return 'invalid'; }
	return $stamp > time() + 300 ? 'future' : 'valid';
}

function sitemap_date_evidence( array $values, array &$entry, array &$dates, int $position, string $url ): void {
	if ( ! $values ) { ++$dates['missing']; return; }
	$value = $values[0];
	$state = count( $values ) > 1 ? 'multiple' : evidence_date_state( $value );
	if ( isset( $entry['lastmod'] ) && $value !== $entry['lastmod'] ) { $state = 'multiple'; }
	++$dates[$state];
	$entry['lastmod'] = $value;
	$labels = array( 'invalid' => '日期格式或时区无效', 'future' => '时间在未来', 'multiple' => '同项重复或同址日期不一致' );
	$entry['lastmod_note'] = 'lastmod ' . ( $value ?: '空值' );
	if ( 'valid' !== $state ) {
		$entry['lastmod_note'] .= ' · ' . $labels[$state];
		if ( count( $dates['examples'] ) < 5 ) {
			$dates['examples'][] = '第 ' . $position . ' 项 · ' . $entry['lastmod_note'] . ' · ' . $url;
		}
	}
}

function render_sitemap_dates( array $dates ): void {
	if ( ! $dates ) { return; }
	$bad = $dates['invalid'] + $dates['future'] + $dates['multiple'];
	echo '<details><summary>' . esc_html( sprintf( 'lastmod · 有效 %d · 待核对 %d · 未提供 %d', $dates['valid'], $bad, $dates['missing'] ) ) . '</summary>';
	foreach ( $dates['examples'] as $message ) { echo '<p>' . esc_html( $message ) . '</p>'; }
	echo '<p>按 XML 条目核对。缺少可选时间不算错误，格式正确也不能证明内容更新过。索引时间指子地图更新时间。</p></details>';
}

/** Evidence from the article's own date annotations. Never interpret event dates as publication. */
function public_date_evidence( \DOMXPath $dom, array $fields ): array {
	$seen = array();
	foreach ( array_slice( $fields['schema'] ?? array(), 0, 12 ) as $script ) {
		foreach ( inspection_entities( $script['value'] ) as $entity ) {
			if ( ! array_intersect( inspection_schema_types( $entity ), array( 'Article', 'BlogPosting', 'NewsArticle', 'TechArticle', 'WebPage' ) ) ) { continue; }
			foreach ( array( 'datePublished', 'dateModified' ) as $key ) {
				if ( ! empty( $entity[$key] ) && is_string( $entity[$key] ) && ! isset( $seen[$key] ) ) { $seen[$key] = mb_substr( $entity[$key], 0, 64 ); }
			}
		}
	}
	if ( ! empty( $fields['dateUpdate'][0]['value'] ) ) { $seen['dateUpdate'] = mb_substr( $fields['dateUpdate'][0]['value'], 0, 64 ); }
	foreach ( $dom->query( '//body//time[@datetime and (@itemprop or @class) and not(ancestor-or-self::*[self::template or @hidden or @aria-hidden="true"])]' ) as $node ) {
		$attributes = $node->getAttribute( 'itemprop' ) . ' ' . $node->getAttribute( 'class' );
		$label = preg_match( '/\b(dateModified|updated)\b/i', $attributes ) ? '页面更新' :
			( preg_match( '/\b(datePublished|published)\b/i', $attributes ) ? '页面发布' : '' );
		if ( $label && ! isset( $seen[$label] ) && trim( $node->textContent ) ) { $seen[$label] = mb_substr( trim( $node->getAttribute( 'datetime' ) ), 0, 64 ); }
	}
	return $seen;
}

function date_evidence_checks( array $seen ): array {
	if ( ! $seen ) { return array(); }
	$notes = $days = array();
	$review = false;
	foreach ( $seen as $label => $value ) {
		$state = evidence_date_state( $value );
		$notes[] = $label . ' ' . $value . ( 'valid' === $state ? '' : ( 'future' === $state ? '（未来）' : '（日期或时区待核对）' ) );
		if ( 'valid' === $state ) {
			$days[$label] = 10 === strlen( $value ) ? $value : wp_date( 'Y-m-d', strtotime( $value ) );
		} else { $review = true; }
	}
	foreach ( array( '页面发布' => 'datePublished', '页面更新' => 'dateModified', 'dateUpdate' => 'dateModified' ) as $left => $right ) {
		if ( isset( $days[$left], $days[$right] ) && $days[$left] !== $days[$right] ) {
			$notes[] = $left . ' 与 ' . $right . ' 的站点日期不同，请核对是否指同一次变更';
			$review = true;
		}
	}
	return array( public_check( $review ? '待核对' : '提示', '日期来源', implode( '；', $notes ) ) + array( 'rule' => 'quality_dates' ) );
}

/** Compare known dates only on an exact URL hit, never infer the index state. */
function review_map_dates( array &$item, array $inventory ): void {
	if ( empty( $item['observed_html'] ) || empty( $item['chain'] ) ) { return; }
	$url = end( $item['chain'] );
	$observed = $item['date_evidence'] ?? array();
	$value = $observed['dateModified'] ?? $observed['页面更新'] ?? $observed['datePublished'] ?? '';
	if ( 'valid' !== evidence_date_state( $value ) ) { return; }
	$day = 10 === strlen( $value ) ? $value : wp_date( 'Y-m-d', strtotime( $value ) );
	foreach ( $inventory as $map ) {
		if ( 'urlset' !== $map['kind'] ) { continue; }
		$last = $map['locations'][$url]['lastmod'] ?? '';
		if ( 'valid' !== evidence_date_state( $last ) ) { continue; }
		$last_day = 10 === strlen( $last ) ? $last : wp_date( 'Y-m-d', strtotime( $last ) );
		if ( $last_day < $day ) {
			$item['content_checks'][] = public_check( '待核对', '地图时间滞后', '本页 lastmod 为 ' . $last . '，早于页面时间 ' . $value . '。请核对同一内容和缓存。' );
			break;
		}
	}
}
