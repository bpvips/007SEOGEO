<?php
namespace LocalSearchSEO;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/geo-navigation.php';

/** Traverse in document order. Stop when the caller reaches its budget, without materialising a full XPath union. */
function geo_passage_nodes( \DOMNode $root, ?\DOMElement $fold = null, bool $top = true ): \Generator {
	for ( $node = $root->firstChild; $node; $node = $node->nextSibling ) {
		if ( $node instanceof \DOMText ) {
			if ( ( $top || 'details' === $root->nodeName ) && '' !== trim( $node->nodeValue ) ) { yield array( $node, $fold ); }
			continue;
		}
		if ( ! $node instanceof \DOMElement ) { continue; }
		$tag = $node->nodeName;
		if ( in_array( $tag, array( 'aside', 'footer', 'pre', 'code', 'nav', 'template' ), true )
			|| 'navigation' === $node->getAttribute( 'role' ) || 0 === strpos( $node->getAttribute( 'id' ), 'llq-reader-answer-' ) ) { continue; }
		if ( in_array( $tag, array( 'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'summary', 'dt', 'tr' ), true )
			|| preg_match( '/(?:^|\s)elementor-tab-title(?:\s|$)/', $node->getAttribute( 'class' ) ) ) {
			yield array( $node, $fold );
			continue;
		}
		if ( ! $node->hasChildNodes() ) { continue; }
		if ( in_array( $tag, array( 'div', 'section', 'li', 'dd' ), true ) ) {
			// Only treat inline-only containers as a passage. A wrapper around a heading or card is not its answer.
			$inline = true;
			for ( $child = $node->firstChild; $child; $child = $child->nextSibling ) {
				if ( $child instanceof \DOMElement && ! in_array( $child->nodeName, array( 'span', 'strong', 'b', 'em', 'i', 'a', 'u', 'small', 'sup', 'sub', 'br', 'wbr', 'time', 'mark', 'abbr', 'cite', 'img', 'code', 's', 'del', 'ins', 'q', 'bdi', 'bdo' ), true ) ) {
					$inline = false;
					break;
				}
			}
			if ( $inline ) { yield array( $node, $fold ); continue; }
		}
		yield from geo_passage_nodes( $node, 'details' === $tag ? $node : $fold, false );
	}
}

/** Extract short, locatable passages from the already cleaned DOM. Never execute a block or shortcode. */
function geo_passages( \DOMXPath $xpath, \DOMNode $main ): array {
	$rows = array();
	$position = 0;
	$partial = false;
	foreach ( geo_passage_nodes( $main ) as list( $node, $fold ) ) {
		if ( ++$position > 640 || count( $rows ) >= 240 ) { $partial = true; break; }
		$tag = $node->nodeName;
		$heading = preg_match( '/^h[1-6]$/', $tag ) || 'summary' === $tag || 'dt' === $tag ||
			( $node instanceof \DOMElement && false !== strpos( $node->getAttribute( 'class' ), 'elementor-tab-title' ) );
		$text = geo_text( $node->textContent );
		if ( '' === $text || ! preg_match( '/[\p{L}\p{N}]/u', $text ) ) { continue; }
		// Do not turn a linked question in a table of contents into an answer.
		if ( ! $heading && $node instanceof \DOMElement && $node->getElementsByTagName( 'a' )->length
			&& ! $xpath->evaluate( 'boolean(.//text()[normalize-space() and not(ancestor::a)])', $node ) ) { continue; }
		$first = wp_html_excerpt( $text, 480, '' );
		if ( $text !== $first ) { $partial = true; }
		$quote = wp_html_excerpt( $first, 180, '' );
		$location = ( $heading ? '标题' : ( 'tr' === $tag ? '表格行' : ( 'li' === $tag ? '列表项' : '正文' ) ) ) . ' · ' . ( count( $rows ) + 1 );
		$source = $xpath->query( './/cite[normalize-space()] | ancestor::blockquote[@cite]', $node )->length > 0;
		$link = false;
		foreach ( $xpath->query( './/a[@href and normalize-space()]', $node ) as $anchor ) {
			$href = trim( $anchor->getAttribute( 'href' ) );
			if ( ! preg_match( '~^(?:https?://|/(?!/)|#[a-z0-9_-])~i', $href ) ) { continue; }
			$link = true;
			$context = $anchor->getAttribute( 'rel' ) . ' ' . $anchor->getAttribute( 'class' ) . ' ' . $anchor->textContent;
			if ( preg_match( '/cite|source|reference|footnote|出处|来源|依据|报告|公报|标准|原文|资料|文献/iu', $context ) ) { $source = true; break; }
		}
		$restricted = $xpath->evaluate( 'boolean(ancestor-or-self::*[@data-nosnippet and (self::div or self::section or self::span)] | .//span[@data-nosnippet and normalize-space()])', $node );
		$table = 'tr' === $tag ? $xpath->query( 'ancestor::table[1]', $node )->item( 0 ) : null;
		$rows[] = compact( 'heading', 'tag', 'first', 'quote', 'location', 'source', 'link', 'restricted', 'table', 'fold' ) + array( 'complete' => $text === $first );
	}
	return array( $rows, $partial );
}

function geo_reader_item( string $status, string $rule, string $label, array $line, string $advice = '' ): array {
	return geo_finding( $status, $label, $line['location'] . ' · ' . $line['quote'], '通过' === $status ? '' : 'edit' ) + array(
		'rule' => 'reader:' . $rule, 'quote' => $line['quote'], 'location' => $line['location'], 'advice' => $advice,
	);
}

/** Compare only affirmative/negative statements for an explicit plan and the same feature. */
function geo_plan_claim( array &$claims, array $line, string $plan, string $feature, bool $yes ): ?array {
	foreach ( $claims[$feature] ?? array() as $key => $prior ) {
		if ( ( '*' !== $plan && '*' !== $key && $plan !== $key ) || $prior['yes'] === $yes ) { continue; }
		$other = $prior['line'];
		$row = geo_reader_item( '待核对', 'plan', $feature . ' · 适用范围不同', $line, '核对两处说法的版本、日期和例外。若只适用部分套餐，请写明范围。' );
		$row['evidence'] .= ' ↔ ' . $other['location'] . ' · ' . $other['quote'];
		$row['other'] = $other['quote'];
		return $row;
	}
	$claims[$feature][$plan] = compact( 'yes', 'line' );
	return null;
}

/** Analysis rules describe text evidence, never search inclusion, authenticity or a ranking score. */
function geo_read_page( \DOMXPath $xpath, \DOMNode $main, array $context, bool $public ): array {
	list( $rows, $partial ) = geo_passages( $xpath, $main );
	$directory = $partial ? 0 : geo_directory_size( $xpath, $main, $rows );
	$issues = $signals = $claims = array();
	$pending = $section = $lead = null;
	$plan_header = '';
	$questions = $answers = 0;
	$navigation = $directory || ! empty( $context['home'] ) || in_array( $context['kind'], array( 'collection', 'archive', 'listing' ), true );
	$title = $context['page_title'] ?? '';
	$question = '/[?？]\s*$|^(?:如何|为什么|怎样|哪些|什么是|能否|是否|how\b|what\b|why\b|when\b|where\b|can\b)/iu';
	$today = (int) wp_date( 'Ymd', time() );
	foreach ( $rows as $index => $line ) {
		$text = $line['first'];
		if ( $pending && $pending['fold'] && $line['fold'] !== $pending['fold'] ) {
			$issues['answer'] = geo_reader_item( '待核对', 'answer', '折叠问题中未找到回答', $pending, '核对这个折叠区域内的内容，区域外的段落不会计为回答。' );
			$pending = null;
		}
		if ( $line['heading'] ) {
			$is_question = ! $navigation && preg_match( $question, $text );
			$deeper = $pending && preg_match( '/^h[1-6]$/', $pending['tag'] ) && preg_match( '/^h[1-6]$/', $line['tag'] ) && $line['tag'] > $pending['tag'];
			$step = $deeper && ! $is_question && preg_match( '/^(?:第[一二三四五六七八九十\d]+步|步骤\s*\d+|step\s+\d+\b)/iu', $text );
			if ( $pending && ! $deeper && 'h1' !== $pending['tag'] ) {
				$issues['answer'] = geo_reader_item( '待核对', 'answer', '问题下没有读到回答', $pending, '核对这处标题后的文字或折叠内容是否随页面一起输出。' );
			}
			$section = $line;
			if ( ! $step ) { $pending = null; }
			if ( $is_question ) { $pending = $line; ++$questions; }
			continue;
		}
		$policy = array();
		$length = mb_strlen( $text, 'UTF-8' );
		$substance = $length >= 10 && ! preg_match( '/^[\s\p{P}0-9]+$/u', $text );
		if ( $substance && ! $lead && ! in_array( $line['tag'], array( 'tr', 'li' ), true ) ) {
			$lead = $line;
		}
		$answer = ! preg_match( '/^(?:详见|点击(?:这里|此处|查看|了解|咨询)|阅读更多|了解更多|敬请期待|待补充|待更新|coming soon|read more)|[？?]\s*$/iu', $text )
			&& ! preg_match( '/^(?:详情|具体|更多信息)?(?:请)?(?:咨询|联系)(?:我们|客服|销售|销售人员)?[。.!！]?$/uD', $text )
			&& ( $substance || preg_match( '/^(?:是|否|可以|不可以|支持|不支持|yes|no)[。.!！]?$/iu', $text )
				|| ( $length >= 3 && preg_match( '/[。！!]$|\d+\s*[\p{L}%]+$/u', $text ) ) );
		$limited = $public && $line['restricted'];
		$answered = $pending && $answer;
		if ( $answered ) {
			++$answers;
			if ( ! $limited && ! isset( $signals['answer'] ) ) {
				$signals['answer'] = geo_reader_item( '通过', 'answer-text', '问题下已找到正文', $line );
				$signals['answer']['evidence'] = $pending['quote'] . ' → ' . $signals['answer']['evidence'];
			}
			$pending = null;
		}
		if ( ! $limited && $substance && $section && ! isset( $signals['section'] ) && ! preg_match( $question, $section['first'] ) ) {
			$signals['section'] = geo_reader_item( '通过', 'section', '小标题下有可提取内容', $line );
			$signals['section']['evidence'] = $section['quote'] . ' → ' . $signals['section']['evidence'];
		}
		if ( $limited && ( $answered || $substance ) ) {
			$issues['snippet'] = geo_reader_item( '待核对', 'snippet', '这段文字设置了摘要限制', $line, '所在区域声明了 data-nosnippet。若有意限制摘要，请保留。' );
		}
		if ( preg_match( '/(?:重量|净重|长度|宽度|高度|容量|功率|电压|时长|温度|距离|速度|\b(?:weight|length|capacity|voltage|temperature))\s*(?:为|是|[:：=]|\bis\b)\s*[+-]?\d+(?:\.\d+)?\s*(?:[，。；;！!]|$)/iu', $text, $match, PREG_OFFSET_CAPTURE ) &&
			( $line['complete'] || strlen( $match[0][0] ) + $match[0][1] < strlen( $text ) ) ) {
			$issues['unit'] = geo_reader_item( '待核对', 'unit', '数值旁未见单位', geo_reader_focus( $line, $match[0] ), '先核对表头或上下文，再按原始资料写清单位。' );
		}
		if ( preg_match( '/(?:提升|增长|降低|提高|减少|节省|下降|increase[ds]? by|decrease[ds]? by)\s*(?:了|约)?\s*\d+(?:\.\d+)?\s*[%％]|(?:全球|行业|全国)第一|市场占有率达?\s*\d+\s*[%％]/iu', $text, $match, PREG_OFFSET_CAPTURE ) ) {
			if ( ! $line['source'] && ! preg_match( '/来源|依据|见表|图\s*\d|资料|报告|参考|注[：:]|\[\d+\]|source\s*:|according to/iu', $text ) ) {
				$issues['claim'] = geo_reader_item( '待核对', 'claim', '核对比较依据', geo_reader_focus( $line, $match[0] ), '这段比较没有明确标出依据。核对对比对象、时间和数据来源，已有脚注可保留。' );
			}
		}
		if ( ( $line['source'] || $line['link'] ) && ! isset( $signals['link'] ) ) {
			$signals['link'] = geo_reader_item( '通过', 'link', '正文链接或引用线索', $line );
		}
		if ( preg_match( '/(?:有效期至|报名截止(?:日期|时间)?|活动截止|valid until|registration closes)\s*[:：]?\s*(20\d\d)[年.\/-](\d{1,2})[月.\/-](\d{1,2})/iu', $text, $match ) &&
			checkdate( (int) $match[2], (int) $match[3], (int) $match[1] ) && (int) sprintf( '%04d%02d%02d', $match[1], $match[2], $match[3] ) < $today ) {
			$issues['date'] = geo_reader_item( '待核对', 'date', '正文中的截止日期已过', $line, '确认活动或条款是否结束。历史记录可保留原日期并标明状态。' );
		}
		if ( preg_match( '/^(?:品牌(?:名称)?|企业名称|公司名称|服务地区|服务范围|适用对象|型号|产品名称|平台|版本|适用版本|作者|model|version|brand)\s*[:：=]\s*\S/iu', $text )
			|| ( 'tr' === $line['tag'] && preg_match( '/^(?:品牌(?:名称)?|企业名称|公司名称|服务地区|服务范围|适用对象|型号|产品名称|平台|版本|适用版本|作者|model|version|brand)\s+\S/iu', $text ) ) ) {
			$signals['entity'] = geo_reader_item( '通过', 'entity', '找到主体或适用范围', $line );
		}
		// Require an explicit subject. Do not merge arbitrary brands, editions or negated examples.
		if ( preg_match( '/^((?:所有|全部|各)(?:版本|套餐)|[\p{L}\p{N}+-]{1,12}(?:版|套餐))\s*(?:均|都)?(不支持|支持)\s*([\p{L}\p{N}]{2,16})[。.]?$/uD', $text, $claim ) ) {
			$policy = array( $claim[1], $claim[3], '支持' === $claim[2] );
		}
		if ( 'tr' === $line['tag'] ) {
			if ( ! $index || $rows[$index - 1]['table'] !== $line['table'] ) { $plan_header = ''; }
			if ( preg_match( '/^(?:版本|套餐)\s+([\p{L}\p{N}]{2,16})$/uD', $text, $header ) ) {
				$plan_header = $header[1];
			} elseif ( $plan_header && preg_match( '/^([\p{L}\p{N}+-]{1,12}(?:版|套餐))\s+(支持|不支持)$/uD', $text, $claim ) ) {
				$policy = array( $claim[1], $plan_header, '支持' === $claim[2] );
			}
		} else { $plan_header = ''; }
		if ( $policy ) {
			$plan = preg_match( '/^(所有|全部|各)(版本|套餐)$/uD', $policy[0] ) ? '*' : $policy[0];
			$conflict = geo_plan_claim( $claims, $line, $plan, $policy[1], $policy[2] );
			if ( $conflict ) { $issues['plan'] = $conflict; }
		}
	}
	if ( $pending && ! $partial ) {
		$issues['answer'] = geo_reader_item( '待核对', 'answer', '末尾问题下未找到独立回答', $pending, '检查问题后的正文、列表或表格。若由构造器加载，请先复检公开页面。' );
	}
	if ( $lead && ! $navigation && preg_match( '/^(?:它|该产品|该服务|此功能|本产品|它们|这款产品|此方案)/u', $lead['first'] ) && ! $title && ! $section ) {
		$issues['subject'] = geo_reader_item( '待核对', 'subject', '开头的指代不清楚', $lead, '核对页面标题和第一句话，指出具体对象。' );
	}
	if ( $lead && $title && ! $navigation && ! $questions && preg_match( $question, $title ) && ! preg_match( $question, $lead['first'] ) ) {
		$signals['intro'] = geo_reader_item( '通过', 'title-intro', '问题标题与开篇可对照', $lead );
		$signals['intro']['evidence'] = wp_html_excerpt( $title, 120, '…' ) . ' → ' . $signals['intro']['evidence'];
	}
	if ( $lead && ! isset( $signals['intro'] ) && ! isset( $signals['section'] ) && mb_strlen( $lead['first'], 'UTF-8' ) >= 30 && ! isset( $signals['answer'] ) && ! preg_match( $question, $lead['first'] ) ) {
		$signals['lead'] = geo_reader_item( '通过', 'lead', '已定位正文开篇', $lead );
	}
	if ( $partial ) {
		$issues['partial'] = geo_reader_item( '未验证', 'partial', '只检查了部分正文', array( 'location' => '内容较长', 'quote' => '' ), '本次最多分析 240 个片段，每段取前 480 字。请核对未展开的长段落。' );
	}
	if ( isset( $signals['answer'] ) || isset( $signals['intro'] ) ) { unset( $signals['section'] ); }
	// A link or a lead alone cannot turn the indicator green, nor should it outrank an answer.
	$ordered = array();
	if ( ! $directory ) {
		foreach ( array( 'answer', 'intro', 'entity', 'section', 'lead', 'link' ) as $key ) {
			if ( isset( $signals[$key] ) ) { $ordered[] = $signals[$key]; }
		}
	}
	return array( 'directory' => $directory, 'issues' => array_values( $issues ), 'signals' => $ordered, 'lead' => $lead['quote'] ?? '', 'blocks' => count( $rows ), 'questions' => $questions, 'answers' => $answers );
}

function geo_reader_focus( array $line, array $match ): array {
	$offset = mb_strlen( substr( $line['first'], 0, $match[1] ), 'UTF-8' );
	$line['quote'] = mb_substr( $line['first'], max( 0, $offset - 54 ), 150, 'UTF-8' );
	return $line;
}

/** Keep operator-entered checks and local observations distinct until display. */
function geo_page_items( array $report ): array {
	$items = array();
	foreach ( $report['findings'] ?? array() as $item ) {
		if ( '选填' !== $item['status'] ) { $items[] = $item; }
	}
	$reader = $report['reader'] ?? array();
	$items = array_merge( $items, $reader['issues'] ?? array(), $reader['signals'] ?? array() );
	return geo_prioritize( $items );
}

function geo_prioritize( array $items ): array {
	$sorted = array( '待处理' => array(), '待核对' => array(), '未验证' => array(), '通过' => array() );
	foreach ( $items as $item ) {
		if ( isset( $sorted[ $item['status'] ?? '' ] ) && is_string( $item['label'] ?? null ) && is_string( $item['evidence'] ?? null ) ) {
			$sorted[$item['status']][] = $item;
		}
	}
	return array_merge( ...array_values( $sorted ) );
}

/** Compare a distinctive passage only on the exact, verified, uncropped page. */
function geo_missing_passage( string $quote, string $body ): array {
	$normalize = static function ( $value ) { return preg_replace( '/[^\p{L}\p{N}]+/u', '', $value ); };
	$key = $normalize( $quote );
	if ( mb_strlen( $key, 'UTF-8' ) < 22 || false !== strpos( $normalize( $body ), $key ) ) { return array(); }
	return geo_reader_item( '待核对', 'visibility', '公开正文未定位到保存的开篇', array( 'quote' => $quote, 'location' => '已保存正文' ), '请核对模板、动态渲染和页面缓存，避免重复插入相同段落。' );
}

function geo_access_labels(): array {
	return array(
		'OAI-SearchBot' => 'ChatGPT 搜索', 'Googlebot' => 'Google 搜索', 'Baiduspider' => '百度搜索',
		'GPTBot' => '模型训练偏好', 'Google-Extended' => '训练及非搜索产品使用偏好',
	);
}

/** Supported builder documents share the Elementor format. Never execute dynamic tags or disclose widget configuration. */
function geo_widget_content( array $tree, int &$left ): string {
	$body = '';
	foreach ( $tree as $widget ) {
		if ( --$left < 0 || ! is_array( $widget ) ) { break; }
		$settings = $widget['settings'] ?? array();
		if ( is_array( $settings ) && empty( $settings['__dynamic__'] ) ) {
			$type = $widget['widgetType'] ?? '';
			if ( 'heading' === $type && is_string( $settings['title'] ?? null ) ) {
				$body .= '<h2>' . $settings['title'] . '</h2>';
			} elseif ( 'text-editor' === $type && is_string( $settings['editor'] ?? null ) ) {
				$body .= '<div class="elementor-tab-content">' . $settings['editor'] . '</div>';
			} elseif ( in_array( $type, array( 'accordion', 'toggle' ), true ) && is_array( $settings['tabs'] ?? null ) ) {
				foreach ( $settings['tabs'] as $tab ) {
					if ( --$left < 0 ) { break; }
					if ( is_string( $tab['tab_title'] ?? null ) && is_string( $tab['tab_content'] ?? null ) ) {
						$body .= '<details><summary>' . $tab['tab_title'] . '</summary><div class="elementor-tab-content">' . $tab['tab_content'] . '</div></details>';
					}
				}
			}
		}
		if ( is_array( $widget['elements'] ?? null ) ) { $body .= geo_widget_content( $widget['elements'], $left ); }
	}
	return $body;
}

function geo_saved_report( \WP_Post $post, ?array $context = null ): array {
	$settings = (array) get_option( 'llq_output_settings' );
	$context = $context ?? geo_context( $post->ID, geo_brand_profile( $settings ), is_homepage_id( $post->ID ) );
	$parameters = array();
	$html = $post->post_content;
	$builder = 'builder' === get_post_meta( $post->ID, '_elementor_edit_mode', true );
	$source = '已保存正文';
	// The publication region in post_content must still be verified even when a builder is active.
	if ( $builder && empty( $context['questions'] ) ) {
		$raw = get_post_meta( $post->ID, '_elementor_data', true );
		$tree = is_string( $raw ) && strlen( $raw ) <= 524288 ? json_decode( $raw, true, 36 ) : null;
		$left = 1000;
		$widgets = is_array( $tree ) ? geo_widget_content( $tree, $left ) : '';
		if ( $left >= 0 && '' !== trim( $widgets ) ) {
			$html = $widgets;
			$source = '构造器静态文字';
		}
	}
	$report = geo_page_report( $html, $settings, $context, false, $parameters );
	return $report + compact( 'context', 'parameters', 'source', 'builder' );
}

/** A single self-identifying table is enough for comparison, without assigning a global entity ID. */
function geo_table_comparison( \DOMXPath $xpath, \DOMNode $main, array &$parameters ): void {
	$tables = $xpath->query( './/table[not(ancestor::table or ancestor::aside or ancestor::footer or ancestor::*[starts-with(@id,"llq-reader-answer-")])] | .//dl[not(ancestor::dl or ancestor::aside or ancestor::footer)]', $main );
	if ( 1 !== $tables->length || count( $parameters ) >= 100 ) { return; }
	$block = $tables->item( 0 );
	if ( $xpath->query( './/tr[count(*)!=2] | .//table | .//dl | .//*[@colspan or @rowspan]', $block )->length ) { return; }
	$aliases = array(
		'name' => array( '产品名称', '软件名称', '服务名称', 'Product', 'Software', 'Service' ),
		'brand' => array( '品牌', '品牌名称', 'Brand' ),
		'model' => array( '型号', '产品型号', 'Model', 'Model number' ),
		'version' => array( '版本', '适用版本', 'Version' ),
		'scope' => array( '适用条件', '适用范围', 'Condition' ),
		'region' => array( '地区', '区域', 'Region' ),
		'plan' => array( '套餐', 'Plan' ),
		'platform' => array( '平台', 'Platform' ),
		'variant' => array( '规格', 'Variant' ),
		'date' => array( '生效日期', '适用日期', 'Effective date' ),
	);
	$values = visible_pairs( $xpath, $block );
	$identity = array();
	foreach ( $aliases as $key => $labels ) {
		$group = array_intersect_key( $values, array_flip( $labels ) );
		if ( ! $group ) { continue; }
		$members = array_unique( array_merge( ...array_values( $group ) ) );
		if ( 1 !== count( $members ) || strlen( reset( $members ) ) > 140 ) { return; }
		$identity[$key] = reset( $members );
		$values = array_diff_key( $values, $group );
	}
	if ( ! isset( $identity['name'], $identity['version'] ) && ! isset( $identity['brand'], $identity['model'] ) ) { return; }
	if ( empty( $identity['scope'] ) && empty( $identity['version'] ) ) { return; }
	foreach ( $values as $name => $entries ) {
		if ( count( $parameters ) >= 100 ) { break; }
		// A scope restriction, summary row or price is not itself a comparable measurement.
		$value = reset( $entries );
		if ( 1 !== count( $entries ) || ! preg_match( '/^\d+(?:\.\d+)?\s*(?:ms|s|kg|g|mm|cm|m|ml|l|gb|mb|tb|w|v|hz|克|千克|厘米|米|小时|分钟|天|个月|人|次|台)$/iuD', $value ) ) { continue; }
		$key = serialize( array( 'table', $identity, $name ) );
		$parameters[$key] = array( 'identity' => implode( ' · ', $identity ), 'name' => (string) $name, 'value' => $value );
	}
}
