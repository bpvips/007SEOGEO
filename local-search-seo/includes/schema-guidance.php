<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

function render_product_record( array $data ): void {
	$labels = array( 'model' => '型号', 'sku' => '货号', 'brand' => '品牌' );
	$details = array();
	foreach ( $labels as $key => $label ) {
		if ( '' !== $data[$key] ) { $details[] = $label . ' ' . $data[$key]; }
	}
	if ( $data['store'] ) {
		if ( '' !== $data['price'] ) { $details[] = '商城基础价格 ' . $data['price'] . ' ' . $data['currency']; }
		$stock = array( 'instock' => '有货', 'outofstock' => '缺货', 'onbackorder' => '可延期交货' );
		if ( isset( $stock[$data['stock']] ) ) { $details[] = '商城库存状态 ' . $stock[$data['stock']]; }
	}
	if ( $data['images'] ) { $details[] = '公开图片 ' . count( $data['images'] ) . ' 张'; }
	echo '<div class="llq-product-source"><strong>' . esc_html( '商品资料来源 · ' . $data['source'] ) . '</strong>';
	if ( $details ) { echo '<p>' . esc_html( implode( '，', $details ) ) . '</p>'; }
	if ( $data['properties'] ) {
		echo '<details><summary>查看商品属性（' . count( $data['properties'] ) . '）</summary><dl>';
		foreach ( $data['properties'] as $pair ) { echo '<dt>' . esc_html( $pair['name'] ) . '</dt><dd>' . esc_html( $pair['value'] ) . '</dd>'; }
		echo '</dl></details>';
	}
	if ( $data['managed'] ) {
		echo '<p>商品结构化数据由其他组件负责，请复检公开页面。</p>';
	} elseif ( ! $data['model'] && ! $data['conflicts'] && ! $data['store'] ) {
		echo '<p>型号未确认，请检查商品资料、规格表或字段映射。</p>';
	}
	foreach ( $data['conflicts'] as $reason ) { echo '<p>' . wp_kses_post( workspace_status( '待核对' ) ) . ' ' . esc_html( $reason ) . '</p>'; }
	echo '</div>';
}

function render_start_guide( array $items, bool $first ): void {
	$profile = site_profile();
	$settings = (array) get_option( 'llq_output_settings' );
	$site = admin_url( 'admin.php?page=local-search-seo-settings' );
	$person = 'person' === $profile['type'];
	$skip = 'none' === $profile['type'];
	$name = $person ? $profile['name'] : ( $settings['organization'] ?? '' );
	$publisher = $skip ? '已选择不声明' : ( $name ? ( $person ? '个人 · ' : '组织 · ' ) . $name : '选择个人或组织，可跳过' );
	$owner = output_seo_provider();
	$delegated = output_is_manually_delegated( 'schema', $settings );
	$schema = $owner ? '已识别 ' . $owner . '，请核对输出' : ( $delegated ? '其他组件负责' : ( empty( $settings['schema'] ) ? '本站未开启' : '本站已开启，待复检' ) );
	$types = array();
	foreach ( managed_post_types() as $type ) {
		if ( inferred_product_type( $type ) ) { $types[] = $type; }
	}
	$catalog = 'off' === ( $profile['modules']['product'] ?? 'auto' ) ? '商品模块已关闭' : ( $types ? '已识别 ' . implode( '、', $types ) : '无商品可跳过' );
	$sample = '先检查首页和代表页';
	if ( $items ) {
		$verified = count( array_filter( $items, static function ( $item ) { return empty( $item['needs_recheck'] ) && '已验证' === $item['status']; } ) );
		$sample = sprintf( '最近 %d 页，已确认时效 %d 页', count( $items ), $verified );
	}
	$org_url = $site . '#llq-organization';
	$subject_url = $site . '#llq-profile';
	if ( ! $person && ! $skip && ! $name ) {
		$publisher = 'organization' === $profile['type'] ? '组织名称待填写' : '可选，按实际情况选择机构或个人';
	}
	$crumbs = empty( $settings['schema_breadcrumbs'] ) ? '未开启，按需启用' : '已勾选，待复检内页';
	if ( ! empty( $settings['schema_breadcrumbs'] ) && ( empty( $settings['schema'] ) || $owner || $delegated ) ) {
		$crumbs = '已勾选，本站未接管';
	}
	$steps = array(
		array( '网站主体', $publisher, ! $person && ! $skip && 'organization' === $profile['type'] ? $org_url : $subject_url ),
		array( '结构化数据', $schema, $site . '#llq-output-owner' ),
		array( '商品来源', $catalog, $site . '#llq-profile' ),
		array( '面包屑', $crumbs, $org_url ),
		array( '公开复检', $sample, inspection_url( array( 'ids' => 0 ) ) ),
	);
	echo '<details class="llq-panel llq-guide"' . ( $first ? ' open' : '' ) . '><summary>' . wp_kses( ui_icon( 'setup' ), ui_icon_elements() ) . '配置清单</summary><ol>';
	foreach ( $steps as $step ) {
		echo '<li><a href="' . esc_url( $step[2] ) . '">' . esc_html( $step[0] ) . '</a><div class="description">' . esc_html( $step[1] ) . '</div></li>';
	}
	echo '</ol>';
	$last = get_transient( 'llq_preview_setup_last_' . get_current_user_id() );
	if ( is_string( $last ) && wp_is_uuid( $last, 4 ) && get_transient( quick_setup_key( $last ) ) ) {
		echo '<a href="' . esc_url( quick_setup_url( 'review', $last ) ) . '">最近的配置与撤回</a>';
	}
	if ( 'organization' === $profile['type'] && ! $name ) {
		echo '<p><a href="' . esc_url( $org_url ) . '">填写公开机构名称</a></p>';
	}
	echo '</details>';
}

/** Report missing references only in our own complete graph; external IDs may be intentional. */
function graph_link_issues( array $entities, array $known = array(), string $base = '' ): array {
	$issues = array();
	$ids = array_fill_keys( $known, true );
	foreach ( $entities as $entity ) {
		if ( is_array( $entity ) && is_string( $entity['@id'] ?? null ) ) { $ids[$entity['@id']] = true; }
	}
	foreach ( $entities as $entity ) {
		foreach ( array( 'isPartOf', 'publisher', 'mainEntity', 'mainEntityOfPage', 'breadcrumb', 'primaryImageOfPage' ) as $key ) {
			$id = $entity[$key]['@id'] ?? '';
			if ( is_string( $id ) && '' !== $id && ! isset( $ids[$id] ) && ( ! $known || ! isset( $ids[inspected_schema_id( $id, $base )] ) ) ) { $issues[] = '本站图谱缺少 ' . $key . ' 引用的节点：' . wp_html_excerpt( $id, 160, '…' ); }
		}
	}
	return array_unique( $issues );
}

function inspection_schema_advice( array $fields, array $preview, array $context ): array {
	if ( ! empty( $fields['schema'][0]['partial'] ) ) { return array(); }
	$expected = inspection_entities( $preview['schema'] ?? '' );
	$observed = $types = $notes = array();
	foreach ( $fields['schema'] ?? array() as $row ) {
		if ( false !== strpos( $row['value'], '展示已截断，解析使用完整字段' ) ) { return array( '图谱较长，已跳过预览与展示片段的实体对照。' ); }
		foreach ( inspection_entities( $row['value'] ) as $entity ) {
			$observed[] = $entity;
			$types = array_merge( $types, inspection_schema_types( $entity ) );
		}
	}
	foreach ( $expected as $node ) {
		$type = $node['@type'] ?? '';
		if ( is_string( $type ) && $type && ! in_array( $type, $types, true ) ) { $notes[] = '预览包含 ' . $type . '，本次响应未定位到同类型实体。请核对输出分工与缓存。'; }
	}
	$id = $context['content_id'] ?? null;
	if ( $id && 'product' === entity_kind( $id ) && optional_module( 'product', $id ) ) {
		$product = product_record( get_post( $id ) );
		$notes = array_merge( $notes, $product['conflicts'] );
		if ( ! in_array( 'Product', $types, true ) && ! in_array( 'ProductGroup', $types, true ) ) {
			$notes[] = $product['managed'] ? '本页由商城负责，请检查商城的商品输出钩子和主题页脚。' : '本次未见商品实体。请核对型号、商品来源和规范网址。';
		}
		if ( count( array_keys( $types, 'Product', true ) ) > 1 || in_array( 'ProductGroup', $types, true ) ) {
			$notes[] = '多个商品或一组变体，请按独立编号和规格逐一核对，未将其他变体与当前商品直接比较。';
			return array_unique( $notes );
		}
		foreach ( $observed as $entity ) {
			if ( ! in_array( 'Product', inspection_schema_types( $entity ), true ) ) { continue; }
			foreach ( array( 'model' => '型号', 'sku' => '货号' ) as $key => $label ) {
				if ( $product[$key] && is_string( $entity[$key] ?? null ) && $entity[$key] !== $product[$key] ) { $notes[] = '公开商品' . $label . '与本站资料不一致，请核对是否为不同规格。'; }
			}
		}
	}
	return array_unique( $notes );
}

/** Guidance reads the observed graph, never the settings preview. */
function schema_identity_help( array $facts, bool $home, bool $single, bool $local ): array {
	$help = array();
	$subject = $home ? ( $facts['site'] ?? array() ) : ( $single ? ( $facts['article'] ?? array() ) : array() );
	$publisher = $subject['publisher'] ?? '';
	if ( 'unclear' === $publisher ) {
		$help['publisher'] = '已声明发布者，本页未能核对名称。请检查 publisher 的名称或关联实体。';
	} elseif ( 'missing' === $publisher && ( ! $local || 'none' !== site_profile()['type'] ) ) {
		$help['publisher'] = ( $home ? '网站' : '文章' ) . '图谱未关联发布者。请核对公开主体后决定是否补充。';
	}
	if ( 'unclear' === ( $subject['author'] ?? '' ) ) {
		$help['author'] = '已声明作者，本页未能核对署名。请检查 author 名称或关联实体。';
	} elseif ( 'missing' === ( $subject['author'] ?? '' ) ) {
		$help['author'] = '本篇图谱未见作者。请先核实正文实际署名，不能用发布机构或登录账号代替。';
	}
	// Suggest the site-wide logo once, on the homepage. Other pages retain the entity-level note.
	if ( $home && 'missing' === ( $subject['logo'] ?? '' ) ) {
		$help['logo'] = '首页发布机构未声明标志。有正式标志时，可核对公开图片网址。';
	} elseif ( $home && 'unclear' === ( $subject['logo'] ?? '' ) ) {
		$help['logo'] = '机构已声明标志，但本页未解析出图片网址。请核对 logo 对应的图片实体。';
	}
	if ( $single && ! $home && isset( $facts['product']['model'] ) ) {
		$product = $facts['product'];
		if ( 'named' !== $product['model'] ) {
			$help['model'] = 'missing' === $product['model'] ? '商品图谱未见型号。若有公开型号，请与实际规格核对。' : '已声明型号，本页未定位到具体型号或关联名称。';
		}
		if ( 'unclear' === $product['brand'] ) { $help['brand'] = '已声明品牌，本页未能核对品牌名称。请检查 brand 或关联实体。'; }
	}
	return $help;
}

/** Optional improvements are separate from parse failures and required SEO checks. */
function public_schema_help( array $fields, array $context, array $settings ): array {
	if ( ! empty( $fields['schema'][0]['partial'] ) ) { return array(); }
	$help = $types = array();
	$home = in_array( $context['kind'] ?? '', array( 'home', 'static_home' ), true );
	$has_publisher = false;
	$local = true;
	$identity = $fields['schema'][0]['identity'] ?? array();
	$subjects = 0;
	foreach ( $fields['schema'] ?? array() as $row ) {
		if ( ! is_string( $row['value'] ?? null ) || false !== strpos( $row['value'], '展示已截断' ) ) { return array(); }
		$local = $local && PLUGIN_NAME === ( $row['owner'] ?? '' );
		$entities = inspection_entities( $row['value'] );
		if ( ! $entities ) { return array(); }
		foreach ( $entities as $entity ) {
			$kinds = inspection_schema_types( $entity );
			$types = array_merge( $types, $kinds );
			if ( array_intersect( $kinds, array( 'Product', 'Article', 'BlogPosting', 'NewsArticle', 'TechArticle' ) ) ) { ++$subjects; }
			if ( ! empty( $entity['publisher'] ) ) { $has_publisher = true; }
			if ( in_array( 'SoftwareApplication', $kinds, true ) && empty( $entity['operatingSystem'] ) ) { $help['platform'] = '软件实体未声明适用系统，请与下载说明核对。'; }
			if ( in_array( 'Service', $kinds, true ) && empty( $entity['provider'] ) ) { $help['service'] = '服务实体未见提供者。仅填写页面已公开的主体。'; }
			if ( in_array( 'Product', $kinds, true ) ) {
				if ( empty( $entity['brand'] ) ) { $help['brand'] = '有商品实体未见品牌。请在编辑器或商城核对真实商品品牌。'; }
				if ( ! isset( $entity['sku'] ) || ( is_string( $entity['sku'] ) && '' === trim( $entity['sku'] ) ) ) {
					$help['sku'] = '有商品实体未见 SKU。若商品有公开货号，可在商品资料或商城中核对。';
				}
				$props = $entity['additionalProperty'] ?? array();
				if ( isset( $props['name'] ) ) { $props = array( $props ); }
				if ( is_array( $props ) && count( $props ) <= 1 ) {
					$help['spec'] = '商品附加属性不超过一项。若正文还有重要规格，请核对参数名、数值与单位。';
				}
			}
			if ( array_intersect( $kinds, array( 'Article', 'BlogPosting', 'NewsArticle', 'TechArticle' ) ) ) {
				if ( empty( $entity['datePublished'] ) ) { $help['published'] = '文章未见发布日期，请核对真实发布时间。'; }
				elseif ( empty( $entity['dateModified'] ) ) { $help['modified'] = '未见实质更新日期。没有可靠修改记录时可留空。'; }
				if ( empty( $entity['author'] ) ) { $help['author'] = '文章图谱未见作者。可在「文章与导航」填写公开署名。'; }
				if ( empty( $entity['publisher'] ) ) { $help['publisher'] = '文章图谱未见发布者。请根据实际署名核对网站主体与机构资料。'; }
			}
		}
	}
	// Mixed graphs and lists can describe related items. Avoid assigning their fields to the page.
	if ( 1 !== $subjects || ! in_array( $context['kind'] ?? '', array( 'page', 'post', 'static_home' ), true ) ) {
		unset( $help['sku'], $help['spec'], $help['published'], $help['modified'] );
	}
	if ( $identity ) {
		// Re-evaluate these fields on resolved nodes. Mixed lists may contain unrelated entities.
		unset( $help['author'], $help['publisher'] );
		$single = 1 === $subjects && in_array( $context['kind'] ?? '', array( 'page', 'post' ), true ) && ! in_array( 'ProductGroup', $types, true );
		$help = schema_identity_help( $identity, $home, $single, $local ) + $help;
	} elseif ( $home && in_array( 'WebSite', $types, true ) && ! $has_publisher && ! array_intersect( $types, array( 'Person', 'Organization' ) ) ) {
		$profile = site_profile();
		if ( 'none' !== $profile['type'] ) {
			$help['publisher'] = '网站图谱未声明发布者。请核对公开署名或机构全称。';
		}
	}
	if ( ! $home && ! empty( $context['content_id'] ) && array_intersect( array( 'Product', 'Article', 'BlogPosting', 'WebPage', 'NewsArticle', 'TechArticle' ), $types )
		&& ! in_array( 'BreadcrumbList', $types, true ) && empty( $fields['BreadcrumbList'] ) ) {
		$help['trail'] = empty( $settings['schema_breadcrumbs'] ) ? '未见面包屑图谱。结构化栏目路径未开启。'
			: '本次未见面包屑图谱。请核对规范网址、负责方与实际栏目层级，保留主题的可见导航。';
	}
	return $help;
}

function render_schema_help( array $help, array $owners, array $item = array() ): void {
	if ( ! $help ) { return; }
	echo '<details class="llq-public-checks"><summary>可选的结构化资料 · ' . count( $help ) . ' 项</summary>';
	$rows = $item['fields']['schema'] ?? array();
	$local = 'local' === ( $owners['schema'] ?? '' ) && ! empty( $rows ) && is_array( $rows );
	foreach ( (array) $rows as $row ) {
		if ( PLUGIN_NAME !== ( $row['owner'] ?? '' ) ) { $local = false; }
	}
	echo '<p>' . ( $local ? '按页面实际内容补充，未公开的信息可以留空。' : '请先核对实际输出图谱的主题、商城或插件。修改本站资料不一定生效。' ) . '</p><ul class="llq-evidence-list">';
	foreach ( $help as $line ) {
		if ( is_string( $line ) ) { echo '<li>' . esc_html( $line ) . '</li>'; }
	}
	echo '</ul>';
	if ( current_user_can( 'manage_options' ) ) {
		$settings = admin_url( 'admin.php?page=local-search-seo-settings' );
		if ( ! $local ) {
			echo '<p><a href="' . esc_url( $settings . '#llq-output-owner' ) . '">核对结构化数据分工</a></p>';
		} else {
			$id = (int) ( $item['id'] ?? 0 );
			if ( $id && ! empty( $item['standard'] ) && current_user_can( 'edit_post', $id )
				&& array_intersect( array( 'author', 'model', 'sku', 'brand', 'spec', 'service', 'platform' ), array_keys( $help ) ) ) {
				$edit = get_edit_post_link( $id, 'raw' );
				if ( $edit ) {
					$title = isset( $help['author'] ) ? '核对文章署名' : '核对本页结构化资料';
					echo '<p><a href="' . esc_url( add_query_arg( array( 'llq_panel' => 'schema' ), $edit ) ) . '">' . esc_html( $title ) . '</a></p>';
				}
			}
			if ( isset( $help['publisher'] ) || isset( $help['spec'] ) || isset( $help['model'] ) ) {
				echo '<p><a href="' . esc_url( $settings . '#llq-profile' ) . '">核对网站主体与字段映射</a></p>';
			}
			if ( isset( $help['publisher'] ) || isset( $help['logo'] ) || isset( $help['trail'] ) ) {
				echo '<p><a href="' . esc_url( $settings . '#llq-organization' ) . '">核对机构、标志与导航</a></p>';
			}
		}
	}
	echo '</details>';
}
