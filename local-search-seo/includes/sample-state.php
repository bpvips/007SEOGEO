<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/repeat-evidence.php';

/** Display evidence independently of the original verification gates for writes and history. */
function public_read_state( array $sample ): string {
	if ( ! empty( $sample['needs_recheck'] ) ) { return 'stale'; }
	if ( array_key_exists( 'fresh', $sample ) ) {
		// Even a parsed document without a title gets a title record with count zero.
		if ( isset( $sample['title'] ) && is_array( $sample['title'] ) ) {
			return $sample['fresh'] ? 'verified' : 'uncertain';
		}
		return empty( $sample['url'] ) ? 'skipped' : 'failed';
	}
	if ( '已验证' === ( $sample['status'] ?? '' ) ) { return 'verified'; }
	if ( ! empty( $sample['observed_html'] ) ) { return 'uncertain'; }
	if ( ! empty( $sample['chain'] ) || ! empty( $sample['requested_url'] ) || ! empty( $sample['http_status'] ) ) { return 'failed'; }
	return isset( $sample['requested_ids'] ) ? 'skipped' : 'unknown';
}

function public_read_label( string $state ): string {
	$labels = array(
		'verified' => '已读取 · 时效已验证', 'uncertain' => '已读取 · 时效未验证',
		'stale' => '待复检', 'unknown' => '未验证', 'skipped' => '已跳过', 'failed' => '读取失败',
	);
	return $labels[$state] ?? '待采样';
}

function public_critical_errors( array $errors ): bool {
	return (bool) preg_grep( '/Canonical 指向冲突|robots .*冲突|多个 title|多个 canonical/ui', array_filter( $errors, 'is_string' ) );
}

/** Priority is exclusive; evidence filters may overlap. Optional data never creates a blocking issue. */
function coverage_priority( array $row ): string {
	$read = public_read_state( $row );
	if ( ! empty( $row['retired_http'] ) ) {
		if ( ! empty( $row['broken_sources'] ) ) { return 'review'; }
		if ( ! empty( $row['map_excluded'] ) ) { return 'info'; }
	}
	if ( 'failed' === $read ) { return 'retry'; }
	if ( ! in_array( $read, array( 'verified', 'uncertain' ), true ) ) { return 'info'; }
	if ( 'verified' === $read && ( ! empty( $row['critical'] ) || public_critical_errors( $row['errors'] ?? array() ) ) ) {
		return 'action';
	}
	if ( ! empty( $row['quality_review'] ) || ! empty( $row['images']['discovery']['fallback'] ) || ! empty( $row['errors'] ) || ! empty( $row['groups'] ) || ! empty( $row['review']['heading'] ) || ! empty( $row['images']['missing'] ) || ! empty( $row['images']['unnamed_controls'] ) ) {
		return 'review';
	}
	if ( ! empty( $row['noindex'] ) || ! empty( $row['alternate'] ) ) { return 'info'; }
	if ( ! empty( $row['quality'] ) || ! empty( $row['review']['properties'] ) || ! empty( $row['review']['facts'] ) || ! empty( $row['review']['sharing'] ) || ! empty( $row['images']['filename'] ) || ! empty( $row['images']['size'] ) || ! empty( $row['images']['resources']['review'] ) ) {
		return 'optional';
	}
	return 'verified' === $read ? 'passed' : 'info';
}

function coverage_priority_labels(): array {
	return array(
		'action' => '优先处理', 'retry' => '需重试', 'review' => '建议优化',
		'optional' => '可选增强', 'info' => '信息提示', 'passed' => '通过本次标签检查',
	);
}

function public_next_step( array $row ): string {
	$level = coverage_priority( $row );
	if ( ! empty( $row['retired_http'] ) ) {
		if ( ! empty( $row['broken_sources'] ) ) { return '本轮发现指向该失效网址的链接。请先核对引用页，排除地图不会移除链接。'; }
		if ( ! empty( $row['map_excluded'] ) ) { return '本轮样本未见引用。保留 HTTP 记录；如需扩大范围，请检查内链与分页。'; }
	}
	if ( 'retry' === $level ) { return '先用无痕窗口打开网址，确认可访问后重试。'; }
	if ( 'action' === $level ) { return '先查页面源码和输出分工，确认是否有多个组件同时输出。'; }
	if ( 'review' === $level && ! empty( $row['review']['archive_gap'] ) ) { return '请核对目录标题与列表卡片的层级，共用模板只需调整一次。'; }
	if ( 'review' === $level && ! empty( $row['review']['heading'] ) ) {
		return ! empty( $row['review']['taxonomy'] ) ? '优先核对归档模板中的分类名称。' : '在主题或构造器里核对主标题。';
	}
	if ( 'optional' !== $level && 'review' !== $level ) { return ''; }
	if ( ! empty( $row['groups'] ) ) { return ''; }
	if ( ! empty( $row['errors'] ) ) { return '复检后对照后台预览与公开标签，再修改对应组件。'; }
	if ( ! empty( $row['images']['unnamed_controls'] ) ) { return '请核对图片所在按钮或链接的操作名称，避免批量填写重复说明。'; }
	if ( ! empty( $row['images']['missing'] ) ) { return '先区分内容图和装饰图，再补写图片说明。'; }
	if ( ! empty( $row['review']['facts'] ) ) {
		if ( array_intersect( array( 'brand', 'sku', 'spec', 'model' ), $row['review']['fields'] ?? array() ) ) { return '核对商城或编辑器中的商品资料，无公开依据时留空。'; }
		if ( in_array( 'author', $row['review']['fields'] ?? array(), true ) ) { return '在「结构化资料 → 文章与导航」核对公开署名。'; }
		if ( ! empty( $row['home'] ) ) { return '核对首页的公开输出分工和机构资料。'; }
	}
	return '';
}

/** This is an explicit POST. Reuse the existing authenticated, bounded inspection controller. */
function render_public_recheck( array $args, string $text = '立即复检' ): void {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	$ids = $args['ids'] ?? '';
	$url = $args['url'] ?? '';
	if ( '' === $ids && ( ! $url || ! inspection_scope( $url ) ) ) { return; }
	?>
	<form class="llq-recheck" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" data-llq-loading="正在读取公开页面…">
		<input type="hidden" name="action" value="llq_inspect">
		<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'llq_inspect' ) ); ?>">
		<?php if ( '' !== $ids ) : ?>
			<input type="hidden" name="ids" value="<?php echo esc_attr( $ids ); ?>">
		<?php else : ?>
			<input type="hidden" name="url" value="<?php echo esc_attr( $url ); ?>">
		<?php endif; ?>
		<button class="button" type="submit"><?php echo esc_html( $text ); ?></button>
	</form>
	<?php
}
