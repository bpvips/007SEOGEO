<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/** Present the exact stored snapshot. A missing or partial sample is never a zero. */
function overview_metrics( array $state, $issues, array $items, bool $ready, int $segments ): void {
	$processed = ( $ready || ! empty( $state['run'] ) ) ? (int) $state['processed'] : null;
	$tasks = $ready && ! $segments && is_array( $issues ) ? count( $issues ) : null;
	$signature = $items ? geo_profile_signature( geo_brand_profile( (array) get_option( 'llq_output_settings' ) ) ) : '';
	$known = $review = 0;
	foreach ( $items as $item ) {
		$geo = overview_sample_outcomes( $item, $signature )[1][0];
		if ( in_array( $geo, array( '待核对', '待处理' ), true ) ) { ++$review; ++$known; }
		elseif ( in_array( $geo, array( '通过', '已提取正文' ), true ) ) { ++$known; }
	}
	$audit = audit_screen_url();
	$last = (int) get_transient( 'llq_inspection_last_' . get_current_user_id() );
	$empty = $last && time() - $last >= HOUR_IN_SECONDS ? '报告已过期' : '暂无样本';
	$metrics = array(
		array( 'file', '站内已检查', $processed, ! empty( $state['run'] ) ? '共 ' . number_format_i18n( $state['total'] ) . ' 页' : '页', $audit ),
		array( 'alert', '站内待办', $tasks, '页', $tasks && get_option( 'blog_public' ) ? '#llq-overview-tasks' : $audit ),
		array( 'globe', '最近公开复检', $items ? count( $items ) : null, '页', $items ? '#llq-overview-samples' : inspection_url() ),
		array( 'geo', 'GEO 样本待核对', ( $review || ( $known && count( $items ) === $known ) ) ? $review : null, '页', $items ? '#llq-overview-samples' : ( current_user_can( 'edit_posts' ) ? geo_url() : inspection_url() ) ),
	);
	?>
	<nav class="llq-metrics" aria-label="检查数据">
		<?php foreach ( $metrics as list( $key, $label, $count, $unit, $url ) ) : ?>
			<a href="<?php echo esc_url( $url ); ?>" class="llq-metric llq-metric-<?php echo esc_attr( $key ); ?>">
				<span class="llq-metric-glyph"><?php echo wp_kses( ui_icon( $key ), ui_icon_elements() ); ?></span>
				<span class="llq-metric-value">
					<span><?php echo esc_html( $label ); ?></span>
					<?php if ( null !== $count ) : ?>
						<strong><?php echo esc_html( number_format_i18n( $count ) ); ?></strong>
						<small><?php echo esc_html( $unit ); ?></small>
					<?php else : ?>
						<b><?php echo esc_html( 'geo' === $key ? ( $items ? '未确认' : '待复检' ) : ( 'globe' === $key ? $empty : ( $segments ? '分段查看' : ( $state['run'] ? '检查中' : '待检查' ) ) ) ); ?></b>
					<?php endif; ?>
				</span>
				<?php echo wp_kses( ui_icon( 'arrow-up' ), ui_icon_elements() ); ?>
			</a>
		<?php endforeach; ?>
	</nav>
	<?php
}

function render_overview_coverage( array $coverage ): void {
	$c = $coverage['counts'] ?? array();
	$labels = array( 'action' => '优先处理', 'retry' => '需重试', 'review' => '建议优化', 'uncertain' => '时效未验证' );
	?>
	<nav class="llq-public-summary" aria-label="公开网址检查">
		<a href="<?php echo esc_url( coverage_url() ); ?>"><strong>公开网址检查</strong> · <?php echo esc_html( $coverage['label'] ); ?></a>
		<?php foreach ( $labels as $scope => $label ) : ?>
			<?php if ( ! isset( $c[$scope] ) || ( ! $c[$scope] && ! in_array( $scope, array( 'review', 'uncertain' ), true ) ) ) { continue; } ?>
			<a href="<?php echo esc_url( coverage_url( array( 'scope' => $scope ) ) ); ?>"><?php echo esc_html( $label ); ?> <strong><?php echo (int) $c[$scope]; ?></strong></a>
		<?php endforeach; ?>
		<?php if ( ! $c ) : ?><a href="<?php echo esc_url( coverage_url() ); ?>">查看检查范围 →</a><?php endif; ?>
	</nav>
	<?php
}

function render_overview_banner( array $state, $issues, array $items, bool $ready, int $segments, bool $first, array $coverage ): void {
	$public = get_option( 'blog_public' );
	$status = '站内检查已完成';
	$note = ! empty( $state['completed'] ) ? '上次检查 ' . wp_date( 'Y-m-d H:i', $state['completed'] ) : '';
	$mode = 'complete';
	if ( $first ) {
		$mode = 'start';
		$status = '首次使用';
		$note = '先检查首页和已发布内容。无需接入 AI，可暂停，不改正文。';
	} elseif ( $state['run'] ) {
		$mode = 'start';
		$status = '进度已保存';
		$note = '可从上次进度继续。';
	} elseif ( $state['stale'] ) {
		$mode = 'start';
		$status = '待重新检查';
		$note = '规则或设置已变更，请重新检查。';
	} elseif ( $state['pending'] || is_wp_error( $issues ) ) {
		$mode = 'pending';
		$status = '待复查';
		$note = $state['pending'] ? '内容已更新，打开报告自动复查。' : '报告读取失败，请重试。';
	} elseif ( ! $public ) {
		$mode = 'private';
		$status = '已限制索引';
		$note = '阅读设置已建议搜索引擎不收录本站。';
	} elseif ( $segments ) {
		$note .= ' · 共 ' . (int) $segments . ' 段报告';
	}
	if ( 'complete' === $mode ) { $note .= ' · 站内统计不含布局模板、归档和分页，公开输出另行核对。'; }
	?>
	<section class="llq-mission" aria-labelledby="llq-mission-title">
		<div class="llq-horizon">
			<div class="llq-orbit" aria-hidden="true"><canvas width="800" height="320"></canvas></div>
			<div class="llq-mission-body">
				<div class="llq-domain"><?php echo wp_kses( ui_icon( 'globe' ), ui_icon_elements() ); ?><bdi><?php echo esc_html( wp_specialchars_decode( get_bloginfo( 'name', 'display' ), ENT_QUOTES ) ?: wp_parse_url( home_url( '/' ), PHP_URL_HOST ) ); ?></bdi></div>
				<div class="llq-mission-line">
					<h1 id="llq-mission-title"><?php esc_html_e( '优化总览', 'local-search-seo' ); ?></h1>
					<span class="llq-mission-state llq-mission-<?php echo esc_attr( $mode ); ?>"><?php echo wp_kses( ui_icon( 'complete' === $mode ? 'check' : 'clock' ), ui_icon_elements() ) . esc_html( $status ); ?></span>
				</div>
				<p><?php echo esc_html( $note ); ?></p>
				<div class="llq-actions">
					<?php if ( 'start' === $mode ) : ?>
						<?php audit_scan_button( $state ); ?>
						<a class="button" href="<?php echo esc_url( $first ? quick_setup_url() : audit_screen_url() ); ?>"><?php echo $first ? '快速配置' : '查看报告'; ?></a>
					<?php else : ?>
						<?php if ( 'private' === $mode ) : ?>
							<a class="button button-primary" href="<?php echo esc_url( admin_url( 'options-reading.php' ) ); ?>">查看阅读设置</a>
						<?php endif; ?>
						<a class="button <?php echo 'private' === $mode ? '' : 'button-primary'; ?>" href="<?php echo esc_url( audit_screen_url() ); ?>">
							<?php esc_html_e( '查看完整报告', 'local-search-seo' ); ?><?php echo wp_kses( ui_icon( 'arrow' ), ui_icon_elements() ); ?>
						</a>
						<?php if ( 'complete' === $mode ) { audit_scan_button( $state ); } ?>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php if ( ! $first ) { overview_metrics( $state, $issues, $items, $ready, $segments ); } ?>
		<?php if ( ! $first || ! empty( $coverage['counts'] ) ) { render_overview_coverage( $coverage ); } ?>
	</section>
	<?php
}
