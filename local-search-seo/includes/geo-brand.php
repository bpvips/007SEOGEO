<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

function geo_brand_fields(): array {
	return array( 'brand' => '品牌名', 'company' => '企业名', 'alias' => '品牌别名', 'website' => '官网', 'scope' => '业务范围' );
}

function geo_brand_clean( $input ): array {
	$input = is_array( $input ) ? $input : array();
	$result = array();
	foreach ( geo_brand_fields() as $key => $label ) {
		$row = is_array( $input[$key] ?? null ) ? $input[$key] : array();
		$value = is_string( $row['value'] ?? null ) ? $row['value'] : '';
		$value = 'website' === $key ? schema_public_url( $value ) : seo_plain_text( $value );
		$source = schema_public_url( $row['source'] ?? '' );
		$result[$key] = array(
			'value' => strlen( $value ) <= 1000 ? $value : '',
			'source' => strlen( $source ) <= 2048 ? $source : '',
		);
	}
	return $result;
}

function geo_brand_profile( array $settings ): array {
	$stored = (array) get_option( 'llq_geo_brand', array() );
	$profile = geo_brand_clean( $stored );
	$legacy = array( 'company' => $settings['organization'] ?? '', 'alias' => $settings['organization_alternate'] ?? '', 'website' => home_url( '/' ) );
	foreach ( $profile as $key => &$row ) {
		$row['origin'] = '站长录入';
		if ( ! isset( $stored[$key] ) && ! empty( $legacy[$key] ) && is_string( $legacy[$key] ) ) {
			$row['value'] = $legacy[$key];
			$row['origin'] = 'website' === $key ? 'WordPress 站点地址' : '现有结构化资料';
		}
	}
	unset( $row );
	return $profile;
}

function geo_brand_url(): string {
	return admin_url( 'admin.php?page=local-search-seo-settings#llq-geo-brand' );
}

function render_geo_brand_settings( array $settings ): void {
	$profile = geo_brand_profile( $settings );
	echo '<h3 id="llq-geo-brand">GEO 品牌事实档案</h3><p>企业名、别名和官网可沿用现有资料。出处选填。</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'options.php' ) ) . '">';
	settings_fields( 'llq_geo_brand' );
	echo '<table class="form-table" role="presentation"><tbody>';
	foreach ( geo_brand_fields() as $key => $label ) {
		$row = $profile[$key];
		$id = 'llq-geo-brand-' . $key;
		$name = 'llq_geo_brand[' . $key . ']';
		echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>';
		echo '<input class="regular-text" id="' . esc_attr( $id ) . '" type="' . ( 'website' === $key ? 'url' : 'text' ) . '" name="' . esc_attr( $name . '[value]' ) . '" value="' . esc_attr( $row['value'] ) . '">';
		echo '<p><label>公开出处 <input class="regular-text" type="url" maxlength="2048" name="' . esc_attr( $name . '[source]' ) . '" value="' . esc_attr( $row['source'] ) . '"></label></p>';
		echo '<p class="description">' . esc_html( '' === $row['value'] ? '选填' : $row['origin'] ) . ' · ' . esc_html( $row['source'] ? '已登记出处' : '未附链接' ) . '</p></td></tr>';
	}
	echo '</tbody></table>';
	submit_button( '保存 GEO 品牌事实' );
	echo '</form>';
}
