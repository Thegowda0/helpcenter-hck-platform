<?php
/** Scalable AI index source registry, job history and safe admin controls. */
if (!defined('ABSPATH')) exit;
class HC_AI_Index_Manager {
 const DB_VERSION='1.1.0'; const ACTIVE_JOB='hc_ai_index_active_job_id';
 public static function register(){
  add_action('init',array(__CLASS__,'install'),35);
  add_action('hc_ai_index_manifest_updated',array(__CLASS__,'manifest_updated'),10,2);
  add_action('hc_ai_index_batch_updated',array(__CLASS__,'sync_active_job'));
  add_action('hc_ai_vector_audit_batch',array(__CLASS__,'vector_audit_batch'));

  add_filter('cron_schedules',array(__CLASS__,'cron_schedules'));
  add_action('hc_ai_scheduled_reindex',array(__CLASS__,'scheduled_reindex'));
  foreach(array('list'=>'ajax_list_sources','jobs'=>'ajax_jobs','control'=>'ajax_control','retry'=>'ajax_retry_batch','integrity'=>'ajax_integrity','preview'=>'ajax_preview','schedule'=>'ajax_schedule','analytics'=>'ajax_analytics','vector_audit_start'=>'ajax_vector_audit_start','vector_audit_status'=>'ajax_vector_audit_status') as $suffix=>$method)add_action('wp_ajax_hc_ai_index_manager_'.$suffix,array(__CLASS__,$method));
 }
 public static function cron_schedules($schedules){
  if(!isset($schedules['monthly']))$schedules['monthly']=array('interval'=>30*DAY_IN_SECONDS,'display'=>__('Once Monthly','helpcenter-hck-platform'));
  return $schedules;
 }
 public static function scheduled_reindex(){
  $frequency=sanitize_key((string)get_option('hc_ai_index_schedule_frequency','off'));
  if(!in_array($frequency,array('daily','weekly','monthly'),true))return;
  if(!class_exists('HC_AI')||!HC_AI::enabled()){
   update_option('hc_ai_index_schedule_last_result','Skipped: AI search or provider configuration is disabled.',false);return;
  }
  global $wpdb;$active=absint(get_option(self::ACTIVE_JOB,0));
  if($active){
   $job=$wpdb->get_row($wpdb->prepare('SELECT job_type,status FROM '.self::table('jobs').' WHERE id=%d',$active),ARRAY_A);
   if($job&&in_array($job['status'],array('running','paused','error'),true)){
    update_option('hc_ai_index_schedule_last_result','Skipped: an existing '.$job['job_type'].' job is '.$job['status'].'.',false);return;
   }
  }
  if(in_array((string)get_option('hc_ai_index_status',''),array('running','paused','error'),true)){
   update_option('hc_ai_index_schedule_last_result','Skipped: a full index job is already active or needs resuming.',false);return;
  }
  $result=HC_AI::start_index_scheduled();
  if(is_wp_error($result))update_option('hc_ai_index_schedule_last_result','Failed: '.$result->get_error_message(),false);
  else update_option('hc_ai_index_schedule_last_result','Started at '.current_time('mysql').'; scheduled full re-index is running.',false);
 }
 public static function ajax_schedule(){
  self::admin_check();$frequency=sanitize_key($_POST['frequency']??'off');
  if(!in_array($frequency,array('off','daily','weekly','monthly'),true))wp_send_json_error(array('message'=>'Choose off, daily, weekly or monthly.'));
  if($frequency!=='off'&&(!class_exists('HC_AI')||!HC_AI::enabled()))wp_send_json_error(array('message'=>'Save valid AI, embedding and Pinecone settings before enabling a schedule.'));
  wp_clear_scheduled_hook('hc_ai_scheduled_reindex');
  update_option('hc_ai_index_schedule_frequency',$frequency,false);
  if($frequency==='off'){
   wp_send_json_success(array('frequency'=>'off','next_run'=>0,'message'=>'Scheduled re-indexing is disabled.'));
  }
  if(!wp_schedule_event(time()+60,$frequency,'hc_ai_scheduled_reindex')){
   update_option('hc_ai_index_schedule_frequency','off',false);
   wp_send_json_error(array('message'=>'WordPress could not register this schedule. Check WP-Cron configuration.'));
  }
  wp_send_json_success(array('frequency'=>$frequency,'next_run'=>wp_next_scheduled('hc_ai_scheduled_reindex'),'message'=>'Scheduled re-indexing enabled: '.$frequency.'. The job skips safely if another indexing job is already active.'));
 }
 public static function ajax_analytics(){
  self::admin_check();global $wpdb;
  if(isset($_POST['rate_per_million'])){
   $raw=wp_unslash($_POST['rate_per_million']);
   if($raw===''||!is_numeric($raw)||(float)$raw<0||(float)$raw>10000)wp_send_json_error(array('message'=>'Enter a valid non-negative USD cost per 1 million embedding tokens.'));
   update_option('hc_ai_embedding_cost_per_million',(float)$raw,false);
  }
  $live=self::live_sql('a');
  $content=$wpdb->get_row("SELECT COUNT(*) AS total,COALESCE(SUM(CHAR_LENGTH(COALESCE(a.title,''))+CHAR_LENGTH(COALESCE(a.slug,''))+CHAR_LENGTH(COALESCE(a.excerpt,''))+CHAR_LENGTH(COALESCE(a.content,''))),0) AS characters FROM {$wpdb->prefix}hc_articles a WHERE {$live}",ARRAY_A);
  $characters=absint($content['characters']??0);$tokens=(int)ceil($characters/4);$rate=(float)get_option('hc_ai_embedding_cost_per_million',0);
  $jobs=$wpdb->get_results('SELECT id,job_type,status,total,processed,started_at,updated_at,completed_at FROM '.self::table('jobs').' ORDER BY id DESC LIMIT 20',ARRAY_A);
  $now=time();$last_rate=0.0;$average_rate=0.0;$rates=array();$active_eta=null;$active_elapsed=0;
  foreach((array)$jobs as &$job){
   $started=strtotime((string)$job['started_at']);$finished=strtotime((string)($job['completed_at']?:$job['updated_at']));$active=in_array($job['status'],array('running','paused','queued'),true);
   $elapsed=max(0,($active?$now:$finished)-($started?:$now));$processed=absint($job['processed']);$ratePerMinute=$elapsed>0?round($processed*60/$elapsed,2):0.0;
   $job['duration_seconds']=$elapsed;$job['articles_per_minute']=$ratePerMinute;
   $remaining=max(0,absint($job['total'])-$processed);$job['eta_seconds']=$active&&$ratePerMinute>0?(int)ceil($remaining*60/$ratePerMinute):null;
   if($active&&$active_eta===null){$active_eta=$job['eta_seconds'];$active_elapsed=$elapsed;}
   if($ratePerMinute>0)$rates[]=$ratePerMinute;
  }
  unset($job);
  if($rates){$last_rate=$rates[0];$average_rate=round(array_sum($rates)/count($rates),2);}
  $cost=$rate>0?round(($tokens/1000000)*$rate,6):null;
  wp_send_json_success(array(
   'published_articles'=>absint($content['total']??0),'estimated_characters'=>$characters,'estimated_tokens'=>$tokens,
   'cost_per_million_usd'=>$rate,'estimated_embedding_cost_usd'=>$cost,'last_job_articles_per_minute'=>$last_rate,
   'average_job_articles_per_minute'=>$average_rate,'active_job_eta_seconds'=>$active_eta,'active_job_elapsed_seconds'=>$active_elapsed,
   'jobs'=>$jobs?:array(),'schedule_frequency'=>sanitize_key((string)get_option('hc_ai_index_schedule_frequency','off')),
   'schedule_next_run'=>wp_next_scheduled('hc_ai_scheduled_reindex')?:0,
   'schedule_last_result'=>(string)get_option('hc_ai_index_schedule_last_result','')
  ));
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
   vector_ids longtext DEFAULT NULL,chunker_version varchar(32) NOT NULL DEFAULT '',
   expected_vector_count int(10) unsigned NOT NULL DEFAULT 0,actual_vector_count int(10) unsigned NOT NULL DEFAULT 0,
   missing_vector_count int(10) unsigned NOT NULL DEFAULT 0,unexpected_vector_count int(10) unsigned NOT NULL DEFAULT 0,
   metadata_mismatch_count int(10) unsigned NOT NULL DEFAULT 0,vector_health_status varchar(24) NOT NULL DEFAULT 'unknown',
   vector_audit_at datetime DEFAULT NULL,vector_health_error text DEFAULT NULL,
   quality_score smallint(5) unsigned NOT NULL DEFAULT 0,checked_at datetime DEFAULT NULL,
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
   'chunker_version'=>sanitize_key((string)($entry['chunker_version']??'')),
   'expected_vector_count'=>count($vectors)?count($vectors):absint($entry['chunks']??0),
   'actual_vector_count'=>0,'missing_vector_count'=>0,'unexpected_vector_count'=>0,'metadata_mismatch_count'=>0,
   'vector_health_status'=>'unknown','vector_audit_at'=>null,'vector_health_error'=>'',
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
   'chunker_version'=>sanitize_key((string)($entry['chunker_version']??'')),
   'expected_vector_count'=>count($vectors)?count($vectors):absint($entry['chunks']??0),
   'actual_vector_count'=>0,'missing_vector_count'=>0,'unexpected_vector_count'=>0,'metadata_mismatch_count'=>0,
   'vector_health_status'=>'unknown','vector_audit_at'=>null,'vector_health_error'=>'',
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
  $is_full=in_array((string)$job['job_type'],array('full_reindex','scheduled_full_reindex'),true);$status=$is_full?sanitize_key((string)get_option('hc_ai_index_status','running')):sanitize_key((string)$job['status']);if(!in_array($status,array('running','paused','error','complete','cancelled'),true))$status='running';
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
  $sql="SELECT a.id,a.title,a.slug,a.category_id,a.updated_at,c.name category_name,COALESCE(s.status,'not_indexed') stored_status,s.chunks,s.stale_chunks,s.error,s.indexed_at,s.vector_health_status,s.expected_vector_count,s.actual_vector_count,s.missing_vector_count,s.unexpected_vector_count,s.metadata_mismatch_count,s.vector_audit_at,s.vector_health_error,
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
  $now=time();foreach((array)$jobs as &$job){$started=strtotime((string)$job['started_at']);$end=in_array($job['status'],array('running','paused','queued'),true)?$now:(strtotime((string)($job['completed_at']?:$job['updated_at']))?:$now);$elapsed=max(0,$end-($started?:$now));$processed=absint($job['processed']);$rate=$elapsed>0?round($processed*60/$elapsed,2):0;$job['duration_seconds']=$elapsed;$job['articles_per_minute']=$rate;$job['eta_seconds']=(in_array($job['status'],array('running','paused','queued'),true)&&$rate>0)?(int)ceil(max(0,absint($job['total'])-$processed)*60/$rate):null;}unset($job);
  wp_send_json_success(array('jobs'=>$jobs?:array(),'latest_failed'=>$failed?:array(),'active_job_id'=>absint(get_option(self::ACTIVE_JOB,0)),'schedule_frequency'=>sanitize_key((string)get_option('hc_ai_index_schedule_frequency','off')),'schedule_next_run'=>wp_next_scheduled('hc_ai_scheduled_reindex')?:0,'schedule_last_result'=>(string)get_option('hc_ai_index_schedule_last_result','')));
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
  self::admin_check();global $wpdb;
  $audit_id=absint(get_option('hc_ai_index_vector_audit_active_job_id',0));if($audit_id){$audit=$wpdb->get_row($wpdb->prepare('SELECT status FROM '.self::table('jobs').' WHERE id=%d AND job_type=%s',$audit_id,'vector_audit'),ARRAY_A);if($audit&&$audit['status']==='running')wp_send_json_error(array('message'=>'A read-only Pinecone vector audit is running. Wait for it to finish before starting a re-index.'),409);delete_option('hc_ai_index_vector_audit_active_job_id');}if(!class_exists('HC_AI')||!HC_AI::enabled())wp_send_json_error(array('message'=>'Enable AI search and verify Pinecone and embedding settings first.'));
  $mode=sanitize_key($_POST['mode']??'failed');if(!in_array($mode,array('failed','retry_wait','outdated','not_indexed','needs_attention','all','category'),true))$mode='failed';
  $cat=absint($_POST['category_id']??0);if($mode==='category'&&!$cat)wp_send_json_error(array('message'=>'Choose a category first.'));if($mode==='category')$mode='all';
  $job=absint($_POST['job_id']??0);$after=absint($_POST['after_id']??0);$batch=max(1,min(10,absint($_POST['batch_size']??5)));
  if(!$job){$active=absint(get_option(self::ACTIVE_JOB,0));if($active){$running=$wpdb->get_row($wpdb->prepare('SELECT job_type,status FROM '.self::table('jobs').' WHERE id=%d',$active),ARRAY_A);if($running&&in_array($running['status'],array('running','paused','error','queued'),true))wp_send_json_error(array('message'=>'An index job ('.$running['job_type'].') is '.$running['status'].'. Finish, resume or cancel it before starting another indexing operation.'));}}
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
  $vector_summary=$wpdb->get_row("SELECT
   SUM(vector_health_status='verified') verified,SUM(vector_health_status='missing') missing,
   SUM(vector_health_status='mismatch') mismatch,SUM(vector_health_status='unverifiable') unverifiable,
   SUM(vector_health_status='recent') recent,SUM(vector_health_status='unknown') unaudited
   FROM ".self::table('sources')." WHERE source_type='helpcenter_article' AND status='indexed'",ARRAY_A);
  wp_send_json_success(array('summary'=>array_map('absint',(array)$summary),'vector_health'=>array_map('absint',(array)$vector_summary),'orphaned_registry_rows'=>$orphan,'message'=>'Local source state and last recorded Pinecone audit results checked. Run a fresh vector audit to verify live documents.'));
 }
 /** Start a read-only comparison between source manifests and live Pinecone documents. */
 public static function ajax_vector_audit_start(){
  self::admin_check();global $wpdb;
  if(!class_exists('HC_AI')||!HC_AI::enabled())wp_send_json_error(array('message'=>'Enable AI search and verify Pinecone settings before auditing vectors.'));
  $index_job=absint(get_option(self::ACTIVE_JOB,0));
  if($index_job){
   $active=$wpdb->get_row($wpdb->prepare('SELECT job_type,status FROM '.self::table('jobs').' WHERE id=%d',$index_job),ARRAY_A);
   if($active&&in_array($active['status'],array('running','paused','error','queued'),true))wp_send_json_error(array('message'=>'An indexing job ('.$active['job_type'].') is '.$active['status'].'. Finish or resume it before auditing the Pinecone namespace.'));
  }
  $audit_job=absint(get_option('hc_ai_index_vector_audit_active_job_id',0));
  if($audit_job){
   $active=$wpdb->get_row($wpdb->prepare('SELECT status FROM '.self::table('jobs').' WHERE id=%d',$audit_job),ARRAY_A);
   if($active&&$active['status']==='running')wp_send_json_error(array('message'=>'A Pinecone vector audit is already running.'));
   delete_option('hc_ai_index_vector_audit_active_job_id');
  }
  $total=(int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM '.self::table('sources')." WHERE source_type=%s AND status=%s",'helpcenter_article','indexed'));
  $now=current_time('mysql');
  $wpdb->insert(self::table('jobs'),array('job_type'=>'vector_audit','status'=>$total?'running':'complete','total'=>$total,'processed'=>0,'succeeded'=>0,'failed'=>0,'cursor'=>0,'last_error'=>'','started_at'=>$now,'updated_at'=>$now,'completed_at'=>$total?null:$now));
  $job_id=(int)$wpdb->insert_id;
  if(!$job_id)wp_send_json_error(array('message'=>'Could not create the Pinecone vector-audit job.'));
  update_option('hc_ai_index_vector_audit_last_job_id',$job_id,false);
  if(!$total)wp_send_json_success(array('job'=>array('id'=>$job_id,'status'=>'complete','total'=>0,'processed'=>0,'succeeded'=>0,'failed'=>0,'progress_percent'=>100),'message'=>'No indexed HelpCenter article sources need verification.'));
  update_option('hc_ai_index_vector_audit_active_job_id',$job_id,false);
  $result=self::run_vector_audit_batch($job_id,5);
  if(is_wp_error($result))wp_send_json_error(array('message'=>$result->get_error_message(),'job_id'=>$job_id));
  wp_send_json_success($result);
 }

 public static function vector_audit_batch(){
  $job_id=absint(get_option('hc_ai_index_vector_audit_active_job_id',0));if(!$job_id)return;
  $result=self::run_vector_audit_batch($job_id,5);
  if(is_wp_error($result))error_log('HC AI Pinecone vector audit failed: '.$result->get_error_message());
 }

 private static function finish_vector_audit($job_id,$status,$error=''){
  global $wpdb;
  $counts=$wpdb->get_row($wpdb->prepare('SELECT COUNT(*) processed,SUM(status IN (%s,%s,%s)) succeeded,SUM(status IN (%s,%s,%s)) failed FROM '.self::table('job_items').' WHERE job_id=%d','verified','recent','unverifiable','missing','mismatch','error',$job_id),ARRAY_A);
  $now=current_time('mysql');
  $wpdb->update(self::table('jobs'),array('status'=>sanitize_key($status),'processed'=>absint($counts['processed']??0),'succeeded'=>absint($counts['succeeded']??0),'failed'=>absint($counts['failed']??0),'last_error'=>sanitize_textarea_field($error),'updated_at'=>$now,'completed_at'=>in_array($status,array('complete','error','cancelled'),true)?$now:null),array('id'=>$job_id));
  if(in_array($status,array('complete','error','cancelled'),true)){delete_option('hc_ai_index_vector_audit_active_job_id');wp_clear_scheduled_hook('hc_ai_vector_audit_batch');}
 }

 private static function run_vector_audit_batch($job_id,$batch_size=5){
  global $wpdb;
  $job=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::table('jobs').' WHERE id=%d AND job_type=%s',$job_id,'vector_audit'),ARRAY_A);
  if(!$job)return new WP_Error('hc_ai_vector_audit_job','The vector-audit job could not be found.');
  if($job['status']!=='running')return self::vector_audit_job_result($job_id,'The vector-audit job is not running.');
  if(!class_exists('HC_AI')||!HC_AI::enabled()){self::finish_vector_audit($job_id,'error','AI search or Pinecone credentials are no longer available.');return new WP_Error('hc_ai_vector_audit_disabled','AI search or Pinecone credentials are no longer available.');}
  $cursor=absint($job['cursor']);$batch_size=max(1,min(10,absint($batch_size)));
  $sources=$wpdb->get_results($wpdb->prepare('SELECT id,source_id,title,chunks,vector_ids,content_hash,chunker_version,indexed_at FROM '.self::table('sources').' WHERE source_type=%s AND status=%s AND id>%d ORDER BY id ASC LIMIT %d','helpcenter_article','indexed',$cursor,$batch_size),ARRAY_A);
  if(!$sources){self::finish_vector_audit($job_id,'complete');return self::vector_audit_job_result($job_id,'Pinecone vector audit completed.');}
  $article_ids=array_values(array_unique(array_filter(array_map(function($row){return absint($row['source_id']);},$sources))));
  $documents=array();$token='';$pages=0;
  do{
   $response=HC_AI::fetch_article_documents_for_audit($article_ids,$token);
   if(is_wp_error($response)){self::finish_vector_audit($job_id,'error',$response->get_error_message());return new WP_Error('hc_ai_vector_fetch',$response->get_error_message());}
   if(!array_key_exists('documents',$response)||!is_array($response['documents'])){
    self::finish_vector_audit($job_id,'error','Pinecone returned a successful response without a valid documents collection. No missing-vector conclusion was recorded.');
    return new WP_Error('hc_ai_vector_audit_response','Pinecone returned an unexpected document-fetch response. The audit stopped without marking documents missing.');
   }
   $page_docs=$response['documents'];foreach($page_docs as $document_id=>$document)$documents[(string)$document_id]=$document;
   $pagination=$response['pagination']??array();$token=is_array($pagination)?sanitize_text_field((string)($pagination['next']??'')):'';
   $pages++;if($token&&$pages>=10){self::finish_vector_audit($job_id,'error','Pinecone returned more than ten document-fetch pages for one small article batch. The audit stopped rather than report an incomplete comparison.');return new WP_Error('hc_ai_vector_audit_pages','The Pinecone fetch result exceeded the safe page limit.');}
  }while($token!=='');
  $by_article=array();
  foreach($documents as $document_id=>$document){if(!is_array($document))continue;$article_id=absint($document['article_id']??0);if(!$article_id)continue;if(!isset($by_article[$article_id]))$by_article[$article_id]=array();$by_article[$article_id][(string)$document_id]=$document;}
  $last_cursor=$cursor;
  foreach($sources as $source){
   $source_row_id=(int)$source['id'];$article_id=absint($source['source_id']);$last_cursor=max($last_cursor,$source_row_id);
   $expected=json_decode((string)($source['vector_ids']??''),true);if(!is_array($expected))$expected=array();$expected=array_values(array_unique(array_filter(array_map('sanitize_text_field',$expected))));
   $article_docs=$by_article[$article_id]??array();$actual_ids=array_keys($article_docs);$actual_count=count($actual_ids);
   $expected_count=count($expected)?count($expected):absint($source['chunks']);
   $missing=0;$unexpected=0;$metadata_mismatch=0;$error='';$audit_status='verified';
   $indexed_time=(string)($source['indexed_at']??'');$indexed_epoch=$indexed_time!==''?strtotime(get_gmt_from_date($indexed_time)):false;
   if($indexed_epoch&&$indexed_epoch>(time()-300)){$audit_status='recent';$error='Not yet verified: Pinecone may take a short time to expose a newly upserted or changed document.';}
   elseif(!$expected||trim((string)$source['chunker_version'])===''||trim((string)$source['content_hash'])===''){$audit_status='unverifiable';$error='The source is missing exact vector IDs, a content fingerprint or chunker-version metadata. Re-index it to enable exact document-level verification.';}
   else{
    $expected_lookup=array_fill_keys($expected,true);$actual_lookup=array_fill_keys($actual_ids,true);
    $missing_ids=array_values(array_diff($expected,$actual_ids));$missing=count($missing_ids);
    $unexpected_ids=array_values(array_diff($actual_ids,$expected));$unexpected=count($unexpected_ids);
    $dimension=absint(HC_AI::configured_vector_dimension_for_audit());$expected_hash=(string)$source['content_hash'];$expected_chunker=(string)$source['chunker_version'];
    foreach($expected as $expected_id){if(!isset($article_docs[$expected_id]))continue;$document=$article_docs[$expected_id];
     if(absint($document['article_id']??0)!==$article_id)$metadata_mismatch++;
     if($expected_hash!==''&&(!isset($document['content_hash'])||!hash_equals($expected_hash,(string)$document['content_hash'])))$metadata_mismatch++;
     if($expected_chunker!==''&&(!isset($document['chunker_version'])||$expected_chunker!==(string)$document['chunker_version']))$metadata_mismatch++;
     if($dimension>0&&(!isset($document['embedding_dimension'])||absint($document['embedding_dimension'])!==$dimension))$metadata_mismatch++;
    }
    if($missing>0)$audit_status='missing';elseif($unexpected>0||$metadata_mismatch>0)$audit_status='mismatch';else $audit_status='verified';
    if($audit_status==='missing')$error=$missing.' expected Pinecone document(s) were not returned.';
    elseif($audit_status==='mismatch')$error=($unexpected?'Unexpected documents: '.$unexpected.'. ':'').($metadata_mismatch?'Metadata mismatches: '.$metadata_mismatch.'.':'');
   }
   $wpdb->update(self::table('sources'),array('expected_vector_count'=>$expected_count,'actual_vector_count'=>$actual_count,'missing_vector_count'=>$missing,'unexpected_vector_count'=>$unexpected,'metadata_mismatch_count'=>$metadata_mismatch,'vector_health_status'=>$audit_status,'vector_audit_at'=>current_time('mysql'),'vector_health_error'=>sanitize_textarea_field($error),'checked_at'=>current_time('mysql')),array('id'=>$source_row_id));
   $wpdb->replace(self::table('job_items'),array('job_id'=>$job_id,'source_type'=>'helpcenter_article','source_id'=>(string)$article_id,'status'=>$audit_status,'attempts'=>1,'error'=>sanitize_textarea_field($error),'updated_at'=>current_time('mysql')));
  }
  $now=current_time('mysql');
  $counts=$wpdb->get_row($wpdb->prepare('SELECT COUNT(*) processed,SUM(status IN (%s,%s,%s)) succeeded,SUM(status IN (%s,%s,%s)) failed FROM '.self::table('job_items').' WHERE job_id=%d','verified','recent','unverifiable','missing','mismatch','error',$job_id),ARRAY_A);
  $remaining=(int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM '.self::table('sources').' WHERE source_type=%s AND status=%s AND id>%d','helpcenter_article','indexed',$last_cursor));
  $status=$remaining>0?'running':'complete';
  $wpdb->update(self::table('jobs'),array('status'=>$status,'processed'=>absint($counts['processed']??0),'succeeded'=>absint($counts['succeeded']??0),'failed'=>absint($counts['failed']??0),'cursor'=>$last_cursor,'updated_at'=>$now,'completed_at'=>$status==='complete'?$now:null),array('id'=>$job_id));
  if($status==='complete'){delete_option('hc_ai_index_vector_audit_active_job_id');wp_clear_scheduled_hook('hc_ai_vector_audit_batch');}
  elseif(!wp_next_scheduled('hc_ai_vector_audit_batch'))wp_schedule_single_event(time()+15,'hc_ai_vector_audit_batch');
  return self::vector_audit_job_result($job_id,$status==='complete'?'Pinecone vector audit completed.':'Pinecone vector audit batch completed; more articles remain.');
 }

 private static function vector_audit_job_result($job_id,$message=''){
  global $wpdb;$job=$wpdb->get_row($wpdb->prepare('SELECT id,status,total,processed,succeeded,failed,cursor,last_error,started_at,updated_at,completed_at FROM '.self::table('jobs').' WHERE id=%d',$job_id),ARRAY_A);
  if(!$job)return array('job'=>null,'problems'=>array(),'message'=>$message);
  $job['progress_percent']=absint($job['total'])>0?(int)floor(absint($job['processed'])*100/absint($job['total'])):100;
  $health=$wpdb->get_row($wpdb->prepare(
   'SELECT SUM(status=%s) verified,SUM(status=%s) recent,SUM(status=%s) unverifiable,SUM(status=%s) missing,SUM(status=%s) mismatch,SUM(status=%s) error FROM '.self::table('job_items').' WHERE job_id=%d',
   'verified','recent','unverifiable','missing','mismatch','error',$job_id
  ),ARRAY_A);
  foreach(array('verified','recent','unverifiable','missing','mismatch','error') as $health_key)$job[$health_key.'_count']=absint($health[$health_key]??0);
  $problems=$wpdb->get_results($wpdb->prepare('SELECT source_id,status,error,updated_at FROM '.self::table('job_items').' WHERE job_id=%d AND status IN (%s,%s,%s) ORDER BY updated_at DESC LIMIT 12',$job_id,'missing','mismatch','error'),ARRAY_A);
  return array('job'=>$job,'problems'=>$problems?:array(),'message'=>$message);
 }

 public static function ajax_vector_audit_status(){
  self::admin_check();$job_id=absint(get_option('hc_ai_index_vector_audit_last_job_id',0));
  if(!$job_id)wp_send_json_success(array('job'=>null,'message'=>'No Pinecone vector audit has been run yet.'));
  wp_send_json_success(self::vector_audit_job_result($job_id));
 }

 public static function ajax_preview(){
  self::admin_check();$id=absint($_POST['article_id']??0);if(!$id||!class_exists('HC_AI')||!method_exists('HC_AI','preview_article_chunks_for_manager'))wp_send_json_error(array('message'=>'Chunk preview unavailable.'));
  $chunks=HC_AI::preview_article_chunks_for_manager($id);if(is_wp_error($chunks))wp_send_json_error(array('message'=>$chunks->get_error_message()));
  wp_send_json_success(array('article_id'=>$id,'chunks'=>$chunks,'count'=>count($chunks)));
 }
}
