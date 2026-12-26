<?php
namespace LocalSearchSEO;
defined( 'ABSPATH' ) || exit;

/** Excel treats leading formula characters as executable. Preserve a genuine leading quote too. */
function csv_safe_cell( string $value ): string {
	return preg_match( "/^(?:'|[\\s\\x{FEFF}]*[=+@\\-]|[\\t\\r\\n])/u", $value ) ? "'" . $value : $value;
}

function csv_export_pages( array $request ): void {
	$part = absint( maintenance_input( $request, 'part' ) );
	$types = audit_content_types();
	if ( $part < 1 || $part > 100000 || ! $types ) { wp_die( '批次或类型无效。', '', array( 'response' => 400 ) ); }
	$ids = get_posts( array( 'fields' => 'ids', 'post_type' => $types, 'post_status' => 'publish', 'has_password' => false, 'numberposts' => 500, 'offset' => 500 * ( $part - 1 ), 'order' => 'ASC', 'orderby' => 'ID' ) );
	if ( ! $ids ) { wp_die( '本段没有可导出的内容。', '', array( 'back_link' => true ) ); }
	$columns = array_keys( transfer_fields() );
	$fp = new \SplTempFileObject( -1 );
	$fp->fwrite( "\xEF\xBB\xBF" );
	$fp->fputcsv( array_merge( array( 'id', 'url' ), $columns ), ',', '"', '' );
	foreach ( array_chunk( $ids, 50 ) as $chunk ) {
		_prime_post_caches( $chunk, false, true );
		foreach ( $chunk as $id ) {
			if ( ! bulk_eligible( $id ) ) { continue; }
			$row = array( $id, get_permalink( $id ) );
			foreach ( $columns as $key ) { $row[] = csv_safe_cell( meta_value( $id, $key ) ); }
			$fp->fputcsv( $row, ',', '"', '' );
		}
	}
	$fp->rewind();
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'Content-Disposition: attachment; filename="llq-seo-' . (int) $part . '.csv"' );
	$fp->fpassthru();
	exit;
}

function csv_read_pages( string $raw ) {
	if ( ! $raw || strlen( $raw ) > 4194304 || false !== strpos( $raw, "\0" ) || ! preg_match( '//u', $raw ) ) { return transfer_error( '请上传 UTF-8 CSV，最多 4 MiB。' ); }
	$fp = new \SplTempFileObject( -1 );
	$fp->fwrite( preg_replace( '/^\xEF\xBB\xBF/', '', $raw ) );
	$fp->rewind();
	$rows = array();
	$fields = transfer_fields();
	// A legacy multibyte locale (e.g. Windows CP936) can consume UTF-8 bytes as delimiters.
	// Only parse validated UTF-8 here. Restore before calling WordPress or any plugin filter.
	$locale = setlocale( LC_CTYPE, 0 );
	if ( false === $locale || false === setlocale( LC_CTYPE, 'C' ) ) { return transfer_error( '无法确认表格编码环境。' ); }
	try {
		$head = $fp->fgetcsv( ',', '"', '' );
		if ( ! $head || count( $head ) < 3 || count( $head ) !== count( array_unique( $head ) )
			|| array( 'id','url' ) !== array_slice( $head, 0, 2 ) || array_diff( array_slice( $head, 2 ), array_keys( $fields ) ) ) {
			return transfer_error( '请以 id、url 开头，保留至少一个 SEO 字段，不能有重复列。' );
		}
		while ( ! $fp->eof() ) {
			$line = $fp->fgetcsv( ',', '"', '' );
			// SplFileObject may return null at EOF on PHP 7.4 and false on newer PHP.
			if ( ! is_array( $line ) ) {
				if ( $fp->eof() ) { break; }
				return transfer_error( '无法解析 CSV 行，请检查编码和引号。' );
			}
			if ( array( null ) === $line ) { continue; }
			if ( count( $rows ) >= 500 || count( $head ) !== count( $line ) || ! ctype_digit( $line[0] ) || isset( $rows[(int) $line[0]] ) ) {
				return transfer_error( '每份最多 500 行，请检查重复编号或列数。' );
			}
			$id = (int) $line[0];
			if ( ! $id || (string) $id !== $line[0] ) { return transfer_error( '请保留导出时的原始内容编号。' ); }
			$values = array_intersect_key( array_combine( $head, $line ), $fields );
			foreach ( $values as $field => $value ) {
				if ( strlen( $value ) > 16385 ) { return transfer_error( '单个字段超长。' ); }
				if ( 0 === strpos( $value, "'" ) && csv_safe_cell( substr( $value, 1 ) ) === $value ) { $values[$field] = substr( $value, 1 ); }
				elseif ( csv_safe_cell( $value ) !== $value ) { return transfer_error( '请将可能的公式列作为纯文本导入。' ); }
			}
			$rows[$id] = array( 'id' => $id, 'url' => $line[1], 'values' => $values );
		}
	} finally {
		setlocale( LC_CTYPE, $locale );
		unset( $fp );
	}
	foreach ( $rows as $id => $row ) {
		if ( ! bulk_eligible( $id ) || get_permalink( $id ) !== $row['url'] ) { return transfer_error( '编号及本站公开地址不匹配，请重新导出。' ); }
	}
	return $rows ? array_values( $rows ) : transfer_error( '未找到可导入的行。' );
}

function csv_preview_part( array $request, ?array $file ) {
	if ( ! $file || UPLOAD_ERR_OK !== $file['error'] || $file['size'] > 4194304 || ! is_uploaded_file( $file['tmp_name'] ) ) { return transfer_error( '请上传有效的 CSV 文件。' ); }
	$raw = file_get_contents( $file['tmp_name'], false, null, 0, 4194305 );
	if ( ! is_string( $raw ) ) { return transfer_error( '无法读取文件。' ); }
	$rows = csv_read_pages( $raw );
	if ( is_wp_error( $rows ) ) { return $rows; }
	$part = absint( maintenance_input( $request, 'part' ) );
	$total = (int) ceil( count( $rows ) / 20 );
	if ( $part < 1 || $part > $total ) { return transfer_error( '这份文件共 ' . $total . ' 批，请核对批次。' ); }
	return transfer_plan( array( 'kind' => 'seo', 'rows' => array_slice( $rows, ( $part - 1 ) * 20, 20 ) ), '1' !== maintenance_input( $request, 'replace' ) );
}

function render_csv_tools(): void {
	echo '<section class="llq-panel"><h2>SEO 表格 · CSV</h2><p>每份按编号导出最多 500 页的手填值。表头 id 和 url 用于核对本站页面，其余列可以删除。网址规则请用上方 JSON。</p>';
	maintenance_form( 'export_csv' );
	echo '<label>导出第 <input type="number" class="small-text" min="1" max="100000" name="part" value="1"> 份</label> <button class="button">下载 CSV</button></form>';
	echo '<form class="llq-csv" method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	echo '<input type="hidden" name="_llq_nonce" value="' . esc_attr( wp_create_nonce( 'llq_maintenance_import_csv' ) ) . '"><input type="hidden" name="action" value="llq_maintenance"><input type="hidden" name="command" value="import_csv">';
	echo '<p><label>导入 UTF-8 CSV <input type="file" required name="sheet" accept=".csv,text/csv"></label></p><label>预览第 <input type="number" class="small-text" min="1" max="25" name="part" value="1"> 批</label>（每批 20 行，不含表头）';
	echo '<p><label><input type="checkbox" name="replace" value="1"> 允许文件所列字段覆盖现值，包含空值。请先备份。</label></p><button class="button">预览 CSV 修改</button></form></section>';
}
