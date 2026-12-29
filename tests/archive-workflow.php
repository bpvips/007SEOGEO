<?php
/** Loaded in a separate CLI process with the existing inspection fixture. No URL leaves this process. */
if (PHP_SAPI !== 'cli' || !defined('ABSPATH')) exit(2);
use LocalSearchSEO as L;
define('MINUTE_IN_SECONDS',60);
class WP_MatchesMapRegex {
    public static function apply($rewrite,$values){ return $rewrite; }
}
class WP_Term {
    public $term_id=8, $taxonomy='region', $name='Central', $description='', $count=0;
}
function get_term($id,$taxonomy){ return $id===8 && $taxonomy==='region'? new WP_Term():null; }
function get_taxonomies(){return [];}
function get_stylesheet(){return 'plain';}
function get_template(){return 'plain';}
function wp_get_theme(){return new class {
    function parent(){return false;}
    function get($key){return '1';}
};}
function wp_hash($s){return substr(hash('sha256',$s),0,32);}
function wp_generate_uuid4(){static $i=0;return sprintf('00000000-0000-4000-8000-%012d',++$i);}
function delete_transient($key){if(!isset($GLOBALS['samples'][$key]))return false;unset($GLOBALS['samples'][$key]);return true;}
function get_post_type_archive_link($key){return home_url('/courses/');}
function add_option($k,$v){if(isset($GLOBALS['options'][$k]))return false;$GLOBALS['options'][$k]=$v;return true;}
function delete_option($k){unset($GLOBALS['options'][$k]);}
class WP_Upgrader {
    static function create_lock($key,$ttl){return add_option($key.'.lock',time());}
    static function release_lock($key){delete_option($key.'.lock');}
}
function check_admin_referer($key){if(($_POST['nonce']??'')!==$key) throw new Exception('nonce',403);}
function check_ajax_referer($key,$name){check_admin_referer($key);}
function wp_send_json_error($error,$code){throw new Exception($error,$code);}
function wp_send_json_success($result){$GLOBALS['reply']=$result;throw new Exception('ok',200);}
function wp_die($error,$title,$args){throw new Exception($error,$args['response']);}
function wp_safe_redirect($url,$code){throw new Exception('redirect',$code);}
function verify_archive($ok,$name){if(!$ok)throw new RuntimeException('FAIL '.$name);++$GLOBALS['n'];}
function invoke_archive($post,$expected,$admin=false){
    $_POST=$post+['nonce'=>$admin?'llq_archive_save':'llq_archive_check'];
    try {if($admin)L\archive_save_submit();else L\archive_check_ajax();}
    catch(Exception $e){verify_archive($e->getCode()===$expected,'request '.json_encode($post).' '.$e->getMessage());return;}
    throw new RuntimeException('early return');
}
$n=0;
$admin=$archive_editor=true;
$report=false;$meta=$samples=[];
$options=['blog_public'=>1,'rewrite_rules'=>['courses/?$'=>'index.php?post_type=courses']];
$post_type_objects=['courses'=>(object)['has_archive'=>true,'labels'=>(object)['name'=>'Courses'],'cap'=>(object)['edit_posts'=>'edit_posts']]];
$settings=['external'=>['canonical','title','description']];
$_SERVER['REQUEST_METHOD']='POST';
$base=home_url('/courses/');
$target=$base.'?query-7-page=2';
$mode='';
$archive_transport=static function($href,$args)use(&$mode,$base){
    verify_archive(empty($args['cookies']) && 0===$args['redirection'],'anonymous requests');
    $page=strpos($href,'?')===false ? 1 : (int)substr($href,-1);
    $head='<title>Courses</title>';
    $headers=['content-type'=>'text/html'];
    if($page===1)$head.='<link rel="canonical" href="'.$base.'">';
    $hasRule=!empty(get_option('llq_archive_listing_rules')['archive:courses']);
    if($hasRule && $page>1)$head.='<link rel="canonical" data-llq-output="canonical" href="'.$href.'">';
    if($mode==='redirect' && $page===2)return ['status'=>302,'headers'=>['location'=>home_url('/other/')]];
    if(($mode==='existing'&&$page===3)||($mode==='collision'&&$hasRule))$head.='<link rel="canonical" href="'.$href.'">';
    if($mode==='noindex'&&$page>1)$headers['x-robots-tag']='bingbot: noindex';
    if($mode==='cached')$headers['age']='70';
    $challenge=$args['headers']['X-LLQ-Check']??'';
    if($challenge && $mode!=='absent'){
        $token=substr($challenge,0,strrpos($challenge,'.'));
        $scope='archive:courses:query-7-page:'.$page;
        verify_archive(hash_equals($token.'.'.L\share_marker(0,$token,'archive-ask:'.$scope),$challenge),'request signature');
        $head.='<meta name="llq-render" content="'.L\share_marker(0,$token,'archive-answer:'.$scope).'">';
    }
    $link=$page<3 && $mode!=='gap'?'<a href="?query-7-page='.($page+1).'">Next</a>':'';
    if($mode==='ambiguous')$link.='<a href="?product-page=2">Other</a>';
    return ['body'=>'<html><head>'.$head.'</head><body>'.$link.'</body></html>','headers'=>$headers];
};
$start=['stage'=>'start','url'=>$target,'total'=>'3'];
$advance=static function($status=200){invoke_archive(['stage'=>'next','ticket'=>$GLOBALS['reply']['ticket']],$status);};
$preview=static function()use($advance,$start){
    invoke_archive($start,200);
    $advance();$advance();$advance();
    verify_archive($GLOBALS['reply']['done']===true && $GLOBALS['reply']['checked']===3,'complete preview');
    return ['stage'=>'save','confirm'=>'1','ticket'=>$GLOBALS['reply']['ticket'],'revision'=>L\archive_rule_revision()];
};
invoke_archive(['nonce'=>'wrong']+$start,403);
$admin=false;invoke_archive($start,403);$admin=true;
$archive_editor=false;invoke_archive($start,409);$archive_editor=true;
foreach(['https://other.test/courses/?query-7-page=2',$target.'&sort=1',$base.'?paged=2',$base.'?query-7-page=3',$base.'?query-7-page=02'] as $url)invoke_archive(['url'=>$url]+$start,409);
invoke_archive(['total'=>'101']+$start,409);
invoke_archive(['suffix'=>'1']+$start,409);
foreach(['gap','ambiguous','redirect','cached','absent','noindex','existing'] as $case){
    $mode=$case;invoke_archive($start,200);
    if(!in_array($mode,['gap','ambiguous'],true))$advance();
    if($mode==='existing')$advance();
    $advance(409);
    verify_archive(empty(get_option('llq_archive_listing_rules')),'blocked '.$mode);
}
$mode='';
$save=$preview();
verify_archive(empty(get_option('llq_archive_listing_rules')),'zero writes before confirmation');
invoke_archive(['nonce'=>'invalid']+$save,403,true);
invoke_archive($save,409,true);
$save['handoff']='1';
$options['llq_archive_write.lock']=['id'=>'other','until'=>time()+10];invoke_archive($save,409,true);unset($options['llq_archive_write.lock']);
$settings['date']=true;invoke_archive($save,409,true);unset($settings['date']);
$save=$preview()+['handoff'=>'1'];
$mode='collision';invoke_archive($save,409,true);
verify_archive(empty(get_option('llq_archive_listing_rules')),'restore on failed post-check');
$mode='';
$expired=$preview()+['handoff'=>'1'];
$samples[L\archive_check_key()]['expires']=time()-10;
invoke_archive($expired,409,true);
$save=$preview()+['handoff'=>'1'];
invoke_archive($save,303,true);
verify_archive(get_option('llq_archive_listing_rules')['archive:courses']['verified'] && $settings===['external'=>['canonical','title','description']],'only scoped exception');
$context=L\inspection_context_for_url($target);
verify_archive($context['archive_listing']['url']===$target,'public preview');
$cmp=L\inspection_field_conclusion('canonical',$target,[['value'=>$target,'owner'=>'fixture']],['context'=>$context,'status'=>'已验证','owners'=>['canonical'=>'local'],'chain'=>[$target]],[]);
verify_archive('一致'===$cmp['state'],'compare non-post archives');
invoke_archive($save,409,true);
invoke_archive(['stage'=>'remove','target'=>'archive:courses','revision'=>L\archive_rule_revision(),'confirm'=>'1'],303,true);
verify_archive(empty(get_option('llq_archive_listing_rules')),'removal preserved global settings');
// Scoped copy is a separate, explicit choice, never implicit in canonical approval.
$start['suffix']='scoped';
$start['description']='1';
invoke_archive($start,409); // Unrecognized theme or catalog cannot suppress an existing description.
class ArchiveFixtureModule { const CPT='courses'; }
class ArchiveFixtureProvider {
    const OPTION='qa_archive_copy';
    static function enabled(){return true;}
}
class_alias('ArchiveFixtureModule','Elementor\Modules\ProductCatalog\Module');
class_alias('ArchiveFixtureProvider','Elementor\Modules\ProductCatalog\Classes\Catalog_SEO');
$start['url']=$base.'?llq_dir_grid_page=2';
invoke_archive($start,409); // Known catalog class, but the rendering callback is absent.
$core_canonical_priority=10;
$archive_transport=static function($href,$args)use(&$mode,$base){
    $page=strpos($href,'?')===false ? 1 : (int)substr($href,-1);
    $hasRule=!empty(get_option('llq_archive_listing_rules')['archive:courses']);
    $title='Courses';
    $desc='Learn &amp; Practice';
    if($mode==='different-title' && $page===3)$title.=' Winter';
    if($mode==='different-description' && $page===3)$desc.=' next';
    if($hasRule && $page>1){
        $title.=' · 第 '.$page.' 页';
        if($mode!=='failed-output')$desc='第 '.$page.' 页，共 3 页。'.$desc;
    }
    $head='<title>'.$title.'</title><meta name="description" '.($hasRule?'data-llq-output="description" ':'').'content="'.$desc.'">';
    if($mode==='duplicate'&&$page===2)$head.='<meta name="description" content="second">';
    if($page===1)$head.='<link rel="canonical" href="'.$base.'">';
    if($hasRule&&$page>1)$head.='<link rel="canonical" data-llq-output="canonical" href="'.$href.'">';
    $challenge=$args['headers']['X-LLQ-Check']??'';
    if($challenge){
        $token=substr($challenge,0,strrpos($challenge,'.'));
        $scope='archive:courses:llq_dir_grid_page:'.$page;
        $head.='<meta name="llq-render" data-title="'.(int)($mode!=='no-title-hook').'" data-description="'.(int)($mode!=='no-description-hook').'" content="'.L\share_marker(0,$token,'archive-answer:'.$scope).'">';
    }
    $link=$page<3?'<a href="?llq_dir_grid_page='.($page+1).'">Next</a>':'';
    return ['body'=>'<html><head>'.$head.'</head><body>'.$link.'</body></html>','headers'=>['content-type'=>'text/html']];
};
foreach(['no-title-hook','no-description-hook','duplicate','different-title','different-description'] as $case){
    $mode=$case;
    invoke_archive($start,200);$advance();
    if(strpos($case,'different-')===0)$advance();
    $advance(409);
    verify_archive(empty(get_option('llq_archive_listing_rules')),'safe refusal '.$mode);
}
$previewCopy=static function()use($advance,$start){
    invoke_archive($start,200);
    $advance();$advance();$advance();
    verify_archive($GLOBALS['reply']['done']===true,'full scoped preview');
    return ['stage'=>'save','confirm'=>'1','ticket'=>$GLOBALS['reply']['ticket'],'revision'=>L\archive_rule_revision()];
};
$mode='failed-output';
$proposed=$previewCopy();invoke_archive($proposed,409,true);
invoke_archive($proposed+['handoff'=>'1'],409,true);
verify_archive(empty(get_option('llq_archive_listing_rules')),'failed description recheck undoes grant');
$mode='';
$saveCopy=$previewCopy()+['handoff'=>'1'];
invoke_archive($saveCopy,303,true);
$active=L\inspection_context_for_url($start['url'])['archive_listing'];
verify_archive($active['suffix']&&$active['description']==='第 2 页，共 3 页。Learn & Practice','exact page description, escaped source');
verify_archive($settings===['external'=>['canonical','title','description']],'external assignment unchanged');
$options['qa_archive_copy']=['description'=>'Changed'];
verify_archive(!L\inspection_context_for_url($start['url'])['archive_listing'],'provider changes suspend old copy');
unset($options['qa_archive_copy']);
$settings['external']=['canonical','description'];
verify_archive(!L\inspection_context_for_url($start['url'])['archive_listing'],'title ownership changes suspend exception');
$settings['external']=['canonical','title','description'];
invoke_archive(['stage'=>'remove','target'=>'archive:courses','revision'=>L\archive_rule_revision(),'confirm'=>'1'],303,true);
verify_archive(!L\inspection_context_for_url($start['url'])['archive_listing'],'withdraw copy and canonical together');
$row=['fresh'=>true,'title'=>['count'=>1]];
$normal=L\date_evidence_checks(['datePublished'=>'2020-08-01']);
L\coverage_quality_record($row,$normal);
verify_archive(!empty($row['observations']) && empty($row['quality']) && L\coverage_priority($row)==='passed','factual dates do not inflate suggestions');
L\coverage_quality_record($row,L\date_evidence_checks(['dateModified'=>'2099-02-10']));
verify_archive(!empty($row['quality_review']) && L\coverage_priority($row)==='review','future date still flagged');
$legacy=['quality'=>['日期来源 · dateUpdate 2024-01-01']];L\coverage_legacy_evidence($legacy);
verify_archive(empty($legacy['quality'])&&!empty($legacy['observations']),'legacy sample');
$legacy=['quality'=>['日期来源 · 无效'],'quality_review'=>true];L\coverage_legacy_evidence($legacy);
verify_archive(!empty($legacy['quality']),'preserve legacy warning');
$rows=[];
foreach([7,8,9] as $i)$rows[]=['object'=>'term:region:'.$i,'review'=>['term_heading'=>'All regions','taxonomy'=>'region','archive_gap'=>true,'heading'=>'H1 to H3']];
$groups=L\coverage_archive_groups($rows,[0,1,2]);
verify_archive(count($groups)===2 && strpos($rows[0]['review']['heading'],'H1 to H3')!==false,'keep grouped template evidence');
verify_archive(L\empty_archive_note(['taxonomy'=>'region','object_id'=>8])!=='' && L\empty_archive_note(['taxonomy'=>'region','object_id'=>8,'paged'=>2])==='','empty term distinguish pagination');
echo "Archive workflow and reporting: $n passed\n";
