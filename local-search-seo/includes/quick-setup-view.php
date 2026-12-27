<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

function quick_setup_form( string $phase, string $ticket = '' ): void {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	foreach ( array( 'action' => 'llq_quick_setup', 'phase' => $phase, 'ticket' => $ticket ) as $key => $value ) {
		echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '">';
	}
	wp_nonce_field( 'llq_quick_' . $phase . '_' . $ticket, '_wpnonce', false );
}

function render_quick_setup(): void {
	$ticket = query_value( 'ticket' );
	$state = wp_is_uuid( $ticket, 4 ) ? get_transient( quick_setup_key( $ticket ) ) : false;
	$editing = 'start' === query_value( 'setup' );
	?>
	<div class="wrap llq-workspace llq-setup">
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=local-search-seo' ) ); ?>">← 返回优化总览</a>
		<?php render_workspace_header( 'setup', '快速配置' ); ?>
		<?php
		$last = get_transient( 'llq_preview_setup_last_' . get_current_user_id() );
		if ( $editing && is_string( $last ) && wp_is_uuid( $last, 4 ) && get_transient( quick_setup_key( $last ) ) ) {
			echo '<p><a href="' . esc_url( quick_setup_url( 'review', $last ) ) . '">查看最近一次保存或撤回记录 →</a></p>';
		}
		?>
		<?php if ( 'unchanged' === query_value( 'setup' ) ) : ?>
			<section class="llq-panel"><h2>没有需要保存的改动</h2><p>当前资料保持不变。</p>
			<div class="llq-actions"><?php render_public_recheck( array( 'ids' => '0' ), '去复检首页' ); ?>
			<a href="<?php echo esc_url( quick_setup_url() ); ?>">返回填写资料</a></div></section>
		<?php elseif ( ! $state && ! $editing ) : ?>
			<section class="llq-panel"><p>本次预览或撤回记录已过期。请重新核对当前设置。</p><a class="button" href="<?php echo esc_url( quick_setup_url() ); ?>">重新配置</a></section>
		<?php else :
			$step = $editing ? 1 : ( 'apply' === $state['phase'] ? 2 : 3 );
			echo '<ol class="llq-setup-progress" aria-label="配置进度">';
			foreach ( array( 1 => '填写资料', 2 => '确认改动', 3 => '检查公开页面' ) as $i => $label ) {
				echo '<li' . ( $step === $i ? ' aria-current="step"' : ( $i < $step ? ' class="llq-step-complete"' : '' ) ) . '><span>' . ( $i < $step ? wp_kses( ui_icon( 'check' ), ui_icon_elements() ) : (int) $i ) . '</span>' . esc_html( $label ) . '</li>';
			}
			echo '</ol>';
			if ( $editing ) { render_quick_setup_fields( $state && 'apply' === $state['phase'] ? $state['changes'] : array() ); }
			else { render_quick_setup_review( $ticket, $state ); }
		endif; ?>
	</div>
	<?php
}

function render_quick_setup_fields( array $changes ): void {
	$profile = site_profile();
	$output = (array) get_option( 'llq_output_settings' );
	$brand = geo_brand_profile( $output )['brand'];
	$draft = array_column( $changes, null, 'field' );
	$type = $draft['type']['new'] ?? $profile['type'];
	$brand = $draft['brand']['new'] ?? $brand;
	$local = quick_setup_local();
	$front = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
	$can_preview = ! $front || route_public_post( $front );
	$missing = array();
	$delegated = array();
	foreach ( array( 'title' => '标题', 'description' => '描述' ) as $field => $caption ) {
		if ( ! owns_output( $field, $front ) ) { $delegated[] = $caption; }
		elseif ( $can_preview && '' === trim( 'title' === $field ? resolve_title( $front ) : resolve_description( $front ) ) ) { $missing[] = $caption; }
	}
	$sample = starter_inspection_targets();
	if ( $sample ) {
		echo '<details class="llq-panel"><summary>先核对当前公开输出 · ' . count( $sample ) . ' 页</summary>';
		foreach ( $sample as $id => $title ) {
			$object = $id ?: $front;
			$other = array();
			$disabled = array();
			foreach ( array( 'title' => '标题', 'description' => '描述', 'canonical' => '规范网址', 'robots' => '收录设置', 'schema' => '结构化数据' ) as $field => $label ) {
				if ( 'schema' === $field && empty( $output['schema'] ) ) { $disabled[] = $label; }
				if ( ! owns_output( $field, $object ) ) {
					$other[output_status_text( $field, $object, $output )][] = $label;
				}
			}
			echo '<p><strong>' . esc_html( $title ) . '</strong>';
			foreach ( $other as $reason => $labels ) { echo '<br>' . esc_html( implode( '、', $labels ) . ' · ' . $reason ); }
			if ( $disabled ) { echo '<br>本站结构化数据开关未开启'; }
			if ( ! $disabled && ! $other ) { echo '<br>由本站负责，仍需核实公开页面。'; }
			echo '</p>';
		}
		echo '<p>已有正确的公开标签时保留现有分工。缺失或重复时，先查实测来源。<a href="' . esc_url( admin_url( 'admin.php?page=local-search-seo-settings#llq-output-owner' ) ) . '">查看分工</a> · <a href="' . esc_url( admin_url( 'admin.php?page=local-search-seo-settings#llq-archive-pages' ) ) . '">检查归档分页</a></p>';
		render_public_recheck( array( 'ids' => implode( ',', array_keys( $sample ) ) ), '匿名核对上述页面' );
		echo '</details>';
	}
	quick_setup_form( 'preview' );
	?>
	<input type="hidden" name="signature" value="<?php echo esc_attr( quick_setup_signature() ); ?>">
	<section class="llq-panel">
		<h2>网站主体与品牌</h2>
		<?php if ( ! $can_preview ) : ?><p>首页尚不可公开访问，请先核对阅读设置。</p>
		<?php elseif ( $delegated || $missing ) : ?>
			<?php if ( $delegated ) : ?><p>首页<?php echo esc_html( implode( '、', $delegated ) ); ?>由其他组件负责或归属待确认。这里保存的资料不会强制替换公开标签。<a href="<?php echo esc_url( admin_url( 'admin.php?page=local-search-seo-settings#llq-output-owner' ) ); ?>">查看输出分工</a></p><?php endif; ?>
			<?php if ( $missing ) : ?><p>首页<?php echo esc_html( implode( '、', $missing ) ); ?>还没有可用的预览值。<a target="_blank" rel="noopener" href="<?php echo esc_url( admin_url( 'admin.php?page=local-search-seo-settings#llq-home-search' ) ); ?>">补充首页信息</a></p><?php endif; ?>
		<?php else : ?><p>已有首页标题和描述预览，留空的字段会沿用自动生成规则。</p><?php endif; ?>
		<div class="llq-setup-pair">
			<label>网站主体<select name="publisher" data-llq-publisher>
			<?php foreach ( array( 'auto' => '沿用默认（有机构名称时使用机构）', 'organization' => '企业或组织', 'person' => '个人', 'none' => '暂不声明' ) as $key => $label ) : ?>
				<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $type, $key ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
			</select></label>
			<label data-setup-for="organization auto">公开机构全称<input type="text" name="organization" maxlength="120" value="<?php echo esc_attr( $draft['organization']['new'] ?? $output['organization'] ?? '' ); ?>"></label>
			<label data-setup-for="person">公开姓名或笔名<input type="text" name="name" maxlength="120" value="<?php echo esc_attr( $draft['name']['new'] ?? $profile['name'] ); ?>"></label>
			<label>网站品牌（选填）<input type="text" name="brand" maxlength="120" value="<?php echo esc_attr( $brand['value'] ); ?>"></label>
			<label>品牌公开出处（选填）<input type="url" name="source" maxlength="2048" value="<?php echo esc_attr( $brand['source'] ); ?>" placeholder="粘贴品牌介绍页的网址"></label>
		</div>
		<p class="description">留空保留原资料。商品品牌单独填写。</p>
	</section>
	<section class="llq-panel">
		<h2>搜索信息</h2>
		<?php if ( ! $local ) : ?>
			<p>其他组件负责或分工未确认。这里不会接管输出。</p>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=local-search-seo-settings#llq-output-owner' ) ); ?>">查看输出分工</a>
		<?php else : ?>
			<p>保留当前开关。首次开启前请先复检首页，避免与主题重复输出。</p>
			<?php foreach ( array( 'schema' => '提供结构化数据（JSON-LD）', 'schema_breadcrumbs' => '附上内页的栏目路径（面包屑）' ) as $key => $label ) : ?>
				<label class="llq-setup-check"><input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="off"><input type="checkbox" name="<?php echo esc_attr( $key ); ?>" value="on" <?php checked( $draft[$key]['new'] ?? ! empty( $output[$key] ) ); ?>><?php echo esc_html( $label ); ?></label>
			<?php endforeach; ?>
			<p class="description">不改变访客看到的导航。</p>
		<?php endif; ?>
	</section>
	<?php if ( $local ) : ?>
	<section class="llq-panel">
		<h2>单页资料（选填）</h2>
		<p>仅补充所选页面的空白字段。</p>
		<?php
		$available = false;
		foreach ( array( 'schema_author' => array( '文章', '文章中展示的作者' ), 'schema_brand' => array( '商品', '该商品实际标注的品牌' ) ) as $field => $captions ) :
			$options = quick_setup_choices( $field );
			if ( ! $options ) { continue; }
			$available = true;
			?>
			<div class="llq-setup-pair">
				<label><?php echo esc_html( $captions[0] ); ?><select name="<?php echo esc_attr( $field ); ?>_id">
					<option value="">先跳过</option>
					<?php foreach ( $options as $id => $title ) : ?>
						<option value="<?php echo (int) $id; ?>" <?php selected( $draft[$field]['id'] ?? 0, $id ); ?>><?php echo esc_html( $title ); ?></option>
					<?php endforeach; ?>
				</select></label>
				<label><?php echo esc_html( $captions[1] ); ?><input type="text" maxlength="120" name="<?php echo esc_attr( $field ); ?>" value="<?php echo esc_attr( $draft[$field]['new'] ?? '' ); ?>"></label>
			</div>
		<?php endforeach; ?>
		<?php if ( ! $available ) : ?><p>暂无缺项。</p><?php endif; ?>
		<a href="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>">文章列表</a>
	</section>
	<?php endif; ?>
	<div class="llq-actions"><button class="button button-primary">预览改动</button><a href="<?php echo esc_url( inspection_url( array( 'ids' => 0 ) ) ); ?>">跳过，先检查首页</a></div>
	</form>
	<?php
}

function render_quick_setup_review( string $token, array $state ): void {
	$preview = 'apply' === $state['phase'];
	$undo = 'done' === $state['phase'];
	$ids = array( 0 );
	?>
	<section class="llq-panel">
		<h2><?php echo $preview ? '这些改动还没有保存' : ( $undo ? '已撤回本次配置' : '已保存，下一步检查公开页面' ); ?></h2>
		<p><?php echo $preview ? '预览有效期 30 分钟，仅保存下列改动。' : '实际输出以公开复检为准。'; ?></p>
		<div class="llq-table-wrap"><table class="widefat"><thead><tr><th>影响范围</th><th>修改前</th><th><?php echo $preview ? '准备写入' : '操作后'; ?></th></tr></thead><tbody>
		<?php foreach ( $state['changes'] as $change ) :
			if ( 'post' === $change['group'] ) { $ids[] = $change['id']; }
			?>
			<tr><th scope="row"><?php echo esc_html( ( 'post' === $change['group'] ? '单页 · ' : '全站 · ' ) . $change['label'] ); ?></th>
			<td><?php echo esc_html( ( $undo ? $change['to'] : $change['from'] ) ?: '未填写' ); ?></td>
			<td><?php echo esc_html( ( $undo ? $change['from'] : $change['to'] ) ?: '未填写' ); ?></td></tr>
		<?php endforeach; ?>
		</tbody></table></div>
		<?php
		$next = array_column( $state['changes'], null, 'field' );
		$active = $preview ? ( $next['schema']['new'] ?? ! empty( get_option( 'llq_output_settings' )['schema'] ) ) : ! empty( get_option( 'llq_output_settings' )['schema'] );
		if ( ! quick_setup_local() ) { echo '<p>分工未确认或已由其他组件接管。这里不会接管输出。</p>'; }
		elseif ( ! $active ) { echo '<p>结构化数据未开启。资料会保存，页面不会新增本站图谱。</p>'; }
		if ( $preview ) :
			quick_setup_form( 'apply', $token ); ?>
			<label class="llq-setup-check"><input type="checkbox" name="confirmed" value="1" required>已核对影响范围，资料与公开内容一致</label>
			<div class="llq-actions"><button class="button button-primary">确认保存</button><a href="<?php echo esc_url( quick_setup_url( 'start', $token ) ); ?>">返回修改</a></div>
			</form>
		<?php else : ?>
			<div class="llq-actions">
				<?php render_public_recheck( array( 'ids' => implode( ',', array_unique( $ids ) ) ), count( $ids ) > 1 ? '去复检首页与所选内容' : '去复检首页' ); ?>
				<a href="<?php echo esc_url( audit_screen_url( array( 'show' => 'links' ) ) ); ?>">检查网站和公开入口</a>
			</div>
			<?php if ( ! $undo ) : ?>
				<details class="llq-danger-zone"><summary>撤回本次配置</summary>
				<p>24 小时内可撤回。资料、权限或页面有变化时停止撤回。</p>
				<?php quick_setup_form( 'undo', $token ); ?><button class="button">确认撤回上表改动</button></form></details>
			<?php endif; ?>
		<?php endif; ?>
	</section>
	<?php
}
