<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

function register_taxonomy_tools(): void {
	if ( ! optional_module( 'taxonomies' ) ) { return; }
	if ( is_admin() ) {
		foreach ( get_taxonomies( array( 'public' => true ) ) as $taxonomy ) {
			if ( ! is_taxonomy_viewable( $taxonomy ) ) { continue; }
			add_filter( "manage_edit-{$taxonomy}_columns", static function ( $columns ) {
				$columns['llq_term_seo'] = __( '搜索设置', 'local-search-seo' );
				return $columns;
			} );
			add_filter( "manage_{$taxonomy}_custom_column", __NAMESPACE__ . '\term_search_column', 10, 3 );
			add_action( $taxonomy . '_edit_form_fields', __NAMESPACE__ . '\render_term_search' );
		}
		add_action( 'edited_term', __NAMESPACE__ . '\save_term_search' );
	}
	add_action( 'wp', __NAMESPACE__ . '\setup_term_output' );
	add_filter( 'wp_sitemaps_taxonomies_query_args', __NAMESPACE__ . '\term_sitemap_args', 10, 2 );
}

function term_search_column( $content, $column, $id ) {
	if ( 'llq_term_seo' !== $column || ! current_user_can( 'edit_term', $id ) ) { return $content; }
	$values = (array) get_term_meta( $id, '_llq_term_search', true );
	$labels = array( 'title' => '标题', 'description' => '描述', 'canonical' => '规范网址', 'noindex' => '不收录' );
	$saved = array_intersect_key( $labels, array_filter( $values ) );
	return $content . esc_html( $saved ? '已保存 · ' . implode( '、', $saved ) : '沿用默认设置' );
}

function render_term_search( \WP_Term $term ): void {
	if ( ! current_user_can( 'edit_term', $term->term_id ) ) { return; }
	$values = (array) get_term_meta( $term->term_id, '_llq_term_search', true );
	$delegated = array();
	foreach ( array( 'title' => '标题', 'description' => '描述', 'canonical' => '规范网址', 'robots' => '收录指令' ) as $field => $label ) {
		if ( ! term_owns_output( $field, $term->taxonomy ) ) { $delegated[$field] = $label; }
	}
	?>
	<tr class="form-field"><th scope="row"><?php esc_html_e( '分类与标签 SEO', 'local-search-seo' ); ?></th><td>
		<?php wp_nonce_field( 'llq_term_' . $term->term_id, '_llq_term_nonce', false ); ?>
		<?php render_search_preview( 0, 'term', $term ); ?>
		<?php render_search_overrides( 0, 'term', $values, $term ); ?>
		<details class="llq-term-controls" <?php echo ! empty( $values['noindex'] ) || ! empty( $values['canonical'] ) || query_has_marker( 'llq_term_invalid' ) ? 'open' : ''; ?>><summary>规范网址与索引（高级）</summary>
		<p><label>规范网址（可选）<?php routing_badge( ! isset( $delegated['canonical'] ) ); ?><input type="url" name="llq_term[canonical]" value="<?php echo esc_attr( $values['canonical'] ?? '' ); ?>"></label></p>
		<p class="description">内容重复时填本站首选网址，仅用于归档首页。本站输出指向其他页面时，核心地图将排除此归档。</p>
		<?php if ( query_has_marker( 'llq_term_invalid' ) ) : ?><p role="alert">规范网址无效，已保留此前的值。请填写本站完整网址。</p><?php endif; ?>
		<label><input type="checkbox" name="llq_term[noindex]" value="1" <?php checked( ! empty( $values['noindex'] ) ); ?>> <?php esc_html_e( '建议不收录此归档及分页', 'local-search-seo' ); routing_badge( ! isset( $delegated['robots'] ) ); ?></label>
		</details>
		<p class="description">预览仅用于归档首页。自动描述取自上方的分类或标签说明。</p>
		<?php
		$key = 'llq_preview_term_' . get_current_user_id() . '_' . $term->term_id;
		$changed = get_transient( $key );
		if ( $changed ) { delete_transient( $key ); }
		if ( $delegated ) {
			$saved = array_intersect_key( $delegated, array_flip( array_filter( (array) $changed, 'is_string' ) ) );
			echo '<p role="status">' . esc_html( $saved ? implode( '、', $saved ) . ' 已保存，本站插件不输出。' : '以下设置只保存，请复检实际结果：' . implode( '、', $delegated ) );
			routing_settings_link();
			echo '</p>';
		}
		$link = get_term_link( $term );
		?>
		<?php if ( current_user_can( 'manage_options' ) && ! is_wp_error( $link ) ) : ?>
			<a href="<?php echo esc_url( inspection_url( array( 'target' => $link ) ) ); ?>"><?php esc_html_e( '复检公开页面', 'local-search-seo' ); ?></a>
		<?php endif; ?>
	</td></tr>
	<?php
}

function save_term_search( int $id ): void {
	$nonce = sanitize_text_field( wp_unslash( $_POST['_llq_term_nonce'] ?? '' ) );
	if ( ! wp_verify_nonce( $nonce, 'llq_term_' . $id ) || ! current_user_can( 'edit_term', $id ) ) { return; }
	$data = filter_var( wp_unslash( $_POST['llq_term'] ?? array() ), FILTER_VALIDATE_REGEXP, REQUEST_FIELDS );
	if ( ! is_string( $data['title'] ?? null ) || ! is_string( $data['description'] ?? null ) ) { return; }
	$term = get_term( $id );
	if ( ! $term instanceof \WP_Term || ! is_taxonomy_viewable( $term->taxonomy ) ) { return; }
	$previous = (array) get_term_meta( $id, '_llq_term_search', true );
	$canonical = $previous['canonical'] ?? '';
	if ( is_string( $data['canonical'] ?? null ) ) {
		$raw = trim( $data['canonical'] );
		$valid = canonical_input( $raw );
		if ( '' === $raw || '' !== $valid ) {
			$canonical = $valid;
		} else {
			add_filter( 'redirect_term_location', static function ( $location ) use ( $term ) {
				$edit = get_edit_term_link( $term->term_id, $term->taxonomy );
				return add_query_arg( 'llq_term_invalid', 1, $edit ?: $location );
			} );
		}
	}
	$values = array_filter( array(
		'canonical' => $canonical,
		'title' => seo_plain_text( $data['title'] ),
		'description' => seo_plain_text( $data['description'] ),
		'noindex' => '1' === ( $data['noindex'] ?? '' ) ? '1' : '',
	), 'strlen' );
	$initial = filter_var( wp_unslash( $_POST['llq_seo_initial'] ?? array() ), FILTER_VALIDATE_REGEXP, REQUEST_FIELDS );
	foreach ( seo_unchanged_overrides( $data, (array) $initial ) as $field ) {
		if ( isset( $previous[$field] ) ) { $values[$field] = $previous[$field]; }
		else { unset( $values[$field] ); }
	}
	if ( $values ) { update_term_meta( $id, '_llq_term_search', wp_slash( $values ) ); }
	else { delete_term_meta( $id, '_llq_term_search' ); }
	$changed = array();
	foreach ( array( 'title', 'description', 'canonical', 'noindex' ) as $field ) {
		if ( ( $values[$field] ?? '' ) !== ( $previous[$field] ?? '' ) ) { $changed[] = 'noindex' === $field ? 'robots' : $field; }
	}
	if ( $changed && $values === (array) ( get_term_meta( $id, '_llq_term_search', true ) ?: array() ) ) {
		set_transient( 'llq_preview_term_' . get_current_user_id() . '_' . $id, $changed, 120 );
	}
}

function term_owns_output( string $field, string $taxonomy = '' ): bool {
	$catalog = 'Elementor\Modules\ProductCatalog\Classes\Catalog_SEO';
	$module = 'Elementor\Modules\ProductCatalog\Module';
	if ( in_array( $field, array( 'description', 'canonical' ), true )
		&& class_exists( $catalog, false )
		&& defined( $module . '::TAX_CAT' ) && defined( $module . '::TAX_TAG' )
		&& in_array( $taxonomy, array( $module::TAX_CAT, $module::TAX_TAG ), true )
		&& is_callable( array( $catalog, 'enabled' ) ) && $catalog::enabled()
		&& false !== has_action( 'wp_head', array( $catalog, 'render' ) ) ) { return false; }
	// Terms do not share a numeric post ID or the home page's automatic delegation.
	$settings = (array) get_option( 'llq_output_settings' );
	return ! output_seo_provider() && ! output_is_manually_delegated( $field, $settings )
		&& 'local' === term_filtered_owner( $field, $taxonomy );
}

function term_filtered_owner( string $field, string $taxonomy ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- 已公开的 LLQ 分类负责方接口，改名会导致重复输出。
	return apply_filters( 'llq_seo_term_owner', 'local', $field, $taxonomy );
}

function term_inspection_preview( array $context, ?array &$sources = null ): array {
	$sources = array();
	if ( empty( $context['taxonomy'] ) || empty( $context['object_id'] ) || ! optional_module( 'taxonomies' ) ) { return array(); }
	$values = (array) get_term_meta( $context['object_id'], '_llq_term_search', true );
	$preview = empty( $values['noindex'] ) ? array() : array( 'robots' => 'noindex' );
	if ( ( $context['paged'] ?? 1 ) <= 1 ) {
		$term = get_term( $context['object_id'], $context['taxonomy'] );
		if ( $term instanceof \WP_Term ) {
			$current = term_preview_overrides( term_preview_defaults( $term ), $values );
			$sources = $current['sources'];
			$values['title'] = $current['title'];
			$values['description'] = $current['description'];
		}
		foreach ( array( 'title', 'description', 'canonical' ) as $field ) {
			$value = $values[$field] ?? '';
			if ( ! is_string( $value ) || '' === $value || ( 'canonical' === $field && ! canonical_input( $value ) ) ) { continue; }
			$preview[$field] = $value;
		}
	}
	return $preview;
}

function setup_term_output(): void {
	if ( ! ( is_category() || is_tag() || is_tax() ) || is_feed() || is_embed() || is_preview() || is_404() ) { return; }
	$term = get_queried_object();
	if ( ! $term instanceof \WP_Term || ! is_taxonomy_viewable( $term->taxonomy ) ) { return; }
	$values = (array) get_term_meta( $term->term_id, '_llq_term_search', true );
	if ( ! empty( $values['noindex'] ) && term_owns_output( 'robots', $term->taxonomy ) ) { add_filter( 'wp_robots', __NAMESPACE__ . '\request_noindex', 99 ); }
	if ( is_paged() ) { return; }
	$values = seo_term_defaults( $term, $values );
	$canonical = canonical_input( (string) ( $values['canonical'] ?? '' ) );
	if ( '' !== $canonical && term_owns_output( 'canonical', $term->taxonomy ) ) {
		// This known theme prints canonical and description together. Preserve its description.
		if ( ( is_category() || is_tag() ) && has_action( 'wp_head', 'llq_theme_archive_meta_tags' )
			&& function_exists( 'llq_theme_native_seo_enabled' ) && llq_theme_native_seo_enabled() ) {
			remove_action( 'wp_head', 'llq_theme_archive_meta_tags' );
			add_action( 'wp_head', static function () use ( $term ) {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- 复用构造器与主题的现有过滤器，必须与主题的钩子同名。
				if ( ! apply_filters( 'llq_theme_description_meta_tag', true ) ) { return; }
				$text = trim( wp_strip_all_tags( $term->description, true ) );
				if ( '' === $text ) {
					/* translators: 1: Archive name, 2: Site name. */
					$text = sprintf( __( 'Browse posts in %1$s on %2$s.', 'local-search-seo' ), $term->name, get_bloginfo( 'name' ) );
				}
				echo '<meta name="description" content="' . esc_attr( $text ) . '">' . "\n";
			} );
		}
		add_action( 'wp_head', static function () use ( $canonical ) {
			echo '<link rel="canonical" data-llq-output="canonical" href="' . esc_url( $canonical ) . '">' . "\n";
		} );
	}
	if ( isset( $values['title'] ) && term_owns_output( 'title', $term->taxonomy ) ) {
		add_filter( 'document_title_parts', static function ( $parts ) use ( $values ) {
			$parts['title'] = wp_strip_all_tags( $values['title'] );
			unset( $parts['site'], $parts['tagline'] );
			return $parts;
		} );
	}
	if ( ! empty( $values['description'] ) && term_owns_output( 'description', $term->taxonomy ) ) {
		add_filter( 'llq_theme_description_meta_tag', '__return_false', 99 );
		add_action( 'wp_head', static function () use ( $values ) {
			echo '<meta name="description" data-llq-output="description" content="' . esc_attr( $values['description'] ) . '">' . "\n";
		} );
	}
}

function term_sitemap_args( array $args, string $taxonomy ): array {
	$robots = term_owns_output( 'robots', $taxonomy );
	$canonical = term_owns_output( 'canonical', $taxonomy );
	if ( ! $robots && ! $canonical ) { return $args; }
	// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- 只选择含本插件收录配置的分类 ID，避免读取全部分类详情。
	$ids = get_terms( array( 'taxonomy' => $taxonomy, 'fields' => 'ids', 'hide_empty' => false, 'meta_key' => '_llq_term_search' ) );
	if ( is_wp_error( $ids ) || ! $ids ) { return $args; }
	// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- 合并上游已有的核心地图排除项，确保页数和条目一致。
	$args['exclude'] = wp_parse_id_list( $args['exclude'] ?? array() );
	update_termmeta_cache( $ids );
	foreach ( $ids as $id ) {
		$values = get_term_meta( $id, '_llq_term_search', true );
		if ( $robots && ! empty( $values['noindex'] ) ) { $args['exclude'][] = $id; continue; }
		if ( $canonical && is_string( $values['canonical'] ?? null ) && canonical_input( $values['canonical'] ) ) {
			$url = get_term_link( (int) $id, $taxonomy );
			if ( is_string( $url ) && ! same_url( $values['canonical'], $url ) ) { $args['exclude'][] = $id; }
		}
	}
	return $args;
}
