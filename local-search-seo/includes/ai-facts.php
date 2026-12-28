<?php
namespace LocalSearchSEO\AI;

defined( 'ABSPATH' ) || exit;

/**
 * Local consistency checks on validated suggestions. No lookup, generation or
 * automatic correction. These signals cannot establish real-world accuracy.
 */
function fact_text( string $text ): string {
	$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	if ( function_exists( 'mb_convert_kana' ) ) { $text = mb_convert_kana( $text, 'as', 'UTF-8' ); }
	$text = preg_replace( '/(\d)\h+([KMGT]i?[Bb])(?![a-zA-Z])/u', '$1$2', $text );
	return str_replace( '’', "'", $text );
}

/** Keep mixed letter/number identifiers distinct even if their numbers match. */
function fact_identifiers( string $text ): array {
	preg_match_all( '/[a-z0-9]+(?:[._-][a-z0-9]+)*/i', $text, $matches );
	$ids = array();
	foreach ( $matches[0] as $token ) {
		if ( ! preg_match( '/[a-z]/i', $token ) || ! preg_match( '/[0-9]/', $token ) ) { continue; }
		if ( array( $token ) === rewrite_quantities( $token ) ) { continue; }
		$ids[ strtolower( $token ) ] = true;
	}
	return $ids;
}

/** Recognize cautious equivalents, keeping restrictions separate from promotions. */
function fact_signals( string $text ): array {
	static $rules = array(
		'limited'     => '仅限|仅对|仅向|仅面向|仅适用|只限|只对|只向|只面向|只有|专享|限定为|\b(?:only|exclusiv(?:e|ely)|limited to|restricted to)\b',
		'universal'   => '所有(?:人|用[户者]|客户|会员|学员|地区)|任何(?:人|用户|客户)|不限(?:人群|客户|用户)|人人|全民|无门槛|\b(?:anyone|anybody|everyone|everybody|all (?:users|customers|clients|members)|open to all)\b',
		'new_user'    => '新(?:用户|客户)|首次注册|\bnew (?:users?|customers?)\b',
		'return_user' => '老(?:用户|客户)|\b(?:existing|returning) (?:users?|customers?)\b',
		'adult'       => '(?<!未)成年人?|成人专用|\badults?\b',
		'child'       => '儿童|未成年人|\b(?:children|kids|minors)\b',
		'worldwide'   => '全球|全世界|\bworldwide\b',
		'nationwide'  => '全国|\bnationwide\b',
		'condition'   => '如果|若|前提|方可|才能|除非|除外|需先|须先|通过审核|满足条件|\b(?:if|unless|provided that|subject to|except|conditional on)\b',
		'no_condition' => '无条件|无需审核|免审核|\bunconditional(?:ly)?\b',
		'enterprise'  => '企业(?:用户|客户|会员|专享|专属)|公司客户|\b(?:business|enterprise|corporate) (?:users?|customers?|accounts?|clients?)\b',
		'individual'  => '个人(?:用户|客户|会员|专享|专属)|私人用户|\b(?:individual|personal) (?:users?|customers?|accounts?|clients?)\b',
		'member'      => '会员(?:专属|专享|限定)|仅限会员|\bmembers? only\b',
		'lifetime'    => '终身|永久|\blifetime\b',
		'round_clock' => '全天候|全天在线|\bround.the.clock\b',
	);
	$signals = array();
	foreach ( $rules as $tag => $rule ) {
		if ( preg_match( '~' . $rule . '~iu', $text ) ) { $signals[ $tag ] = true; }
	}
	preg_match_all( '~(?:仅限|仅对|限于|只限|仅面向)([\p{Han}]{2,8}?)(?:地区|居民|市民)~u', $text, $places );
	foreach ( $places[1] as $place ) { $signals[ 'area:' . $place ] = true; }
	preg_match_all( '~(?<![a-z])(?:CE|ISO|FDA|FSC|RoHS|UL|GMP|HACCP)(?![a-z])~i', $text, $badges );
	foreach ( $badges[0] as $badge ) { $signals[ 'badge:' . strtolower( $badge ) ] = true; }
	return $signals;
}

/**
 * Bind direction and sensitive claims to the relevant clause. A 30-day
 * warranty in another sentence is not evidence of a 30-day trial.
 */
function fact_clauses( string $text ): array {
	static $terms = array(
		'free_shipping' => '包邮|免运费|免费(?:配送|寄送|快递)|\bfree (?:shipping|delivery)\b',
		'free'        => '免费|免付费|零费用|\b(?:free|complimentary)\b',
		'discount'    => '折扣|优惠|促销|特价|买[一二三四五六七八九十\d]+送|打折|立减|限时购|\d+折|\b(?:discount(?:s|ed)?|on sale|special offer|limited.time offer)\b',
		'stock'       => '现货|库存充足|\bin stock\b',
		'guarantee'   => '保证|承诺|包退|包换|保过|包收录|排名第一|\bguarantee(?:d|s)?\b',
		'cert'     => '认证|获证|持证|资质|\b(?:certified|accredited|certification|licensed)\b',
		'delivery' => '包邮|免运费|配送|\b(?:delivery|shipping)\b',
		'service'  => '售后服务|\bafter.sales service\b',
		'charge'   => '扣款|扣费|\bcharged\b',
		'support'  => '支持|\bsupport(?:ed|s)?\b',
		'renew'    => '续费|续订|续约|\brenew(?:al|ed|ing|s)?\b',
		'refund'   => '退款|退货|退费|\brefund(?:able|ed|s)?\b',
		'trial'    => '试用|\btrials?\b',
		'warranty' => '保修|质保|\bwarrant(?:y|ies)\b',
		'min'      => '不少于|不低于|至少|最少|年满|≥|\b(?:at least|minimum)\b',
		'max'      => '不超过|不得超过|不高于|最多|最高|至多|≤|\b(?:up to|at most|maximum)\b',
	);
	$negative = "~不(?:会|可|得|能|允许|含|提供|支持|自动|再|予|续|退|开放|包邮|需要|需|必|用|要|接受|适用|包括|享受|免费|包含|收费|保证|承诺|打折)|未(?:提供|获得|获|通过|认证|满足|开放|授权|取得|支持|承诺)|无(?:法|需|自动|权|资格|现货|折扣|优惠)|禁止|拒绝|没有|勿|\\b(?:not|cannot|never|no|without|forbidden|prohibited)\\b|n't\\b~iu";
	$signals = array();
	foreach ( preg_split( '/[，。？！；,;!?|｜\n]+|(?<!\d)\.|\.(?!\d)/u', $text ) as $clause ) {
		$clause = str_replace( array( '不得超过', '不超过', '不高于' ), '最多', $clause );
		// A negated charge is a positive claim of free service.
		$clause = preg_replace( '~不收费|\b(?:without charge|no cost|no (?:subscription )?fees?)\b~iu', ' 免费 ', $clause );
		$neg = preg_match( $negative, $clause );
		if ( $neg ) { $signals['negative'] = true; }
		foreach ( $terms as $tag => $pattern ) {
			if ( ! preg_match( '~' . $pattern . '~iu', $clause ) ) { continue; }
			$signals[ 'topic:' . $tag ] = true;
			// A reference to a policy does not assert that the policy grants it.
			if ( ! $neg && preg_match( '~^(?:退款|退货|续费|试用|保修)(?:说明|规则|政策|须知|指南|条件)$~u', trim( $clause ) ) ) { continue; }
			$key = ( $neg ? 'negative:' : 'positive:' ) . $tag;
			// Free consultation elsewhere cannot substantiate a free trial or broaden its audience.
			if ( 'free' === $tag ) {
				if ( isset( fact_signals( $clause )['limited'] ) ) { $key .= ':limited'; }
				if ( preg_match( '~' . $terms['trial'] . '~iu', $clause ) ) { $signals[ $key . ':trial' ] = true; }
			}
			$signals[ $key ] = true;
			foreach ( rewrite_quantities( $clause ) as $amount ) { $signals[ $key . ':' . $amount ] = true; }
		}
	}
	return $signals;
}

function fact_markers( string $text ): array {
	$numbers = rewrite_quantities( $text );
	preg_match_all( '~\d+(?:\.\d+)?\h*(?:美元|欧元|港元|英镑|人民币|新台币|台|套|人|岁|页|吨|磅|公里|瓦|元|张|期|节|GB|TB|MB|EUR|USD|CNY)~u', $text, $more );
	$units = preg_replace( '/\h+/u', '', $more[0] );
	return fact_signals( $text ) + fact_clauses( $text ) + fact_identifiers( $text ) + array_fill_keys( array_merge( $numbers, $units ), true );
}

/** Metadata may summarize. Rewrites must also retain the quoted sentence's markers. */
function fact_guard( array $results, array $sample ) {
	$copy = array_merge( $results['title'] ?? array(), $results['description'] ?? array() );
	if ( $copy ) {
		$source = fact_markers( fact_text( ( $sample['name'] ?? '' ) . "\n" . ( $sample['body'] ?? '' ) ) );
		foreach ( $copy as $text ) {
			$text = fact_text( $text );
			if ( false !== strpos( $text, '【已隐藏】' ) || array_diff_key( fact_markers( $text ), $source ) ) {
				return new \WP_Error( 'fact', '标题或描述中的事实或适用范围缺少原文支持。请核对页面名称和摘录，本组建议未采用。' );
			}
		}
	}
	foreach ( $results['rewrite'] ?? array() as $row ) {
		$before = fact_markers( fact_text( $row['quote'] ) );
		$after  = fact_markers( fact_text( $row['replacement'] ) );
		if ( array_diff_key( $before, $after ) || array_diff_key( $after, $before ) ) {
			return new \WP_Error( 'fact', '改写可能改变否定、适用条件或其他关键事实。请核对原句，本组建议未采用。' );
		}
	}
	return $results;
}
