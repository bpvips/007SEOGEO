<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/overview-visuals.php';

// Count exactly the H1 rows accepted by the audit filter, including older unresolved evidence.
function overview_heading_summary( array $report, array $samples, array $state ): array {
	$counts = array( 'current' => 0, 'history' => 0 );
	foreach ( audit_screen_rows( $report, $samples, $state ) as $row ) {
		if ( audit_row_matches( $row, array( 'audit_issue' => 'public_h1' ) ) ) {
			++$counts[ empty( $row['public_issue_stale'] ) ? 'current' : 'history' ];
		}
	}
	return $counts;
}

function render_overview(): void {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	if ( in_array( query_value( 'setup' ), array( 'start', 'review', 'unchanged' ), true ) ) {
		render_quick_setup();
		return;
	}
	$state = audit_state();
	$ready = $state['snapshot'] && ! $state['run'] && ! $state['stale'] && ! $state['pending'];
	$segments = $ready ? audit_segment_count( $state ) : 0;
	$items = output_recent_report();
	$coverage = overview_coverage();
	$pending_h1 = array_filter( audit_pending_public(), static function ( $entry ) {
		return in_array( 'public_h1', (array) ( $entry[2] ?? array() ), true );
	} );
	$heading_samples = array_filter( public_audit_samples( $items ), static function ( $item ) use ( $pending_h1 ) {
		// Include invalidated samples too. The audit uses their change marker to age earlier findings.
		return isset( $pending_h1[$item['id'] ?? -1] ) || in_array( 'public_h1', public_audit_flags( $item ), true );
	} );
	$headings = array();
	// A page with a public H1 issue can have a clean local report. Keep the usual segment memory guard.
	$issues = $ready && ! $segments ? audit_results( false, false, true, array_keys( $pending_h1 ) ) : null;
	if ( is_array( $issues ) ) {
		if ( $pending_h1 || $heading_samples ) {
			$selected = array_intersect_key( $issues, $pending_h1 + array_flip( array_column( $heading_samples, 'id' ) ) );
			$headings = overview_heading_summary( $selected, $heading_samples, $state );
			unset( $selected );
		}
		$outline_rows = array_filter( $issues, static function ( $row ) { return ! empty( $row['issues'] ); } );
		$issues = array_filter( $issues, static function ( $row ) { return (bool) audit_task_codes( $row['issues'] ); } );
		uasort( $issues, static function ( $a, $b ) {
			return audit_task_rank( $a['issues'] ) <=> audit_task_rank( $b['issues'] );
		} );
	}
	$first = ! $state['snapshot'] && ! $state['run'];
	$public_alerts = array_filter( $items, static function ( $item ) {
		return in_array( inspection_summary_state( $item, inspection_comparison( $item ) ), array( '优先处理', '待处理' ), true );
	} );
	?>
	<div class="wrap llq-workspace llq-home">
		<?php render_brand_bar( 'overview' ); ?>
		<?php render_overview_banner( $state, $issues, $items, $ready, $segments, $first, $coverage ); ?>
		<div class="llq-overview-grid">
			<div>
				<?php render_output_guidance( (array) get_option( 'llq_output_settings' ), true ); ?>
				<?php if ( function_exists( __NAMESPACE__ . '\render_monitor_notice' ) ) { render_monitor_notice(); } ?>
				<?php $moved = count( path_changes() ); if ( $moved ) : ?>
					<div class="llq-review-changes llq-path-notice"><?php echo wp_kses( ui_icon( 'paths' ), ui_icon_elements() ); ?><strong><?php echo esc_html( sprintf( '%d 条网址变更', $moved ) ); ?></strong>
						<a href="<?php echo esc_url( maintenance_url( 'paths' ) . '#llq-moved' ); ?>">核对旧网址<?php echo wp_kses( ui_icon( 'chevron' ), ui_icon_elements() ); ?></a>
					</div>
				<?php endif; ?>
				<?php if ( array_sum( $headings ) || ( ! $headings && ( $pending_h1 || $heading_samples ) ) ) : ?>
					<div class="llq-review-changes llq-outline-review">
						<?php if ( $headings ) : ?>
							<strong><?php echo esc_html( sprintf( '%d 条主标题线索', array_sum( $headings ) ) ); ?></strong>
							<span><?php echo esc_html( sprintf( '本次待核对 %d · 历史待复检 %d', $headings['current'], $headings['history'] ) ); ?></span>
						<?php else : ?>
							<strong><?php echo $segments ? '请分段核对主标题记录' : '请在网站检查中核对主标题记录'; ?></strong>
						<?php endif; ?>
						<a href="<?php echo esc_url( audit_screen_url( array( 'audit_issue' => 'public_h1' ) ) ); ?>">查看 H1</a>
					</div>
				<?php endif; ?>
				<?php if ( $public_alerts ) : ?>
					<div class="notice notice-warning inline"><p>公开复检发现问题。
						<a href="<?php echo esc_url( inspection_url() . '#llq-sample-' . rawurlencode( (string) array_key_first( $public_alerts ) ) ); ?>">查看证据</a>
					</p></div>
				<?php endif; ?>
				<?php if ( $ready && ! $segments && is_array( $issues ) && get_option( 'blog_public' ) ) : ?>
					<section class="llq-panel llq-start" id="llq-overview-tasks">
						<?php render_overview_tasks( $state, $issues, $coverage ); render_outline_counts( $outline_rows, array() ); ?>
					</section>
				<?php endif; ?>
				<?php if ( $first ) { render_start_guide( $items, true ); } ?>
				<?php if ( $items || get_transient( 'llq_inspection_last_' . get_current_user_id() ) ) { render_sample_overview( $items ); } ?>
				<?php if ( ! $first ) { render_next_actions( $coverage ); } ?>
			</div>
			<aside class="llq-home-side">
				<section class="llq-discovery">
					<div>
						<h2><?php esc_html_e( '首页搜索可见性', 'local-search-seo' ); ?></h2>
						<a href="#llq-overview-visibility" data-llq-visibility-summary><?php echo get_option( 'blog_public' ) ? '检查首页' : '已建议不收录'; ?></a>
					</div>
					<span aria-hidden="true" class="llq-radar">
						<i></i><i></i><i></i><i></i>
					</span>
				</section>
				<nav class="llq-shortcuts" aria-label="常用操作">
					<h2><?php esc_html_e( '常用操作', 'local-search-seo' ); ?></h2>
					<?php
					$links = array(
						array( 'home', '首页标题与描述', admin_url( 'admin.php?page=local-search-seo-settings#llq-home-search' ) ),
						array( 'inspect', '公开页面复检', inspection_url() ),
						array( 'globe', '批量检查公开网址', coverage_url() ),
						array( 'audit', '任务与趋势', audit_screen_url( array( 'tracking' => 1 ) ) ),
						array( 'image', '图片检查', coverage_url( array( 'scope' => 'missing_alt' ) ) ),
						array( 'paths', '内链与死链', site_links_url() ),
						array( 'focus', '推荐入口', audit_screen_url( array( 'show' => 'links' ) ) . '#llq-public-entries' ),
					);
					if ( current_user_can( 'edit_posts' ) ) { $links[] = array( 'geo', 'GEO 内容核对', geo_url() ); }
					foreach ( $links as list( $icon, $title, $url ) ) :
						?>
						<a href="<?php echo esc_url( $url ); ?>"><span class="llq-action-glyph"><?php echo wp_kses( ui_icon( $icon ), ui_icon_elements() ); ?></span><?php echo esc_html( $title ) . wp_kses( ui_icon( 'chevron' ), ui_icon_elements() ); ?></a>
					<?php endforeach; ?>
				</nav>
				<?php if ( ! $first ) { render_start_guide( $items, false ); } ?>
			</aside>
		</div>
		<details class="llq-panel llq-visibility-details" id="llq-overview-visibility"><summary><?php esc_html_e( '查看首页访问检查详情', 'local-search-seo' ); ?></summary>
			<?php render_visibility(); ?>
		</details>
	</div>
	<?php
}

function render_overview_tasks( array $state, array $issues, array $coverage ): void {
	$priority = array_filter( $issues, static function ( $row ) { return in_array( 'conflict', $row['issues'], true ); } );
	$tasks = array_slice( $priority + $issues, 0, 3, true );
	$labels = audit_list_labels();
	$actions = array( 'action' => '处理公开输出冲突', 'retry' => '重新读取失败的网址', 'review' => '查看公开页面优化建议', 'uncertain' => '确认公开样本时效' );
	$next = array_key_first( array_intersect_key( $actions, array_filter( $coverage['counts'] ?? array() ) ) );
	?>
	<div class="llq-panel-heading">
		<h2><?php echo wp_kses( ui_icon( 'flag' ), ui_icon_elements() ); ?>优先核对</h2>
		<a class="llq-icon-link" href="<?php echo esc_url( $tasks ? audit_screen_url() : coverage_url() ); ?>"><?php echo $tasks ? '查看站内报告' : '查看公开报告'; ?><?php echo wp_kses( ui_icon( 'arrow' ), ui_icon_elements() ); ?></a>
	</div>
	<?php if ( $tasks ) : ?>
		<ul class="llq-task-list">
		<?php foreach ( $tasks as $row ) :
			$code = audit_task_codes( $row['issues'] )[0];
			$glyph = array( 'conflict' => 'alert', 'image_alt' => 'image', 'duplicate' => 'bulk', 'shared_desc' => 'bulk', 'no_incoming' => 'paths' )[$code] ?? 'file';
			?>
			<li><a href="<?php echo esc_url( audit_screen_url( array( 'audit_item' => $row['id'] ) ) ); ?>">
				<span class="llq-action-glyph"><?php echo wp_kses( ui_icon( $glyph ), ui_icon_elements() ); ?></span>
				<span class="llq-task-copy"><strong><?php echo esc_html( audit_row_title( $row ) ); ?></strong>
					<span class="llq-task-reason"><?php echo esc_html( $labels[ $code ] ); ?></span>
				</span>
				<?php echo wp_kses( ui_icon( 'chevron' ), ui_icon_elements() ); ?>
			</a></li>
		<?php endforeach; ?>
		</ul>
	<?php elseif ( empty( $coverage['counts'] ) ) : ?>
		<div class="llq-clear-state"><strong>站内暂无优先项</strong>
			<a href="<?php echo esc_url( coverage_url() ); ?>">核对公开网址 →</a>
		</div>
	<?php elseif ( $next ) : ?>
		<div class="llq-clear-state">
			<a href="<?php echo esc_url( coverage_url( array( 'scope' => $next ) ) ); ?>"><?php echo esc_html( $actions[$next] ); ?> →</a>
		</div>
	<?php else : ?>
		<div class="llq-clear-state"><span class="llq-action-glyph"><?php echo wp_kses( ui_icon( 'check' ), ui_icon_elements() ); ?></span>
			<strong>本次检查暂无站内待办</strong>
			<?php render_public_recheck( array( 'ids' => '0' ), '复检首页' ); ?>
		</div>
	<?php endif; ?>
	<?php
}

/** Summarize observations from the same sample without turning unknowns into passes. */
function overview_sample_outcomes( array $item, string $profile_signature ): array {
	if ( ! empty( $item['needs_recheck'] ) ) {
		$pending = array( '待复检', array( '本批页面或设置已变更。' ) );
		return array( $pending, $pending );
	}
	if ( '已验证' !== $item['status'] ) {
		if ( ! empty( $item['observed_html'] ) ) {
			$flags = public_audit_flags( $item );
			$seo = $flags ? array( '待核对', array( public_audit_note( $item, $flags ) ) ) : array( '已读取 · 时效未验证', array() );
			return array( $seo, array( '仅供核对', array() ) );
		}
		$note = is_string( $item['note'] ?? null ) ? $item['note'] : '本次无可用的公开响应。';
		return array( array( public_read_label( public_read_state( $item ) ), array( $note ) ), array( '未验证', array() ) );
	}
	$comparison = inspection_comparison( $item );
	$state = inspection_summary_state( $item, $comparison );
	$notes = array_values( inspection_report_strings( $item['errors'] ?? null ) );
	foreach ( $comparison as $row ) {
		if ( in_array( $row['state'], array( '待处理', '待核对' ), true ) && $row['note'] ) { $notes[] = $row['note']; }
	}
	foreach ( $item['content_checks'] ?? array() as $check ) {
		if ( in_array( $check['status'], array( '待处理', '待核对' ), true ) ) { $notes[] = $check['label'] . ' · ' . $check['detail']; }
	}
	$seo = array( $state, array_slice( array_values( array_unique( $notes ) ), 0, 3 ) );
	if ( ! inspection_report_has_content( $item ) ) {
		$kind = $item['context']['kind'] ?? 'unknown';
		$not_applicable = in_array( $kind, array( 'category', 'tag', 'taxonomy', 'post_type_archive', 'search' ), true );
		return array( $seo, array( $not_applicable ? '单页规则不适用' : '未确认页面类型', array() ) );
	}
	if ( isset( $item['geo_profile_signature'] ) && $item['geo_profile_signature'] !== $profile_signature ) {
		return array( $seo, array( '待复检', array( '网站资料已更新。' ) ) );
	}
	$observations = inspection_report_strings( $item['geo'] ?? null );
	$findings = array();
	foreach ( (array) ( $item['geo_findings'] ?? array() ) as $row ) {
		if ( is_array( $row ) && in_array( $row['status'] ?? null, array( '待处理', '待核对' ), true ) && is_string( $row['label'] ?? null ) ) {
			$findings[ $row['status'] ][] = $row['label'];
		}
	}
	if ( ! empty( $findings['待处理'] ) ) {
		$geo = array( '待处理', array_slice( $findings['待处理'], 0, 3 ) );
	} elseif ( ! empty( $findings['待核对'] ) || preg_grep( '/^WARNING/u', $observations ) ) {
		$geo = array( '待核对', array_slice( $findings['待核对'] ?? array_values( preg_grep( '/^WARNING/u', $observations ) ), 0, 3 ) );
	} elseif ( ! preg_grep( '/^PASS/u', $observations ) ) {
		$geo = array( '未验证', array_slice( array_values( $observations ), 0, 1 ) );
	} else {
		$geo = array( '已提取正文', array_slice( array_values( preg_grep( '/^UNKNOWN/u', $observations ) ), 0, 1 ) );
	}
	return array( $seo, $geo );
}

/**
 * Keep the full observation, including older reports that store only display text.
 * The short caption never participates in a check or changes a status.
 */
function render_sample_reason( string $note ): void {
	if ( mb_strlen( $note ) <= 24 ) {
		echo '<div class="description">' . esc_html( $note ) . '</div>';
		return;
	}
	$summary = explode( ' · ', $note, 2 )[0];
	if ( '公开图片' === $summary && preg_match( '/^公开图片 · \d+ 张，缺少 Alt 属性 ([1-9]\d*) 张/u', $note, $matches ) ) {
		$summary = sprintf( '%d 张图片缺少 Alt', (int) $matches[1] );
	} elseif ( $note === $summary || mb_strlen( $summary ) > 20 ) {
		$summary = wp_html_excerpt( $note, 18, '…' );
	}
	echo '<details class="llq-sample-note"><summary>' . esc_html( $summary ) . '</summary><p>' . esc_html( $note ) . '</p></details>';
}

function render_sample_overview( array $items ): void {
	echo '<section class="llq-panel" aria-labelledby="llq-overview-samples"><div class="llq-panel-heading"><h2 id="llq-overview-samples">' . wp_kses( ui_icon( 'inspect' ), ui_icon_elements() ) . '最近公开复检</h2>';
	if ( $items ) {
		$signature = geo_profile_signature( geo_brand_profile( (array) get_option( 'llq_output_settings' ) ) );
		echo '<a class="llq-icon-link" href="' . esc_url( inspection_url() ) . '">全部结果' . wp_kses( ui_icon( 'arrow' ), ui_icon_elements() ) . '</a>';
	}
	echo '</div>';
	if ( ! $items ) {
		$last = (int) get_transient( 'llq_inspection_last_' . get_current_user_id() );
		$message = $last && time() - $last >= HOUR_IN_SECONDS ? '上次报告已过期。' : '暂无可用的公开样本。';
		echo '<div class="llq-actions">' . esc_html( $message );
		render_public_recheck( array( 'ids' => '0' ), '复检首页' );
		echo '</div></section>';
		return;
	}
	echo '<div class="llq-audit-table llq-recent"><table class="widefat"><thead><tr><th scope="col">页面</th><th scope="col">SEO</th><th scope="col">GEO</th><th scope="col">证据</th></tr></thead><tbody>';
	foreach ( $items as $index => $item ) {
		list( $seo, $geo ) = overview_sample_outcomes( $item, $signature );
		$has_content = inspection_report_has_content( $item );
		$id = $has_content ? $item['id'] : 0;
		$chain = inspection_report_strings( $item['chain'] ?? null );
		$url = $chain ? end( $chain ) : ( $item['requested_url'] ?? ( $has_content ? ( $id ? get_permalink( $id ) : home_url( '/' ) ) : '' ) );
		$name = $id ? get_the_title( $id ) : '';
		$label = $name ?: ( $item['context']['label'] ?? ( $has_content ? '首页' : '页面对象待确认' ) );
		echo '<tr><th scope="row">';
		if ( is_string( $url ) && '' !== esc_url( $url ) ) {
			echo '<a href="' . esc_url( $url ) . '" title="' . esc_attr( $url ) . '">' . esc_html( $label ) . wp_kses( ui_icon( 'arrow-up' ), ui_icon_elements() ) . '</a>';
		} else {
			echo esc_html( $label );
		}
		echo '<time datetime="' . esc_attr( wp_date( DATE_W3C, $item['time'] ) ) . '" title="' . esc_attr( wp_date( 'Y-m-d H:i:s T', $item['time'] ) ) . '">' . esc_html( wp_date( 'm-d H:i', $item['time'] ) ) . '</time>';
		render_public_repeat( $item );
		echo '</th>';
		foreach ( array( 'SEO' => $seo, 'GEO' => $geo ) as $area => list( $status, $notes ) ) {
			echo '<td data-label="' . esc_attr( $area ) . '">' . wp_kses_post( workspace_status( $status ) );
			if ( $notes && ! in_array( $status, array( '已提取正文', '可对照项一致', '通过' ), true ) ) {
				render_sample_reason( $notes[0] );
			}
			echo '</td>';
		}
		$action = ! empty( $item['needs_recheck'] ) ? '去复检' : '查看证据';
		echo '<td><a href="' . esc_url( inspection_url() . '#llq-sample-' . rawurlencode( (string) $index ) ) . '" aria-label="' . esc_attr( $action . ' · ' . $label ) . '">' . esc_html( $action ) . '</a></td></tr>';
	}
	echo '</tbody></table></div></section>';
}

function render_visibility(): void {
	$server = wp_sitemaps_get_server();
	$tests = array(
		'public' => 'WordPress 搜索可见性', 'home' => '首页访问与索引指令',
		'google' => '谷歌首页抓取规则', 'baidu' => '百度首页抓取规则',
		'bing' => 'Bing 首页抓取规则', 'yahoo' => 'Yahoo Slurp 抓取规则',
		'openai' => 'ChatGPT 搜索抓取规则（OAI-SearchBot）',
	);
	?>
	<section class="llq-visibility" aria-labelledby="llq-visibility-title" data-home="<?php echo esc_url( home_url( '/' ) ); ?>" data-public="<?php echo get_option( 'blog_public' ) ? '1' : '0'; ?>"
		data-robots="<?php echo esc_url( \WP_Http::make_absolute_url( '/robots.txt', home_url( '/' ) ) ); ?>"
		data-map="<?php echo $server->sitemaps_enabled() ? esc_url( $server->index->get_index_url() ) : ''; ?>">
		<div class="llq-panel-heading llq-heading"><h2 id="llq-visibility-title">首页抓取与索引</h2><strong data-overall role="status"><?php echo get_option( 'blog_public' ) ? '检查首页' : '已建议不收录'; ?></strong></div>
		<p>依据匿名访问的首页和 robots.txt 判断。允许抓取不代表已收录或被引用。</p>
		<div class="llq-audit-table"><table class="widefat striped"><thead><tr><th scope="col">检查项</th><th scope="col">检测依据</th><th scope="col" class="llq-result">结果</th></tr></thead><tbody>
		<?php foreach ( $tests as $key => $label ) : ?>
			<tr data-check="<?php echo esc_attr( $key ); ?>"><th scope="row"><?php echo esc_html( $label ); ?></th><td data-detail>等待检测</td><td class="llq-result" data-outcome>—</td></tr>
		<?php endforeach; ?>
		</tbody></table></div>
		<p class="llq-quicklinks"><button class="button" data-retest type="button" hidden>重新测试</button> <a href="<?php echo esc_url( admin_url( 'options-reading.php' ) ); ?>">阅读设置</a> <a href="<?php echo esc_url( admin_url( 'admin.php?page=local-search-seo-settings#llq-sitemap-status' ) ); ?>">查看站点地图</a></p>
		<noscript><p>请启用 JavaScript 后检测首页。</p></noscript>
	</section>
	<?php
}
