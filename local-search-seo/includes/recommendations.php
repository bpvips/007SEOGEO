<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/** Bounded, deterministic phrases. Do not send drafts anywhere or infer search volume. */
function focus_suggestions( \WP_Post $post ): array {
	if ( ! current_user_can( 'edit_post', $post->ID ) || '' !== $post->post_password || 'private' === $post->post_status ) { return array(); }
	$choices = array();
	$add = static function ( $phrase, $origin ) use ( &$choices ) {
		$phrase = trim( seo_plain_text( (string) $phrase ) );
		$key = seo_title_key( $phrase );
		if ( mb_strlen( $key ) < 2 || mb_strlen( $key ) > 60 || ! preg_match( '/\p{L}/u', $key )
			|| preg_match( '/^(首页|更多|查看详情|未命名|自动草稿|auto draft|home|untitled|details)$/iuD', $key )
			|| preg_match( '~https?://|@|\[.+\]~iu', $key ) ) { return; }
		if ( ! isset( $choices[$key] ) ) { $choices[$key] = array( 'text' => $phrase, 'source' => $origin ); }
	};
	$title = wp_strip_all_tags( $post->post_title );
	$parts = preg_split( '/[|｜：:，,！!？?—–【】（）]+|\s+-\s+/u', $title ) ?: array();
	if ( 'product' === entity_kind( $post->ID ) ) {
		$data = product_record( $post );
		if ( ! $data['conflicts'] && $data['model'] && entity_contains( $title, $data['model'] ) ) {
			$add( trim( ( $data['brand'] ?? '' ) . ' ' . $data['model'] ), '商品型号' );
		}
	}
	foreach ( $parts as $part ) { $add( $part, '页面标题' ); }
	if ( strlen( $post->post_content ) <= 524288 && class_exists( '\DOMDocument' ) ) {
		$doc = new \DOMDocument();
		if ( @$doc->loadHTML( '<?xml encoding="UTF-8"?><html><body>' . $post->post_content . '</body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING ) ) {
			$xpath = new \DOMXPath( $doc );
			$body = $doc->getElementsByTagName( 'body' )->item( 0 );
			if ( $body ) {
				remove_noncontent_nodes( $xpath, $body );
				foreach ( $xpath->query( './/h2|.//h3|.//strong|.//b', $body ) as $element ) {
					if ( count( $choices ) >= 6 ) { break; }
					$add( $element->textContent, '正文标题或重点文字' );
				}
				$intro = $xpath->query( './/p', $body )->item( 0 );
				if ( $intro && preg_match( '/^(.{2,30}?)(?:是|指的是|包括|用于|\s+(?:is|are)\s)/iu', trim( $intro->textContent ), $match ) ) {
					$add( $match[1], '正文开头' );
				}
			}
		}
	}
	return array_slice( array_values( $choices ), 0, 5 );
}

function focus_stamp( \WP_Post $post ): string {
	return wp_hash( serialize( array( get_current_blog_id(), get_current_user_id(), $post->ID, $post->post_title,
		$post->post_content, $post->post_excerpt, $post->post_modified_gmt, get_permalink( $post ), meta_value( $post->ID, 'focus_edit_stamp' ) ) ) );
}

function render_focus_choices( int $id ): void {
	$post = get_post( $id );
	if ( ! $post || ! in_array( $post->post_status, array( 'publish', 'draft', 'pending', 'future' ), true ) ) { return; }
	$choices = focus_suggestions( $post );
	if ( ! $choices ) { return; }
	echo '<details class="llq-focus-choices"' . ( '' === meta_value( $id, 'focus' ) ? ' open' : '' ) . '><summary>从现有内容选择目标词</summary>';
	foreach ( $choices as $choice ) {
		echo '<button type="button" class="button button-small" data-focus-choice title="' . esc_attr( $choice['source'] ) . '">' . esc_html( $choice['text'] ) . '</button> ';
	}
	echo '<p>点击填入编辑框，检查后再保存。不代表搜索量。</p></details>';
}

function render_focus_batch(): void {
	$types = audit_content_types();
	$type = query_value( 'kind' );
	$search = query_value( 'query' );
	$pg = max( 1, min( 100000, absint( query_value( 'pg' ) ) ) );
	$url = maintenance_url( 'bulk', array( 'mode' => 'suggest', 'kind' => $type, 'query' => $search ) );
	echo '<section class="llq-panel"><h2>推荐核心目标词</h2><p>只列出尚未填写的公开内容。先勾选，再核对候选词。保存后可从批次历史撤回。</p>';
	echo '<form method="get" class="llq-actions"><input type="hidden" name="page" value="local-search-seo-bulk"><input type="hidden" name="mode" value="suggest">';
	echo '<select aria-label="内容类型" name="kind"><option value="">全部类型</option>';
	foreach ( $types as $slug ) {
		echo '<option value="' . esc_attr( $slug ) . '" ' . selected( $slug, $type, false ) . '>' . esc_html( get_post_type_object( $slug )->labels->name ) . '</option>';
	}
	echo '</select><input type="search" name="query" aria-label="搜索内容" placeholder="搜索标题或正文" value="' . esc_attr( $search ) . '"><button class="button">筛选</button></form>';
	if ( ! $types ) { echo '<p>没有可用的公开内容类型。</p></section>'; return; }
	$key = meta_key( 'focus' );
	$q = new \WP_Query( array(
		'post_type' => in_array( $type, $types, true ) ? $type : $types, 'post_status' => 'publish', 'has_password' => false,
		'posts_per_page' => 20, 'paged' => $pg, 'ignore_sticky_posts' => true, 's' => $search, 'orderby' => 'ID', 'order' => 'DESC',
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- 仅在管理员打开补全列表时查询缺失或留空的目标词，每页 20 项。
		'meta_query' => array( 'relation' => 'OR', array( 'key' => $key, 'compare' => 'NOT EXISTS' ), array( 'key' => $key, 'value' => '' ) ),
	) );
	maintenance_form( 'focus_preview' );
	$count = 0;
	foreach ( $q->posts as $post ) {
		$id = (int) $post->ID;
		if ( ! bulk_eligible( $id ) || '' !== meta_value( $id, 'focus' ) ) { continue; }
		$choices = focus_suggestions( $post );
		++$count;
		echo '<div class="llq-focus-row"><div><label><input type="checkbox" name="ids[]" value="' . (int) $id . '"> ' . esc_html( get_the_title( $post ) ?: '未命名' ) . '</label>';
		$url = get_permalink( $post );
		echo '<small>#' . (int) $id . ' · <a target="_blank" rel="noopener" href="' . esc_url( $url ) . '">' . esc_html( wp_make_link_relative( $url ) ) . '</a></small></div>';
		echo '<input type="hidden" name="stamp[' . (int) $id . ']" value="' . esc_attr( focus_stamp( $post ) ) . '">';
		echo '<div><input type="text" class="widefat" maxlength="80" aria-label="目标词 #' . (int) $id . '" name="phrase[' . (int) $id . ']" list="llq-choices-' . (int) $id . '" value="' . esc_attr( $choices[0]['text'] ?? '' ) . '">';
		echo '<datalist id="llq-choices-' . (int) $id . '">';
		foreach ( $choices as $choice ) { echo '<option value="' . esc_attr( $choice['text'] ) . '">' . esc_html( $choice['source'] ) . '</option>'; }
		echo '</datalist><small>' . esc_html( $choices ? '首选来源 · ' . $choices[0]['source'] . '，可手动修改' : '未找到候选，请手填' ) . '</small></div></div>';
	}
	if ( $count ) { echo '<button class="button button-primary">预览目标词</button>'; }
	else { echo '<p>本页没有可补充的内容。</p>'; }
	echo '</form>';
	maintenance_nav( $url, 'pg', $pg, $pg < $q->max_num_pages );
	echo '</section>';
}

function focus_batch_preview( array $input ) {
	$ids = $input['ids'] ?? array();
	if ( ! is_array( $ids ) || ! $ids || count( $ids ) > 20 || ! is_array( $input['phrase'] ?? null ) || ! is_array( $input['stamp'] ?? null ) ) {
		return transfer_error( '请选择 1–20 页并核对目标词。' );
	}
	$changes = array();
	foreach ( $ids as $raw ) {
		if ( ! is_string( $raw ) || ! ctype_digit( $raw ) ) { return transfer_error( '编号无效。' ); }
		$id = (int) $raw;
		$post = get_post( $id );
		if ( ! $post || ! bulk_eligible( $id ) || is_layout_type( $post->post_type ) || '' !== meta_value( $id, 'focus' )
			|| ( $input['stamp'][$id] ?? null ) !== focus_stamp( $post ) ) {
			return new \WP_Error( 'changed', '页面内容或目标词已变动，请刷新候选列表。' );
		}
		$text = $input['phrase'][$id] ?? null;
		$after = is_string( $text ) ? seo_plain_text( $text ) : '';
		if ( '' === $after || mb_strlen( $after ) > 80 ) { return transfer_error( '每个目标词限 1–80 字。' ); }
		$changes[$id] = array( 'field' => 'focus', 'post' => $id, 'name' => get_the_title( $post ), 'source_url' => get_permalink( $post ),
			'before' => '', 'after' => $after, 'was' => '', 'will' => $after, 'route' => '', 'edit_stamp' => meta_value( $id, 'focus_edit_stamp' ),
			'focus_stamp' => focus_stamp( $post ), 'fill' => true, 'status' => 'preview' );
	}
	$ticket = wp_generate_uuid4();
	return set_transient( bulk_preview_key( $ticket ), array_values( $changes ), 30 * MINUTE_IN_SECONDS ) ? $ticket : maintenance_error();
}
