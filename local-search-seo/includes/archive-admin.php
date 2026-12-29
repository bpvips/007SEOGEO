<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/archive-pagination.php';

function archive_admin_url( array $args = array() ): string {
	return add_query_arg( $args, admin_url( 'admin.php?page=local-search-seo-settings' ) ) . '#llq-archive-pages';
}

function archive_check_key(): string {
	return 'llq_preview_archive_' . get_current_user_id();
}

function archive_manage_target( array $target ): bool {
	if ( ! $target || ! current_user_can( 'manage_options' ) ) { return false; }
	if ( $target['term_id'] ) { return current_user_can( 'edit_term', $target['term_id'] ); }
	$obj = get_post_type_object( $target['type'] );
	return ! empty( $obj->cap->edit_posts ) && current_user_can( $obj->cap->edit_posts );
}

function archive_rule_revision(): string {
	return wp_hash( serialize( array( get_current_blog_id(), get_option( 'llq_archive_listing_rules', array() ),
		get_option( 'llq_output_settings', array() ), get_option( 'llq_foreign_home' ), archive_listing_environment() ) ) );
}

function archive_check_error( string $message ) {
	return new \WP_Error( 'archive_check', $message );
}

/** Only inspect a resolved WordPress archive and links in its confirmed pager family. */
function archive_check_begin( string $url, string $total, bool $suffix, bool $title_scope = false, bool $description_scope = false ) {
	if ( ! public_source_url( $url ) || ! preg_match( '/^[1-9]\d{0,2}$/D', $total ) || (int) $total < 2 || (int) $total > 100 ) {
		return archive_check_error( '请填写本站第 2 页完整网址，以及 2 至 100 的实际总页数。' );
	}
	$url = archive_listing_path_key( $url );
	$parts = archive_paging_query( (string) wp_parse_url( $url, PHP_URL_QUERY ) );
	if ( ! $parts || 2 !== $parts[1] ) { return archive_check_error( '请粘贴只有一个分页参数的第 2 页网址。原生分页、筛选和排序不在这里接管。' ); }
	$target = archive_listing_target( inspection_context_for_url( $url ) );
	if ( ! archive_manage_target( $target ) ) { return archive_check_error( '未识别出可管理的公开类型归档或分类。独立页面请改用内容编号。' ); }
	if ( isset( get_option( 'llq_archive_listing_rules', array() )[ $target['key'] ] ) ) {
		return archive_check_error( '这个归档已有规则。请先复检；如需更换，确认移除旧规则后再核对。' );
	}
	$access = archive_listing_access( $target );
	if ( ! $access['allowed'] ) { return archive_check_error( $access['reason'] ); }
	if ( $suffix && ! $title_scope && ! $access['title'] ) { return archive_check_error( '当前标题由其他组件负责。请刷新设置后核对分页分工。' ); }
	$rule = array(
		'primary' => true, 'base' => $target['base'], 'total' => (int) $total, 'key' => $parts[0],
		'handoff' => $access['handoff'], 'suffix' => $suffix, 'environment' => archive_listing_environment(),
	);
	if ( $suffix && $title_scope ) {
		$rule['title_grant'] = archive_copy_owner( $target, 'title' );
		if ( ! $rule['title_grant'] ) { return archive_check_error( '无法确认标题分工。请取消标题页码，在现有输出方调整。' ); }
	}
	if ( $description_scope ) {
		$rule['description_grant'] = archive_copy_owner( $target, 'description' );
		if ( ! $rule['description_grant'] ) { return archive_check_error( '未识别可单独交接描述的目录组件。请取消描述页码，在原组件调整描述。' ); }
	}
	// Dry-run the frontend guard. Only the completed set of samples may persist a verified rule.
	if ( ! archive_listing_for_url( $target, $url, $rule + array( 'verified' => true ) ) ) {
		return archive_check_error( '归档标准网址或组件分页参数不匹配。请从公开目录复制下一页地址。' );
	}
	return array( 'target' => $target, 'rule' => $rule, 'cursor' => 0, 'revision' => archive_rule_revision(), 'expires' => time() + 15 * MINUTE_IN_SECONDS );
}

function archive_check_current( array $job ): bool {
	if ( empty( $job['target']['key'] ) || time() >= ( $job['expires'] ?? 0 )
		|| ! hash_equals( archive_rule_revision(), $job['revision'] ) ) { return false; }
	$target = archive_listing_target( $job['target'] );
	if ( $target !== $job['target'] || ! archive_manage_target( $target ) ) { return false; }
	$rule = $job['rule'];
	$page = archive_listing_for_url( $target, $target['base'] . '?' . $rule['key'] . '=2', $rule + array( 'verified' => true ) );
	return $page && (bool) listing_suffix( $page ) === $rule['suffix'];
}

/** Check public and signed responses separately. A repeat observation alone is never a receipt. */
function archive_observe_page( array $job, int $number, bool $receipt, bool $after = false, ?string &$description = null ) {
	$rule = $job['rule'];
	$url = $rule['base'] . ( $number > 1 ? '?' . $rule['key'] . '=' . $number : '' );
	$ask = '';
	if ( $receipt ) {
		$identity = $job['target']['key'] . ':' . $rule['key'] . ':' . $number;
		$token = time() . '.' . wp_generate_uuid4();
		$ask = $token . '.' . share_marker( 0, $token, 'archive-ask:' . $identity );
	}
	$r = inspection_fetch( $url, microtime( true ) + 4, true, false, $ask, '', true );
	$prefix = '第 ' . $number . ' 页 · ';
	if ( empty( $r['body'] ) || array( $url ) !== $r['chain'] ) { return archive_check_error( $prefix . '未能直接读取本站 HTML，请核对网址、跳转或超时。' ); }
	$dom = null;
	list( $fields, $errors ) = inspection_parse( $r['body'], $r['headers'], $url, $dom );
	if ( ! $dom || ! $dom->query( '//body' )->length || ! $dom->query( '//head' )->length ) {
		return archive_check_error( $prefix . '页面结构不完整，无法确认。' );
	}
	if ( $receipt ) {
		$proof = $dom->query( '//head/meta[@name="llq-render"]' );
		if ( empty( $r['share_cache_clear'] ) || 1 !== $proof->length
			|| ! hash_equals( share_marker( 0, $token, 'archive-answer:' . $identity ), $proof->item( 0 )->getAttribute( 'content' ) ) ) {
			return archive_check_error( $prefix . '无法确认本次渲染。请检查页面缓存和请求头转发。' );
		}
	}
	if ( $receipt && ! $after ) {
		if ( ! empty( $rule['title_grant'] ) && '1' !== $proof->item( 0 )->getAttribute( 'data-title' ) ) {
			return archive_check_error( $prefix . '主题没有提供可追加页码的 WordPress 标题。请取消标题页码，改在原组件设置。' );
		}
		if ( ! empty( $rule['description_grant'] ) && '1' !== $proof->item( 0 )->getAttribute( 'data-description' ) ) {
			return archive_check_error( $prefix . '本次渲染未确认描述交接接口。请取消描述页码后重试。' );
		}
	}
	$robots = array_merge( $fields['robots'], $fields['X-Robots-Tag'] );
	if ( in_array( true, inspection_robot_limits( $robots ), true ) || inspection_scoped_note( $fields )
		|| inspection_rule_notes( 'robots', $errors ) || inspection_rule_notes( 'canonical', $errors ) ) {
		return archive_check_error( $prefix . '存在索引限制、冲突或无法确认的声明，请先单页复检。' );
	}
	$canonicals = $fields['canonical'];
	if ( 1 === $number || $after ) {
		if ( ! ( 1 === count( $canonicals ) || ( ! $after && canonical_agreement( $canonicals ) ) )
			|| archive_listing_path_key( inspection_canonical_key( $canonicals[0]['value'], $url ) ) !== archive_listing_path_key( inspection_canonical_key( $url, '' ) )
			|| ( $after && PLUGIN_NAME !== $canonicals[0]['owner'] ) ) {
			return archive_check_error( $prefix . '未确认唯一有效的自指规范网址。请核对现有输出方。' );
		}
	} elseif ( $canonicals ) {
		return archive_check_error( $prefix . '已经有规范网址，不能叠加。请先核对现有组件。' );
	}
	$title = trim( $fields['title'][0]['value'] ?? '' );
	if ( 1 !== count( $fields['title'] ) || '' === $title || strlen( $title ) > 2048 ) { return archive_check_error( $prefix . '请先核对搜索标题。' ); }
	if ( $number > 1 && $rule['suffix'] && $after !== (bool) preg_match( '/第\s*' . $number . '\s*页|(?:^|\s)page\s+' . $number . '\b/iu', $title ) ) {
		return archive_check_error( $prefix . ( $after ? '未见确认的页码。' : '标题已有页码，请取消追加。' ) );
	}
	if ( ! empty( $rule['title_grant'] ) && ! $after
		&& ( ( $number > 1 && $title !== $job['first_title'] ) || preg_match( '/第\s*\d+\s*页|\bpage\s+\d+\b/iu', $title ) ) ) {
		return archive_check_error( $prefix . '标题已区分页码或与第一页不同，请取消追加标题页码，保留现有标题。' );
	}
	if ( ! empty( $rule['description_grant'] ) ) {
		$description = trim( $fields['description'][0]['value'] ?? '' );
		if ( 1 !== count( $fields['description'] ) || '' === $description || strlen( $description ) > 2048 ) {
			return archive_check_error( $prefix . '未确认唯一、非空的短描述，请取消描述页码并核对原组件。' );
		}
		if ( $after ) {
			if ( PLUGIN_NAME !== $fields['description'][0]['owner'] || archive_copy_label( $rule['description'], $number, $rule['total'] ) !== $description ) {
				return archive_check_error( $prefix . '实测描述与确认内容不一致。' );
			}
		} elseif ( ( $number > 1 && $description !== $rule['description'] ) || preg_match( '/第\s*\d+\s*页|\bpage\s+\d+\b/iu', $description ) ) {
			return archive_check_error( $prefix . '描述已区分页码或与第一页不同，请取消描述页码，保留现有内容。' );
		}
	}
	if ( ! $after ) {
		$sample = public_link_sample( $dom, $url, array( 'kind' => 'post_type_archive' ), true );
		$next = $number < $rule['total'] ? $rule['base'] . '?' . $rule['key'] . '=' . ( $number + 1 ) : '';
		if ( ! $sample || ! empty( $sample['ambiguous'] ) || ! empty( $sample['limited'] ) || archive_listing_path_key( $sample['next'] ) !== archive_listing_path_key( $next ) ) {
			return archive_check_error( $prefix . '未能核实连续且唯一的下一页链接。请检查总页数、多个列表和脚本翻页。' );
		}
		foreach ( $sample['pages'] as $other ) {
			if ( ( public_paging_parts( $other )[2] ?? 0 ) > $rule['total'] ) { return archive_check_error( $prefix . '发现超过填写总数的分页链接。' ); }
		}
	}
	return $title;
}

function archive_check_step( array $job ) {
	$n = 1 + $job['cursor'];
	if ( $n > $job['rule']['total'] || ! archive_check_current( $job ) ) { return archive_check_error( '预览或设置已变化，请重新检查。' ); }
	$visible = archive_observe_page( $job, $n, false, false, $description );
	if ( is_wp_error( $visible ) ) { return $visible; }
	if ( 1 === $n ) {
		$job['first_title'] = $visible;
		if ( ! empty( $job['rule']['description_grant'] ) ) { $job['rule']['description'] = $description; }
	} else {
		$live = archive_observe_page( $job, $n, true );
		if ( is_wp_error( $live ) ) { return $live; }
		if ( $live !== $visible ) { return archive_check_error( '两次读取的标题不同，请检查缓存或动态模板。' ); }
		if ( 2 === $n ) { $job['title'] = $visible; }
	}
	$job['cursor'] = $n;
	if ( $n === $job['rule']['total'] ) { $job['rule']['verified'] = true; }
	return $job;
}

function archive_check_ajax(): void {
	if ( 'POST' !== request_http_method() || ! current_user_can( 'manage_options' ) ) { wp_send_json_error( '需要管理员权限。', 403 ); }
	check_ajax_referer( 'llq_archive_check', 'nonce' );
	$key = archive_check_key();
	$step = maintenance_input( $_POST, 'stage' );
	if ( 'start' === $step ) {
		$suffix = maintenance_input( $_POST, 'suffix' );
		$job = archive_check_begin(
			maintenance_input( $_POST, 'url' ), maintenance_input( $_POST, 'total' ),
			in_array( $suffix, array( '1', 'scoped' ), true ), 'scoped' === $suffix, '1' === maintenance_input( $_POST, 'description' )
		);
	} else {
		$job = get_transient( $key );
		if ( 'next' !== $step || ! is_array( $job ) || ! hash_equals( $job['ticket'], maintenance_input( $_POST, 'ticket' ) ) || ! delete_transient( $key ) ) {
			wp_send_json_error( '进度已过期或已由其他窗口推进。', 409 );
		}
		$job = archive_check_step( $job );
	}
	if ( is_wp_error( $job ) ) { wp_send_json_error( $job->get_error_message(), 409 ); }
	$job['ticket'] = wp_generate_uuid4();
	if ( ! set_transient( $key, $job, max( 1, $job['expires'] - time() ) ) ) { wp_send_json_error( '暂时无法保存预览。', 409 ); }
	$complete = ! empty( $job['rule']['verified'] );
	wp_send_json_success( array(
		'ticket' => $job['ticket'], 'done' => $complete, 'checked' => $job['cursor'], 'total' => $job['rule']['total'],
		'redirect' => $complete ? archive_admin_url( array( 'archive_preview' => $job['ticket'] ) ) : '',
	) );
}

function archive_save_submit(): void {
	if ( 'POST' !== request_http_method() || ! current_user_can( 'manage_options' ) ) { wp_die( '需要管理员权限。', '', array( 'response' => 403 ) ); }
	check_admin_referer( 'llq_archive_save' );
	if ( ! class_exists( '\WP_Upgrader' ) ) { require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php'; }
	// Core's INSERT IGNORE lock also serializes writers in separate PHP workers.
	$until = time() + 60;
	if ( ! \WP_Upgrader::create_lock( 'llq_archive_write', 60 ) ) {
		wp_die( '另一位管理员正在保存归档规则，请稍后再试。', '', array( 'response' => 409, 'back_link' => true ) );
	}
	try {
		$result = archive_save_locked( $until, $_POST );
	} finally {
		if ( time() < $until ) { \WP_Upgrader::release_lock( 'llq_archive_write' ); }
	}
	if ( is_wp_error( $result ) ) { wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 409, 'back_link' => true ) ); }
	$notice = wp_generate_uuid4();
	set_transient( 'llq_preview_archive_notice_' . get_current_user_id(), array( $notice, $result ), 5 * MINUTE_IN_SECONDS );
	wp_safe_redirect( archive_admin_url( array( 'archive_result' => $notice ) ), 303 );
	exit;
}

function archive_needs_handoff( array $rule ): bool {
	return ! empty( $rule['handoff'] ) || ! empty( $rule['title_grant'] ) || ! empty( $rule['description_grant'] );
}

function archive_save_locked( int $until, array $input ) {
	$previous = get_option( 'llq_archive_listing_rules', array() );
	$rules = $previous;
	if ( ! is_array( $rules ) || '1' !== maintenance_input( $input, 'confirm' )
		|| ! hash_equals( archive_rule_revision(), maintenance_input( $input, 'revision' ) ) ) {
		return archive_check_error( '规则已变化或尚未确认，请重新打开设置。' );
	}
	$stage = maintenance_input( $input, 'stage' );
	if ( 'remove' === $stage ) {
		$index = maintenance_input( $input, 'target' );
		if ( ! isset( $rules[$index] ) ) { return archive_check_error( '找不到对应的归档规则。' ); }
		$target = archive_listing_target( array( 'key' => $index ) );
		if ( $target && ! archive_manage_target( $target ) ) { return archive_check_error( '当前账户不能管理此归档。' ); }
		unset( $rules[$index] );
	} elseif ( 'save' === $stage ) {
		$job = get_transient( archive_check_key() );
		if ( ! is_array( $job ) || ! hash_equals( $job['ticket'], maintenance_input( $input, 'ticket' ) )
			|| empty( $job['rule']['verified'] ) || $job['cursor'] !== $job['rule']['total'] || ! archive_check_current( $job )
			|| ( archive_needs_handoff( $job['rule'] ) && '1' !== maintenance_input( $input, 'handoff' ) )
			|| ! delete_transient( archive_check_key() ) ) { return archive_check_error( '预览已过期、目标已改变或未确认分页分工。' ); }
		$index = $job['target']['key'];
		$actual = archive_observe_page( $job, 2, true );
		if ( is_wp_error( $actual ) || $actual !== $job['title'] || ! archive_check_current( $job ) ) { return archive_check_error( '第 2 页或设置已变化，未保存。请重新核对。' ); }
		$rules[$index] = $job['rule'];
	} else { return archive_check_error( '未知操作。' ); }
	if ( time() >= $until || $previous !== get_option( 'llq_archive_listing_rules', array() ) || ! update_option( 'llq_archive_listing_rules', $rules, false ) ) {
		return archive_check_error( '设置已变化或保存失败，请刷新页面。' );
	}
	if ( 'save' === $stage ) {
		$check = archive_observe_page( $job, 2, true, true );
		if ( is_wp_error( $check ) ) {
			// Only undo the exact change we just made, never another administrator's edits.
			$current = get_option( 'llq_archive_listing_rules', array() );
			if ( time() >= $until || $current !== $rules || ! update_option( 'llq_archive_listing_rules', $previous, false ) ) {
				return archive_check_error( '复检未通过，规则已有其他变更或无法安全恢复。请立即检查归档规则。' );
			}
			return archive_check_error( '复检未通过，已恢复原设置。' . $check->get_error_message() );
		}
	}
	return $stage;
}

function archive_save_form( string $stage ): void {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'llq_archive_save' );
	echo '<input type="hidden" name="action" value="llq_archive_save"><input type="hidden" name="stage" value="' . esc_attr( $stage ) . '">';
	echo '<input type="hidden" name="revision" value="' . esc_attr( archive_rule_revision() ) . '">';
}

function render_archive_rules(): void {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	$rules = (array) get_option( 'llq_archive_listing_rules', array() );
	$job = get_transient( archive_check_key() );
	$ticket = query_value( 'archive_preview' );
	$notice = get_transient( 'llq_preview_archive_notice_' . get_current_user_id() );
	$result = is_array( $notice ) && isset( $notice[0], $notice[1] ) && hash_equals( $notice[0], query_value( 'archive_result' ) ) ? $notice[1] : '';
	$url = query_value( 'archive_url' );
	if ( ! $url || ! public_source_url( $url ) ) { $url = ''; }
	?>
	<details id="llq-archive-pages" class="llq-audit-rules" <?php if ( $url || $ticket || $result ) { echo 'open'; } ?>>
		<summary>类型目录、分类与标签分页 · <?php echo count( $rules ); ?> 条规则</summary>
		<p>适用于只有一个主列表、每页内容不同的归档。请复制「下一页」的完整地址。仅处理核对过的参数和页数，保留第一页、原生分页和其他筛选。</p>
		<?php if ( 'save' === $result ) : ?>
			<p role="status">已保存，且第 2 页的本站渲染已核对。请清理对应页面缓存后，再从访客视角复检。</p>
		<?php elseif ( 'remove' === $result ) : ?><p role="status">已移除归档规则，请刷新缓存并复检。</p><?php endif; ?>
		<?php if ( $ticket ) : ?>
			<?php if ( is_array( $job ) && ! empty( $job['rule']['verified'] ) && hash_equals( $job['ticket'], $ticket ) && archive_check_current( $job ) ) :
				$rule = $job['rule'];
				$example = $rule['base'] . '?' . $rule['key'] . '=2';
				?>
				<h3><?php echo esc_html( $job['target']['label'] ); ?> · 第 2 至 <?php echo (int) $rule['total']; ?> 页</h3>
				<p>已沿真实分页链接核对。以上后续分页没有规范网址，拟为每页补本页地址。第 2 页示例</p>
				<p><code><?php echo esc_html( $example ); ?></code></p>
				<p>实测标题「<?php echo esc_html( $job['title'] ); ?>」 · <?php echo $rule['suffix'] ? '将追加「第 2 页」' : '保持原样'; ?>。</p>
				<?php if ( ! empty( $rule['description_grant'] ) ) : ?>
					<p>实测描述「<?php echo esc_html( $rule['description'] ); ?>」</p>
					<p>拟输出「<?php echo esc_html( archive_copy_label( $rule['description'], 2, $rule['total'] ) ); ?>」</p>
				<?php else : ?><p>描述保持原样。</p><?php endif; ?>
				<?php archive_save_form( 'save' ); ?>
				<input type="hidden" name="ticket" value="<?php echo esc_attr( $ticket ); ?>">
				<label><input type="checkbox" name="confirm" value="1" required> 确认这是唯一主列表，且总页数正确</label>
				<?php if ( archive_needs_handoff( $rule ) ) : ?>
					<p><label><input type="checkbox" name="handoff" value="1" required> 仅授权上述分页补规范网址<?php if ( $rule['suffix'] ) { echo '、在原标题加页码'; } ?><?php if ( ! empty( $rule['description_grant'] ) ) { echo '、替代原描述并加页码'; } ?>。不更改全站分工、第一页和正文</label></p>
				<?php endif; ?>
				<p><button class="button button-primary">确认保存并复检第 2 页</button> <a href="<?php echo esc_url( archive_admin_url() ); ?>">取消</a></p></form>
			<?php else : ?><p>预览失效，请重新核对。</p><?php endif; ?>
		<?php endif; ?>
		<?php foreach ( $rules as $index => $saved ) :
			if ( ! is_array( $saved ) || empty( $saved['base'] ) || empty( $saved['key'] ) || empty( $saved['total'] ) ) { continue; }
			$target = archive_listing_target( array( 'key' => $index ) );
			$example = $saved['base'] . '?' . $saved['key'] . '=2';
			$active = archive_listing_for_url( $target, $example );
			?>
			<hr><strong><?php echo esc_html( $target['label'] ?? '原归档不可用' ); ?></strong>
			<p><?php echo esc_html( $example . ' · 共 ' . $saved['total'] . ' 页' ); ?></p>
			<p><?php echo $active ? '规则已启用，实际输出请以复检为准。' : '设置、主题或负责人已变化，本规则暂停。移除后可重新核对。'; ?>
				<?php if ( $active ) : ?>
					<?php echo esc_html( '规范网址' . ( $active['suffix'] ? ' · 标题页码' : '' ) . ( $active['description'] ? ' · 描述页码' : '' ) ); ?>
					<a href="<?php echo esc_url( inspection_url( array( 'target' => $example ) ) ); ?>">复检第 2 页</a><?php endif; ?></p>
			<?php archive_save_form( 'remove' ); ?>
			<input type="hidden" name="target" value="<?php echo esc_attr( $index ); ?>">
			<label><input type="checkbox" name="confirm" value="1" required> 仅移除该归档的分页规则</label> <button class="button">恢复默认</button></form>
		<?php endforeach; ?>
		<hr>
		<div data-llq-archive data-proof="<?php echo esc_attr( wp_create_nonce( 'llq_archive_check' ) ); ?>">
			<p><label>归档第 2 页网址 <input class="large-text" type="url" data-address value="<?php echo esc_attr( $url ); ?>" placeholder="https://…/catalog/?product-page=2"></label></p>
			<label>总页数 <input type="number" data-pages min="2" max="100" required></label>
			<p><label><input type="checkbox" data-suffix> 在重复的搜索标题中追加页码</label>
				<label><input type="checkbox" data-description> 为重复的目录描述加页码</label></p>
			<p class="description">不勾选时只检查缺失的规范网址。标题需支持 WordPress 标题过滤，描述需支持凌凌漆构造器的目录分工。即使全站已交给其他组件，也只会在逐页核对并确认后处理本组分页。</p>
			<p class="description">2–100 页。逐页匿名检查，每页最多两次请求，检查期间保持此页打开。预览从开始起 15 分钟内有效。总页数或模板改变后请重新核对。</p>
			<noscript>需要启用 JavaScript 才能按页检查。</noscript>
			<button type="button" class="button" data-scan disabled>检查并预览</button>
			<button type="button" class="button-link" data-stop hidden>停止</button>
			<p role="status" data-note></p>
		</div>
	</details>
	<?php
}
