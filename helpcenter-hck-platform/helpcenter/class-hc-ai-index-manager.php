<?php
/** Scalable AI index source registry, job history and safe admin controls. */
if (!defined('ABSPATH')) exit;
class HC_AI_Index_Manager {
 const DB_VERSION='1.0.0'; const ACTIVE_JOB='hc_ai_index_active_job_id';
 public static function register(){
  add_action('init',array(__CLASS__,'install'),35);
  add_action('hc_ai_index_manifest_updated',array(__CLASS__,'manifest_updated'),10,2);
  add_action('hc_ai_index_batch_updated',array(__CLASS__,'sync_active_job'));
  foreach(array('list'=>'ajax_list_sources','jobs'=>'ajax_jobs','control'=>'ajax_control','retry'=>'ajax_retry_batch','integrity'=>'ajax_integrity','preview'=>'ajax_preview') as $suffix=>$method)add_action('wp_ajax_hc_ai_index_manager_'.$suffix,array(__CLASS__,$method));
 }
 private static function table($name){global $wpdb;return $wpdb->prefix.'hc_ai_index_'.$name;}
 public static function install(){
  global $wpdb;if(version_compare((string)get_option('hc_ai_index_manager_db_version','0'),self::DB_VERSION,'>='))return;
  require_once ABSPATH.'wp-admin/includes/upgrade.php';$c=$wpdb->get_charset_collate();$s=self::table('sources');$j=self::table('jobs');$i=self::table('job_items');
  dbDelta("CREATE TABLE {$s} (
   id bigint(20) unsigned NOT NULL AUTO_INCREMENT,source_type varchar(32) NOT NULL DEFAULT 'helpcenter_article',
   source_id varchar(191) NOT NULL,title varchar(255) NOT NULL DEFAULT '',category_id bigint(20) unsigned NOT NULL DEFAULT 0,
   status varchar(24) NOT NULL DEFAULT 'not_indexed',chunks int(10) unsigned NOT NULL DEFAULT 0,
   stale_chunks int(10) unsigned NOT NULL DEFAULT 0,content_hash char(64) NOT NULL DEFAULT '',
   source_updated_at datetime DEFAULT NULL,indexed_at datetime DEFAULT NULL,error text DEFAULT NULL,
   vector_ids longtext DEFAULT NULL,quality_score smallint(5) unsigned NOT NULL DEFAULT 0,checked_at datetime DEFAULT NULL,
   PRIMARY KEY  (id),UNIQUE KEY source_lookup (source_type,source_id),KEY status (status),KEY category_id (category_id),KEY source_updated_at (source_updated_at)
  ) {$c};");
  dbDelta("CREATE TABLE {$j} (
   id bigint(20) unsigned NOT NULL AUTO_INCREMENT,job_type varchar(32) NOT NULL DEFAULT 'full_reindex',
   status varchar(24) NOT NULL DEFAULT 'queued',total int(10) unsigned NOT NULL DEFAULT 0,
   processed int(10) unsigned NOT NULL DEFAULT 0,succeeded int(10) unsigned NOT NULL DEFAULT 0,
   failed int(10) unsigned NOT NULL DEFAULT 0,cursor bigint(20) unsigned NOT NULL DEFAULT 0,
   last_error text DEFAULT NULL,started_at datetime NOT NULL,updated_at datetime NOT NULL,completed_at datetime DEFAULT NULL,
   PRIMARY KEY  (id),KEY status (status),KEY started_at (started_at)
  ) {$c};");
  dbDelta("CREATE TABLE {$i} (
   id bigint(20) unsigned NOT NULL AUTO_INCREMENT,job_id bigint(20) unsigned NOT NULL,
   source_type varchar(32) NOT NULL DEFAULT 'helpcenter_article',source_id varchar(191) NOT NULL,
   status varchar(24) NOT NULL DEFAULT 'queued',attempts smallint(5) unsigned NOT NULL DEFAULT 0,
   error text DEFAULT NULL,updated_at datetime NOT NULL,PRIMARY KEY  (id),
   UNIQUE KEY job_source (job_id,source_type,source_id),KEY job_status (job_id,status)
  ) {$c};");
  foreach(array($s,$j,$i) as $table){$found=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)));if($found!==$table){error_log('HC AI Index Manager: could not create '.$table.'. '.$wpdb->last_error);return;}}
  update_option('hc_ai_index_manager_db_version',self::DB_VERSION,false);
  $legacy=get_option('hc_ai_article_index_manifest',array());if(is_array($legacy))foreach($legacy as $id=>$entry)if(is_array($entry))self::store_entry(absint($entry['article_id']??$id),$entry);
  update_option('hc_ai_index_manager_manifest_backfilled',current_time('mysql'),false);
 }
 private static function datetime($v){$v=trim((string)$v);return preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/',$v)?$v:null;}
 private static function store_entry($id,$entry){
  global $wpdb;$id=absint($id);if(!$id||!is_array($entry))return;$vectors=is_array($entry['vector_ids']??null)?$entry['vector_ids']:array();
  $wpdb->replace(self::table('sources'),array('source_type'=>'helpcenter_article','source_id'=>(string)$id,
   'title'=>sanitize_text_field((string)($entry['title']??'')),'status'=>sanitize_key((string)($entry['status']??'not_indexed')),
   'chunks'=>absint($entry['chunks']??0),'stale_chunks'=>absint($entry['stale_chunks']??0),
   'content_hash'=>sanitize_text_field((string)($entry['content_hash']??'')),
   'source_updated_at'=>self::datetime($entry['updated_at']??''),'indexed_at'=>self::datetime($entry['indexed_at']??''),
   'error'=>sanitize_textarea_field((string)($entry['error']??'')),
   'vector_ids'=>wp_json_encode(array_values(array_filter(array_map('sanitize_text_field',$vectors)))),
   'quality_score'=>min(100,absint($entry['quality_score']??0)),'checked_at'=>current_time('mysql')));
 }
 public static function manifest_updated($a,$entry){
  global $wpdb;if(!is_object($a)||!is_array($entry))return;$id=absint($a->id??0);if(!$id)return;
  $vectors=is_array($entry['vector_ids']??null)?$entry['vector_ids']:array();$status=sanitize_key((string)($entry['status']??'not_indexed'));
  $wpdb->replace(self::table('sources'),array('source_type'=>'helpcenter_article','source_id'=>(string)$id,
   'title'=>sanitize_text_field((string)($a->title??'')),'category_id'=>absint($a->category_id??0),'status'=>$status,
   'chunks'=>absint($entry['chunks']??0),'stale_chunks'=>absint($entry['stale_chunks']??0),
   'content_hash'=>sanitize_text_field((string)($entry['content_hash']??'')),
   'source_updated_at'=>self::datetime($a->updated_at??''),'indexed_at'=>self::datetime($entry['indexed_at']??''),
   'error'=>sanitize_textarea_field((string)($entry['error']??'')),
   'vector_ids'=>wp_json_encode(array_values(array_filter(array_map('sanitize_text_field',$vectors)))),
   'quality_score'=>min(100,absint($entry['quality_score']??0)),'checked_at'=>current_time('mysql')));
  $job=absint(get_option(self::ACTIVE_JOB,0));if($job)$wpdb->replace(self::table('job_items'),array(
   'job_id'=>$job,'source_type'=>'helpcenter_article','source_id'=>(string)$id,
   'status'=>in_array($status,array('indexed','failed','retry_wait','not_indexed'),true)?$status:'failed',
   'attempts'=>1,'error'=>sanitize_textarea_field((string)($entry['error']??'')),'updated_at'=>current_time('mysql')));
 }
 public static function begin_job($type,$total){
  global $wpdb;$old=absint(get_option(self::ACTIVE_JOB,0));if($old)$wpdb->update(self::table('jobs'),array('status'=>'superseded','updated_at'=>current_time('mysql'),'completed_at'=>current_time('mysql')),array('id'=>$old,'status'=>'running'));
  $now=current_time('mysql');$wpdb->insert(self::table('jobs'),array('job_type'=>sanitize_key($type),'status'=>'running','total'=>max(0,absint($total)),'started_at'=>$now,'updated_at'=>$now));
  $id=(int)$wpdb->insert_id;if($id)update_option(self::ACTIVE_JOB,$id,false);return $id;
 }
 public static function sync_active_job(){
  global $wpdb;$id=absint(get_option(self::ACTIVE_JOB,0));if(!$id)return;
  $job=$wpdb->get_row($wpdb->prepare('SELECT id,job_type,status FROM '.self::table('jobs').' WHERE id=%d',$id),ARRAY_A);if(!$job){delete_option(self::ACTIVE_JOB);return;}
  $counts=$wpdb->get_row($wpdb->prepare('SELECT COUNT(*) processed,SUM(status=%s) succeeded,SUM(status IN (%s,%s)) failed FROM '.self::table('job_items').' WHERE job_id=%d','indexed','failed','retry_wait',$id),ARRAY_A);
  $status=($job['job_type']==='full_reindex')?sanitize_key((string)get_option('hc_ai_index_status','running')):sanitize_key((string)$job['status']);if(!in_array($status,array('running','paused','error','complete','cancelled'),true))$status='running';
  $terminal=in_array($status,array('complete','cancelled'),true);$now=current_time('mysql');
  $wpdb->update(self::table('jobs'),array('status'=>$status,'processed'=>absint($counts['processed']??0),'succeeded'=>absint($counts['succeeded']??0),'failed'=>absint($counts['failed']??0),
   'cursor'=>absint(get_option('hc_ai_index_cursor',0)),'last_error'=>sanitize_textarea_field((string)get_option('hc_ai_index_last_error','')),
   'updated_at'=>$now,'completed_at'=>$terminal?$now:null),array('id'=>$id));
  if($terminal)delete_option(self::ACTIVE_JOB);
 }
 private static function admin_check(){if(!current_user_can('manage_options')||!wp_verify_nonce($_POST['nonce']??'','hc_nonce'))wp_send_json_error(array('message'=>'Unauthorized'),403);}
 private static function live_sql($alias='a'){return class_exists('HC_Lifecycle')?HC_Lifecycle::sql_article_live($alias):"{$alias}.status='published' AND {$alias}.deleted_at IS NULL";}
 private static function conditions($query,$status,$category,$after=0){
  global $wpdb;$w=array(self::live_sql('a'));$p=array();
  if($query!==''){$like='%'.$wpdb->esc_like($query).'%';$w[]='(a.title LIKE %s OR a.slug LIKE %s OR CAST(a.id AS CHAR) LIKE %s)';array_push($p,$like,$like,$like);}
  $s='';switch($status){
   case 'indexed':$s="s.status='indexed' AND s.source_updated_at IS NOT NULL AND s.source_updated_at>=a.updated_at";break;
   case 'outdated':$s="s.status='indexed' AND (s.source_updated_at IS NULL OR s.source_updated_at<a.updated_at)";break;
   case 'failed':$s="s.status IN ('failed','retry_wait')";break;case 'retry_wait':$s="s.status='retry_wait'";break;
   case 'not_indexed':$s="(s.id IS NULL OR s.status='not_indexed')";break;
   case 'needs_attention':$s="(s.status IN ('failed','retry_wait') OR (s.status='indexed' AND (s.source_updated_at IS NULL OR s.source_updated_at<a.updated_at)))";break;
  }if($s!=='')$w[]=$s;if($category){$w[]='a.category_id=%d';$p[]=$category;}if($after){$w[]='a.id>%d';$p[]=$after;}
  return array(implode(' AND ',$w),$p);
 }
 public static function ajax_list_sources(){
  self::admin_check();global $wpdb;$page=max(1,absint($_POST['page']??1));$per=max(10,min(100,absint($_POST['per_page']??25)));
  $query=sanitize_text_field(wp_unslash($_POST['query']??''));$status=sanitize_key($_POST['status']??'all');
  if(!in_array($status,array('all','indexed','outdated','failed','retry_wait','not_indexed','needs_attention'),true))$status='all';$category=absint($_POST['category_id']??0);
  list($where,$params)=self::conditions($query,$status,$category);$join=' LEFT JOIN '.self::table('sources')." s ON s.source_type='helpcenter_article' AND s.source_id=CAST(a.id AS CHAR)";
  $from=' FROM '.$wpdb->prefix.'hc_articles a'.$join;$count='SELECT COUNT(*)'.$from.' WHERE '.$where;
  $total=(int)($params?$wpdb->get_var($wpdb->prepare($count,$params)):$wpdb->get_var($count));
  $sql="SELECT a.id,a.title,a.slug,a.category_id,a.updated_at,c.name category_name,COALESCE(s.status,'not_indexed') stored_status,s.chunks,s.stale_chunks,s.error,s.indexed_at,
   CASE WHEN s.id IS NULL OR s.status='not_indexed' THEN 'not_indexed' WHEN s.status IN ('failed','retry_wait') THEN s.status
   WHEN s.status='indexed' AND (s.source_updated_at IS NULL OR s.source_updated_at<a.updated_at) THEN 'outdated' ELSE s.status END index_status,
   CASE WHEN s.chunks>0 OR s.status='indexed' THEN 1 ELSE 0 END can_unindex
   {$from} LEFT JOIN {$wpdb->prefix}hc_categories c ON c.id=a.category_id WHERE {$where}
   ORDER BY a.updated_at DESC,a.id DESC LIMIT %d OFFSET %d";
  $params2=$params;$params2[]=$per;$params2[]=($page-1)*$per;$rows=$wpdb->get_results($wpdb->prepare($sql,$params2),ARRAY_A);
  $cats=$wpdb->get_results("SELECT id,name FROM {$wpdb->prefix}hc_categories WHERE status='published' AND deleted_at IS NULL ORDER BY name ASC LIMIT 300",ARRAY_A);
  $summary=$wpdb->get_row("SELECT COUNT(*) total,SUM(s.status='indexed' AND s.source_updated_at IS NOT NULL AND s.source_updated_at>=a.updated_at) indexed,
   SUM(s.status='indexed' AND (s.source_updated_at IS NULL OR s.source_updated_at<a.updated_at)) outdated,SUM(s.status IN ('failed','retry_wait')) failed,SUM(s.id IS NULL OR s.status='not_indexed') not_indexed
   FROM {$wpdb->prefix}hc_articles a {$join} WHERE ".self::live_sql('a'),ARRAY_A);
  wp_send_json_success(array('items'=>$rows?:array(),'total'=>$total,'page'=>$page,'per_page'=>$per,'pages'=>max(1,(int)ceil($total/$per)),
   'categories'=>$cats?:array(),'summary'=>array_map('absint',(array)$summary)));
 }
 public static function ajax_jobs(){
  self::admin_check();global $wpdb;if(get_option(self::ACTIVE_JOB))self::sync_active_job();
  $jobs=$wpdb->get_results('SELECT id,job_type,status,total,processed,succeeded,failed,cursor,last_error,started_at,updated_at,completed_at FROM '.self::table('jobs').' ORDER BY id DESC LIMIT 25',ARRAY_A);
  $failed=array();if($jobs)$failed=$wpdb->get_results($wpdb->prepare('SELECT source_id,status,error,updated_at FROM '.self::table('job_items').' WHERE job_id=%d AND status IN (%s,%s) ORDER BY updated_at DESC LIMIT 20',absint($jobs[0]['id']),'failed','retry_wait'),ARRAY_A);
  wp_send_json_success(array('jobs'=>$jobs?:array(),'latest_failed'=>$failed?:array(),'active_job_id'=>absint(get_option(self::ACTIVE_JOB,0))));
 }
 public static function ajax_control(){
  self::admin_check();$op=sanitize_key($_POST['operation']??'');$hook=class_exists('HC_AI')?HC_AI::CRON:'hc_ai_index_batch';
  if($op==='pause'){if(get_option('hc_ai_index_status')!=='running')wp_send_json_error(array('message'=>'There is no running full-index job to pause.'));
   update_option('hc_ai_index_paused',1,false);update_option('hc_ai_index_status','paused',false);wp_clear_scheduled_hook($hook);
  }elseif($op==='resume'){if(!class_exists('HC_AI')||!HC_AI::enabled())wp_send_json_error(array('message'=>'Enable AI search and verify Pinecone settings before resuming.'));
   if(!in_array((string)get_option('hc_ai_index_status'),array('paused','error'),true))wp_send_json_error(array('message'=>'Only a paused or interrupted full-index job can be resumed.'));
   update_option('hc_ai_index_paused',0,false);update_option('hc_ai_index_cancelled',0,false);update_option('hc_ai_index_status','running',false);update_option('hc_ai_index_last_error','',false);if(!wp_next_scheduled($hook))wp_schedule_single_event(time()+5,$hook);
  }elseif($op==='cancel'){if(!in_array((string)get_option('hc_ai_index_status'),array('running','paused','error'),true))wp_send_json_error(array('message'=>'There is no active full-index job to cancel.'));
   update_option('hc_ai_index_paused',0,false);update_option('hc_ai_index_cancelled',1,false);update_option('hc_ai_index_status','cancelled',false);wp_clear_scheduled_hook($hook);
  }else wp_send_json_error(array('message'=>'Unsupported index operation.'),400);
  do_action('hc_ai_index_batch_updated');$messages=array('pause'=>'Indexing paused. Last successful cursor preserved.','resume'=>'Indexing resumed from the last successful article.','cancel'=>'Full indexing cancelled; existing vectors were retained.');
  wp_send_json_success(array('message'=>$messages[$op]));
 }
 public static function ajax_retry_batch(){
  self::admin_check();global $wpdb;if(!class_exists('HC_AI')||!HC_AI::enabled())wp_send_json_error(array('message'=>'Enable AI search and verify Pinecone and embedding settings first.'));
  $mode=sanitize_key($_POST['mode']??'failed');if(!in_array($mode,array('failed','outdated','not_indexed','needs_attention','all','category'),true))$mode='failed';
  $cat=absint($_POST['category_id']??0);if($mode==='category'&&!$cat)wp_send_json_error(array('message'=>'Choose a category first.'));if($mode==='category')$mode='all';
  $job=absint($_POST['job_id']??0);$after=absint($_POST['after_id']??0);$batch=max(1,min(10,absint($_POST['batch_size']??5)));
  if(!$job){$active=absint(get_option(self::ACTIVE_JOB,0));if($active){$running=$wpdb->get_row($wpdb->prepare('SELECT job_type,status FROM '.self::table('jobs').' WHERE id=%d',$active),ARRAY_A);if($running&&$running['job_type']==='full_reindex'&&in_array($running['status'],array('running','paused','error'),true))wp_send_json_error(array('message'=>'A full re-index job is '.$running['status'].'. Pause or cancel it before starting a separate targeted retry so the two jobs cannot corrupt each other’s progress.'));}}
  if($job){$exists=$wpdb->get_var($wpdb->prepare('SELECT id FROM '.self::table('jobs').' WHERE id=%d AND status IN (%s,%s)',$job,'running','queued'));if(!$exists)wp_send_json_error(array('message'=>'This job is no longer active.'));update_option(self::ACTIVE_JOB,$job,false);}
  else{list($cw,$ca)=self::conditions('',$mode,$cat);$cs='SELECT COUNT(*) FROM '.$wpdb->prefix.'hc_articles a LEFT JOIN '.self::table('sources')." s ON s.source_type='helpcenter_article' AND s.source_id=CAST(a.id AS CHAR) WHERE {$cw}";
   $total=(int)($ca?$wpdb->get_var($wpdb->prepare($cs,$ca)):$wpdb->get_var($cs));$job=self::begin_job('targeted_reindex',$total);if(!$job)wp_send_json_error(array('message'=>'Could not create a retry job.'));}
  list($where,$args)=self::conditions('',$mode,$cat,$after);$sql='SELECT a.id FROM '.$wpdb->prefix.'hc_articles a LEFT JOIN '.self::table('sources')." s ON s.source_type='helpcenter_article' AND s.source_id=CAST(a.id AS CHAR) WHERE {$where} ORDER BY a.id ASC LIMIT %d";$args[]=$batch;$ids=$wpdb->get_col($wpdb->prepare($sql,$args));
  $done=0;$ok=0;$fail=0;$last=$after;$error='';foreach((array)$ids as $id){$id=absint($id);$r=HC_AI::index_article_for_manager($id);$done++;$last=$id;if(is_wp_error($r)){$fail++;$error='Article #'.$id.': '.$r->get_error_message();if($r->get_error_code()==='hc_ai_rate_limited')break;}else $ok++;}
  list($rw,$ra)=self::conditions('',$mode,$cat,$last);$rs='SELECT COUNT(*) FROM '.$wpdb->prefix.'hc_articles a LEFT JOIN '.self::table('sources')." s ON s.source_type='helpcenter_article' AND s.source_id=CAST(a.id AS CHAR) WHERE {$rw}";
  $remaining=(int)($ra?$wpdb->get_var($wpdb->prepare($rs,$ra)):$wpdb->get_var($rs));$counts=$wpdb->get_row($wpdb->prepare('SELECT COUNT(*) processed,SUM(status=%s) succeeded,SUM(status IN (%s,%s)) failed FROM '.self::table('job_items').' WHERE job_id=%d','indexed','failed','retry_wait',$job),ARRAY_A);
  $status=$error?'error':($remaining?'running':'complete');$now=current_time('mysql');$wpdb->update(self::table('jobs'),array('status'=>$status,'processed'=>absint($counts['processed']??0),'succeeded'=>absint($counts['succeeded']??0),'failed'=>absint($counts['failed']??0),'cursor'=>$last,'last_error'=>$error,'updated_at'=>$now,'completed_at'=>in_array($status,array('complete','error'),true)?$now:null),array('id'=>$job));
  if(in_array($status,array('complete','error'),true))delete_option(self::ACTIVE_JOB);
  wp_send_json_success(array('job_id'=>$job,'processed'=>$done,'succeeded'=>$ok,'failed'=>$fail,'after_id'=>$last,'remaining'=>$remaining,'status'=>$status,'message'=>$error?:($remaining?'Batch complete; more articles remain.':'Re-index job completed.')));
 }
 public static function ajax_integrity(){
  self::admin_check();global $wpdb;$join=' LEFT JOIN '.self::table('sources')." s ON s.source_type='helpcenter_article' AND s.source_id=CAST(a.id AS CHAR)";
  $sql="SELECT COUNT(*) total,SUM(s.id IS NULL OR s.status='not_indexed') not_indexed,
   SUM(s.status='indexed' AND s.source_updated_at IS NOT NULL AND s.source_updated_at>=a.updated_at) current_indexed,
   SUM(s.status='indexed' AND (s.source_updated_at IS NULL OR s.source_updated_at<a.updated_at)) outdated,
   SUM(s.status='failed') failed,SUM(s.status='retry_wait') retry_wait,SUM(COALESCE(s.stale_chunks,0)) stale_chunks
   FROM {$wpdb->prefix}hc_articles a {$join} WHERE ".self::live_sql('a');
  $summary=$wpdb->get_row($sql,ARRAY_A);$orphan=(int)$wpdb->get_var('SELECT COUNT(*) FROM '.self::table('sources')." s LEFT JOIN {$wpdb->prefix}hc_articles a ON a.id=CAST(s.source_id AS UNSIGNED) WHERE s.source_type='helpcenter_article' AND a.id IS NULL");
  wp_send_json_success(array('summary'=>array_map('absint',(array)$summary),'orphaned_registry_rows'=>$orphan,'message'=>'Local source integrity checked. Use Refresh Pinecone stats for live vector totals.'));
 }
 public static function ajax_preview(){
  self::admin_check();$id=absint($_POST['article_id']??0);if(!$id||!class_exists('HC_AI')||!method_exists('HC_AI','preview_article_chunks_for_manager'))wp_send_json_error(array('message'=>'Chunk preview unavailable.'));
  $chunks=HC_AI::preview_article_chunks_for_manager($id);if(is_wp_error($chunks))wp_send_json_error(array('message'=>$chunks->get_error_message()));
  wp_send_json_success(array('article_id'=>$id,'chunks'=>$chunks,'count'=>count($chunks)));
 }
}
