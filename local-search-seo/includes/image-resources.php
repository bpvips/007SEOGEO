<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

/** Keep filesystem checks inside this site's upload tree. No URL wrappers, CDN requests, or private paths. */
function local_image_location( string $url, array $uploads ): array {
	// The comparison key spells out default ports; media-library URLs normally omit them.
	$url = preg_replace( array( '~^(https://[^/:]+):443/~i', '~^(http://[^/:]+):80/~i' ), '$1/', $url );
	if ( ! $url || strlen( $url ) > 2048 || strpbrk( $url, '?#' ) !== false || ! empty( $uploads['error'] )
		|| empty( $uploads['basedir'] ) || empty( $uploads['baseurl'] ) || $url !== canonical_input( $url ) ) { return array(); }
	$prefix = rtrim( $uploads['baseurl'], '/' ) . '/';
	if ( 0 !== strpos( $url, $prefix ) ) { return array(); }
	$relative = rawurldecode( substr( $url, strlen( $prefix ) ) );
	if ( ! preg_match( '~\A(?:[\pL\pM\pN_-]+/){0,12}[\pL\pM\pN_(). -]+\.(?:jpe?g|webp|png|gif|avif)\z~iu', $relative ) ) { return array(); }
	$root = realpath( $uploads['basedir'] );
	if ( ! $root || ! is_dir( $root ) ) { return array(); }
	$root = rtrim( $root, '/\\' ) . DIRECTORY_SEPARATOR;
	$path = $root . str_replace( '/', DIRECTORY_SEPARATOR, $relative );
	$real = realpath( $path );
	if ( ! $real ) { return array( 'status' => 'absent' ); }
	if ( $real !== $path || ! is_file( $real ) || ! is_readable( $real ) ) { return array(); }
	$bytes = filesize( $real );
	if ( false === $bytes ) { return array(); }
	return array( 'status' => 'local', 'bytes' => $bytes, 'path' => $real );
}

/** Bounded disk-only evidence. Never persist the source URL, query, or path. */
function image_resource_sample( array $sources ): array {
	$out = array( 'checked' => 0, 'large' => 0, 'unavailable' => 0, 'repeated' => 0, 'notes' => array() );
	$uploads = $sources && function_exists( 'wp_get_upload_dir' ) ? wp_get_upload_dir() : array();
	foreach ( $sources as $url => $item ) {
		$file = $uploads ? local_image_location( $url, $uploads ) : array();
		$details = array();
		if ( $item['count'] > 1 ) {
			++$out['repeated'];
			$details[] = sprintf( '相同 src 引用 %d 次', $item['count'] );
		}
		if ( 'absent' === ( $file['status'] ?? '' ) || 0 === ( $file['bytes'] ?? null ) ) {
			++$out['unavailable'];
			$details[] = isset( $file['bytes'] ) ? '本地文件为空' : '本地未找到文件';
		} elseif ( isset( $file['bytes'] ) ) {
			++$out['checked'];
			if ( $file['bytes'] >= 1048576 ) {
				++$out['large'];
				$details[] = sprintf( '本地文件 %s MiB', number_format_i18n( $file['bytes'] / 1048576, 2 ) );
			}
		}
		if ( $details && count( $out['notes'] ) < 4 ) {
			$out['notes'][] = '第 ' . $item['index'] . ' 张 · ' . $item['label'] . ' · ' . implode( '，', $details );
		}
	}
	$out['review'] = (bool) ( $out['large'] || $out['unavailable'] || $out['repeated'] );
	return $out;
}

function image_resource_advice( array $info ): string {
	if ( empty( $info['review'] ) ) { return ''; }
	$parts = array();
	if ( $info['large'] ) { $parts[] = sprintf( '%d 个本地文件达到 1 MiB，可核对压缩或响应式尺寸', $info['large'] ); }
	if ( $info['unavailable'] ) { $parts[] = sprintf( '%d 个本地文件未找到或为空，请核对媒体库及对象存储，未验证 HTTP 状态', $info['unavailable'] ); }
	if ( $info['repeated'] ) { $parts[] = sprintf( '%d 个相同图片地址被重复引用，按页面用途判断是否保留', $info['repeated'] ); }
	return '按前 24 个不同的正文图片 src 抽查。' . implode( '。', $parts ) . '。文件体积不代表实际传输量。';
}
