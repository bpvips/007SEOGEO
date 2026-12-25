<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

function profile_modules(): array {
	return array(
		'product' => __( '商品资料与参数核对', 'local-search-seo' ),
		'baidu' => __( '百度专项设置', 'local-search-seo' ),
		'taxonomies' => __( '分类与标签页 SEO', 'local-search-seo' ),
	);
}

function clean_site_profile( $input ): array {
	$old = site_profile();
	if ( ! is_array( $input ) ) { return $old; }
	$type = $input['type'] ?? '';
	if ( ! in_array( $type, array( 'auto', 'person', 'organization', 'none' ), true ) ) { return $old; }
	$name = is_string( $input['name'] ?? null ) ? seo_plain_text( $input['name'] ) : '';
	if ( 'person' === $type && '' === $name ) {
		add_settings_error( 'llq_site_profile', 'name', __( '请填写要公开的姓名或笔名。', 'local-search-seo' ) );
		return $old;
	}
	// Keep previously saved preferences for inactive modules without accepting them from POST.
	$modules = (array) $old['modules'];
	foreach ( profile_modules() as $key => $label ) {
		$mode = $input['modules'][$key] ?? 'auto';
		$modules[$key] = in_array( $mode, array( 'auto', 'on', 'off' ), true ) ? $mode : 'auto';
	}
	$mappings = (array) ( $old['mappings'] ?? array() );
	if ( isset( $input['mappings'] ) && is_array( $input['mappings'] ) ) {
		$choices = entity_types() + array( 'layout' => true, '' => true );
		foreach ( managed_post_types() as $slug ) {
			$row = $input['mappings'][$slug] ?? null;
			if ( ! is_string( $row['kind'] ?? null ) || ! isset( $choices[$row['kind']] ) ) { continue; }
			$map = array( 'kind' => $row['kind'] );
			foreach ( product_mapping_fields() as $field => $label ) {
				$key = $row[$field] ?? '';
				if ( '' === $key ) { continue; }
				$map[$field] = public_product_key( $key );
				if ( '' === $map[$field] ) {
					add_settings_error( 'llq_site_profile', 'mapping', '只能映射公开字段。请检查字段名，不能使用私有字段或凭据。本次设置未保存。' );
					return $old;
				}
			}
			$assigned = array_intersect_key( $map, product_mapping_fields() );
			if ( count( $assigned ) !== count( array_unique( $assigned ) ) && $map !== ( $mappings[$slug] ?? array() ) ) {
				add_settings_error( 'llq_site_profile', 'duplicate', '型号、货号与品牌不可重复映射同一字段。已保留原设置。' );
				return $old;
			}
			if ( array_filter( $map, 'strlen' ) ) { $mappings[$slug] = $map; }
			else { unset( $mappings[$slug] ); }
		}
	}
	return array( 'type' => $type, 'name' => $name,
		'person_url' => schema_public_url( $input['person_url'] ?? $old['person_url'] ),
		'person_image' => schema_public_url( $input['person_image'] ?? $old['person_image'] ),
		'person_profiles' => schema_profiles( $input['person_profiles'] ?? $old['person_profiles'] ),
		'modules' => $modules, 'mappings' => $mappings, 'facts' => clean_facts( $input['facts'] ?? array() ) );
}

function render_fact_inputs( string $prefix, array $rows ): void {
	$rows = array_slice( $rows, 0, 12 );
	if ( count( $rows ) < 12 ) { $rows[] = array(); }
	echo '<div data-llq-facts>';
	foreach ( $rows as $i => $row ) {
		echo '<div class="llq-form-grid llq-fact-row">';
		foreach ( array( 'name' => __( '属性名称', 'local-search-seo' ), 'value' => __( '公开值', 'local-search-seo' ), 'source' => __( '资料链接（选填）', 'local-search-seo' ) ) as $field => $label ) {
			printf( '<label>%s<input type="%s" name="%s" value="%s" maxlength="%d"></label>',
				esc_html( $label ), 'source' === $field ? 'url' : 'text',
				esc_attr( $prefix . '[' . $i . '][' . $field . ']' ), esc_attr( $row[$field] ?? '' ),
				'source' === $field ? 2048 : ( 'name' === $field ? 80 : 500 ) );
		}
		echo '</div>';
	}
	echo '<button type="button" class="button" data-llq-add-fact hidden>' . esc_html__( '添加一项', 'local-search-seo' ) . '</button></div>';
}

function render_site_profile(): void {
	$profile = site_profile();
	?>
	<section class="llq-panel" id="llq-profile" data-llq-tab-panel="profile">
		<?php settings_errors( 'llq_site_profile' ); ?>
		<h2><?php esc_html_e( '谁在发布这个网站？', 'local-search-seo' ); ?></h2>
		<p><?php esc_html_e( '个人可用公开署名，机构名称在「机构资料」中填写。', 'local-search-seo' ); ?></p>
		<form action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>" method="post">
			<?php settings_fields( 'llq_profile' ); ?>
			<div class="llq-form-grid">
				<label><?php esc_html_e( '网站主体', 'local-search-seo' ); ?>
					<select name="llq_site_profile[type]" data-llq-subject>
						<?php foreach ( array( 'auto' => __( '沿用现有设置', 'local-search-seo' ), 'person' => __( '个人', 'local-search-seo' ), 'organization' => __( '组织或团队', 'local-search-seo' ), 'none' => __( '不声明发布主体', 'local-search-seo' ) ) as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $profile['type'], $key ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<div data-llq-person>
					<label><?php esc_html_e( '公开姓名或笔名', 'local-search-seo' ); ?><input type="text" name="llq_site_profile[name]" value="<?php echo esc_attr( $profile['name'] ); ?>"></label>
					<label>公开个人简介网址（选填）<input type="url" name="llq_site_profile[person_url]" value="<?php echo esc_attr( $profile['person_url'] ); ?>"></label>
					<label>公开头像网址（选填）<input type="url" name="llq_site_profile[person_image]" value="<?php echo esc_attr( $profile['person_image'] ); ?>"></label>
					<label>本人公开资料网址（每行一个，选填）<textarea name="llq_site_profile[person_profiles]" rows="2"><?php echo esc_textarea( implode( "\n", $profile['person_profiles'] ) ); ?></textarea></label>
				</div>
			</div>
			<p class="description"><?php esc_html_e( '用于首页及文章的发布者信息。', 'local-search-seo' ); ?></p>
			<details><summary><?php esc_html_e( '网站事实与出处（选填）', 'local-search-seo' ); ?></summary>
				<p><?php esc_html_e( '最多 12 项。清空整行并保存可移除。', 'local-search-seo' ); ?></p>
				<?php render_fact_inputs( 'llq_site_profile[facts]', $profile['facts'] ); ?>
			</details>
			<h3><?php esc_html_e( '可选模块', 'local-search-seo' ); ?></h3>
			<p class="description"><?php esc_html_e( '自动模式按站点情况启用。关闭后暂停对应的检测或输出，保留资料。', 'local-search-seo' ); ?></p>
			<?php foreach ( profile_modules() as $key => $label ) : ?>
				<label class="llq-module-line"><?php echo esc_html( $label ); ?>
					<select name="llq_site_profile[modules][<?php echo esc_attr( $key ); ?>]">
						<?php foreach ( array( 'auto' => __( '自动', 'local-search-seo' ), 'on' => __( '开启', 'local-search-seo' ), 'off' => __( '关闭', 'local-search-seo' ) ) as $mode => $text ) : ?>
							<option value="<?php echo esc_attr( $mode ); ?>" <?php selected( $profile['modules'][$key] ?? 'auto', $mode ); ?>><?php echo esc_html( $text ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
			<?php endforeach; ?>
			<details class="llq-type-mapping">
				<summary>内容类型与商品字段映射</summary>
				<p>单页设置优先。模板仅从站内检查排除。更改后请重新检查全站。</p>
				<p>只接受以字母开头的公开单值字段，留空沿用手填资料。价格和库存不会自动填写。</p>
				<?php foreach ( managed_post_types() as $slug ) :
					$object = get_post_type_object( $slug );
					$map = type_mapping( $slug );
					$prefix = 'llq_site_profile[mappings][' . $slug . ']';
					$auto = is_layout_type( $slug ) ? '模板' : ( inferred_product_type( $slug ) ? '商品' : ( 'post' === $slug ? '文章' : '通用页面' ) );
					?>
					<fieldset class="llq-editor-group">
						<legend><?php echo esc_html( $object->labels->name . ' · ' . $slug ); ?></legend>
						<label>页面用途
							<select name="<?php echo esc_attr( $prefix . '[kind]' ); ?>">
								<option value="">自动识别<?php echo empty( $map['kind'] ) ? esc_html( ' · ' . $auto ) : ''; ?></option>
								<?php foreach ( entity_types() + array( 'layout' => array( 'label' => '模板（排除站内检查）' ) ) as $kind => $definition ) : ?>
									<option value="<?php echo esc_attr( $kind ); ?>" <?php selected( $map['kind'] ?? '', $kind ); ?>><?php echo esc_html( $definition['label'] ); ?></option>
								<?php endforeach; ?>
							</select>
						</label>
						<details data-llq-map="<?php echo esc_attr( $slug ); ?>"><summary>商品字段（选填）</summary><div class="llq-form-grid">
							<?php foreach ( product_mapping_fields() as $field => $label ) : ?>
								<label><?php echo esc_html( $label . '字段名' ); ?><input type="text" data-map-key="<?php echo esc_attr( $field ); ?>" maxlength="80" name="<?php echo esc_attr( $prefix . '[' . $field . ']' ); ?>" value="<?php echo esc_attr( $map[$field] ?? '' ); ?>"></label>
							<?php endforeach; ?>
						</div>
						<?php if ( ! is_layout_type( $slug ) && is_post_type_viewable( $slug ) ) : ?>
						<button type="button" class="button" data-map-probe="<?php echo esc_attr( wp_create_nonce( 'llq_mapping_check' ) ); ?>">试读并推荐字段</button>
						<div role="status" data-map-result></div>
						<?php endif; ?>
						</details>
					</fieldset>
				<?php endforeach; ?>
			</details>
			<?php submit_button( __( '保存主体与模块', 'local-search-seo' ) ); ?>
		</form>
	</section>
	<?php
}
