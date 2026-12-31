<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/public-comparison.php';

require_once __DIR__ . '/coverage-evidence.php';

require_once __DIR__ . '/public-quality.php';

function coverage_url( array $args = array() ): string {
	return audit_screen_url( array( 'coverage' => 1 ) + $args );
}

function render_coverage_link(): void {
	$state = coverage_state();
	$links = array(
		array( 'globe', coverage_url(), '公开网址检查' ),
		array( 'pulse', audit_screen_url( array( 'monitor' => 1 ) ), '重点页监测' ),
		array( 'paths', site_links_url(), '内链与死链' ),
		array( 'file', audit_screen_url( array( 'topics' => 'overlap' ) ), '主题与更新' ),
		array( 'flag', audit_screen_url( array( 'tracking' => 1 ) ), '任务与趋势' ),
	);
	?>
	<nav class="llq-coverage-link" aria-label="专项检查">
		<?php foreach ( $links as list( $icon, $url, $title ) ) : ?>
			<a href="<?php echo esc_url( $url ); ?>">
				<?php echo wp_kses( ui_icon( $icon ), ui_icon_elements() ) . esc_html( $title ); ?>
				<?php if ( 'globe' === $icon && $state ) : ?><span><?php echo esc_html( sprintf( '%d/%d', $state['cursor'], count( $state['queue'] ) ) ); ?></span><?php endif; ?>
			</a>
		<?php endforeach; ?>
	</nav>
	<?php
}

/** Group by final URL first. Prefer the direct sample so a redirect cannot hide another page. */
function coverage_finals( array $rows ): array {
	$finals = array();
	foreach ( $rows as $offset => $row ) {
		if ( empty( $row['title'] ) ) { continue; }
		$key = inspection_canonical_key( $row['final'], '' );
		if ( '' === $key ) { continue; }
		if ( ! isset( $finals[$key] ) || $row['url'] === $row['final'] || $rows[$finals[$key]]['url'] !== $rows[$finals[$key]]['final'] ) {
			$finals[$key] = $offset;
		}
	}
	return $finals;
}

function coverage_compare( array $rows ): array {
	$finals = coverage_finals( $rows );
	quality_template_groups( $rows, $finals );
	coverage_product_gaps( $rows, $finals );
	$templates = coverage_archive_groups( $rows, $finals );
	$sets = $groups = array();
	foreach ( $finals as $offset ) {
		$row = $rows[$offset];
		if ( $row['noindex'] || ! empty( $row['alternate'] ) ) { continue; }
		foreach ( array( 'title', 'description' ) as $field ) {
			$key = $row[$field]['key'];
			if ( '' !== $key ) { $sets[$field][$key][] = $offset; }
		}
	}
	foreach ( $sets as $field => $values ) {
		foreach ( $values as $key => $members ) {
			if ( count( $members ) < 2 ) { continue; }
			$objects = array();
			foreach ( $members as $id ) {
				if ( coverage_mixed_member( $rows[$id] ) ) { $objects[$rows[$id]['object']] = true; }
			}
			$confirmed = count( $objects ) > 1;
			$group = $field . '-' . $key;
			$mixed = $confirmed && coverage_mixed_group( $rows, $members );
			$groups[$group] = compact( 'members', 'field', 'confirmed', 'mixed' );
			foreach ( $members as $id ) {
				$rows[$id]['groups'][$group] = $confirmed && coverage_mixed_member( $rows[$id] );
				if ( $mixed && $rows[$id]['groups'][$group] ) {
					$rows[$id]['mixed_groups'][$group] = true;
				}
			}
		}
	}
	return array( $rows, $groups, count( $finals ), $templates );
}

function coverage_report( array $state ): array {
	$rows = array();
	for ( $i = 0; $i < $state['cursor']; $i += coverage_block_size( $state ) ) {
		coverage_prime_parts( $state, $i );
		$part = get_transient( coverage_part( $state, $i ) );
		if ( ! is_array( $part ) ) { continue; }
		foreach ( $part as $offset => $row ) {
			if ( $offset >= $state['cursor'] ) { break; }
			unset( $row['anchors'] );
			coverage_legacy_evidence( $row );
			$rows[$offset] = $row;
		}
	}
	return coverage_compare( $rows );
}

function coverage_edit_link( string $object ): string {
	$parts = explode( ':', $object );
	if ( 'content' === $parts[0] && current_user_can( 'edit_post', (int) $parts[1] ) && route_public_post( (int) $parts[1] ) ) {
		return (string) get_edit_post_link( (int) $parts[1], 'raw' );
	}
	if ( 'term' === $parts[0] && current_user_can( 'edit_term', (int) $parts[2] ) ) {
		return (string) get_edit_term_link( (int) $parts[2], $parts[1] );
	}
	if ( 'home' === $object ) { return admin_url( 'admin.php?page=local-search-seo-settings' ); }
	return '';
}

function render_coverage_row( array $row, array $groups, string $field = 'title' ): void {
	$destination = $row['final'] ?: $row['url'];
	$edit = coverage_edit_link( $row['object'] ?? '' );
	$redirect = count( $row['chain'] ?? array() ) > 1;
	$read = public_read_state( $row );
	$level = coverage_priority( $row );
	$tip = public_next_step( $row );
	?>
	<article class="llq-coverage-row">
		<div>
			<strong><?php echo esc_html( $row['label'] ); ?></strong>
			<?php if ( $destination ) : ?>
				<a class="llq-coverage-url" href="<?php echo esc_url( $destination ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $destination ); ?></a>
			<?php endif; ?>
			<small><?php echo esc_html( wp_date( 'm-d H:i:s', $row['time'] ) . ( ! empty( $row['code'] ) ? ' · HTTP ' . $row['code'] : '' ) ); ?></small>
			<?php render_public_repeat( $row ); ?>
			<?php if ( $redirect ) : ?>
				<details><summary>查看跳转路径</summary><?php echo esc_html( implode( ' → ', $row['chain'] ) ); ?></details>
			<?php endif; ?>
		</div>
		<div>
			<?php echo wp_kses_post( workspace_status( coverage_priority_labels()[$level] ) ); ?>
			<?php if ( 'uncertain' === $read ) : ?><small>已读取 · 时效未验证</small>
				<small><?php echo esc_html( $row['note'] ?: freshness_note( $row ) ); ?></small>
			<?php elseif ( empty( $row['retired_http'] ) && in_array( $read, array( 'failed', 'skipped' ), true ) ) : ?><p><?php echo esc_html( $row['note'] ?: public_read_label( $read ) ); ?></p><?php endif; ?>
			<?php if ( ! empty( $row['description_advice'] ) ) : ?><p><?php echo esc_html( $row['description_advice'] ); ?></p><?php endif; ?>
			<?php if ( ! empty( $row['map_excluded'] ) ) : ?><p><?php echo esc_html( $row['map_excluded'] ); ?></p><?php endif; ?>
			<?php if ( ! empty( $row['broken_sources'] ) ) : ?>
				<details><summary>本轮仍有页面引用失效地址</summary>
				<?php foreach ( $row['broken_sources'] as $source ) : ?><div class="llq-coverage-url"><?php echo esc_html( $source ); ?></div><?php endforeach; ?>
				<a href="<?php echo esc_url( site_links_url() ); ?>">查看内链与死链</a></details>
			<?php endif; ?>
			<?php if ( ! empty( $row['observations'] ) ) : ?>
				<details><summary>检测记录 · 不计入内容建议</summary>
				<?php foreach ( $row['observations'] as $observation ) { echo '<p>' . esc_html( $observation ) . '</p>'; } ?>
				</details>
			<?php endif; ?>
			<?php if ( ! empty( $row['quality'] ) ) : ?>
				<details><summary>内容核对 · <?php echo count( $row['quality'] ); ?> 项</summary>
				<?php foreach ( $row['quality'] as $advice ) { echo '<p>' . esc_html( $advice ) . '</p>'; } ?>
				</details>
			<?php endif; ?>
			<?php if ( $tip ) : ?><p><?php echo esc_html( $tip ); ?></p><?php endif; ?>
			<?php if ( ! empty( $row['noindex'] ) ) : ?><p>公开响应含 noindex，未计入重复组。</p>
			<?php elseif ( ! empty( $row['alternate'] ) ) : ?><p>规范网址未指向本页，未计入重复组。</p><?php endif; ?>
			<?php foreach ( $row['errors'] ?? array() as $issue ) : ?><p><?php echo esc_html( $issue ); ?></p><?php endforeach; ?>
			<?php foreach ( $row['groups'] ?? array() as $group => $confirmed ) :
				$label = 'title' === $groups[$group]['field'] ? '标题' : '描述';
				$prefix = ! empty( $row['mixed_groups'][$group] ) ? '内容与归档重复' : ( $confirmed ? '实测重复' : '疑似重复' );
				?>
				<a class="llq-coverage-group" href="<?php echo esc_url( coverage_url( array( 'group' => $group ) ) ); ?>"><?php echo esc_html( $prefix . $label . ' · 查看同组 ' . count( $groups[$group]['members'] ) . ' 个网址' ); ?></a>
				<small><?php echo esc_html( in_array( $row[$groups[$group]['field']]['owner'], array( '本站插件', '本站可管理' ), true ) ? '请编辑原项，区分不同页面的' . $label . '。' : '请先核对实际输出' . $label . '的组件，避免只改本地设置。' ); ?></small>
			<?php endforeach; ?>
			<?php if ( ! empty( $row['review']['properties'] ) ) : ?>
				<details><summary>商品属性待核对 · <?php echo esc_html( implode( '、', array_column( $row['review']['properties'], 'label' ) ) ); ?></summary>
					<?php foreach ( $row['review']['properties'] as $peer ) : ?>
						<p><?php echo esc_html( sprintf( '「%1$s」中另外 %2$d 个商品有 %3$d 个公开了「%4$s」，本页 Product 图谱未见有效值。', $peer['category'], $peer['peers'], $peer['count'], $peer['label'] ) ); ?>
							<a href="<?php echo esc_url( $peer['example'] ); ?>" target="_blank" rel="noopener noreferrer">查看同类示例</a></p>
					<?php endforeach; ?>
					<p>先核对商品正文及属性映射。不适用可留空，勿照抄其他商品的数值。</p>
				</details>
			<?php endif; ?>
			<?php if ( ! empty( $row['review']['heading'] ) ) : ?>
				<details><summary><?php echo esc_html( $row['review']['heading_label'] ?? '主标题待核对' ); ?></summary><p><?php echo esc_html( $row['review']['heading'] ); ?></p></details>
			<?php endif; ?>
			<?php if ( ! empty( $row['review']['facts'] ) || ! empty( $row['review']['sharing'] ) ) : ?>
				<details><summary><?php echo ! empty( $row['review']['facts'] ) ? '图谱资料 · ' . esc_html( $row['review']['facts'] ) : '分享建议'; ?></summary>
					<?php if ( ! empty( $row['review']['facts'] ) ) : ?><p>请对照页面公开内容与图谱输出方核对，无依据的字段请留空。</p><?php endif; ?>
					<?php if ( ! empty( $row['review']['sharing'] ) ) : ?><p>样本未见 <?php echo esc_html( $row['review']['sharing'] ); ?>。按需在单页复检中查看分享卡片。</p><?php endif; ?>
				</details>
			<?php endif; ?>
			<?php if ( ! empty( $row['crawl'] ) ) : ?><details><summary>查看抓取线索</summary>
				<?php foreach ( $row['crawl'] as $note ) { echo '<p>' . esc_html( $note ) . '</p>'; } ?>
			</details><?php endif; ?>
			<?php render_coverage_images( $row ); ?>
			<?php if ( isset( $row['title'] ) ) : ?>
				<p><?php echo esc_html( $row[$field]['value'] ); ?></p>
				<details><summary>原始标题、描述与输出来源</summary>
					<?php foreach ( array( 'title' => '标题', 'description' => '描述' ) as $field => $label ) :
						$data = $row[$field];
						?>
						<p><strong><?php echo esc_html( $label . ' · ' . $data['count'] . ' 项' ); ?></strong>
						<?php echo esc_html( ( $data['count'] > 1 ? '（首项）' : '' ) . $data['value'] ); ?></p>
						<small><?php echo esc_html( '设置分工：' . $data['owner'] . ' · 实测来源：' . $data['source'] ); ?></small>
					<?php endforeach; ?>
				</details>
			<?php endif; ?>
		</div>
		<div>
			<?php if ( $edit ) : ?><a href="<?php echo esc_url( $edit ); ?>">编辑原项</a><?php endif; ?>
			<?php
			if ( $row['url'] ) {
				$args = array( 'url' => $row['url'] );
				if ( ! $redirect && preg_match( '/^content:(\d+)$/D', $row['object'] ?? '', $m ) && get_permalink( (int) $m[1] ) === $row['url'] ) {
					$args = array( 'ids' => $m[1] );
				} elseif ( ! $redirect && $row['url'] === home_url( '/' ) ) {
					$args = array( 'ids' => '0' );
				}
				render_public_recheck( $args, 'retry' === $level ? '重新读取' : '单页复检' );
			}
			?>
		</div>
	</article>
	<?php
}

function render_coverage_results( array $state ): void {
	list( $rows, $groups, $distinct, $templates ) = coverage_report( $state );
	$image_summary = image_coverage_enrich( $rows );
	coverage_map_evidence( $rows, $state );
	$confirmed = count( array_filter( array_column( $groups, 'confirmed' ) ) );
	if ( count( $rows ) !== $state['cursor'] ) { workspace_message( '部分样本已失效，当前结果不完整。请重新开始。', 'warning' ); }
	$levels = coverage_priority_labels();
	$readings = array( 'verified' => '时效已验证', 'uncertain' => '时效未验证', 'unknown' => '读取失败', 'skipped' => '已跳过', 'pending' => '待采样' );
	$topics = array( 'duplicates' => '同组网址', 'mixed' => '内容与归档重复', 'properties' => '商品属性待核对', 'issues' => '标签问题', 'crawl' => '抓取线索', 'quality' => '内容核对', 'same' => '两次标签一致', 'changed' => '两次标签有变化', 'heading' => '主标题与层级', 'facts' => '图谱资料', 'sharing' => '分享建议', 'missing_alt' => '缺少 Alt', 'empty_alt' => '空 Alt', 'image_gaps' => '图片地图待核对', 'image_controls' => '图片操作无名称', 'retired_http' => 'HTTP 404 / 410', 'map_excluded' => '地图已排除', 'broken_links' => '仍有失效引用', 'image_review' => '图片说明与资源' );
	$filters = array( 'all' => '全部' ) + $levels + $readings + $topics;
	$view = query_value( 'scope' );
	$view = isset( $filters[$view] ) ? $view : 'all';
	$group = query_value( 'group' );
	$ids = array_fill_keys( array_keys( $filters ), array() );
	foreach ( $rows as $id => $row ) {
		$ids['all'][] = $id;
		$repeat = public_repeat_state( $row );
		if ( $repeat ) { $ids[$repeat][] = $id; }
		if ( ! empty( $row['quality'] ) ) { $ids['quality'][] = $id; }
		if ( ! empty( $row['crawl'] ) ) { $ids['crawl'][] = $id; }
		foreach ( array( 'heading', 'facts', 'sharing' ) as $key ) {
			if ( ! empty( $row['review'][$key] ) ) { $ids[$key][] = $id; }
		}
		if ( ! empty( $row['groups'] ) ) { $ids['duplicates'][] = $id; }
		if ( ! empty( $row['mixed_groups'] ) ) { $ids['mixed'][] = $id; }
		if ( ! empty( $row['review']['properties'] ) ) { $ids['properties'][] = $id; }
		if ( ! empty( $row['errors'] ) ) { $ids['issues'][] = $id; }
		$read = public_read_state( $row );
		if ( empty( $row['retired_http'] ) ) { $ids['failed' === $read ? 'unknown' : $read][] = $id; }
		$ids[coverage_priority( $row )][] = $id;
		if ( ! empty( $row['images']['missing'] ) ) { $ids['missing_alt'][] = $id; }
		if ( ! empty( $row['image_map']['gap'] ) ) { $ids['image_gaps'][] = $id; }
		if ( ! empty( $row['images']['unnamed_controls'] ) ) { $ids['image_controls'][] = $id; }
		if ( ! empty( $row['map_excluded'] ) ) { $ids['map_excluded'][] = $id; }
		if ( ! empty( $row['retired_http'] ) ) { $ids['retired_http'][] = $id; }
		if ( ! empty( $row['broken_sources'] ) ) { $ids['broken_links'][] = $id; }
		if ( ! empty( $row['images']['empty'] ) ) { $ids['empty_alt'][] = $id; }
		if ( ! empty( $row['images']['discovery']['fallback'] ) || ! empty( $row['images']['size'] ) || ! empty( $row['images']['filename'] ) || ! empty( $row['images']['resources']['review'] ) ) { $ids['image_review'][] = $id; }
	}
	if ( count( $state['queue'] ) > $state['cursor'] ) { $ids['pending'] = range( $state['cursor'], count( $state['queue'] ) - 1 ); }
	save_coverage_summary( $state, $ids );
	$selection = $ids[$view];
	$args = array( 'scope' => $view );
	if ( $group ) {
		$selection = $groups[$group]['members'] ?? array();
		$args = array( 'group' => $group );
	} else {
		// Preserve a stable order inside each priority without re-running rules during sorting.
		$rank = array_flip( array_keys( $levels ) );
		$priorities = array();
		foreach ( $levels as $code => $label ) {
			foreach ( $ids[$code] as $offset ) { $priorities[$offset] = $rank[$code]; }
		}
		usort( $selection, static function ( $a, $b ) use ( $priorities ) {
			return ( $priorities[$a] ?? 99 ) <=> ( $priorities[$b] ?? 99 ) ?: $a <=> $b;
		} );
	}
	$pages = max( 1, (int) ceil( count( $selection ) / 20 ) );
	$page = min( $pages, max( 1, (int) query_value( 'pg' ) ) );
	?>
	<section class="llq-panel">
		<div class="llq-review-heading">
			<h2><?php echo esc_html( sprintf( '检查结果 · %d 个不同的落地网址', $distinct ) ); ?></h2>
			<span><?php echo esc_html( sprintf( '实测重复 %d 组 · 疑似重复 %d 组', $confirmed, count( $groups ) - $confirmed ) ); ?></span>
		</div>
		<?php render_archive_groups( $templates, $rows ); ?>
		<?php render_image_coverage_summary( $image_summary ); ?>
		<div class="llq-readout">
			<strong>已读取 <?php echo (int) ( count( $ids['verified'] ) + count( $ids['uncertain'] ) ); ?> 项</strong>
			<nav class="llq-coverage-filters" aria-label="读取结果">
				<?php foreach ( $readings as $key => $label ) :
					if ( ! $ids[$key] && 'unknown' !== $key && $view !== $key ) { continue; }
					?>
					<a <?php if ( ! $group && $view === $key ) { echo 'aria-current="page"'; } ?> href="<?php echo esc_url( coverage_url( array( 'scope' => $key ) ) ); ?>"><?php echo esc_html( $label . ' ' . count( $ids[$key] ) ); ?></a>
				<?php endforeach; ?>
			</nav>
		</div>
		<?php if ( $ids['uncertain'] ) : ?>
			<details class="llq-coverage-help"><summary>为什么读到了页面，仍需确认时效？</summary>
				<p>服务器可能返回缓存副本，或未说明是否回源。近一小时两次同址同类请求的主要标签即使一致，也只能说明样本稳定。仍可核对收到的标签，不据此确认问题已解决、恢复输出或补写分享标签。无需关闭缓存。</p>
				<p>请在单页复检的响应头中查看 Cache-Control、Age、X-Cache 或 CF-Cache-Status。时效或归属未确认的重名只作线索。</p>
			</details>
		<?php endif; ?>
		<?php if ( count( array_column( $rows, 'title' ) ) > count( array_column( $rows, 'images' ) ) ) : ?><p>部分旧样本没有图片记录，请重新检查后核对。</p><?php endif; ?>
		<?php if ( in_array( $view, array( 'missing_alt', 'empty_alt', 'image_review' ), true ) ) : ?><p>按网页计数。展开图片可查看前四处缺失或疑似文件名的说明，空 Alt 和宽高仅供核对。</p><?php endif; ?>
		<?php if ( count( array_column( $rows, 'title' ) ) > count( array_column( $rows, 'review' ) ) ) : ?><p>部分样本缺少主标题、图谱与分享检查，请重新采样。</p><?php endif; ?>
		<?php if ( in_array( $view, array( 'sharing', 'facts', 'heading' ), true ) ) : ?><p>按本轮响应筛选。展开查看依据，时效未验证的页面请先复检。图谱资料和分享标签按需补充。</p><?php endif; ?>
		<?php foreach ( array( '处理顺序' => array( 'all' => '全部' ) + $levels, '按项目' => $topics ) as $heading => $options ) : ?>
			<nav class="llq-coverage-filters llq-scope" aria-label="<?php echo esc_attr( $heading ); ?>">
				<strong><?php echo esc_html( $heading ); ?></strong>
				<?php foreach ( $options as $key => $label ) :
					if ( ! $ids[$key] && 'all' !== $key && $view !== $key ) { continue; }
					?>
					<a <?php if ( ! $group && $view === $key ) { echo 'aria-current="page"'; } ?> href="<?php echo esc_url( coverage_url( array( 'scope' => $key ) ) ); ?>"><?php echo esc_html( $label . ' ' . count( $ids[$key] ) ); ?></a>
				<?php endforeach; ?>
			</nav>
		<?php endforeach; ?>
		<?php render_coverage_actions( $rows, $selection, $page ); ?>
		<details class="llq-coverage-help"><summary>如何看这些数字？</summary>
			<p>跳转到同一网址只比较一次。每项按最高优先级排序，读取失败可单独重试。按项目筛选时同一页可出现多次。可选增强不影响基础检查。</p>
			<p>单页复检会更新你的个人复检报告。全站结果是本轮快照，重新检查后更新。</p>
		</details>
		<?php if ( $group && isset( $groups[$group] ) ) : ?><h3><?php echo 'title' === $groups[$group]['field'] ? '同组标题' : '同组描述'; ?> · <a href="<?php echo esc_url( coverage_url( array( 'scope' => 'duplicates' ) ) ); ?>">返回同组网址</a></h3><?php endif; ?>
		<?php if ( $group ? ! empty( $groups[$group]['mixed'] ) : 'mixed' === $view ) : ?>
			<p>同一组里既有内容页，也有分类或类型目录。建议内容页突出具体主题，目录页说明可以浏览的内容。先核对各自的输出方。</p>
		<?php elseif ( ! $group && 'properties' === $view ) : ?>
			<p>仅比较本段已验证的同类型、同分类商品图谱。其他商品中至少 4 个且至少八成提供的属性才会提示。此项仅供编辑参考。</p>
		<?php endif; ?>
		<?php if ( ! $selection ) { echo '<p>当前范围没有记录。</p>'; } ?>
		<?php foreach ( array_slice( $selection, ( $page - 1 ) * 20, 20 ) as $id ) {
			if ( 'pending' === $view && ! $group ) {
				$target = coverage_target( $state['queue'][$id] );
				echo '<p class="llq-coverage-url">' . esc_html( $target && coverage_safe_url( $target[0] ) ? $target[1]['label'] . ' · ' . $target[0] : '地址不可用' ) . '</p>';
			} else { render_coverage_row( $rows[$id], $groups, $groups[$group]['field'] ?? 'title' ); }
		} ?>
		<?php if ( $pages > 1 ) : ?>
			<nav class="llq-coverage-filters" aria-label="结果分页">
				<?php if ( $page > 1 ) : ?><a href="<?php echo esc_url( coverage_url( $args + array( 'pg' => $page - 1 ) ) ); ?>">上一页</a><?php endif; ?>
				<span><?php echo esc_html( $page . ' / ' . $pages ); ?></span>
				<?php if ( $page < $pages ) : ?><a href="<?php echo esc_url( coverage_url( $args + array( 'pg' => $page + 1 ) ) ); ?>">下一页</a><?php endif; ?>
			</nav>
		<?php endif; ?>
	</section>
	<?php
}

function render_coverage_screen(): void {
	$state = coverage_state();
	$total = count( $state['queue'] ?? array() );
	$cursor = $state['cursor'] ?? 0;
	$pending = $total > $cursor;
	$links = '1' === query_value( 'links' );
	$ready = ! $pending && $total && ! empty( $state['links_version'] );
	?>
	<div class="wrap llq-workspace llq-site-audit llq-coverage">
		<?php render_seo_navigation( 'audit' ); ?>
		<div class="llq-page-intro">
			<?php render_workspace_header( 'seo', $links ? '网站检查 / 内链与死链' : '网站检查 / 公开网址检查' ); ?>
			<a href="<?php echo esc_url( audit_screen_url() ); ?>">← 返回基础检查</a>
		</div>
		<nav class="llq-coverage-filters" aria-label="公开网址报告">
			<a <?php if ( ! $links ) { echo 'aria-current="page"'; } ?> href="<?php echo esc_url( coverage_url() ); ?>">标题与描述</a>
			<a <?php if ( $links ) { echo 'aria-current="page"'; } ?> href="<?php echo esc_url( site_links_url() ); ?>">内链与死链</a>
		</nav>
		<?php if ( $state && empty( $state['comparison_version'] ) ) : ?>
			<p class="description">这是旧版采样，部分标题、商品属性和空分类线索尚未采集。重新运行公开网址检查后可核对。</p>
		<?php endif; ?>
		<?php if ( $links && $ready ) { render_site_links( $state ); echo '</div>'; return; } ?>
		<section class="llq-panel">
			<h2><?php echo $links ? '先完成公开网址检查' : '对照访客看到的标题、描述与图片'; ?></h2>
			<?php if ( $links ) : ?><p>检查后可查看正文、导航和目录的入链，另行检查死链。旧版报告需重新采样。</p><?php endif; ?>
			<?php if ( ! $state ) : ?><p>匿名检查首页、文章、页面、商品、分类和目录。只保存个人报告，不修改网站。</p><?php endif; ?>
			<?php if ( ! empty( $state['more'] ) || ! empty( $state['window'] ) ) : ?>
				<p>当前第 <?php echo (int) $state['window'] + 1; ?> 段 · 按编号分段，首页和类型归档每段重查。只对本段比较重名和内链，下一段将替换当前报告。内容增删后请从头复查。</p>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-llq-coverage data-report="<?php echo esc_url( $links ? site_links_url() : coverage_url() ); ?>">
				<?php if ( $links ) : ?><input type="hidden" name="links" value="1"><?php endif; ?>
				<?php wp_nonce_field( 'llq_coverage', '_llq_coverage_nonce', false ); ?>
				<input type="hidden" name="action" value="llq_coverage">
				<input type="hidden" name="run" value="<?php echo esc_attr( $state['run'] ?? '' ); ?>">
				<input type="hidden" name="cursor" value="<?php echo esc_attr( $cursor ); ?>">
				<input type="hidden" name="command" value="<?php echo $pending ? 'next' : 'start'; ?>">
				<button type="submit" class="button button-primary"><?php echo $pending ? '继续检查' : ( $state ? '重新检查公开网址' : '开始检查公开网址' ); ?></button>
				<?php if ( ! $pending && ! empty( $state['more'] ) ) : ?><button type="submit" name="advance" value="1" class="button">检查下一段</button><?php endif; ?>
				<button type="button" class="button" data-stop hidden>暂停检查</button>
				<?php if ( $pending ) : ?><button type="submit" class="button" name="restart" value="1">重新开始</button><?php endif; ?>
				<progress aria-label="公开网址检查进度" value="<?php echo esc_attr( $cursor ); ?>" max="<?php echo esc_attr( max( 1, $total ) ); ?>"></progress>
				<span role="status"><?php echo esc_html( ! $state ? coverage_empty_label( '尚未采样' ) : ( $pending ? '已暂停' : '本轮结束' ) . " · $cursor / $total 项" ); ?></span>
			</form>
			<?php if ( $state ) : ?><small>本轮报告保留至 <?php echo esc_html( wp_date( 'm-d H:i', $state['expires'] ) ); ?>，重新开始会替换报告。</small><?php endif; ?>
			<details class="llq-coverage-help"><summary>检查范围与报告时效</summary>
				<p>按 WordPress 注册的公开类型列出首页、内容、类型目录和非空分类与标签。排除草稿、私密、密码保护和构建器模板。作者归档和零内容分类不在本轮主动抓取范围。分页与实际链接到的空分类可在「内链与死链」补查。这里不遍历搜索、作者页及未注册的路由。含 noindex 或规范网址指向别处的响应不参与重名比较。</p>
				<p>每批最多 2 项，离开页面即暂停。单轮最多 2,000 项正文和 1,000 个分类或标签，另计首页与类型目录。样本仅反映检查时的输出，报告自开始起保留一小时，重新开始会替换个人报告。</p>
			</details>
			<?php foreach ( $state['notes'] ?? array() as $note ) { workspace_message( $note, 'warning' ); } ?>
		</section>
		<?php if ( $state && ! $links ) { render_coverage_results( $state ); } ?>
	</div>
	<?php
}
