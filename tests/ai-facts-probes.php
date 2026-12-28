<?php
/** Deterministic response examples only. No credentials, WordPress boot or network. */
use LocalSearchSEO\AI as AI;

if ( 'cli' !== PHP_SAPI ) { exit; }
define( 'ABSPATH', __DIR__ );
require_once __DIR__ . '/../local-search-seo/includes/ai-connection.php';

final class WP_Error {
	public $code, $message, $data;
	public function __construct( $code, $message, $data = null ) {
		$this->data = $data;
		$this->code = $code;
		$this->message = $message;
	}
	public function get_error_message() { return $this->message; }
	public function get_error_code() { return $this->code; }
	public function get_error_data() { return $this->data; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function get_current_blog_id() { return 1; }
function wp_salt( $key ) { return 'local-only'; }
function wp_generate_uuid4() { return 'fixture'; }
function add_action() {}
function remove_action() {}
function wp_remote_retrieve_response_code() { return 200; }
function wp_remote_retrieve_body( $r ) { return $r; }
function wp_safe_remote_request() {
	$message = array( 'role' => 'assistant', 'content' => '{"title":["产品介绍","免费试用 30 天"]}' );
	return wp_json_encode( array( 'choices' => array( array( 'message' => $message ) ), 'usage' => array( 'total_tokens' => 114 ) ) );
}

$checks = $fail = 0;
function check_fact( $ok, $label ) {
	++$GLOBALS['checks'];
	if ( ! $ok ) {
		++$GLOBALS['fail'];
		echo 'FAIL ', $label, "\n";
	}
}
function check_candidate( $kind, $before, $after, $safe = false, $name = '' ) {
	$row = 'rewrite' === $kind ? array( 'quote' => $before, 'replacement' => $after, 'reason' => '精简表述' ) : $after;
	$expected = array( $kind => array( $row ) );
	$result = AI\parse_suggestions( wp_json_encode( $expected ), array( $kind ), $before, '' );
	if ( ! is_wp_error( $result ) ) {
		$result = AI\fact_guard( $result, array( 'name' => $name, 'body' => $before ) );
	}
	check_fact( $safe ? $expected === $result : is_wp_error( $result ), "$kind $before -> $after" );
}

// Original editing regressions, including claims in titles and descriptions.
check_candidate( 'rewrite', '试用结束后不会自动续费。', '试用结束后会自动续费。' );
check_candidate( 'rewrite', '本课程仅限企业用户报名。', '本课程所有用户均可报名。' );
check_candidate( 'rewrite', '试用期是 7 天。', '试用期是 30 天。' );
check_candidate( 'title', '试用期是 7 天。', '免费试用 30 天' );
check_candidate( 'description', '试用期是 7 天。', '所有用户均可免费试用 30 天。' );
check_candidate( 'title', '此产品仅面向企业客户。', '所有客户均可购买' );

foreach ( array(
	array( '试用期是 7 天。', '试用 30 天' ),
	array( '试用期是 7 天。', '免费试用 7 天' ),
	array( '试用期是 7 天，订购后保修 30 天。', '试用期 30 天' ),
	array( '最少购买 3 件。', '最多可购 3 件' ),
	array( '课程费用为 99 元。', '课程仅需 9 元' ),
	array( 'Rate is 1.5%.', 'Rate is 15%.' ),
	array( 'Length: 12 cm.', 'Length: 12 mm' ),
	array( '重量 500 克。', '重量 500 千克' ),
	array( '试用七天。', '试用七个月' ),
	array( '使用说明。', 'AB-100 操作指南' ),
	array( '设备型号 AB-100。', 'AC-100 使用说明' ),
	array( 'Product TX23.', 'How to install TY23' ),
	array( '本校提供线上课程。', '本校课程限时优惠' ),
	array( '可安排快递寄送。', '全国包邮' ),
	array( '企业设备介绍。', '通过 CE 认证' ),
	array( 'Our services include training.', 'Certified training program' ),
	array( 'Order by phone.', 'Free shipping on every order' ),
	array( 'Software setup.', 'Lifetime warranty' ),
	array( '不支持退款。', '支持退款' ),
	array( '试用结束后不会自动续费。', '试用结束后自动续费。' ),
	array( 'The plan does not renew automatically.', 'The plan renews automatically.' ),
	array( 'Only enterprise customers can buy it.', 'All customers may buy it.' ),
	array( '企业客户专享。', '个人客户专享。' ),
	array( '仅限会员报名。', '任何人都可以报名。' ),
	array( '仅面向上海地区。', '仅面向杭州地区。' ),
	array( '物流服务。', '保证排名第一' ),
	array( '尚未通过认证。', '通过认证' ),
	array( '不提供免费试用。', '免费试用' ),
	array( '服务不免费。', '服务免费' ),
	array( '不提供免费咨询。', '免费咨询' ),
	array( '不保证通过。', '保证通过' ),
	array( '不提供折扣。', '提供折扣' ),
	array( '没有现货。', '现货' ),
	array( '付费试用，免费咨询。', '免费试用' ),
	array( '付费试用 7 天，免费咨询 7 天。', '免费试用 7 天' ),
	array( '仅限新用户免费试用 30 天。', '免费试用 30 天' ),
	array( 'No guarantees.', 'Guarantees' ),
	array( 'Free consultation. Paid trial.', 'Free trial' ),
	array( 'The service is not free.', 'Free service' ),
	array( 'This item is not in stock.', 'In stock' ),
	array( '本地区不包邮。', '本地区包邮' ),
	array( '仅限新用户使用。', '老用户也能享受' ),
	array( '限企业客户购买。', '不限客户类型' ),
	array( '不支持全球配送。', '支持全球配送' ),
	array( '体验课可报名。', '体验课买一送一' ),
	array( '开放申请。', '免审核申请' ),
	array( 'Read the guide.', 'Guaranteed results' ),
	array( 'We are not certified.', 'Certified team' ),
	array( 'No free shipping.', 'Free shipping' ),
	array( 'Membership has a fixed term.', 'No subscription fees' ),
	array( '留学服务。', '面向所有人群' ),
	array( '普通课程介绍。', '一对一课程，100% 包过' ),
	array( '不提供售后服务。', '提供售后服务' ),
	array( '技术问题请联系客服。', '全天候人工支持' ),
	array( '参加活动请联系【已隐藏】。', '请联系【已隐藏】' ),
	array( '提供配送服务。', '包邮' ),
	array( '支持试用，正式版会员免运费。', '免费试用' ),
	array( '月末不自动扣款。', '月末自动扣款' ),
	array( '不支持远程使用。', '支持远程使用' ),
	array( '适用于 30 人。', '适用于 30 台' ),
	array( '收费标准 99 美元。', '收费标准 99 欧元' ),
	array( '容量 16 GB。', '容量 16 TB' ),
	array( 'The payment will not be charged.', 'The payment will be charged.' ),
	array( 'This feature is not supported.', 'This feature is supported.' ),
	array( '普通的购物指南。', '年度购物指南 ２０２６' ),
) as list( $source, $claim ) ) {
	foreach ( array( 'title', 'description' ) as $field ) { check_candidate( $field, $source, $claim ); }
}

foreach ( array(
	array( 'Only members may enrol.', 'Anybody may enrol.' ),
	array( 'The subscription will not renew.', 'The subscription will renew.' ),
	array( 'Registration is open.', 'Registration is not open.' ),
	array( '本服务仅限会员。', '会员可用本服务。' ),
	array( '企业用户专享。', '个人用户专享。' ),
	array( '年满 18 岁方可报名。', '18 岁即可报名。' ),
	array( '若通过审核则可使用。', '通过后可以使用。' ),
	array( '最多购买 12 件。', '至少要购买 12 件。' ),
	array( '型号为 MT-20。', '型号为 FT-20。' ),
	array( '选择上门服务。', '选择免费上门服务。' ),
	array( '不保证通过，也不提供退款。', '保证通过，不提供退款。' ),
	array( '产品支持退货。', '产品支持无条件退货。' ),
	array( '会议不开放。', '会议开放。' ),
	array( '新用户专享。', '老用户专享。' ),
	array( 'A free trial is available for members only.', 'A free trial is available for everyone.' ),
	array( '无自动续费。', '自动续费可用。' ),
	array( '订单不可取消，但可申请退款。', '订单可取消，但不可退款。' ),
	array( '可开具证明。', '可开具认证证明。' ),
) as list( $source, $claim ) ) { check_candidate( 'rewrite', $source, $claim ); }

// Ordinary descriptions and shortening with preserved facts should still pass.
check_candidate( 'title', '7 天免费试用，无需绑卡。', '免费试用 7 天', true );
check_candidate( 'title', '适用于室内环境。', 'AX-10 说明', true, 'AX-10 用户指南' );
check_candidate( 'title', '仅限会员参加。', '活动介绍', true );
check_candidate( 'description', '新用户可免费试用 7 天。到期不会自动续费。', '新用户可免费试用 7 天，到期不自动续费。', true );
check_candidate( 'description', 'AB-100 提供 3 年保修。', 'AB-100 保修 3 年。', true );
check_candidate( 'description', 'No credit card required. Free trial for 7 days.', 'Try it free for 7 days.', true );
check_candidate( 'description', 'Price: $12.99 per seat.', '$12.99 per seat', true );
check_candidate( 'rewrite', '本课程仅限企业用户报名。', '只有企业客户可以报名本课程。', true );
check_candidate( 'rewrite', '试用结束后不会自动续费。', '试用期满不自动续费。', true );
check_candidate( 'rewrite', '清洁后应晾干。', '清洁完成后，请晾干。', true );
check_candidate( 'rewrite', '设备温度不超过 40 °C。', '设备最高温度为 40°C。', true );
check_candidate( 'rewrite', '可申请开通服务。', '您可以申请开通服务。', true );
check_candidate( 'rewrite', 'This plan does not renew.', 'This plan will not renew.', true );
check_candidate( 'rewrite', '这个方法十分简单。', '方法很简单。', true );

check_candidate( 'title', '免费注册，无需付款。', '免费注册', true );
check_candidate( 'title', '服务不免费。', '服务费用说明', true );
check_candidate( 'title', '仅限新用户免费试用 30 天。', '新用户专享免费试用 30 天', true );
check_candidate( 'title', '付费试用，免费咨询。', '免费咨询', true );
check_candidate( 'title', '提供免费试用，咨询需付费。', '免费试用', true );
check_candidate( 'title', '本店没有现货，请提前预订。', '本店没有现货', true );
check_candidate( 'description', 'This service is free.', 'Free service', true );
check_candidate( 'title', '试用不收费。', '免费试用', true );
check_candidate( 'rewrite', 'This trial is available at no cost.', 'This trial is free.', true );
check_candidate( 'rewrite', '本课程不保证通过。', '课程无法保证通过。', true );
check_candidate( 'title', '会员享受免费配送和其他优惠。', '免费配送', true );
check_candidate( 'title', '采用不锈钢铰链。', '不锈钢铰链安装', true );
check_candidate( 'title', '免费试用 7 天，购买后享 12 个月保修。', '免费试用 7 天 | 12 个月保修', true );
check_candidate( 'description', '仅限企业客户购买。', '企业客户购买流程。', true );
check_candidate( 'rewrite', '请勿使用热水。', '请不要用热水。', true );
check_candidate( 'rewrite', '了解这个产品的不同用法。', '查看本产品不同的用法。', true );
check_candidate( 'rewrite', '无需注册即可试用。', '不必注册就能试用。', true );
check_candidate( 'rewrite', '这个方法不但简单，而且实用。', '方法简单实用。', true );

check_candidate( 'title', '本服务不提供退款。', '退款说明', true );
check_candidate( 'title', '可免费试用七天。', '七天免费试用', true );
check_candidate( 'description', '请勿接触水。', '清洁时请勿接触水。', true );
check_candidate( 'title', '容量 16 GB。', '16GB 容量', true );
check_candidate( 'rewrite', '这份套餐不提供退款。', '本套餐不能退款。', true );

$sample = array( 'body' => '普通课程说明。', 'title' => '免费试用 30 天', 'description' => '免费试用 30 天', 'focus' => '免费试用 30 天' );
$bad = AI\fact_guard( array( 'title' => array( '课程介绍', '免费试用 30 天' ) ), $sample );
check_fact( is_wp_error( $bad ) && 'fact' === $bad->code && false === strpos( $bad->message, '30' ), 'reject group, never echo input' );
$other = array( 'keywords' => array( '试用建议' ), 'diagnosis' => array(), 'rewrite' => array() );
check_fact( $other === AI\fact_guard( $other, $sample ), 'independent tasks' );

// The production boundary must reject the entire group and still pass usage to the caller.
if ( function_exists( 'sodium_crypto_secretbox' ) && function_exists( 'curl_init' ) && defined( 'CURLOPT_RESOLVE' ) && defined( 'CURLOPT_HTTP_CONTENT_DECODING' ) ) {
	$config = array(
		'provider' => 'custom', 'base' => 'https://service.invalid/v1', 'enabled' => true,
		'model' => 'mock', 'features' => array( 'title' ),
	);
	$config['secret'] = AI\seal( 'local-example-only', $config );
	$r = AI\suggest( $config, $config['features'], $sample );
	check_fact( is_wp_error( $r ) && 'fact' === $r->code && 114 === ( $r->data['tokens'] ?? null ), 'response rejected, usage retained' );
} else {
	echo "SKIP: integration requires Sodium and cURL\n";
}
echo 'AI facts: ', $checks - $fail, ' passed, ', $fail, " failed\n";
exit( $fail ? 1 : 0 );
