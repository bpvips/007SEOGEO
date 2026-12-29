<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

function site_links_url( string $tab = 'pages', int $page = 1 ): string {
	return coverage_url( array( 'links' => 1, 'view' => $tab, 'pg' => $page ) );
}

function site_links_sources( array $sources, array $nodes ): void {
	foreach ( $sources as $evidence ) {
		$source = $nodes[$evidence['source']];
		$edit = coverage_edit_link( $source['object'] );
		?>
		<div class="llq-link-source">
			<a href="<?php echo esc_url( $source['final'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $source['title'] ); ?></a>
			<?php if ( $edit ) : ?><a href="<?php echo esc_url( $edit ); ?>">编辑来源页</a><?php endif; ?>
			<small><?php echo esc_html( implode( '、', array_keys( $evidence['areas'] ) ) . ' · ' . ( $evidence['text'] ?: '无文字链接' ) . ( $source['fresh'] ? '' : ' · 时效未验证' ) ); ?></small>
			<small><?php echo esc_html( $source['final'] ); ?></small>
		</div>
		<?php
	}
}

function site_links_page_row( array $page, array $nodes ): void {
	$edit = coverage_edit_link( $page['object'] );
	$depth = null === $page['depth'] ? '当前样本未见首页路径' : ( $page['depth'] ? '首页出发 · 最少 ' . $page['depth'] . ' 次点击' : '首页' );
	?>
	<article class="llq-coverage-row">
		<div>
			<strong><?php echo esc_html( $page['title'] ); ?></strong>
			<a class="llq-coverage-url" href="<?php echo esc_url( $page['final'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $page['final'] ); ?></a>
			<small><?php echo esc_html( $page['label'] . ' · ' . wp_date( 'm-d H:i:s', $page['time'] ) . ( $page['fresh'] ? '' : ' · 时效未验证' ) ); ?></small>
			<?php if ( ! $page['fresh'] ) : ?>
				<small><?php echo esc_html( isset( $page['pagination'] ) ? '分页样本缺少回源证据。可在单页复检中另查页头凭据。' : freshness_note( $page ) ); ?></small>
			<?php endif; ?>
		</div>
		<div>
			<?php if ( $page['map_only'] ) : ?><strong>本轮仅见网站地图入链</strong><p>请核对分类或相关文章是否能直接打开此页。</p><?php endif; ?>
			<?php if ( $page['candidate'] ) { echo wp_kses_post( workspace_status( '待核对' ) ) . ' <strong>疑似孤立页</strong>'; } ?>
			<p><?php echo esc_html( sprintf( '公开入链来自 %d 页 · 链向 %d 个网址', $page['in'], $page['out'] ) ); ?></p>
			<small><?php echo esc_html( $depth . ( $page['noindex'] ? ' · noindex' : '' ) . ( $page['alternate'] ? ' · 另有规范地址' : '' ) ); ?></small>
			<?php foreach ( $page['pagination']['notes'] ?? array() as $note ) : ?>
				<small><?php echo esc_html( $note ); ?></small>
			<?php endforeach; ?>
			<?php if ( $page['depth'] >= 2 ) :
				$trail = array();
				$parent = $page['parent'];
				while ( null !== $parent && isset( $nodes[$parent] ) && count( $trail ) < 20 ) {
					$trail[] = $parent;
					$parent = $nodes[$parent]['parent'];
				}
				?>
				<details><summary>查看最短路径</summary>
					<?php if ( null !== $parent ) { echo '… → '; } ?>
					<?php foreach ( array_reverse( $trail ) as $step ) : ?>
						<a href="<?php echo esc_url( $nodes[$step]['final'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $nodes[$step]['title'] ); ?></a> →
					<?php endforeach; ?>当前页
				</details>
			<?php endif; ?>
			<?php if ( $page['indexed'] && ! $page['candidate'] ) : ?><p><?php echo $page['body_in'] ? '已保存的正文中有入链。' : '已保存的正文中未见入链。'; ?></p><?php endif; ?>
			<?php if ( $page['sources'] ) : ?>
				<details><summary><?php echo esc_html( '查看来源 · ' . implode( '、', array_keys( $page['areas'] ) ) ); ?></summary>
					<?php site_links_sources( $page['sources'], $nodes ); ?>
				</details>
			<?php endif; ?>
		</div>
		<div>
			<?php if ( $page['indexed'] ) : ?><a href="<?php echo esc_url( audit_screen_url( array( 'audit_item' => $page['post'] ) ) . '#llq-link-advice' ); ?>">补链建议</a><?php endif; ?>
			<?php if ( $edit ) : ?><a href="<?php echo esc_url( $edit ); ?>">编辑原项</a><?php endif; ?>
			<a href="<?php echo esc_url( inspection_url( array( 'target' => $page['final'] ) ) ); ?>"><?php echo 2 === ( $page['pagination']['number'] ?? 0 ) ? '复检并识别分页类型' : '单页复检'; ?></a>
		</div>
	</article>
	<?php
}

/** Offer the same source evidence for entries already fetched in the main coverage scan. */
function site_links_archive_target( array $node ): array {
	return array(
		'url' => $node['final'], 'code' => 200, 'time' => $node['time'], 'fresh' => $node['fresh'],
		'object' => $node['object'], 'status' => '可访问', 'empty_term' => $node['empty_term'],
		'count' => $node['in'], 'sources' => $node['sources'],
	);
}

function site_links_target_row( array $target, array $nodes ): void {
	$code = $target['code'];
	$archive = 200 === $code && ! empty( $target['empty_term'] );
	$scope = $archive || in_array( $code, array( 404, 410 ), true ) ? map_exclusion_label( $target['url'] ) : '';
	$edit = $archive && preg_match( '/^term:[a-z0-9_-]+:[1-9][0-9]*$/D', $target['object'] ?? '' ) ? coverage_edit_link( $target['object'] ) : '';
	$path = 404 === $code ? site_link_probe_path( $target['url'] ) : '';
	?>
	<article class="llq-coverage-row">
		<div>
			<strong class="<?php echo '死链' === $target['status'] ? 'llq-link-error' : ''; ?>"><?php echo esc_html( $target['status'] . ( $code ? ' · HTTP ' . $code : '' ) ); ?></strong>
			<span class="llq-coverage-url"><?php echo esc_html( $target['url'] ); ?></span>
			<small><?php echo esc_html( $target['time'] ? wp_date( 'm-d H:i:s', $target['time'] ) : '未发起请求' ); ?></small>
		</div>
		<div>
			<?php if ( $archive ) : ?>
				<p><?php echo wp_kses_post( workspace_status( '待核对' ) ) . ' ' . esc_html( $target['empty_term'] ); ?></p>
				<?php if ( empty( $target['fresh'] ) ) : ?><small>页面时效未确认。本次记录缺少回源证据，请单页复检。</small><?php endif; ?>
			<?php endif; ?>
			<?php if ( '' !== $scope ) : ?>
				<p><?php echo esc_html( $scope ); ?>。地图排除不会移除页面上的链接，请核对下列来源。</p>
			<?php endif; ?>
			<details <?php if ( $archive || '死链' === $target['status'] ) { echo 'open'; } ?>>
				<summary><?php echo esc_html( sprintf( '来自 %d 页 · 查看链接位置', $target['count'] ) ); ?></summary>
				<?php site_links_sources( $target['sources'], $nodes ); ?>
			</details>
		</div>
		<div>
			<?php if ( $archive ) : ?>
				<a href="<?php echo esc_url( $target['url'] ); ?>" target="_blank" rel="noopener noreferrer">查看公开页面</a>
				<a href="<?php echo esc_url( inspection_url( array( 'target' => $target['url'] ) ) ); ?>">单页复检</a>
				<?php if ( $edit ) : ?><a href="<?php echo esc_url( $edit ); ?>">编辑分类或标签</a><?php endif; ?>
			<?php endif; ?>
			<?php if ( $path ) : ?><a href="<?php echo esc_url( maintenance_url( 'paths', array( 'source' => $path ) ) ); ?>">填写 301 规则</a><?php endif; ?>
			<?php if ( $code >= 300 && $code < 400 ) : ?><a href="<?php echo esc_url( inspection_url( array( 'target' => $target['url'] ) ) ); ?>">核对跳转</a><?php endif; ?>
		</div>
	</article>
	<?php
}

function render_link_health_form( array $state, array $stored, int $total ): void {
	$cursor = $stored['cursor'] ?? 0;
	$pending = $stored && $cursor < count( $stored['queue'] );
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-llq-coverage data-report="<?php echo esc_url( site_links_url( 'health' ) ); ?>">
		<?php wp_nonce_field( 'llq_link_health', '_llq_health_nonce', false ); ?>
		<input type="hidden" name="action" value="llq_link_health">
		<input type="hidden" name="parent" value="<?php echo esc_attr( $state['run'] ); ?>">
		<input type="hidden" name="run" value="<?php echo esc_attr( $stored['run'] ?? '' ); ?>">
		<input type="hidden" name="cursor" value="<?php echo esc_attr( $cursor ); ?>">
		<input type="hidden" name="command" value="<?php echo $pending ? 'next' : 'start'; ?>">
		<button class="button button-primary" type="submit"><?php echo $pending ? '继续查死链' : ( $stored ? '重新抽查死链' : '开始查死链' ); ?></button>
		<button class="button" type="button" data-stop hidden>暂停检查</button>
		<progress value="<?php echo esc_attr( $cursor ); ?>" max="<?php echo esc_attr( $total ); ?>" aria-label="补查进度"></progress>
		<span role="status"><?php echo esc_html( "额外检查 $cursor / $total 个本站目标" ); ?></span>
	</form>
	<?php
}

function render_site_links( array $state ): void {
	$report = site_link_report( $state );
	$nodes = $report['nodes'];
	$stored = link_health_state( $state );
	$paging = $report['paging'];
	$can_assess = ! $paging['incomplete'] && $report['ready'] && null !== $report['home'] && ! $report['limited'] && ! $report['missing'] && ! $state['notes'];
	$tabs = array( 'pages' => '全部页面', 'paging' => '目录分页', 'orphan' => '疑似孤立', 'map' => '仅网站地图', 'menu' => '仅导航或列表', 'far' => '首页路径 ≥ 3 次', 'unseen' => '未见首页路径',
		'health' => '链接检查', 'empty_term' => '空分类入口', 'broken' => '死链', 'redirect' => '跳转', 'unknown' => '未验证' );
	$ids = array_fill_keys( array_keys( $tabs ), array() );
	foreach ( $nodes as $i => $page ) {
		$ids['pages'][] = $i;
		if ( ! empty( $page['empty_term'] ) && $page['in'] ) { $ids['empty_term'][] = $i; }
		if ( isset( $page['pagination'] ) ) { $ids['paging'][] = $i; }
		if ( $page['candidate'] ) { $ids['orphan'][] = $i; }
		if ( $page['map_only'] ) { $ids['map'][] = $i; }
		if ( $page['in'] && ! array_diff( array_keys( $page['areas'] ), array( '导航', '列表' ) ) ) { $ids['menu'][] = $i; }
		if ( null === $page['depth'] ) { $ids['unseen'][] = $i; }
		elseif ( $page['depth'] >= 3 ) { $ids['far'][] = $i; }
	}
	$targets = $report['targets'];
	foreach ( $targets as $key => &$target ) {
		$probe = $stored['checked'][$key] ?? null;
		$code = $probe['code'] ?? $target['code'];
		$target['time'] = $probe['time'] ?? $target['time'];
		$target['code'] = $code;
		if ( in_array( $code, array( 404, 410 ), true ) ) {
			$target['status'] = '死链';
			$ids['broken'][] = $key;
		} elseif ( $code >= 300 && $code < 400 ) {
			$target['status'] = '跳转';
			$ids['redirect'][] = $key;
		} elseif ( $code >= 200 && $code < 300 ) {
			$target['status'] = '可访问';
			if ( 200 === $code && ! empty( $probe['empty_term'] ) ) {
				$target['empty_term'] = $probe['empty_term'];
				$target['object'] = $probe['object'] ?? '';
				$ids['empty_term'][] = $key;
			}
		} else {
			$target['status'] = null !== $code ? '未验证' : ( $target['probe'] ? '待检查' : '未抽查' );
			$ids['unknown'][] = $key;
		}
	}
	unset( $target );
	$ids['health'] = array_merge( $ids['broken'], $ids['redirect'], $ids['unknown'], array_diff( array_keys( $targets ), $ids['broken'], $ids['redirect'], $ids['unknown'] ) );
	$view = query_value( 'view' );
	if ( ! isset( $tabs[$view] ) ) { $view = 'pages'; }
	$pages = max( 1, (int) ceil( count( $ids[$view] ) / 20 ) );
	$paged = min( $pages, max( 1, (int) query_value( 'pg' ) ) );
	?>
	<section class="llq-panel llq-site-links" data-llq-links-run="<?php echo esc_attr( $state['run'] ); ?>">
		<h2>从首页能到达哪些页面？</h2>
		<p><?php echo esc_html( sprintf( '已分析 %d 个公开页面。', count( $nodes ) ) );
			if ( null !== $report['home'] ) { echo esc_html( sprintf( '有 %d 页未见首页路径。', count( $ids['unseen'] ) ) ); }
			echo esc_html( $can_assess ? sprintf( '疑似孤立 %d 页。', count( $ids['orphan'] ) ) : '孤立页暂未判定。' ); ?>
			菜单和目录也算入口。</p>
		<?php if ( $paging['added'] ) : ?><p><?php echo esc_html( sprintf( '已合并 %d 个从首页实际链接到的目录分页。', $paging['added'] ) ); ?></p><?php endif; ?>
		<?php if ( $paging['uncertain'] ) : ?><p><?php echo esc_html( sprintf( '其中 %d 页的缓存时效未确认。路径仅供核对，暂不判定孤立页。', $paging['uncertain'] ) ); ?></p><?php endif; ?>
		<?php if ( $paging['gaps'] ) : ?>
			<p role="status">分页尚未查全，暂不判定孤立页。请补查以下入口（最多显示五处）。</p>
			<?php foreach ( $paging['gaps'] as $url => $reason ) : ?>
				<p class="llq-coverage-url"><?php echo esc_html( $url . ' · ' . $reason ); ?></p>
			<?php endforeach; ?>
		<?php endif; ?>
		<?php render_link_sampler( public_link_history( true ), ! empty( $paging['gaps'] ), site_links_url( $view, $paged ), (string) array_key_first( $paging['gaps'] ) ); ?>
		<?php if ( ! $report['ready'] ) : ?>
			<p>要筛出疑似孤立页，请先<a href="<?php echo esc_url( audit_screen_url() ); ?>">完成基础检查</a>，再回来核对已保存的正文入链。</p>
		<?php endif; ?>
		<?php if ( null === $report['home'] ) : ?><p>首页未读取成功，无法计算首页路径或判定孤立候选。</p><?php endif; ?>
		<?php if ( $report['unverified'] ) : ?><p><?php echo esc_html( sprintf( '已读取但时效未验证 %d 页，读取失败 %d 页，跳过 %d 页。路径和孤立候选仅供复核。', $report['reads']['uncertain'], $report['reads']['failed'], $report['reads']['skipped'] ) ); ?></p><?php endif; ?>
		<?php if ( $report['limited'] || $report['missing'] || $state['notes'] ) : ?><p role="status">采样不完整或达到上限。暂停孤立页判定，请在标题与描述页核对范围。</p><?php endif; ?>
		<h3>检查链接是否有效</h3>
		<p>复用已采样的响应，补查其余本站目标。只将 HTTP 404、410 记作死链。</p>
		<?php if ( $ids['empty_term'] && 'empty_term' !== $view ) : ?>
			<p><a href="<?php echo esc_url( site_links_url( 'empty_term' ) ); ?>"><?php echo esc_html( sprintf( '%d 个栏目入口待核对', count( $ids['empty_term'] ) ) ); ?></a> · 页面可访问，请核对列表和来源页。</p>
		<?php endif; ?>
		<?php if ( $report['queue'] && ! $report['missing'] ) { render_link_health_form( $state, $stored, count( $report['queue'] ) ); } ?>
		<details class="llq-coverage-help"><summary>范围与限制</summary>
			<p>同一来源重复指向同一页面只计一次，最多展示 5 个来源。点击次数按本轮覆盖结果和近一小时的可用分页样本计算。仅合并能沿真实链接到达的分页，不凭页码推测入口。脚本生成的链接需人工核对。无入链仍需人工确认。noindex、另有规范地址或缺少有效基础索引的页面不列为孤立候选。</p>
			<p>每页最多解析 1,500 个链接，保留最多 200 个不同目标及约 48 KB 摘要。整轮保留最多 8 MB 链接摘要，最多分析 40,000 条关系，链接检查列出前 500 个异常或未覆盖目标，按顺序补查前 100 个符合条件的地址。排除站外、敏感路径和额外查询参数，不跟随补查跳转。</p>
			<p>报告随公开检查到期。修正链接后请<a href="<?php echo esc_url( coverage_url() ); ?>">重新采样</a>。补查不会写入 301 规则或修改文章。</p>
		</details>
		<nav class="llq-coverage-filters" aria-label="内链分析筛选">
			<?php foreach ( $tabs as $key => $label ) : ?>
				<a <?php if ( $view === $key ) { echo 'aria-current="page"'; } ?> href="<?php echo esc_url( site_links_url( $key ) ); ?>"><?php echo esc_html( $label . ' ' . ( 'orphan' === $key && ! $can_assess ? '—' : count( $ids[$key] ) ) ); ?></a>
			<?php endforeach; ?>
		</nav>
		<?php if ( 'empty_term' === $view ) : ?><p>只列有来源链接且返回 HTTP 200 的分类或目录。直接关联数为零时，子分类仍可能有内容。列表提示暂无内容时，请核对筛选与模板。可用「查死链」补查尚未采样的本站入口。</p><?php endif; ?>
		<?php if ( 'map' === $view ) : ?><p>仅发现来自疑似 HTML 网站地图的入链。按来源页标题和路径识别，包含该页的导航链接。仍计入可达路径，不算孤立。请核对未采样的分页、筛选和动态入口。</p><?php endif; ?>
		<?php if ( 'orphan' === $view && $ids[$view] ) : ?><p>这些页面在已保存的正文和本轮公开样本中都未见其他页面链接。先核对未采样的入口，再查看补链建议。</p><?php endif; ?>
		<?php if ( ! $ids[$view] ) { echo '<p>本轮当前筛选下没有记录。</p>'; } ?>
		<?php foreach ( array_slice( $ids[$view], ( $paged - 1 ) * 20, 20 ) as $index ) {
			if ( is_int( $index ) && 'empty_term' === $view ) { site_links_target_row( site_links_archive_target( $nodes[$index] ), $nodes ); }
			elseif ( is_int( $index ) ) { site_links_page_row( $nodes[$index], $nodes ); }
			else { site_links_target_row( $targets[$index], $nodes ); }
		} ?>
		<?php if ( $pages > 1 ) : ?>
			<nav class="llq-coverage-filters" aria-label="内链分析分页">
				<?php if ( $paged > 1 ) : ?><a href="<?php echo esc_url( site_links_url( $view, $paged - 1 ) ); ?>">上一页</a><?php endif; ?>
				<span><?php echo esc_html( $paged . ' / ' . $pages ); ?></span>
				<?php if ( $paged < $pages ) : ?><a href="<?php echo esc_url( site_links_url( $view, $paged + 1 ) ); ?>">下一页</a><?php endif; ?>
			</nav>
		<?php endif; ?>
	</section>
	<?php
}
