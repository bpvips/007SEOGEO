<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

function render_overview(): void {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	if ( in_array( query_value( 'setup' ), array( 'start', 'review', 'unchanged' ), true ) ) {
		render_quick_setup();
		return;
	}
	$state = audit_state();
	$ready = $state['snapshot'] && ! $state['run'] && ! $state['stale'] && ! $state['pending'];
	$segments = $ready ? audit_segment_count( $state ) : 0;
	$issues = $ready && ! $segments ? audit_results() : null;
	if ( is_array( $issues ) ) {
		$outline_rows = $issues;
		$issues = array_filter( $issues, static function ( $row ) { return (bool) audit_task_codes( $row['issues'] ); } );
		uasort( $issues, static function ( $a, $b ) {
			return audit_task_rank( $a['issues'] ) <=> audit_task_rank( $b['issues'] );
		} );
	}
	$first = ! $state['snapshot'] && ! $state['run'];
	$items = output_recent_report();
	$heading_samples = array_filter( public_audit_samples( $items ), static function ( $item ) {
		return in_array( 'public_h1', public_audit_flags( $item ), true );
	} );
	$public_alerts = array_filter( $items, static function ( $item ) {
		return in_array( inspection_summary_state( $item, inspection_comparison( $item ) ), array( '优先处理', '待处理' ), true );
	} );
	?>
	<div class="wrap llq-workspace llq-home">
		<div class="llq-page-intro">
			<?php render_workspace_header( 'overview', __( '优化总览', 'local-search-seo' ) ); ?>
			<div class="llq-actions"><a class="button" href="<?php echo esc_url( quick_setup_url() ); ?>"><?php echo wp_kses( ui_icon( 'settings' ), ui_icon_elements() ); ?>快速配置</a>
			<a class="llq-icon-link" href="<?php echo esc_url( admin_url( 'admin.php?page=local-search-seo-settings' ) ); ?>"><?php esc_html_e( '系统设置', 'local-search-seo' ); ?></a></div>
		</div>
		<div class="llq-overview-grid">
			<div>
				<?php render_output_guidance( (array) get_option( 'llq_output_settings' ), true ); ?>
				<?php $moved = count( path_changes() ); if ( $moved ) : ?>
					<div class="llq-review-changes"><strong><?php echo esc_html( sprintf( '有 %d 条改址提醒', $moved ) ); ?></strong>
						<a href="<?php echo esc_url( maintenance_url( 'paths' ) . '#llq-moved' ); ?>">核对旧网址</a>
					</div>
				<?php endif; ?>
				<?php if ( $heading_samples ) : ?>
					<div class="llq-review-changes"><strong><?php echo esc_html( sprintf( '公开页面中有 %d 页的主标题需要核对', count( $heading_samples ) ) ); ?></strong>
						<a href="<?php echo esc_url( audit_screen_url( array( 'audit_issue' => 'public_h1' ) ) ); ?>">查看公开 H1 证据</a>
					</div>
				<?php endif; ?>
				<?php if ( $public_alerts ) : ?>
					<div class="notice notice-warning inline"><p>最近的公开复检发现问题。
						<a href="<?php echo esc_url( inspection_url() . '#llq-sample-' . rawurlencode( (string) array_key_first( $public_alerts ) ) ); ?>">查看公开页面证据</a>
					</p></div>
				<?php endif; ?>
				<section class="llq-panel llq-start">
					<?php if ( $first ) : ?>
						<div class="llq-welcome">
							<div>
								<h2><?php esc_html_e( '首次网站检查', 'local-search-seo' ); ?></h2>
								<p>检查首页和已发布内容，可暂停。不会修改网站。</p>
								<?php audit_scan_button( $state ); ?>
							</div>
							<?php ui_figure( 'report' ); ?>
						</div>
					<?php elseif ( $state['run'] ) : ?>
						<h2>继续上次的检查</h2>
						<p><?php echo esc_html( sprintf( '已处理 %s / %s 页，进度已保存。', number_format_i18n( $state['processed'] ), number_format_i18n( $state['total'] ) ) ); ?></p>
						<?php audit_scan_button( $state ); ?>
					<?php elseif ( $state['stale'] || $state['pending'] || is_wp_error( $issues ) ) : ?>
						<?php if ( $state['stale'] ) : ?>
							<h2>检查规则或设置有变化，请重新检查网站</h2>
							<p>现有报告不会自动重扫。重新检查后可查看历史文章的标题层级建议。</p>
							<?php audit_scan_button( $state ); ?>
						<?php else : ?>
							<h2><?php echo $state['pending'] ? '有页面刚刚修改过' : '暂时无法读取检查结果'; ?></h2>
							<p><?php echo $state['pending'] ? '打开报告后自动复查。' : '请重试。'; ?></p>
							<a class="button button-primary" href="<?php echo esc_url( audit_screen_url() ); ?>">查看网站检查</a>
						<?php endif; ?>
					<?php elseif ( ! get_option( 'blog_public' ) ) : ?>
						<h2>网站设置为建议搜索引擎不收录</h2>
						<p>准备公开时，请核对 WordPress 阅读设置。</p>
						<a class="button button-primary" href="<?php echo esc_url( admin_url( 'options-reading.php' ) ); ?>">查看阅读设置</a>
						<a class="button" href="<?php echo esc_url( audit_screen_url() ); ?>"><?php esc_html_e( '查看完整报告', 'local-search-seo' ); ?></a>
					<?php else : ?>
						<?php if ( $segments ) : ?>
							<h2>检查已完成</h2><p>报告分为 <?php echo (int) $segments; ?> 段，按段查看问题和标题结构建议。</p>
							<a class="button button-primary" href="<?php echo esc_url( audit_screen_url() ); ?>">查看网站检查</a>
						<?php else : ?>
							<?php render_overview_tasks( $state, $issues ); render_outline_counts( $outline_rows, array() ); ?>
						<?php endif; ?>
					<?php endif; ?>
				</section>
				<?php if ( ! $first ) { render_next_actions(); } ?>
				<?php if ( $items || get_transient( 'llq_inspection_last_' . get_current_user_id() ) ) { render_sample_overview( $items ); } ?>
			</div>
			<aside class="llq-home-side">
				<?php render_start_guide( $items, $first ); ?>
				<section class="llq-discovery">
					<div>
						<h2><?php esc_html_e( '首页搜索可见性', 'local-search-seo' ); ?></h2>
						<a href="#llq-overview-visibility" data-llq-visibility-summary><?php echo get_option( 'blog_public' ) ? '展开检查首页' : '站点建议不索引'; ?></a>
					</div>
					<?php ui_figure( 'globe' ); ?>
				</section>
				<nav class="llq-shortcuts" aria-label="常用操作">
					<h2><?php esc_html_e( '常用操作', 'local-search-seo' ); ?></h2>
					<?php
					$links = array(
						array( 'home', '首页标题与描述', admin_url( 'admin.php?page=local-search-seo-settings#llq-home-search' ) ),
						array( 'inspect', '复检公开页面', inspection_url() ),
						array( 'audit', '我的任务与趋势', audit_screen_url( array( 'tracking' => 1 ) ) ),
						array( 'image', '核对公开图片', coverage_url( array( 'scope' => 'missing_alt' ) ) ),
						array( 'paths', '内链与死链', site_links_url() ),
					);
					if ( current_user_can( 'edit_posts' ) ) { $links[] = array( 'geo', 'GEO 内容核对', geo_url() ); }
					foreach ( $links as list( $icon, $title, $url ) ) :
						?>
						<a href="<?php echo esc_url( $url ); ?>"><span class="llq-action-glyph"><?php echo wp_kses( ui_icon( $icon ), ui_icon_elements() ); ?></span><?php echo esc_html( $title ) . wp_kses( ui_icon( 'chevron' ), ui_icon_elements() ); ?></a>
					<?php endforeach; ?>
				</nav>
			</aside>
		</div>
		<details class="llq-panel llq-visibility-details" id="llq-overview-visibility"><summary><?php esc_html_e( '查看首页访问检查详情', 'local-search-seo' ); ?></summary>
			<?php render_visibility(); ?>
		</details>
	</div>
	<?php
}

function render_overview_tasks( array $state, array $issues ): void {
	$priority = array_filter( $issues, static function ( $row ) { return in_array( 'conflict', $row['issues'], true ); } );
	$tasks = array_slice( $priority + $issues, 0, 3, true );
	$labels = audit_rule_labels();
	?>
	<div class="llq-welcome llq-report-intro">
		<div>
			<div class="llq-report-time"><?php echo wp_kses( ui_icon( 'clock' ), ui_icon_elements() ); ?><?php echo esc_html( sprintf( '%s · 已检查 %s 页', wp_date( 'm-d H:i', $state['completed'] ), number_format_i18n( $state['processed'] ) ) ); ?></div>
			<h2><?php if ( $tasks ) : ?><strong><?php echo esc_html( number_format_i18n( count( $issues ) ) ); ?></strong> 页待核对<?php else : ?>已保存内容暂无站内待办<?php endif; ?></h2>
			<div class="llq-actions">
				<?php if ( ! $tasks ) : ?><?php render_public_recheck( array( 'ids' => '0' ), '复检首页' ); ?><?php endif; ?>
				<a class="button <?php echo $tasks ? 'button-primary' : ''; ?>" href="<?php echo esc_url( audit_screen_url() ); ?>"><?php esc_html_e( '查看完整报告', 'local-search-seo' ); ?><?php echo wp_kses( ui_icon( 'arrow' ), ui_icon_elements() ); ?></a>
				<a class="llq-report-link" href="<?php echo esc_url( audit_screen_url( array( 'show' => 'links' ) ) . '#llq-public-entries' ); ?>">检查推荐入口</a>
			</div>
		</div>
		<?php ui_figure( 'report' ); ?>
	</div>
	<?php if ( $tasks ) : ?>
		<h3 class="llq-task-heading">优先核对</h3>
		<ul class="llq-task-list">
		<?php foreach ( $tasks as $row ) :
			$code = audit_task_codes( $row['issues'] )[0];
			$glyph = array( 'conflict' => 'alert', 'image_alt' => 'image', 'duplicate' => 'bulk', 'shared_desc' => 'bulk', 'no_incoming' => 'paths' )[$code] ?? 'file';
			?>
			<li><a href="<?php echo esc_url( audit_screen_url( array( 'audit_item' => $row['id'] ) ) ); ?>">
				<span class="llq-action-glyph"><?php echo wp_kses( ui_icon( $glyph ), ui_icon_elements() ); ?></span>
				<span><strong><?php echo esc_html( audit_row_title( $row ) ); ?></strong>
				<span class="description"><?php echo esc_html( $labels[$code] ); ?></span></span>
				<span class="llq-icon-link">查看详情<?php echo wp_kses( ui_icon( 'chevron' ), ui_icon_elements() ); ?></span>
			</a></li>
		<?php endforeach; ?>
		</ul>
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

function render_sample_overview( array $items ): void {
	echo '<section class="llq-panel" aria-labelledby="llq-overview-samples"><div class="llq-panel-heading"><h2 id="llq-overview-samples">' . wp_kses( ui_icon( 'inspect' ), ui_icon_elements() ) . '最近一次公开复检</h2>';
	if ( $items ) {
		$signature = geo_profile_signature( geo_brand_profile( (array) get_option( 'llq_output_settings' ) ) );
		$review = 0;
		foreach ( $items as $item ) {
			if ( in_array( overview_sample_outcomes( $item, $signature )[1][0], array( '待核对', '待处理' ), true ) ) { ++$review; }
		}
		if ( $review ) { echo wp_kses_post( workspace_status( 'GEO 待核对 ' . $review . ' 页' ) ); }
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
	echo '<div class="llq-audit-table"><table class="widefat striped"><thead><tr><th scope="col">页面与检测时间</th><th scope="col">SEO</th><th scope="col">GEO</th><th scope="col">操作</th></tr></thead><tbody>';
	foreach ( $items as $index => $item ) {
		list( $seo, $geo ) = overview_sample_outcomes( $item, $signature );
		$has_content = inspection_report_has_content( $item );
		$id = $has_content ? $item['id'] : 0;
		$chain = inspection_report_strings( $item['chain'] ?? null );
		$url = $chain ? end( $chain ) : ( $item['requested_url'] ?? ( $has_content ? ( $id ? get_permalink( $id ) : home_url( '/' ) ) : '' ) );
		$name = $id ? get_the_title( $id ) : '';
		$label = $name ?: ( $item['context']['label'] ?? ( $has_content ? '首页' : '页面对象待确认' ) );
		echo '<tr><th scope="row">' . esc_html( $label ) . '<br>';
		if ( is_string( $url ) && '' !== $url ) { echo '<a href="' . esc_url( $url ) . '">' . esc_html( $url ) . '</a><br>'; }
		echo '<time datetime="' . esc_attr( wp_date( DATE_W3C, $item['time'] ) ) . '">' . esc_html( wp_date( 'Y-m-d H:i:s T', $item['time'] ) ) . '</time>';
		render_public_repeat( $item );
		echo '</th>';
		foreach ( array( $seo, $geo ) as list( $status, $notes ) ) {
			echo '<td>' . wp_kses_post( workspace_status( $status ) );
			if ( $notes && in_array( $status, array( '优先处理', '待处理', '待核对' ), true ) ) {
				echo '<div class="description">' . esc_html( $notes[0] ) . '</div>';
			}
			echo '</td>';
		}
		echo '<td><a href="' . esc_url( inspection_url() . '#llq-sample-' . rawurlencode( (string) $index ) ) . '">' . ( ! empty( $item['needs_recheck'] ) ? '去复检' : '查看证据' ) . '</a></td></tr>';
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
		<div class="llq-panel-heading llq-heading"><h2 id="llq-visibility-title">搜索可见性自动测试</h2><strong data-overall role="status">展开检查首页</strong></div>
		<p>匿名读取首页和 robots.txt。同一响应按爬虫核对，Yahoo 的 Slurp 与 Bing 分开显示。结果不代表实际收录或引用。</p>
		<div class="llq-audit-table"><table class="widefat striped"><thead><tr><th scope="col">检查项</th><th scope="col">检测依据</th><th scope="col" class="llq-result">结果</th></tr></thead><tbody>
		<?php foreach ( $tests as $key => $label ) : ?>
			<tr data-check="<?php echo esc_attr( $key ); ?>"><th scope="row"><?php echo esc_html( $label ); ?></th><td data-detail>等待检测</td><td class="llq-result" data-outcome>—</td></tr>
		<?php endforeach; ?>
		</tbody></table></div>
		<p class="llq-quicklinks"><button class="button" data-retest type="button" hidden>重新测试</button> <a href="<?php echo esc_url( admin_url( 'options-reading.php' ) ); ?>">阅读设置</a> <a href="<?php echo esc_url( admin_url( 'admin.php?page=local-search-seo-settings#llq-sitemap-status' ) ); ?>">查看站点地图</a></p>
		<noscript><p>请启用浏览器脚本进行自动测试。全站 SEO 检查支持手动逐批进行。</p></noscript>
	</section>
	<?php
}
