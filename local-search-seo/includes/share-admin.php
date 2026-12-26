<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/share-verify.php';

function seo_card_candidates( array $item ): array {
	if ( empty( $item['standard'] ) || empty( $item['observed_html'] ) || empty( $item['input_signature'] ) ||
		! empty( $item['needs_recheck'] ) || '已验证' !== $item['status'] || $item['time'] <= time() - HOUR_IN_SECONDS ) { return array(); }
	$id = (int) $item['id'];
	$url = $id ? get_permalink( $id ) : home_url( '/' );
	if ( ( $id && ! bulk_eligible( $id ) ) || $item['chain'] !== array( $url ) ) { return array(); }
	$canonical = $item['fields']['canonical'] ?? array();
	if ( ! is_array( $canonical ) || 1 !== count( $canonical ) || ! is_string( $canonical[0]['value'] ?? null )
		|| inspection_canonical_key( $canonical[0]['value'], $url ) !== inspection_canonical_key( $url, '' ) ) { return array(); }
	$values = seo_card_values( $id );
	foreach ( $values as $name => $fields ) {
		if ( array() !== ( $item['fields'][$name] ?? null ) ) { unset( $values[$name] ); }
	}
	return $values;
}

function share_ticket( array $item, array $available ): string {
	return wp_hash( serialize( array( get_current_user_id(), $item['id'], $item['sample_stamp'] ?? '', seo_card_environment(), seo_card_settings( $item['id'] ), social_preferences(), social_profile( $item['id'] ), $available ) ) );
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
	$available = seo_card_candidates( $item );
	$gaps = share_missing_fields( (array) ( $item['fields'] ?? array() ) );
	$confirmed = empty( $item['needs_recheck'] ) && '已验证' === $item['status'] && ! empty( $item['observed_html'] );
	?>
	<details class="llq-question"><summary>分享卡片 · 本页<?php echo $confirmed ? ( $gaps ? ' · 可核对' : '' ) : ' · 待复检'; ?></summary>
	<?php if ( empty( $item['observed_html'] ) ) : ?><p>未获取可用 HTML，无法判断分享标签。请重新复检。</p><?php elseif ( $gaps ) : ?><p>本次样本未见 <?php echo esc_html( implode( '、', $gaps ) ); ?>。仅在需要社交分享时补充，不影响网页收录设置。</p><?php endif; ?>
	<?php foreach ( array( 'Open Graph', 'X Card' ) as $name ) :
		$fields = (array) ( $item['fields'][$name] ?? array() );
		if ( ! empty( $item['observed_html'] ) ) { echo '<p>' . esc_html( $name . ' · 实测 ' . count( $fields ) . ' 项' ) . '</p>'; }
	endforeach; ?>
	<?php if ( ! empty( $item['observed_html'] ) ) { render_share_preview( $item, $id ); } ?>
	<?php if ( ! $confirmed && ! empty( $item['observed_html'] ) && empty( $item['needs_recheck'] ) ) { share_verify_controls( $item ); } ?>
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
	<?php if ( ! $confirmed ) : ?><p>普通样本未确认缓存状态，分享验证只核对本次渲染，不改变普通复检结论。</p>
	<?php else :
		foreach ( social_formats() as $key => $name ) {
			if ( isset( $available[$name] ) || ! empty( $item['fields'][$name] ) ) { continue; }
			$why = 'local' !== social_route( $key, $id ) ? '已交给其他组件或分工未确认。' :
				( 'og' === $key && ! social_image_id( $id, $key ) ? '请先选择可公开访问的分享图。' : '请核对标题以及规范网址是否唯一且指向本页。' );
			echo '<p>' . esc_html( $name . ' · ' . $why ) . '</p>';
		}
	endif; ?>
	</details>
	<?php
}

function share_cards_submit(): void {
	if ( ! current_user_can( 'manage_options' ) || 'POST' !== request_http_method() ) { wp_die( '无权限。', '', array( 'response' => 403 ) ); }
	check_admin_referer( 'llq_share_cards' );
	confirm_write( '更改本页分享标签并复检？', inspection_url(), wp_unslash( $_POST ) );
	$id = absint( maintenance_input( $_POST, 'post_id' ) );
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
			if ( $value['formats'] ) {
				$ok = $id ? update_post_meta( $id, meta_key( 'cards' ), $value ) : update_option( 'llq_home_cards', $value, false );
			} else {
				$ok = $id ? delete_post_meta( $id, meta_key( 'cards' ) ) : delete_option( 'llq_home_cards' );
			}
		} else {
			if ( 'enable' !== $decision ) { break; }
			$formats = array_intersect( array_keys( $available ), array_filter( (array) ( filter_var( wp_unslash( $_POST['formats'] ?? array() ), FILTER_VALIDATE_REGEXP, REQUEST_FORMATS ) ), 'is_string' ) );
			if ( ! $formats ) { break; }
			$fresh = inspection_collect( array( (string) $id ) );
			$now = seo_card_candidates( $fresh[0] ?? array() );
			if ( ! hash_equals( share_ticket( $item, $available ), maintenance_input( $_POST, 'ticket' ) ) ) { break; }
			foreach ( $formats as $key ) {
				if ( ( $now[$key] ?? null ) !== $available[$key] ) { wp_die( '最新响应或分工已变化，未开启。请重新复检。', '', array( 'response' => 409, 'back_link' => true ) ); }
			}
			if ( $previous !== seo_card_settings( $id ) ) { wp_die( '本页分享设置已变化，请复检。', '', array( 'response' => 409, 'back_link' => true ) ); }
			$value = share_grant( $id, $formats, $previous );
			$ok = $id ? update_post_meta( $id, meta_key( 'cards' ), $value ) : update_option( 'llq_home_cards', $value, false );
		}
		if ( ! $ok ) { wp_die( '设置没有变化，请核对当前分工。', '', array( 'response' => 409, 'back_link' => true ) ); }
		inspection_save_report( inspection_collect( array( (string) $id ) ) );
		wp_safe_redirect( inspection_url( array( 'share_done' => 1 ) ), 303 );
		exit;
	}
	wp_die( '请先复检标准页面，并选择需要开启的缺失项。', '', array( 'response' => 409, 'back_link' => true ) );
}
