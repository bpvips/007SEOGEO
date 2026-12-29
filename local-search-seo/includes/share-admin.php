<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/share-verify.php';

function share_has_self_canonical( array $item, string $url ): bool {
	$canonical = $item['fields']['canonical'] ?? array();
	$key = inspection_canonical_key( $url, '' );
	return '' !== $key && ( $item['chain'] ?? array() ) === array( $url )
		&& is_array( $canonical ) && 1 === count( $canonical ) && is_string( $canonical[0]['value'] ?? null )
		&& $key === inspection_canonical_key( $canonical[0]['value'], $url );
}

/** Both the ordinary visitor and the verified render must show a completely absent family. */
function share_missing_groups( int $id, array $sample ): array {
	if ( empty( $sample['observed_html'] ) || ! empty( $sample['needs_recheck'] )
		|| empty( $sample['standard'] ) || ( $sample['id'] ?? null ) !== $id
		|| ( $sample['time'] ?? 0 ) <= time() - HOUR_IN_SECONDS || ! share_batch_allowed( $id ) ) { return array(); }
	$url = $id ? get_permalink( $id ) : home_url( '/' );
	if ( ! $url || ! share_has_self_canonical( $sample, $url ) ) { return array(); }
	$values = seo_card_values( $id );
	foreach ( social_formats() as $key => $name ) {
		if ( array() !== ( $sample['fields'][$name] ?? null ) || social_enabled( $id, $key ) ) { unset( $values[$name] ); }
	}
	return $values;
}

function seo_card_candidates( array $item ): array {
	if ( empty( $item['input_signature'] ) || '已验证' !== ( $item['status'] ?? '' ) ) { return array(); }
	return share_missing_groups( (int) $item['id'], $item );
}

function share_sources( int $id ): array {
	$owners = array();
	foreach ( array( 'title', 'description', 'canonical', 'open_graph', 'x_card' ) as $name ) {
		$owners[$name] = output_owner( $name, $id );
	}
	return $owners;
}

function share_source_note( int $id ): string {
	foreach ( array( 'title', 'description', 'canonical' ) as $key ) {
		if ( ! owns_output( $key, $id ) ) {
			return '搜索字段有其他分工。请核对分享文案，留空时取本站预览。开启分享不会接管搜索字段。';
		}
	}
	return '';
}

/** Display the actual blocking condition separately for each format. Never infer an owner from missing HTML. */
function share_group_reason( int $id, string $key, array $sample, array $eligible, array $probe = array() ): string {
	$name = social_formats()[$key];
	$route = social_route( $key, $id );
	if ( ! empty( $sample['needs_recheck'] ) || ( $sample['time'] ?? 0 ) <= time() - HOUR_IN_SECONDS ) { return '样本已过期，请重新复检。'; }
	if ( empty( $sample['observed_html'] ) ) { return '未取得公开 HTML。'; }
	if ( ! empty( $sample['fields'][$name] ) || ! empty( $probe['fields'][$name] ) ) {
		return '已有标签，保留原输出。缺项请在原组件补充。';
	}
	if ( output_seo_provider() ) { return '已检测到 ' . output_seo_provider() . '，本站暂停分享输出。'; }
	if ( 'unknown' === $route ) { return '分工未确认，请先核对输出设置。'; }
	if ( 'local' !== $route ) { return '已交给其他组件，请在对应组件核对。'; }
	if ( social_enabled( $id, $key ) ) { return '已有授权但未见标签，请核对分享资料、页面模板和缓存。'; }
	$url = $id ? get_permalink( $id ) : home_url( '/' );
	if ( ! $url || ! share_has_self_canonical( $sample, $url ) || ( $probe && ! share_has_self_canonical( $probe, $url ) ) ) {
		return '需唯一且指向本页的规范网址，请先核对 Canonical。';
	}
	if ( 'og' === $key && ! social_image_id( $id, $key ) ) { return '请在编辑器设置分享图，或选择全站默认图。'; }
	if ( ! isset( $eligible[$name] ) ) { return '请核对分享标题、规范网址或页面访问权限。'; }
	if ( in_array( $name, seo_card_settings( $id )['formats'] ?? array(), true ) ) { return '原授权已暂停，需重新确认。'; }
	return '本页尚未授权。';
}

/** Use a signed render as additional evidence only, never as a replacement for the visitor response. */
function share_review( int $id, array $sample ): array {
	$eligible = share_missing_groups( $id, $sample );
	$probe = $eligible ? share_render_probe( $id ) : array();
	$values = $probe ? array_intersect_key( seo_card_candidates( $probe ), $eligible ) : array();
	$parts = array();
	if ( $values ) {
		$parts[] = '可开启 ' . implode( '、', array_keys( $values ) ) . '。';
		$parts[] = share_source_note( $id );
	}
	if ( $eligible && ! $probe ) { $parts[] = '未能确认本次渲染，请核对缓存、请求头和访问状态。未修改。'; }
	foreach ( social_formats() as $key => $name ) {
		if ( ! isset( $values[$name] ) && ( ! isset( $eligible[$name] ) || $probe ) ) {
			$parts[] = $name . ' · ' . share_group_reason( $id, $key, $sample, $values, $probe );
		}
	}
	if ( '已验证' !== ( $sample['status'] ?? '' ) ) { $parts[] = '访客缓存时效未确认。'; }
	return array( 'values' => $values, 'message' => implode( ' ', array_filter( $parts ) ) );
}

function share_ticket( array $item, array $available ): string {
	return wp_hash( serialize( array( get_current_user_id(), $item['id'], $item['sample_stamp'] ?? '', seo_card_environment(), seo_card_settings( $item['id'] ), social_preferences(), social_profile( $item['id'] ), share_sources( $item['id'] ), $available ) ) );
}

/** Only use the saved, same-site representative image. Never load an arbitrary URL from a sampled tag. */
function render_share_preview( array $item, int $id ): void {
	$values = seo_card_values( $id );
	$thumbnails = array();
	foreach ( social_formats() as $key => $label ) {
		$media = social_image_id( $id, $key );
		if ( $media && current_user_can( 'read_post', $media ) ) {
			$thumbnails[social_media_url( $media )] = wp_get_attachment_image_url( $media, 'medium_large' );
		}
	}
	$shown = array();
	foreach ( array( 'Open Graph' => 'og:', 'X Card' => 'twitter:' ) as $name => $prefix ) {
		$tags = array();
		foreach ( $item['fields'][$name] ?? array() as $row ) {
			$pair = explode( ': ', $row['value'] ?? '', 2 );
			if ( isset( $pair[1] ) && ! isset( $tags[$pair[0]] ) ) { $tags[$pair[0]] = $pair[1]; }
		}
		$observed = ! empty( $tags );
		if ( ! $observed ) { $tags = $values[$name] ?? array(); }
		if ( ! $tags ) { continue; }
		$title = $tags[$prefix . 'title'] ?? '';
		$description = $tags[$prefix . 'description'] ?? '';
		$image = $tags[$prefix . 'image'] ?? '';
		$signature = serialize( array( $observed, $title, $description, $image ) );
		if ( isset( $shown[$signature] ) ) { $shown[$signature]['label'] .= ' / ' . $name; continue; }
		$shown[$signature] = compact( 'title', 'description', 'image', 'observed' ) + array( 'label' => $name );
	}
	foreach ( $shown as $card ) {
		echo '<div class="llq-social-preview"><small>' . esc_html( $card['label'] . ( $card['observed'] ? ' · 本次采样示意' : ' · 本站拟生成，未实测到' ) ) . '</small>';
		$thumbnail = $thumbnails[$card['image']] ?? '';
		if ( $thumbnail && canonical_input( $thumbnail ) ) {
			echo '<img src="' . esc_url( $thumbnail ) . '" alt="" loading="lazy">';
		} elseif ( $card['image'] ) { echo '<small>图片地址已提供，未加载外部或未匹配图片。</small>'; }
		echo '<strong>' . esc_html( $card['title'] ?: '未见标题' ) . '</strong><p>' . esc_html( $card['description'] ?: '未见描述' ) . '</p></div>';
	}
}

function render_share_options( array $item ): void {
	if ( ! isset( $item['id'] ) || empty( $item['standard'] ) || ! inspection_report_has_content( $item ) ) { return; }
	$id = (int) $item['id'];
	$selected = seo_card_settings( $id );
	$eligible = share_missing_groups( $id, $item );
	$available = '已验证' === ( $item['status'] ?? '' ) && ! empty( $item['input_signature'] ) ? $eligible : array();
	$gaps = share_missing_fields( (array) ( $item['fields'] ?? array() ) );
	$confirmed = empty( $item['needs_recheck'] ) && '已验证' === ( $item['status'] ?? '' ) && ! empty( $item['observed_html'] );
	$source = $eligible ? share_source_note( $id ) : '';
	?>
	<details class="llq-question"><summary>分享卡片 · 本页<?php echo $confirmed ? ( $gaps ? ' · 可核对' : '' ) : ' · 待复检'; ?><?php if ( $gaps && ! empty( $item['observed_html'] ) && empty( $item['needs_recheck'] ) ) { echo ' · 未见 ' . esc_html( implode( '、', $gaps ) ); } ?></summary>
	<?php if ( empty( $item['observed_html'] ) ) : ?>
		<p>未获取可用 HTML，无法判断分享标签。请重新复检。</p>
	<?php elseif ( ! empty( $item['needs_recheck'] ) ) : ?>
		<p>本页或设置已变更，请重新复检。</p>
	<?php else : ?>
		<?php foreach ( social_formats() as $key => $name ) :
			$fields = (array) ( $item['fields'][$name] ?? array() );
			$reason = ! $fields || ! empty( $gaps[$name] ) ? share_group_reason( $id, $key, $item, $eligible ) : '';
			echo '<p>' . esc_html( $name . ' · 实测 ' . count( $fields ) . ' 项 ' . $reason ) . '</p>';
		endforeach; ?>
		<?php if ( $source ) : ?><p><?php echo esc_html( $source ); ?></p><?php endif; ?>
		<?php render_share_preview( $item, $id ); ?>
		<?php if ( $gaps ) :
			$edit = $id && bulk_eligible( $id ) ? get_edit_post_link( $id, 'raw' ) : '';
			if ( $edit ) { echo '<a href="' . esc_url( add_query_arg( 'llq_panel', 'social', $edit ) ) . '" target="_blank" rel="noopener">编辑本页分享资料 ↗</a> · '; } ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=local-search-seo-settings#llq-social' ) ); ?>">默认分享图与分工</a>
		<?php endif; ?>
		<?php if ( ! $confirmed && $eligible ) :
			share_verify_controls( $item ); ?>
			<p>普通样本未确认缓存状态，分享验证只核对本次渲染，不改变普通复检结论。</p>
		<?php endif; ?>
	<?php endif; ?>
	<?php if ( $available || $selected ) : ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-llq-confirm="仅更改本页分享标签，随后匿名复检本页。">
		<input type="hidden" name="action" value="llq_share_cards"><input type="hidden" name="post_id" value="<?php echo (int) $id; ?>">
		<input type="hidden" name="ticket" value="<?php echo esc_attr( share_ticket( $item, $available ) ); ?>">
		<?php wp_nonce_field( 'llq_share_cards' ); ?>
		<?php if ( $available ) : ?>
			<p>仅补充本页整组缺失的标签。分享资料优先，其次使用本站搜索预览。若主题已提供，请勿开启。</p>
			<?php foreach ( $available as $format => $tags ) : ?>
				<label><input type="checkbox" name="formats[]" value="<?php echo esc_attr( $format ); ?>">启用 <?php echo esc_html( $format ); ?></label>
				<ul><?php foreach ( $tags as $key => $value ) { echo '<li>' . esc_html( $key . ' · ' . $value ) . '</li>'; } ?></ul>
			<?php endforeach; ?>
			<button class="button" name="decision" value="enable">确认开启并复检</button>
		<?php endif; ?>
		<?php if ( $selected ) : ?>
			<p>本站登记：<?php echo esc_html( implode( '、', $selected['formats'] ) ); ?>。主题或启用插件列表变更时暂停，复检后可重新确认。</p>
			<?php foreach ( social_formats() as $key => $name ) :
				if ( ! in_array( $name, $selected['formats'], true ) ) { continue; } ?>
				<button class="button" name="decision" value="disable_<?php echo esc_attr( $key ); ?>">停用 <?php echo esc_html( $name ); ?></button>
			<?php endforeach; ?>
			<?php if ( count( $selected['formats'] ) > 1 ) : ?><button class="button" name="decision" value="disable">停用本页全部分享输出并复检</button><?php endif; ?>
		<?php endif; ?>
	</form>
	<?php endif; ?>
	</details>
	<?php
}

function share_cards_submit(): void {
	if ( ! current_user_can( 'manage_options' ) || 'POST' !== request_http_method() ) { wp_die( '无权限。', '', array( 'response' => 403 ) ); }
	check_admin_referer( 'llq_share_cards' );
	confirm_write( '更改本页分享标签并复检？', inspection_url(), wp_unslash( $_POST ) );
	$id = maintenance_input( $_POST, 'post_id' );
	if ( ! ctype_digit( $id ) || (string) (int) $id !== $id ) { wp_die( '请核对页面编号。', '', array( 'response' => 400 ) ); }
	$id = (int) $id;
	foreach ( output_recent_report() as $item ) {
		if ( $id !== $item['id'] || empty( $item['standard'] ) || ( $id && ! bulk_eligible( $id ) ) ) { continue; }
		$available = seo_card_candidates( $item );
		if ( ! hash_equals( share_ticket( $item, $available ), maintenance_input( $_POST, 'ticket' ) ) ) { continue; }
		$previous = seo_card_settings( $id );
		$decision = maintenance_input( $_POST, 'decision' );
		if ( $previous && in_array( $decision, array( 'disable', 'disable_og', 'disable_x' ), true ) ) {
			$value = $previous;
			if ( 'disable' === $decision ) { $value['formats'] = array(); }
			else {
				$key = substr( $decision, 8 );
				$value['formats'] = array_values( array_diff( $value['formats'], array( social_formats()[$key] ) ) );
				unset( $value['approvals'][$key] );
			}
			$stored = share_batch_raw( $id );
			$ok = is_array( $stored ) && $stored && share_swap( $id, $stored, $value['formats'] ? $value : array() );
		} else {
			if ( 'enable' !== $decision ) { break; }
			$formats = filter_var( wp_unslash( $_POST['formats'] ?? array() ), FILTER_VALIDATE_REGEXP, REQUEST_FORMATS );
			if ( ! is_array( $formats ) || ! $formats || count( $formats ) > 2 ) { break; }
			$wanted = array_intersect_key( $available, array_flip( array_filter( $formats, 'is_string' ) ) );
			if ( count( $wanted ) !== count( $formats ) ) { break; }
			$result = share_commit_verified( $id, $item, $wanted, share_ticket( $item, array() ), true );
			if ( empty( $result['written'] ) ) { break; }
			inspection_save_report( inspection_collect( array( (string) $id ) ) );
			share_result( $result );
			return;
		}
		if ( ! $ok ) { wp_die( '设置没有变化，请核对当前分工。', '', array( 'response' => 409, 'back_link' => true ) ); }
		inspection_save_report( inspection_collect( array( (string) $id ) ) );
		wp_safe_redirect( inspection_url( array( 'share_done' => 1 ) ), 303 );
		exit;
	}
	wp_die( '请先复检标准页面，并选择需要开启的缺失项。', '', array( 'response' => 409, 'back_link' => true ) );
}
