<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

function geo_url( int $id = 0 ): string {
	return add_query_arg( 'post_id', $id, admin_url( 'admin.php?page=local-search-seo-geo-compose' ) );
}

function geo_fields(): array {
	return array_map( static function ( $entry ) { return $entry['fields'] ?? array(); }, entity_types() );
}

/** Clean draft text once. Retain a URL verbatim for validation and correction, never as HTML. */
function geo_draft_row( array $row, array $fields ): array {
	$clean = array();
	foreach ( $row as $key => $value ) {
		if ( ! is_string( $value ) ) { continue; }
		if ( 'source' === $key ) {
			$clean[$key] = trim( wp_check_invalid_utf8( $value ) );
		} elseif ( 'answer' === $key ) {
			$clean[$key] = seo_textarea( $value );
		} elseif ( 'prompt' === $key || isset( $fields[$key] ) ) {
			$clean[$key] = seo_plain_text( $value );
		}
	}
	return $clean;
}

/** Revalidate sources on each preview and confirmation, including for saved drafts. */
function geo_compile( array $rows, string $type ): array {
	if ( ! isset( geo_fields()[$type] ) ) {
		return array( 'parts' => array(), 'missing' => array( '原内容类型当前不可用，请恢复对应扩展或重新选择类型并预览。' ) );
	}
	$fields = geo_fields()[$type];
	$missing = array();
	$parts = array();
	foreach ( array_slice( $rows, 0, 3 ) as $i => $row ) {
		if ( ! is_array( $row ) ) { continue; }
		$prompt = is_string( $row['prompt'] ?? null ) ? $row['prompt'] : '';
		$answer = is_string( $row['answer'] ?? null ) ? $row['answer'] : '';
		$link = trim( is_string( $row['source'] ?? null ) ? $row['source'] : '' );
		$facts = array();
		foreach ( $fields as $key => $label ) { $facts[$label] = is_string( $row[$key] ?? null ) ? $row[$key] : ''; }
		if ( '' === $prompt && '' === $answer && '' === $link && ! array_filter( $facts, 'strlen' ) ) { continue; }
		$facts = array_filter( $facts, 'strlen' );
		$source = '' !== $link ? geo_reference_url( $link ) : '';
		if ( '' !== $link && ! $source ) { $missing[] = '问题 ' . ( $i + 1 ) . ' 的资料网址无效或本站资料尚未公开'; }
		$required = array( '问题' => $prompt, '已核实的答案' => $answer );
		foreach ( $required as $label => $value ) {
			if ( '' === $value ) { $missing[] = '问题 ' . ( $i + 1 ) . ' 缺少' . $label; }
		}
		$html = '<h3>' . esc_html( $prompt ) . '</h3><p>' . nl2br( esc_html( $answer ) ) . '</p>';
		if ( $facts ) {
			$html .= '<table><caption>适用范围与参数</caption><tbody>';
			foreach ( $facts as $label => $value ) { $html .= '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>'; }
			$html .= '</tbody></table>';
		}
		$label = $source;
		$source_id = 0;
		if ( $source ) {
			if ( geo_local_reference( $source ) ) {
				$plain = explode( '#', $source, 2 )[0];
				$source_id = url_to_postid( $plain ) ?: attachment_url_to_postid( $plain );
				if ( $source_id ) { $label = get_the_title( $source_id ) ?: $source; }
			}
			$html .= '<p><a rel="cite" href="' . esc_url( $source ) . '">查看依据：' . esc_html( $label ) . '</a></p>';
		}
		$parts[] = array(
			'prompt' => $prompt, 'answer' => $answer, 'source' => $source, 'html' => $html,
			'source_id' => (int) $source_id, 'source_label' => $label, 'facts' => $facts,
		);
	}
	if ( ! $parts ) { $missing[] = '登记至少一个真实问题。'; }
	return array( 'parts' => $parts, 'missing' => $missing );
}

function geo_local_reference( string $url ): bool {
	return strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) === strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
}

/** External references are only links. Never fetch them during preview, publication or recheck. */
function geo_reference_url( string $url ): string {
	if ( '' === $url || preg_match( '/[\x00-\x20\x7f\\\\]/', $url ) || schema_public_url( $url ) !== $url ) { return ''; }
	if ( geo_local_reference( $url ) ) {
		return inspection_source( $url, url_to_postid( explode( '#', $url, 2 )[0] ) );
	}
	$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
	if ( false === strpos( $host, '.' ) || ! filter_var( $host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME ) ) { return ''; }
	if ( filter_var( $host, FILTER_VALIDATE_IP ) && ! sitemap_public_ip( $host ) ) { return ''; }
	return $url;
}

/** A public citation may use a document selector. Do not silently strip it or publish private keys. */
function geo_citation_permalink( string $url, string $permalink ): string {
	if ( '' === $permalink ) { return ''; }
	$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
	if ( '' === $query ) { return $permalink; }
	foreach ( explode( '&', $query ) as $pair ) {
		$name = urldecode( explode( '=', $pair, 2 )[0] );
		if ( preg_match( '/(?:nonce|token|password|signature|api[-_]?key|^auth(?:$|[-_])|secret|session|^key$)/i', $name ) ) { return ''; }
	}
	if ( same_url( explode( '?', $url, 2 )[0], explode( '?', $permalink, 2 )[0] ) ) { return $url; }
	// Preserve the existing WordPress shortlink conversion for an explicit public post ID.
	return preg_match( '/^(?:p|page_id|attachment_id)=[1-9][0-9]*$/D', $query ) ? $permalink : '';
}

function inspection_source( string $url, int $id ): string {
	$pieces = explode( '#', $url, 2 );
	$url = $pieces[0];
	$fragment = isset( $pieces[1] ) && '' !== $pieces[1] ? '#' . $pieces[1] : '';
	if ( ! inspection_scope( $url ) ) { return ''; }
	if ( $id && route_public_post( $id ) ) {
		$link = geo_citation_permalink( $url, (string) get_permalink( $id ) );
		return $link ? $link . $fragment : '';
	}
	$id = attachment_url_to_postid( $url );
	$file = $id ? get_post( $id ) : null;
	if ( ! $file || 'attachment' !== $file->post_type || '' !== $file->post_password || 'publish' !== get_post_status( $file )
		|| ( $file->post_parent && ! route_public_post( (int) $file->post_parent ) ) ) { return ''; }
	$attachment = geo_citation_permalink( $url, canonical_input( (string) wp_get_attachment_url( $id ) ) );
	return $attachment ? $attachment . $fragment : '';
}

function geo_region( array $parts, bool $blocks ): string {
	$body = '<section id="llq-reader-answers" aria-label="常见问题"><h2>常见问题</h2>';
	foreach ( $parts as $i => $part ) { $body .= '<div id="llq-reader-answer-' . ( $i + 1 ) . '">' . $part['html'] . '</div>'; }
	$body .= '</section>';
	return $blocks ? "<!-- wp:html -->\n" . $body . "\n<!-- /wp:html -->" : $body;
}

/** Inspect markup, including unquoted, single-quoted and entity-encoded IDs. */
function geo_has_answer_id( string $body ): bool {
	$tags = new \WP_HTML_Tag_Processor( $body );
	while ( $tags->next_tag() ) {
		$id = $tags->get_attribute( 'id' );
		if ( is_string( $id ) && preg_match( '/^llq-reader-(?:answers|answer-[1-3])$/D', $id ) ) { return true; }
	}
	return false;
}

function geo_region_matches( string $body, array $record ): bool {
	$region = $record['region'] ?? '';
	return is_string( $region ) && '' !== $region && 1 === substr_count( $body, $region )
		&& geo_has_answer_id( $body ) && ! geo_has_answer_id( str_replace( $region, '', $body ) );
}

/** Include the actual rendered citation labels and optional fields, not just the draft inputs. */
function geo_confirmation_token( int $id, string $mode, array $payload ): string {
	// Forms opened before the text and citation sanitizers changed must be reviewed again.
	return wp_hash( serialize( array( 'geo-confirm-v2', get_current_blog_id(), get_current_user_id(), $id, $mode, $payload ) ) );
}

function geo_publish_allowed( \WP_Post $post ): bool {
	return route_public_post( (int) $post->ID ) && current_user_can( get_post_type_object( $post->post_type )->cap->publish_posts );
}

/** Keep two prior snapshots. Each restorable region must have its own matching publication data. */
function geo_prior_record( array $previous ): array {
	$keys = array_flip( array( 'region', 'previous', 'parts', 'kind', 'separator' ) );
	$snapshot = array_intersect_key( $previous, $keys );
	if ( ! empty( $previous['prior_record'] ) && is_array( $previous['prior_record'] ) ) {
		$snapshot['prior_record'] = array_intersect_key( $previous['prior_record'], $keys );
	}
	return $snapshot;
}

/** A truncated history (including 1.5.1) must not restore HTML without its metadata. */
function geo_can_restore( array $record ): bool {
	$restore = $record['previous'] ?? null;
	$prior = $record['prior_record'] ?? array();
	if ( '' === $restore ) { return empty( $prior ); }
	return is_string( $restore ) && $restore === ( $prior['region'] ?? null )
		&& ! empty( $prior['parts'] ) && is_array( $prior['parts'] ) && isset( $prior['kind'] );
}

function geo_submit(): void {
	$id = isset( $_POST['post_id'] ) && is_string( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
	$post = get_post( $id );
	if ( 'POST' !== request_http_method() || ! $id || ! $post || ! in_array( $post->post_type, managed_post_types(), true )
		|| ! current_user_can( 'edit_post', $id ) ) { wp_die( '没有编辑此页面的权限。', '', array( 'response' => 403 ) ); }
	check_admin_referer( 'llq_geo_' . $id );
	$mode = maintenance_input( $_POST, 'mode' );
	if ( 'preview' === $mode ) {
		$type = maintenance_input( $_POST, 'kind' );
		$rows = isset( $_POST['rows'] ) && is_array( $_POST['rows'] ) ? array_slice( filter_var( wp_unslash( $_POST['rows'] ), FILTER_VALIDATE_REGEXP, REQUEST_FIELDS ), 0, 3 ) : array();
		if ( ! isset( geo_fields()[$type] ) ) { wp_die( '请选择页面类型。', '', array( 'response' => 400 ) ); }
		$fields = geo_fields()[$type];
		foreach ( $rows as $i => $row ) {
			$extra = filter_var( wp_unslash( $_POST['llq_optional'][$type][$i] ?? array() ), FILTER_VALIDATE_REGEXP, REQUEST_FIELDS );
			$row = is_array( $row ) ? $row : array();
			if ( is_array( $extra ) ) { $row = array_replace( $row, array_intersect_key( $extra, $fields ) ); }
			$rows[$i] = geo_draft_row( $row, $fields );
		}
		$draft = array( 'rows' => $rows, 'kind' => $type, 'hash' => hash( 'sha256', $post->post_content ) );
		$draft_key = geo_draft_key_prefix() . $id;
		update_user_meta( get_current_user_id(), $draft_key, wp_slash( $draft ) );
		if ( $draft !== get_user_meta( get_current_user_id(), $draft_key, true ) ) {
			wp_die( '未能确认已保存的问答草稿，请重新打开后核对。', '', array( 'response' => 409, 'back_link' => true ) );
		}
		wp_safe_redirect( add_query_arg( 'result', 'preview', geo_url( $id ) ) . '#llq-geo-preview', 303 ); exit;
	}
	if ( ! in_array( $mode, array( 'apply', 'undo' ), true ) ) {
		wp_die( '未知操作。', '', array( 'response' => 400 ) );
	}
	if ( 'apply' === $mode && '1' !== maintenance_input( $_POST, 'confirm_facts' ) ) {
		wp_die( '请核对最新预览，并确认问答可以公开。', '', array( 'response' => 400, 'back_link' => true ) );
	}
	$token = maintenance_input( $_POST, 'apply' === $mode ? 'draft_token' : 'publication_token' );
	if ( 'undo' === $mode ) {
		confirm_write( '撤回「' . get_the_title( $id ) . '」中最近一次写入的问答？将核对是否有人工修改。', geo_url( $id ), wp_unslash( $_POST ) );
	}
	$key = 'llq_geo_lock_' . $id;
	if ( ! add_option( $key, time(), '', false ) ) {
		if ( time() - (int) get_option( $key ) < 60 ) { wp_die( '此页面已有保存请求，请稍后重试。', '', array( 'response' => 409 ) ); }
		delete_option( $key );
		if ( ! add_option( $key, time(), '', false ) ) { wp_die( '此页面已有保存请求，请稍后重试。', '', array( 'response' => 409 ) ); }
	}
	try {
		$result = geo_apply( $id, $mode, $token );
	} finally { delete_option( $key ); }
	if ( is_wp_error( $result ) ) {
		$statuses = array( 'draft' => 409, 'locked' => 409, 'changed' => 409, 'status' => 403, 'facts' => 422, 'action' => 400 );
		wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => (int) ( $statuses[$result->get_error_code()] ?? 500 ), 'back_link' => true ) );
	}
	wp_safe_redirect( add_query_arg( 'result', $mode, geo_url( $id ) ), 303 ); exit;
}

function geo_apply( int $id, string $mode, string $token ) {
	require_once ABSPATH . 'wp-admin/includes/post.php';
	// Re-read after acquiring the per-page lock. Another request may have completed since the nonce check.
	clean_post_cache( $id );
	wp_cache_delete( get_current_user_id(), 'user_meta' );
	$post = get_post( $id );
	if ( ! $post || ! in_array( $post->post_type, managed_post_types(), true ) || ! current_user_can( 'edit_post', $id ) ) {
		return new \WP_Error( 'status', '当前页面不存在或没有编辑权限。' );
	}
	if ( wp_check_post_lock( $id ) ) { return new \WP_Error( 'locked', '另一位编辑正在编辑此页。' ); }
	$previous = get_post_meta( $id, '_llq_geo_publication', true );
	$previous = is_array( $previous ) ? $previous : array();
	$region = $previous['region'] ?? '';
	$body = $post->post_content;
	if ( 'undo' === $mode ) {
		if ( ! $region || ! hash_equals( geo_confirmation_token( $id, 'undo', $previous ), $token ) ) {
			return new \WP_Error( 'changed', '已发布的问答版本已变化。请刷新页面，核对最新版本后再撤回。' );
		}
		if ( 'publish' === $post->post_status && ! current_user_can( get_post_type_object( $post->post_type )->cap->publish_posts ) ) {
			return new \WP_Error( 'status', '撤回已发布的答案需要对应的发布权限。' );
		}
		if ( ! geo_region_matches( $body, $previous ) ) { return new \WP_Error( 'changed', '正文中的答案已被人工改动，请到编辑器使用修订版本核对。' ); }
		if ( ! geo_can_restore( $previous ) ) { return new \WP_Error( 'changed', '缺少完整的上一版问答记录。请在编辑器中核对修订版本。' ); }
		$restore = $previous['previous'];
		// Initial insertion owns its separator. Never trim the author's own whitespace.
		if ( '' === $restore && isset( $previous['separator'] ) && "\n\n" === $previous['separator'] ) {
			$region = $previous['separator'] . $region;
			if ( 1 !== substr_count( $body, $region ) ) { return new \WP_Error( 'changed', '正文中的问答分隔已被人工改动，请先核对。' ); }
		} elseif ( '' === $restore && ! isset( $previous['separator'] ) && 1 === substr_count( $body, "\n\n" . $region ) ) {
			// 1.5.0 did not store a separator. Only consume it if the old pre-insertion hash confirms ownership.
			$legacy = get_user_meta( get_current_user_id(), geo_draft_key_prefix() . $id, true );
			$original = str_replace( "\n\n" . $region, '', $body );
			if ( is_string( $legacy['hash'] ?? null ) && hash_equals( $legacy['hash'], hash( 'sha256', $original ) ) ) {
				$region = "\n\n" . $region;
			}
		}
		$next = str_replace( $region, $restore, $body );
		$record = $previous['prior_record'] ?? array();
		if ( $record ) { $record['version'] = wp_generate_uuid4(); }
	} elseif ( 'apply' === $mode ) {
		$draft = (array) get_user_meta( get_current_user_id(), geo_draft_key_prefix() . $id, true );
		if ( ! is_array( $draft['rows'] ?? null ) || ! is_string( $draft['kind'] ?? null ) || ! is_string( $draft['hash'] ?? null ) ) {
			return new \WP_Error( 'draft', '请先生成预览。' );
		}
		if ( ! geo_publish_allowed( $post ) ) { return new \WP_Error( 'status', '仅可写入已公开且有发布权限的页面。' ); }
		$data = geo_compile( $draft['rows'], $draft['kind'] );
		if ( $data['missing'] ) { return new \WP_Error( 'facts', implode( '、', $data['missing'] ) ); }
		if ( ! hash_equals( geo_confirmation_token( $id, 'apply', array( $draft, $data ) ), $token ) ) {
			return new \WP_Error( 'changed', '问答草稿或出处资料已变化，请重新预览后确认。' );
		}
		$replacement = geo_region( $data['parts'], has_blocks( $body ) );
		if ( $region ? ! geo_region_matches( $body, $previous ) : geo_has_answer_id( $body ) ) {
			return new \WP_Error( 'changed', '正文含同名问答区域，或原问答已被人工改动，请先在编辑器核对。' );
		}
		if ( $region === $replacement ) { return true; }
		if ( ! hash_equals( $draft['hash'], hash( 'sha256', $body ) ) ) { return new \WP_Error( 'changed', '预览后正文已变更，请重新核对并预览。' ); }
		$separator = $region ? '' : "\n\n";
		$next = $region ? str_replace( $region, $replacement, $body ) : $body . $separator . $replacement;
		$record = array( 'region' => $replacement, 'previous' => $region, 'parts' => $data['parts'], 'kind' => $draft['kind'],
			'version' => wp_generate_uuid4(), 'separator' => $separator,
			'prior_record' => geo_prior_record( $previous ) );
	} else { return new \WP_Error( 'action', '未知操作。' ); }
	$result = wp_update_post( wp_slash( array( 'ID' => $id, 'post_content' => $next ) ), true );
	if ( is_wp_error( $result ) ) { return $result; }
	if ( $record ) { update_post_meta( $id, '_llq_geo_publication', wp_slash( $record ) ); }
	else { delete_post_meta( $id, '_llq_geo_publication' ); }
	if ( $record !== (array) ( get_post_meta( $id, '_llq_geo_publication', true ) ?: array() ) ) {
		return new \WP_Error( 'publication_record', '正文已写入，变更记录未确认，请通过编辑器修订版本核对。' );
	}
	return true;
}

function geo_form( int $id, string $mode ): void {
	echo '<form method="post" data-llq-loading="正在处理…"' . ( 'undo' === $mode ? ' data-llq-confirm="确认撤回此页最近一次插入的 GEO 正文？"' : '' )
		. ' action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="llq_geo_compose"><input type="hidden" name="mode" value="' . esc_attr( $mode ) . '"><input type="hidden" name="post_id" value="' . (int) $id . '">';
	wp_nonce_field( 'llq_geo_' . $id );
}

function render_geo(): void {
	$id = absint( query_value( 'post_id' ) );
	$post = $id ? get_post( $id ) : null;
	echo '<div class="wrap llq-workspace llq-geo-screen">';
	render_brand_bar( 'geo' );
	$notices = array( 'preview' => '已保存草稿。', 'apply' => '已写入公开正文。', 'undo' => '已撤回上次写入。' );
	$result = query_value( 'result' );
	if ( isset( $notices[$result] ) ) { workspace_message( $notices[$result], 'success' ); }
	$can_open = $post && current_user_can( 'edit_post', $id ) && in_array( $post->post_type, managed_post_types(), true );
	$search = sanitize_text_field( query_value( 'geo_search' ) );
	$saved_draft = $can_open ? get_user_meta( get_current_user_id(), geo_draft_key_prefix() . $id, true ) : array();
	$draft = is_array( $saved_draft ) && is_string( $saved_draft['kind'] ?? null ) && is_array( $saved_draft['rows'] ?? null ) ? $saved_draft : array();
	$types = entity_choices( $can_open ? $id : 0 );
	$selected_type = query_value( 'geo_kind' );
	$selected_type = isset( $types[$selected_type] ) ? $selected_type : '';
	if ( $can_open ) {
		echo '<div class="llq-page-intro">';
		render_workspace_header( 'geo', 'GEO 优化' );
		echo '<div class="llq-actions llq-geo-tools"><a href="' . esc_url( geo_url() ) . '">← 内容列表</a>';
	} else {
		echo '<section class="llq-panel llq-geo-index"><div class="llq-geo-lead"><div>';
		render_workspace_header( 'geo', 'GEO 优化' );
		echo '<h2 class="screen-reader-text">选择一个页面</h2><div class="llq-actionbar">';
		echo '<form class="llq-audit-filters" method="get"><input type="hidden" name="page" value="local-search-seo-geo-compose">';
		echo '<input type="search" name="geo_search" class="regular-text" aria-label="搜索内容标题" placeholder="搜索文章、页面或商品" value="' . esc_attr( $search ) . '"><button class="button button-primary">' . wp_kses( ui_icon( 'inspect' ), ui_icon_elements() ) . '搜索</button>';
		if ( $search ) { echo '<a href="' . esc_url( geo_url() ) . '">清空搜索</a>'; }
		echo '</form>';
	}
	echo '<details class="llq-geo-options"><summary>' . ( $can_open ? '更改用途' : '按编号打开' ) . '</summary>';
	echo '<form method="get" class="llq-audit-filters"><input type="hidden" name="page" value="local-search-seo-geo-compose"><label>内容编号 <input type="number" min="1" name="post_id" required value="' . esc_attr( $id ?: '' ) . '"></label>';
	echo '<label>页面用途 <select name="geo_kind"><option value="">自动识别</option>';
	foreach ( $types as $key => $label ) { echo '<option value="' . esc_attr( $key ) . '" ' . selected( $selected_type, $key, false ) . '>' . esc_html( $label ) . '</option>'; }
	echo '</select></label> <button class="button">核对正文</button></form></details>';
	echo '</div></div>';
	if ( ! $can_open ) {
		ui_figure( 'geo' );
		echo '</div>';
		if ( $id ) { workspace_message( '无法打开此内容。请检查编号、内容类型和编辑权限。', 'warning' ); }
		echo '<div class="llq-panel-heading"><h3>' . ( '' === $search ? '最近编辑' : '搜索结果' ) . '</h3>';
		if ( current_user_can( 'manage_options' ) ) {
			echo '<a href="' . esc_url( admin_url( 'admin.php?page=local-search-seo-settings#llq-profile' ) ) . '">主体与事实</a>';
		}
		echo '</div>';
		$recent = get_posts( array(
			'post_type'        => managed_post_types(),
			'post_status'      => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'orderby'          => 'modified',
			'order'            => 'DESC',
			'numberposts'      => '' === $search ? 8 : 20,
			's'                => $search,
			'search_columns'   => array( 'post_title' ),
			'suppress_filters' => false,
		) );
		$shown = false;
		foreach ( $recent as $candidate ) {
			if ( ! current_user_can( 'edit_post', $candidate->ID ) ) { continue; }
			if ( ! $shown ) { echo '<ul class="llq-task-list">'; $shown = true; }
			$type = get_post_type_object( $candidate->post_type );
			$glyph = 'page' === $candidate->post_type ? 'profile' : ( inferred_product_type( $candidate->post_type ) ? 'product' : 'file' );
			echo '<li><a href="' . esc_url( geo_url( $candidate->ID ) ) . '"><span class="llq-action-glyph">' . wp_kses( ui_icon( $glyph ), ui_icon_elements() ) . '</span><strong>' . esc_html( get_the_title( $candidate ) ?: '无标题内容' ) . '</strong>';
			echo '<span class="description">' . esc_html( $type->labels->singular_name . ' · #' . $candidate->ID ) . '</span><span class="llq-icon-link"><span class="screen-reader-text">检查内容</span>' . wp_kses( ui_icon( 'chevron' ), ui_icon_elements() ) . '</span></a></li>';
		}
		if ( $shown ) { echo '</ul>'; }
		else { workspace_empty( '没有找到可编辑的内容', '可按内容编号打开。' ); }
		echo '</section></div>';
		return;
	}
	$settings = (array) get_option( 'llq_output_settings' );
	$context = geo_context( $id, geo_brand_profile( $settings ), is_homepage_id( $id ), $selected_type ?: ( $draft['kind'] ?? '' ) );
	$kind = $selected_type ?: ( $draft['kind'] ?? ( $context['kind'] ?: 'article' ) );
	if ( ! isset( $types[$kind] ) ) { $kind = 'general'; }
	$rows = $draft['rows'] ?? array();
	if ( ! $draft ) {
		foreach ( array_slice( (array) get_post_meta( $id, meta_key( 'geo_questions' ), true ), 0, 3 ) as $old ) {
			if ( ! is_array( $old ) ) { continue; }
			$source_id = (int) ( $old['source_id'] ?? 0 );
			$source = $source_id ? ( get_post_type( $source_id ) === 'attachment' ? wp_get_attachment_url( $source_id ) : get_permalink( $source_id ) ) : '';
			$rows[] = array( 'prompt' => $old['question'] ?? '', 'answer' => $old['answer'] ?? '', 'source' => $source ?: '' );
		}
	}
	$saved_record = get_post_meta( $id, '_llq_geo_publication', true );
	$record = is_array( $saved_record ) ? $saved_record : array();
	echo '<section id="llq-geo-evidence" class="llq-panel"><div class="llq-panel-heading"><h2>' . esc_html( get_the_title( $post ) ?: '无标题内容' ) . '</h2><span class="description">' . esc_html( $types[$context['kind']] ?? '普通页面' ) . ' · 已保存正文</span></div>';
	if ( ! empty( $context['record'] ) ) { render_product_record( $context['record'] ); }
	$geo = geo_page_report( $post->post_content, $settings, $context, false );
	render_geo_findings( $geo['findings'], $id );
	// Keep warnings and extraction failures visible even when there are other findings.
	$alerts = preg_grep( '/^(?:WARNING|UNKNOWN) · /u', $geo['observations'] );
	echo '<details class="llq-question"' . ( $alerts ? ' open' : '' ) . '><summary>正文检测记录</summary>';
	render_geo_observations( $geo['observations'] );
	echo '</details>';
	if ( ! $alerts && ! $geo['findings'] && empty( $context['facts'] ) ) {
		$examples = array(
			'guide' => '核对步骤适用的版本和读者。',
			'software' => '核对下载版本和运行平台。',
			'course' => '核对招生对象、课程内容和时长。',
			'event' => '核对活动时间、地点和报名条件。',
			'product' => '对照规格表核对型号、数值、单位和适用条件。',
			'service' => '核对服务地区、客户和限制条件。',
			'article' => '核对关键结论的适用时间、例外和出处。',
		);
		echo '<p>' . esc_html( $examples[ $context['kind'] ] ?? '核对适用对象和重要结论的依据。' ) . '</p>';
	}
	echo '<div class="llq-actions">';
	if ( current_user_can( 'manage_options' ) && route_public_post( $id ) ) {
		echo '<a class="button" href="' . esc_url( inspection_url( array( 'ids' => $id ) ) ) . '">复检公开正文</a>';
	}
	if ( ! $geo['findings'] && empty( $context['facts'] ) ) {
		$edit_link = get_edit_post_link( $id, 'raw' );
		if ( $edit_link ) { echo '<a href="' . esc_url( $edit_link ) . '">编辑原页面</a>'; }
	}
	if ( 'product' === $context['kind'] && ! empty( $geo['findings'] ) && current_user_can( 'manage_options' ) ) {
		echo '<a href="' . esc_url( admin_url( 'admin.php?page=local-search-seo-settings#llq-profile' ) ) . '">商品字段映射</a>';
	}
	if ( $draft ) { echo '<a href="#llq-geo-preview">预览草稿</a>'; }
	if ( $record ) { echo '<a href="#llq-geo-published">已写入的问答</a>'; }
	echo '</div></section>';
	$examples = array(
		'product' => '例如，某个型号在什么条件下能达到标称精度？答案中写明型号、数值、单位和测试条件，附上规格书。',
		'article' => '例如，这项规定从哪天开始适用？用一句话回答，再补充生效日期、例外情况和原文链接。',
		'service' => '例如，哪些地区可以上门服务？列出服务地区、适用客户和服务说明链接。',
	);
	echo '<section class="llq-panel llq-answer-guide" aria-label="问答">';
	echo '<details class="llq-geo-compose" id="llq-geo-compose"' . ( $draft && 'preview' === $result ? ' open' : '' ) . '><summary>' . wp_kses( ui_icon( 'qa' ), ui_icon_elements() ) . '编辑问答（选填）</summary>';
	echo '<p>最多 3 组。草稿仅自己可见，确认写入后公开。</p>';
	geo_form( $id, 'preview' );
	echo '<label>页面类型 <select name="kind">';
	foreach ( $types as $key => $label ) { echo '<option value="' . esc_attr( $key ) . '" ' . selected( $kind, $key, false ) . '>' . esc_html( $label ) . '</option>'; }
	echo '</select></label>';
	echo '<details class="llq-qa-help"><summary>填写示例</summary>';
	foreach ( array_intersect_key( $examples, $types ) as $type => $example ) {
		echo '<p class="llq-example" data-llq-kind="' . esc_attr( $type ) . '">' . esc_html( $example ) . '</p>';
	}
	echo '</details>';
	$labels = array( 'prompt' => '真实问题', 'answer' => '已核实的答案', 'source' => '资料来源网址（选填）' );
	for ( $i = 0; $i < 3; ++$i ) {
		$filled = is_array( $rows[$i] ?? null ) && array_filter( $rows[$i] );
		echo '<details class="llq-question"' . ( 0 === $i || $filled ? ' open' : '' ) . '><summary>问题 ' . ( (int) $i + 1 ) . '</summary>';
		foreach ( $labels as $key => $label ) {
			echo '<p><label>' . esc_html( $label ) . ' <textarea class="large-text" rows="' . ( 'answer' === $key ? 3 : 1 ) . '" name="rows[' . (int) $i . '][' . esc_attr( $key ) . ']">' . esc_textarea( $rows[$i][$key] ?? '' ) . '</textarea></label></p>';
		}
		$extra = array_filter( array_diff_key( (array) ( $rows[$i] ?? array() ), $labels ), 'is_string' );
		echo '<details class="llq-optional-facts"' . ( array_filter( $extra, 'strlen' ) ? ' open' : '' ) . '><summary>参数和适用范围（选填）</summary>';
		foreach ( array_intersect_key( geo_fields(), $types ) as $type => $fields ) {
			if ( ! $fields ) { continue; }
			echo '<fieldset data-llq-kind="' . esc_attr( $type ) . '"><legend>' . esc_html( $types[$type] ) . '事实</legend><div class="llq-form-grid">';
			foreach ( $fields as $key => $label ) {
				$prefix = in_array( $type, array( 'article', 'product', 'service' ), true ) ? 'rows' : 'llq_optional[' . $type . ']';
				echo '<label>' . esc_html( $label ) . '<textarea class="large-text" rows="1" name="' . esc_attr( $prefix ) . '[' . (int) $i . '][' . esc_attr( $key ) . ']">' . esc_textarea( $rows[$i][$key] ?? '' ) . '</textarea></label>';
			}
			echo '</div></fieldset>';
		}
		echo '</details></details>';
	}
	submit_button( '保存草稿并预览' ); echo '</form></details></section>';
	$matches = $record && geo_region_matches( $post->post_content, $record );
	$conflict = $record ? ! $matches : ( $draft && geo_has_answer_id( $post->post_content ) );
	$allowed = geo_publish_allowed( $post );
	if ( $draft ) {
		$data = geo_compile( $rows, $draft['kind'] );
		$published = $matches && $record['region'] === geo_region( $data['parts'], has_blocks( $post->post_content ) );
		$changed = ! hash_equals( (string) ( $draft['hash'] ?? '' ), hash( 'sha256', $post->post_content ) );
		$status = $published ? '已写入' : ( $changed ? '原文已变化' : ( $data['missing'] ? '待补充' : '待确认' ) );
		if ( $conflict ) { $status = '待核对'; }
		elseif ( ! $allowed ) { $status = '仅预览'; }
		echo '<section class="llq-panel" id="llq-geo-preview"><div class="llq-panel-heading"><h2>草稿预览</h2>' . wp_kses_post( workspace_status( $status ) ) . '</div>';
		if ( ! $allowed ) {
			workspace_message( route_public_post( $id ) ? '当前账号没有发布权限，仅可保存草稿并预览。' : '此页面尚未公开或受密码保护，仅可保存草稿并预览。', 'warning' );
		} elseif ( $conflict ) {
			workspace_message( '正文含同名问答区域，或原问答已被人工改动。请先在编辑器核对。', 'warning' );
		} elseif ( ! $published ) { echo '<p>首次写入追加到文末，更新时只替换未经人工修改的问答。</p>'; }
		if ( $data['missing'] ) {
			echo '<h3>需补充的内容</h3><ul class="llq-evidence-list">';
			foreach ( $data['missing'] as $missing ) { echo '<li>' . esc_html( $missing ) . '</li>'; }
			echo '</ul><p><a href="#llq-geo-compose">返回编辑问答</a></p>';
		}
		foreach ( $data['parts'] as $part ) {
			echo wp_kses_post( $part['html'] );
			if ( ! $published && ! $data['missing'] && '' === $part['source'] ) {
				echo '<p class="description"><strong>这组问答未附出处。</strong> 如果涉及数据、规格或承诺，请核对依据，必要时补上公开资料链接。<a href="#llq-geo-compose">返回编辑</a></p>';
			}
		}
		if ( $published ) { echo '<p><a href="#llq-geo-compose">继续编辑问答</a></p>'; }
		elseif ( $changed ) { workspace_message( '请重新核对正文，并保存新的问答草稿。', 'warning' ); }
		if ( $allowed && ! $conflict && ! $data['missing'] && ! $changed && ! $published ) {
			geo_form( $id, 'apply' );
			echo '<input type="hidden" name="draft_token" value="' . esc_attr( geo_confirmation_token( $id, 'apply', array( $draft, $data ) ) ) . '"><p><label><input type="checkbox" name="confirm_facts" value="1" required> 我已核对问答及所附资料，确认可以公开。</label></p>';
			submit_button( '确认写入公开正文' ); echo '</form>';
		}
		echo '</section>';
	}
	if ( ! $record ) { echo '</div>'; return; }
	$confirmed = 0; $cited = 0;
	foreach ( $record['parts'] ?? array() as $part ) {
		if ( false !== strpos( $post->post_content, $part['html'] ) ) {
			++$confirmed;
			if ( ! empty( $part['source'] ) ) { ++$cited; }
		}
	}
	echo '<section class="llq-panel" id="llq-geo-published"><div class="llq-panel-heading"><h2>已写入的问答</h2>';
	echo wp_kses_post( workspace_status( $matches && $confirmed === count( $record['parts'] ?? array() ) && $confirmed > 0 ? '已写入' : '待核对' ) );
	echo '</div><p>已保存正文可定位答案 ' . (int) $confirmed . ' 项';
	if ( $cited ) { echo '，其中 ' . (int) $cited . ' 项附有资料链接。请自行核对资料内容'; }
	echo '。</p>';
	if ( ! $matches ) {
		echo '<p>正文中的问答已变化，无法撤回。请核对修订版本。</p>';
	} elseif ( ! geo_can_restore( $record ) ) {
		echo '<p>上版记录不完整，仍可更新。撤回请使用编辑器的修订版本。</p>';
	} elseif ( 'publish' !== $post->post_status || current_user_can( get_post_type_object( $post->post_type )->cap->publish_posts ) ) {
		echo '<details class="llq-danger-zone"><summary>撤回上次写入</summary><p>仅替换仍与插入记录一致的区域。</p>';
		geo_form( $id, 'undo' );
		echo '<input type="hidden" name="publication_token" value="' . esc_attr( geo_confirmation_token( $id, 'undo', $record ) ) . '">';
		submit_button( '确认撤回', 'secondary' ); echo '</form></details>';
	}
	echo '</section>';
	echo '</div>';
}
