<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

function topic_intents(): array {
	return array( 'learn' => '了解与学习', 'compare' => '比较与选择', 'act' => '购买或咨询', 'find' => '寻找品牌或地点' );
}

/** Retain literal phrases, including multiword terms and model numbers. */
function topic_related( string $value, string $focus = '' ): array {
	$seen = array( seo_title_key( $focus ) => true );
	$out = array();
	foreach ( preg_split( '/[,，、;\r\n；]+/u', $value ) ?: array() as $word ) {
		$word = seo_plain_text( $word );
		$key = seo_title_key( $word );
		if ( '' === $key || isset( $seen[$key] ) || mb_strlen( $word ) > 80 ) { continue; }
		$seen[$key] = true;
		$out[] = $word;
		if ( 5 === count( $out ) ) { break; }
	}
	return $out;
}

function topic_inputs( int $id ): void {
	?>
	<?php render_focus_choices( $id ); ?>
	<label for="local-seo-related">相关目标词（选填）</label>
	<input class="widefat" type="text" id="local-seo-related" name="local_search_seo[related]" maxlength="420" placeholder="用逗号分隔，最多 5 个，每个不超过 80 字" value="<?php echo esc_attr( meta_value( $id, 'related' ) ); ?>">
	<label for="local-seo-intent">读者想做什么？</label>
	<select class="widefat" id="local-seo-intent" name="local_search_seo[intent]">
		<option value="">只检查内容，不指定意图</option>
		<?php foreach ( topic_intents() as $key => $label ) : ?>
			<option value="<?php echo esc_attr( $key ); ?>" <?php selected( meta_value( $id, 'intent' ), $key ); ?>><?php echo esc_html( $label ); ?></option>
		<?php endforeach; ?>
	</select>
	<?php
}

function topic_analysis( array $fields, array $parts, string $slug ): array {
	$terms = array_merge( array( $fields['focus'] ), topic_related( $fields['related'], $fields['focus'] ) );
	$parts['网址'] = str_replace( array( '-', '_' ), ' ', rawurldecode( $slug ) );
	$indexed = array_map( __NAMESPACE__ . '\seo_title_key', $parts );
	$rows = array();
	foreach ( $terms as $term ) {
		$needle = seo_title_key( $term );
		if ( '' === $needle ) { continue; }
		$hits = array();
		foreach ( $indexed as $label => $text ) {
			if ( false !== strpos( $text, $needle ) ) { $hits[] = $label; }
		}
		$rows[] = array( 'term' => $term, 'hits' => $hits );
	}
	$intent = $fields['intent'];
	$hints = array(
		'learn' => array( '/步骤|方法|原理|原因|示例|如何|how to|\bsteps?\b|example/iu', '在开头回答问题，再补充步骤或示例。' ),
		'compare' => array( '/比较|对比|区别|差异|优缺点|适合|比较表|选择|versus|\bvs\b|compar|difference/iu', '可列出比较条件、差异和各自的适用场景。' ),
		'act' => array( '/咨询|询价|报价|联系|购买|下单|预约|购物车|contact|quote|order|buy|book now/iu', '检查页面是否清楚说明购买、预约或联系步骤。' ),
		'find' => array( '/地址|导航|地图|电话|联系|营业|门店|官网|address|location|hours|contact/iu', '核对名称、服务地点和可用的联系入口。' ),
	);
	$note = '';
	if ( isset( $hints[$intent] ) ) {
		list( $pattern, $tip ) = $hints[$intent];
		$note = topic_intents()[$intent] . ' · ' . ( preg_match( $pattern, $parts['正文'] ) ? '已见相关表达，请核对是否真正回答需求。' : $tip );
	}
	return array( 'terms' => $rows, 'intent' => $note );
}

function topic_long_sentence( string $text ): bool {
	foreach ( preg_split( '/[。！？!?；;]+|[.](?=\s|$)/u', $text ) ?: array() as $sentence ) {
		if ( preg_match_all( '/\p{Han}/u', $sentence ) >= 65 || preg_match_all( '/\p{Latin}+(?:[’\'-]\p{Latin}+)*/u', $sentence ) >= 35 ) { return true; }
	}
	return false;
}

/** Requested admin report only. Group exact primary phrases, never infer search rankings. */
function render_topic_report(): void {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	$types = audit_content_types();
	$segment = min( 10000, absint( maintenance_input( $_GET, 'segment' ) ) );
	$ids = $types ? get_posts( array( 'post_type' => $types, 'fields' => 'ids', 'offset' => 2000 * $segment, 'numberposts' => 2001, 'post_status' => 'publish', 'has_password' => false, 'orderby' => 'ID', 'order' => 'ASC' ) ) : array();
	$groups = $aged = $names = array();
	$total = $with_topic = 0;
	$days = (int) maintenance_input( $_GET, 'days' );
	if ( ! in_array( $days, array( 90, 180, 365 ), true ) ) { $days = 365; }
	foreach ( array_chunk( array_slice( $ids, 0, 2000 ), 100 ) as $chunk ) {
		_prime_post_caches( $chunk, false, true );
		foreach ( $chunk as $id ) {
			if ( ! current_user_can( 'edit_post', $id ) || ! route_public_post( $id ) ) { continue; }
			++$total;
			$focus = meta_value( $id, 'focus' );
			$key = seo_title_key( $focus );
			if ( '' !== $key ) {
				++$with_topic;
				if ( get_option( 'blog_public' ) && ! has_local_noindex( $id ) && ! has_local_alternate_canonical( $id, (string) get_permalink( $id ) ) ) {
					$groups[$key][] = $id;
					$names[$key] = $focus;
				}
			}
			$dates = schema_dates( $id );
			$stamp = strtotime( $dates['dateModified'] ?? $dates['datePublished'] ?? '' );
			if ( $stamp && $stamp <= time() - $days * DAY_IN_SECONDS ) {
				$aged[$id] = array( $stamp, isset( $dates['dateModified'] ) ? '实质更新' : '发布' );
			}
		}
	}
	$groups = array_filter( $groups, static function ( $items ) { return count( $items ) > 1; } );
	uasort( $aged, static function ( $a, $b ) { return $a[0] <=> $b[0]; } );
	$mode = 'age' === maintenance_input( $_GET, 'topics' ) ? 'age' : 'overlap';
	$url = static function ( $mode, $days, $page = 1 ) use ( $segment ) { return audit_screen_url( array( 'segment' => $segment, 'topics' => $mode, 'days' => $days, 'pg' => $page ) ); };
	$rows = array();
	if ( 'age' === $mode ) {
		foreach ( $aged as $id => $entry ) { $rows[] = array( $id, wp_date( 'Y-m-d', $entry[0] ) . ' · ' . $entry[1] ); }
	} else {
		foreach ( $groups as $key => $members ) {
			foreach ( $members as $id ) { $rows[] = array( $id, $names[$key] . ' · 共 ' . count( $members ) . ' 页' ); }
		}
	}
	$pages = max( 1, (int) ceil( count( $rows ) / 20 ) );
	$page = min( $pages, max( 1, absint( maintenance_input( $_GET, 'pg' ) ) ) );
	echo '<div class="wrap llq-workspace llq-site-audit llq-coverage">';
	render_seo_navigation( 'audit' );
	render_workspace_header( 'seo', '网站检查 / 主题与更新' );
	echo '<a href="' . esc_url( audit_screen_url() ) . '">← 返回网站检查</a><section class="llq-panel">';
	echo '<p>已读 ' . (int) $total . ' 页，' . (int) $with_topic . ' 页设置了核心目标词。' . ( count( $ids ) > 2000 ? '每段最多 2,000 页。' : '' ) . '</p>';
	echo '<nav class="llq-coverage-filters">';
	if ( $segment || count( $ids ) > 2000 ) {
		echo '<span>第 ' . ( (int) $segment + 1 ) . ' 段 · 仅比较当前段</span>';
		if ( $segment ) { echo '<a href="' . esc_url( add_query_arg( 'segment', $segment - 1, $url( $mode, $days ) ) ) . '">上一段</a>'; }
		if ( count( $ids ) > 2000 ) { echo '<a href="' . esc_url( add_query_arg( 'segment', $segment + 1, $url( $mode, $days ) ) ) . '">下一段</a>'; }
	}
	foreach ( array( 'overlap' => ( $with_topic ? '主题重叠 ' . count( $groups ) . ' 组' : '主题重叠 · 暂无样本' ), 'age' => '更新核对 ' . count( $aged ) . ' 页' ) as $tab => $caption ) {
		echo '<a ' . ( $tab === $mode ? 'aria-current="page"' : '' ) . ' href="' . esc_url( $url( $tab, $days ) ) . '">' . esc_html( $caption ) . '</a>';
	}
	echo '</nav>';
	if ( 'age' === $mode ) {
		echo '<p>按实质更新日期计算。缺少记录时仅以发布日期提醒，常青内容无需为了日期改稿。</p><nav class="llq-coverage-filters">';
		foreach ( array( 90, 180, 365 ) as $n ) { echo '<a ' . ( $n === $days ? 'aria-current="page"' : '' ) . ' href="' . esc_url( $url( $mode, $n ) ) . '">' . (int) $n . ' 天</a>'; }
		echo '</nav>';
	} else {
		if ( ! $with_topic ) { echo '<p><strong>暂无可比较的目标词。</strong> 先为重点页确认核心目标词，再回来核对。</p>'; }
		echo '<a class="button" href="' . esc_url( maintenance_url( 'bulk', array( 'mode' => 'suggest' ) ) ) . '">查看目标词推荐</a>';
		echo '<p>核心目标词相同的公开页面可能争夺同一主题。先比较读者需求，再决定是否区分内容或补充内链。未查询搜索排名。</p>';
	}
	if ( ! $rows ) { echo '<p>当前范围暂无需要核对的页面。</p>'; }
	foreach ( array_slice( $rows, ( $page - 1 ) * 20, 20 ) as list( $id, $reason ) ) {
		$intent = topic_intents()[meta_value( $id, 'intent' )] ?? '意图未指定';
		echo '<article class="llq-coverage-row"><div><strong>' . esc_html( get_the_title( $id ) ?: '#' . $id ) . '</strong><br>' . esc_html( $intent ) . '</div><div>' . esc_html( $reason ) . '</div><div>';
		echo '<a href="' . esc_url( get_edit_post_link( $id ) ) . '">编辑</a><a href="' . esc_url( audit_screen_url( array( 'audit_item' => $id ) ) . '#llq-link-advice' ) . '">补链建议</a></div></article>';
	}
	maintenance_nav( $url( $mode, $days ), 'pg', $page, $page < $pages );
	echo '</section></div>';
}
