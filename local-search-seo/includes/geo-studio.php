<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/** Only carry a bounded, re-authorized selection. GET never starts a check. */
function geo_list_selection(): array {
	if ( ! current_user_can( 'manage_options' ) ) { return array(); }
	$value = query_value( 'geo_ids' );
	if ( ! preg_match( '/^[1-9][0-9]{0,17}(?:,[1-9][0-9]{0,17}){0,2}$/D', $value ) ) { return array(); }
	$selected = array();
	foreach ( array_unique( explode( ',', $value ) ) as $token ) {
		$id = (int) $token;
		if ( current_user_can( 'edit_post', $id ) && in_array( get_post_type( $id ), audit_content_types(), true ) && route_public_post( $id ) ) {
			$selected[$id] = wp_strip_all_tags( get_the_title( $id ) ?: '无标题内容' );
		}
	}
	return $selected;
}

function geo_list_state( string $search, array $selected ): array {
	$page = min( 100000, max( 1, absint( query_value( 'geo_page' ) ) ) );
	$args = array();
	if ( $page > 1 ) { $args['geo_page'] = $page; }
	if ( '' !== $search ) { $args['geo_search'] = rawurlencode( $search ); }
	if ( '1' === query_value( 'geo_review' ) ) { $args['geo_review'] = '1'; }
	if ( $selected ) { $args['geo_ids'] = implode( ',', array_keys( $selected ) ); }
	return $args;
}

/** Only remove duplicate display rows. Never discard differing evidence or change inspection records. */
function geo_pair_evidence( array &$saved, array $public ): array {
	$key = static function ( $row ) {
		$text = $row['evidence'];
		if ( ! empty( $row['quote'] ) && ! empty( $row['location'] ) ) {
			$text = str_replace( $row['location'] . ' · ' . $row['quote'], $row['quote'], $text );
		}
		return serialize( array( $row['status'], $row['rule'] ?? '', $row['label'], $text, $row['source'] ?? '', $row['other'] ?? '' ) );
	};
	$keys = array();
	foreach ( $saved as $i => $row ) { $keys[ $key( $row ) ][] = $i; }
	$only = array();
	foreach ( $public as $row ) {
		$match = $key( $row );
		if ( empty( $keys[$match] ) ) { $only[] = $row; continue; }
		$i = array_shift( $keys[$match] );
		$saved[$i]['also_public'] = $row['location'] ?? '';
	}
	return $only;
}

function geo_studio_tabs( int $id, array $state, array $posts = array() ): void {
	echo '<nav class="llq-g-tabs" aria-label="GEO 优化">';
	echo '<a href="' . esc_url( add_query_arg( $state, geo_url() ) ) . '"' . ( ! $id ? ' aria-current="page"' : '' ) . '>网站检查</a>';
	if ( $id ) {
		echo '<a aria-current="page" href="' . esc_url( add_query_arg( $state, geo_url( $id ) ) ) . '">内容优化</a>';
	} elseif ( $posts ) {
		echo '<details class="llq-g-picker"><summary>内容优化</summary><div><strong>选择本页内容</strong>';
		foreach ( $posts as $post ) {
			echo '<a href="' . esc_url( add_query_arg( $state, geo_url( $post->ID ) ) ) . '">' . esc_html( get_the_title( $post ) ?: '无标题内容' ) . '</a>';
		}
		echo '</div></details>';
	}
	echo '</nav>';
}

function geo_badge( array $result ): void {
	echo '<span class="llq-g-badge llq-g-' . esc_attr( $result[0] ) . '">' . esc_html( $result[1] ) . '</span>';
}

/** Read one short page at a time. No background crawler or persisted shadow catalogue. */
function geo_studio_list( string $search, int $id ): void {
	$page = min( 100000, max( 1, absint( query_value( 'geo_page' ) ) ) );
	// WP_Query uses a fallback capability for mixed post types. Filter by each actual object's edit permission.
	$types = array_filter( audit_content_types(), static function ( $type ) {
		$object = get_post_type_object( $type );
		return $object && current_user_can( $object->cap->edit_posts );
	} );
	if ( ! $types ) { workspace_empty( '暂无可编辑的内容类型', '请检查当前账号的编辑权限。' ); return; }
	$others = array_filter( $types, static function ( $type ) { return current_user_can( get_post_type_object( $type )->cap->edit_others_posts ); } );
	$query = new \WP_Query( array(
		'post_type' => array_values( $types ), 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ),
		'posts_per_page' => 8, 'paged' => $page, 'orderby' => array( 'modified' => 'DESC', 'ID' => 'DESC' ),
		's' => $search, 'search_columns' => array( 'post_title' ), 'ignore_sticky_posts' => true,
		'author' => $others ? '' : get_current_user_id(),
	) );
	$posts = array_values( array_filter( $query->posts, static function ( $candidate ) {
		return current_user_can( 'edit_post', $candidate->ID );
	} ) );
	$samples = geo_light_samples();
	$admin = current_user_can( 'manage_options' );
	$selected = geo_list_selection();
	$state = geo_list_state( $search, $selected );
	geo_studio_tabs( 0, $state, $posts );
	if ( $id ) { workspace_message( '无法打开此内容。请检查编号、内容类型和编辑权限。', 'warning' ); }
	?>
	<section class="llq-panel llq-g-index" data-geo-carried="<?php echo esc_attr( wp_json_encode( array_values( $selected ) ) ); ?>">
		<div class="llq-g-bar">
			<form method="get" class="llq-g-search">
				<input type="hidden" name="page" value="local-search-seo-geo-compose">
				<input type="search" name="geo_search" placeholder="搜索标题" aria-label="搜索内容标题" value="<?php echo esc_attr( $search ); ?>">
				<button type="submit" class="button">搜索</button>
				<?php if ( '' !== $search ) : ?><a href="<?php echo esc_url( geo_url() ); ?>" data-geo-clear-search>清空</a><?php endif; ?>
			</form>
			<details class="llq-g-id"><summary>按编号打开</summary>
				<form method="get"><input type="hidden" name="page" value="local-search-seo-geo-compose">
				<input name="post_id" type="number" aria-label="内容编号" placeholder="内容编号" min="1" required><button class="button">打开</button></form>
			</details>
			<?php if ( $posts ) : ?><label hidden data-geo-filter><input type="checkbox" <?php checked( isset( $state['geo_review'] ) ); ?>> 只看本页待处理和待核对</label><?php endif; ?>
		</div>
		<?php if ( $posts ) : ?>
		<div class="llq-g-table">
			<div class="llq-g-tr llq-g-head"><span>页面</span><span>GEO 状态</span><span>检查摘要</span><span>操作</span></div>
			<?php foreach ( $posts as $post ) :
				$ready = $admin && route_public_post( $post->ID );
				$result = geo_light_result( $post, $samples );
				$url = add_query_arg( $state, geo_url( $post->ID ) );
				$type = get_post_type_object( $post->post_type );
				?>
				<div class="llq-g-tr" data-geo-tone="<?php echo esc_attr( $result[0] ); ?>">
					<div class="llq-g-name">
						<?php if ( $ready ) : ?><input type="checkbox" data-geo-select disabled <?php checked( isset( $selected[$post->ID] ) ); ?> data-title="<?php echo esc_attr( wp_strip_all_tags( get_the_title( $post ) ?: '无标题内容' ) ); ?>" value="<?php echo (int) $post->ID; ?>" aria-label="<?php echo esc_attr( '选择 ' . get_the_title( $post ) ); ?>"><?php endif; ?>
						<div><a href="<?php echo esc_url( $url ); ?>"><strong><?php echo esc_html( get_the_title( $post ) ?: '无标题内容' ); ?></strong></a>
						<small><?php echo esc_html( ( $type->labels->singular_name ?? $post->post_type ) . ' · #' . $post->ID ); ?></small></div>
					</div>
					<div><?php geo_badge( $result ); ?></div>
					<div class="llq-g-evidence"><?php echo esc_html( preg_replace( '/^已保存正文 · /u', '', $result[2][0] ?? '' ) ); ?></div>
					<a class="llq-g-go" href="<?php echo esc_url( $url ); ?>">检查内容 <span aria-hidden="true">→</span></a>
				</div>
			<?php endforeach; ?>
		</div>
		<p data-geo-none hidden role="status">本页没有待处理或待核对的内容。</p>
		<?php else : ?>
			<p>本页未找到可编辑的内容。请调整搜索条件或使用内容编号。</p>
		<?php endif; ?>
		<div class="llq-g-bar llq-g-foot">
			<?php if ( $admin && ( $posts || $selected ) ) : ?>
			<form hidden data-geo-compare method="get">
				<input type="hidden" name="page" value="local-search-seo-inspect">
				<input type="hidden" name="ids" value="<?php echo esc_attr( implode( ',', array_keys( $selected ) ) ); ?>"><input type="hidden" name="check_index" value="1">
				<button class="button" type="submit" disabled>公开复检</button><span aria-live="polite">最多选 3 页对比</span>
				<div data-geo-picked></div>
				<button type="button" class="button-link" data-geo-reset hidden>清空选择</button>
			</form>
			<?php endif;
			if ( $query->max_num_pages > 1 || $page > 1 ) {
				echo '<nav aria-label="检查列表分页">';
				foreach ( array( -1 => '上一页', 1 => '下一页' ) as $step => $text ) {
					if ( $page + $step < 1 || ( $step > 0 && $page >= $query->max_num_pages ) ) { continue; }
					echo '<a class="button" href="' . esc_url( add_query_arg( array( 'geo_page' => $page + $step ) + $state, geo_url() ) ) . '">' . esc_html( $text ) . '</a> ';
				}
				echo esc_html( '第 ' . $page . ' 页' ) . '</nav>';
			} ?>
		</div>
	</section>
	<?php
}

/** Evidence, not an inferred provider score. Keep input paths out of the editor URL. */
function geo_studio_issues( \WP_Post $post, array $items, bool $editor = false ): void {
	$priority = 0;
	$more = false;
	foreach ( $items as $item ) {
		if ( ! $more && $priority && ( '通过' === $item['status'] || $priority >= 3 ) ) {
			echo '<details class="llq-g-more"><summary>其他检查与原文 · ' . (int) ( count( $items ) - $priority ) . '</summary>';
			$more = true;
		}
		++$priority;
		$advice = geo_next_step( $item + array( 'action' => 'edit' ) );
		$quote = $item['quote'] ?? '';
		echo '<article class="llq-g-item"><div class="llq-g-top">';
		$hint = in_array( $item['rule'] ?? '', array( 'reader:link', 'reader:lead' ), true );
		geo_badge( $hint ? array( 'neutral', '线索' ) : array( array( '通过' => 'good', '待核对' => 'review', '待处理' => 'urgent' )[ $item['status'] ] ?? 'neutral', $item['status'] ) );
		if ( isset( $item['also_public'] ) ) {
			echo '<small class="llq-g-match">' . esc_html( '公开页面相同' . ( $item['also_public'] ? ' · ' . $item['also_public'] : '' ) ) . '</small>';
		}
		echo '<strong>' . esc_html( $item['label'] ) . '</strong></div>';
		echo '<blockquote>' . esc_html( $item['evidence'] ) . '</blockquote>';
		if ( $advice ) { echo '<p>' . esc_html( $advice ) . '</p>'; }
		if ( ! empty( $item['source'] ) ) { echo '<a href="' . esc_url( $item['source'] ) . '" target="_blank" rel="noopener noreferrer">查看资料 ↗</a> '; }
		if ( 'questions' === ( $item['action'] ?? '' ) ) {
			echo '<a href="' . esc_url( geo_url( $post->ID ) . '#llq-geo-published' ) . '">核对已有问答</a>';
		}
		if ( $quote ) {
			foreach ( array_unique( array_filter( array( $quote, $item['other'] ?? '' ) ) ) as $number => $fragment ) {
				$key = substr( hash( 'sha256', $fragment ), 0, 16 );
				$label = $number ? '定位另一处' : '定位原文';
				if ( $editor ) {
					echo '<button type="button" class="button-link" data-geo-quote="' . esc_attr( $fragment ) . '" data-geo-key="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</button> ';
				} else {
					$url = add_query_arg( array( 'llq_panel' => 'geo', 'llq_geo_line' => $key ), get_edit_post_link( $post->ID, 'raw' ) );
					echo '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a> ';
				}
			}
			if ( $editor ) { echo '<span role="status" class="llq-g-feedback"></span>'; }
		}
		echo '</article>';
	}
	if ( $more ) { echo '</details>'; }
}

function geo_studio_panel( \WP_Post $post, array $report, array $samples, bool $editor = false ): void {
	$context = $report['context'];
	$result = geo_light_result( $post, $samples, $report );
	$items = geo_page_items( $report );
	$sample = $samples[$post->ID] ?? array();
	$public_items = geo_prioritize( (array) ( $sample['geo_findings'] ?? array() ) );
	$distinct = geo_pair_evidence( $items, $public_items );
	$id = (int) $post->ID;
	$can_check = current_user_can( 'manage_options' ) && route_public_post( $id );
	$reader = $report['reader'] ?? array();
	?>
	<div class="llq-g-report" data-geo-post="<?php echo (int) $id; ?>">
		<div class="llq-g-bar">
			<div class="llq-g-top">
				<h3><?php echo esc_html( $editor ? 'GEO 内容检查' : ( get_the_title( $post ) ?: '无标题内容' ) ); ?></h3>
				<?php geo_badge( $result ); ?>
			</div>
			<div class="llq-g-actions">
				<?php if ( $editor ) : ?>
					<a href="<?php echo esc_url( geo_url( $id ) ); ?>" class="button" target="_blank" rel="noopener">内容优化 ↗</a>
				<?php else : ?>
					<a class="button" href="<?php echo esc_url( add_query_arg( 'llq_panel', 'geo', get_edit_post_link( $id, 'raw' ) ) ); ?>">编辑原页面</a>
				<?php endif; ?>
				<?php if ( $can_check ) : ?>
					<a class="button button-primary" target="_blank" rel="noopener" href="<?php echo esc_url( inspection_url( array( 'ids' => $id, 'check_index' => 1 ) ) ); ?>">复检公开页面 ↗</a>
				<?php endif; ?>
			</div>
		</div>
		<div class="llq-g-meta">
			<?php
			$meta = array( entity_choices( $id )[ $context['kind'] ] ?? '页面', $report['source'] );
			if ( $reader ) { $meta[] = $reader['blocks'] . ' 个内容片段'; }
			if ( ! empty( $reader['questions'] ) ) { $meta[] = '问题标题 ' . $reader['questions'] . ' 处，已定位文字 ' . $reader['answers'] . ' 处'; }
			echo esc_html( implode( ' · ', $meta ) );
			?>
		</div>
		<?php
		if ( $report['builder'] ) { echo '<p class="description">构造器动态内容以公开页面复检为准。</p>'; }
		if ( ( ! $items && ! $public_items ) || ( 'neutral' === $result[0] && empty( $reader['issues'] ) && ! $sample ) ) {
			echo '<p>' . esc_html( $result[2][0] ?? '暂无可对照的信息。' ) . '</p>';
		}
		geo_studio_issues( $post, $items, $editor );
		if ( $sample ) {
			echo '<div class="llq-g-live"><h4>公开页面 · ' . esc_html( wp_date( 'Y-m-d H:i', $sample['time'] ) ) . '</h4>';
			if ( count( $distinct ) < count( $public_items ) ) {
				echo '<p>' . esc_html( sprintf( '%d 项与已保存内容相同，已在上方标注。', count( $public_items ) - count( $distinct ) ) ) . '</p>';
			}
			geo_studio_issues( $post, $distinct, $editor );
			foreach ( (array) ( $sample['geo'] ?? array() ) as $observation ) {
				if ( preg_match( '/^(?:WARNING|UNKNOWN) · (.+)$/u', $observation, $message ) ) { echo '<p>' . esc_html( $message[1] ) . '</p>'; }
			}
			$hops = $sample['index_review']['rows'] ?? array();
			if ( $hops ) {
				echo '<details class="llq-g-more"><summary>搜索访问与训练偏好</summary>';
				foreach ( $hops as $hop ) {
					if ( count( $hops ) > 1 ) { echo '<p>' . esc_html( $hop['hop'] ) . '</p>'; }
					foreach ( geo_access_labels() as $agent => $name ) {
						if ( isset( $hop['rules'][$agent] ) ) { echo '<p><strong>' . esc_html( $name ) . '</strong> · ' . esc_html( $agent . ' · ' . $hop['rules'][$agent] ) . '</p>'; }
					}
				}
				echo '<p>仅核对 robots.txt 路径规则，实际收录未知。限制训练不会扣分。</p></details>';
			}
			echo '<a href="' . esc_url( inspection_url() ) . '">查看完整复检记录</a></div>';
		} elseif ( $can_check ) {
			$reason = '尚无一小时内的有效公开样本。';
			foreach ( output_recent_report() as $last ) {
				if ( $id !== (int) ( $last['id'] ?? 0 ) ) { continue; }
				if ( ! empty( $last['needs_recheck'] ) ) { $reason = '内容或设置已变更，请重新复检。'; }
				elseif ( '已验证' !== ( $last['status'] ?? '' ) ) { $reason = '上次未验证。' . ( $last['note'] ?? '请查看复检记录。' ); }
				break;
			}
			echo '<p class="llq-g-live">公开页面 · ' . esc_html( $reason ) . '</p>';
		}
		?>
	</div>
	<?php
	if ( ! $editor ) {
		if ( ! empty( $context['record'] ) ) { render_product_record( $context['record'] ); }
		echo '<details class="llq-g-more"><summary>正文检测记录</summary>';
		render_geo_observations( $report['observations'] );
		echo '</details>';
		if ( ! $report['builder'] && empty( $reader['directory'] ) && '' !== trim( $post->post_content ) ) { AI\render_tools( $post, 'geo' ); }
	}
}
