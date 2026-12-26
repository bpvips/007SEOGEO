<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

function output_fields(): array {
	return array( 'title', 'description', 'canonical', 'robots', 'keywords', 'dateUpdate', 'schema' );
}

function output_owner( string $field, int $id ): string {
	$details = output_responsibility( $field, $id, (array) get_option( 'llq_output_settings' ) );
	return $details['owner'];
}

function output_is_manually_delegated( string $field, array $settings ): bool {
	return in_array( $field, (array) ( $settings['external'] ?? array() ), true );
}

function output_responsibility( string $field, int $id, array $settings ): array {
	$manual = output_is_manually_delegated( $field, $settings );
	$automatic = false;
	if ( in_array( $field, array( 'description', 'canonical', 'dateUpdate', 'schema' ), true ) ) {
		$detected = $id ? get_post_meta( $id, '_llq_foreign_output', true ) : get_option( 'llq_foreign_home' );
		$automatic = in_array( $field, (array) $detected, true );
	}
	$providers = output_seo_providers();
	$provider = implode( ' + ', $providers );
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- 保留现有站点的输出分工，不能使第三方重复输出。
	$after_manual = $automatic ? 'external' : ( count( $providers ) > 1 ? 'unknown' : ( $provider ?: apply_filters( 'llq_seo_output_owner', 'local', $field, $id ) ) );
	return array(
		'owner' => $manual ? 'external' : $after_manual,
		'manual' => $manual, 'automatic' => $automatic, 'provider' => $provider, 'after_manual' => $after_manual,
	);
}

/** Describe saved routing, never infer that a visitor actually received a tag. */
function editor_output_route( int $id, string $field ): string {
	if ( in_array( $field, array( 'focus', 'related', 'intent' ), true ) ) { return ''; }
	$field = 'noindex' === $field ? 'robots' : $field;
	$detail = output_responsibility( $field, $id, (array) get_option( 'llq_output_settings' ) );
	if ( $detail['manual'] ) { return '全站指定其他组件'; }
	if ( $detail['automatic'] ) { return '本页历史让权'; }
	if ( 'unknown' === $detail['owner'] ) { return '输出方未确认'; }
	if ( 'external' === $detail['owner'] ) { return '主题或其他组件'; }
	return 'local' === $detail['owner'] ? '' : ( $detail['owner'] ?: '输出方未确认' );
}

function routing_badge( bool $local ): void {
	if ( ! $local ) { echo ' <small class="llq-local-only">仅保存 · 不输出</small>'; }
}

function routing_settings_link(): void {
	if ( current_user_can( 'manage_options' ) ) {
		echo ' <a href="' . esc_url( admin_url( 'admin.php?page=local-search-seo-settings#llq-output-owner' ) ) . '" target="_blank" rel="noopener">查看输出分工</a>';
	}
}

function render_editor_routing( int $id, bool $builder ): void {
	$labels = array( 'title' => '标题', 'description' => '描述', 'canonical' => '规范网址', 'robots' => '索引设置' );
	if ( ! $builder ) { $labels['keywords'] = '关键词'; }
	$groups = $delegated = array();
	foreach ( $labels as $field => $label ) {
		$route = editor_output_route( $id, $field );
		if ( '' !== $route ) { $groups[$route][] = $label; $delegated[] = 'robots' === $field ? 'noindex' : $field; }
	}
	if ( ! $groups ) { return; }
	echo '<div class="llq-routing" data-routed="' . esc_attr( implode( ' ', $delegated ) ) . '" role="note"><strong>以下设置只保存在本站插件</strong>';
	foreach ( $groups as $route => $fields ) {
		echo '<div>' . esc_html( implode( '、', $fields ) . ' · ' . $route ) . '</div>';
	}
	echo '请在对应组件修改，发布后核对实际输出。';
	if ( current_user_can( 'manage_options' ) ) {
		echo ' <a target="_blank" rel="noopener" href="' . esc_url( admin_url( 'admin.php?page=local-search-seo-settings#llq-output-owner' ) ) . '">查看分工</a>';
		if ( 'publish' === get_post_status( $id ) && ! get_post_field( 'post_password', $id, 'raw' ) ) {
			echo ' <a target="_blank" rel="noopener" href="' . esc_url( inspection_url( array( 'ids' => $id ) ) ) . '">公开复检</a>';
		}
	}
	echo '</div>';
}

function output_seo_providers(): array {
	$providers = array();
	if ( defined( 'WPSEO_VERSION' ) || function_exists( 'YoastSEO' ) ) { $providers[] = 'Yoast SEO'; }
	if ( defined( 'RANK_MATH_VERSION' ) ) { $providers[] = 'Rank Math'; }
	return $providers;
}

function output_seo_provider(): string {
	return implode( ' + ', output_seo_providers() );
}

function output_multiple_seo_providers(): bool {
	return count( output_seo_providers() ) > 1;
}

function output_switches(): array {
	return array( 'schema' => array( 'schema', 'JSON-LD' ), 'dateUpdate' => array( 'date', 'dateUpdate' ) );
}

function owns_output( string $field, int $id ): bool {
	return 'local' === output_owner( $field, $id );
}

function has_local_noindex( int $id ): bool {
	return '1' === meta_value( $id, 'noindex' ) && owns_output( 'robots', $id );
}

function has_local_alternate_canonical( int $id, string $permalink ): bool {
	$canonical = canonical_input( meta_value( $id, 'canonical' ) );
	return '' !== $canonical && ! same_url( $canonical, $permalink ) && owns_output( 'canonical', $id );
}
