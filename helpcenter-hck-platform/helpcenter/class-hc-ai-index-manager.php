<?php
/** Scalable AI index source registry, job history and safe admin controls. */
if (!defined('ABSPATH')) exit;
class HC_AI_Index_Manager {
 const DB_VERSION='1.3.3'; const ACTIVE_JOB='hc_ai_index_active_job_id';
 private static $schema_ready = false;
 public static function register(){
  // hc_boot runs during init; repair synchronously before admin-ajax dispatch.
  self::ensure_schema_ready();
  add_action('hc_ai_index_manifest_updated',array(__CLASS__,'manifest_updated'),10,2);
  add_action('hc_ai_index_batch_updated',array(__CLASS__,'sync_active_job'));
  add_action('hc_ai_vector_audit_batch',array(__CLASS__,'vector_audit_batch'));

  add_filter('cron_schedules',array(__CLASS__,'cron_schedules'));
  add_action('hc_ai_scheduled_reindex',array(__CLASS__,'scheduled_reindex'));
  foreach(array('list'=>'ajax_list_sources','jobs'=>'ajax_jobs','control'=>'ajax_control','retry'=>'ajax_retry_batch','cancel_legacy_retry'=>'ajax_cancel_legacy_retry','integrity'=>'ajax_integrity','preview'=>'ajax_preview','schedule'=>'ajax_schedule','analytics'=>'ajax_analytics','vector_audit_start'=>'ajax_vector_audit_start','vector_audit_status'=>'ajax_vector_audit_status','extended_list'=>'ajax_list_extended_sources','extended_index'=>'ajax_index_extended_sources','extended_unindex'=>'ajax_unindex_extended_sources','save_wp_types'=>'ajax_save_wp_source_types') as $suffix=>$method)add_action('wp_ajax_hc_ai_index_manager_'.$suffix,array(__CLASS__,$method));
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
  $faq_article_live=class_exists('HC_Lifecycle')?HC_Lifecycle::sql_article_live('la'):"la.status='published' AND la.deleted_at IS NULL";
  $faq_category_live=class_exists('HC_Lifecycle')?HC_Lifecycle::sql_category_live('lc'):"lc.status='published' AND lc.deleted_at IS NULL";
  $faq_where="f.status='published' AND f.deleted_at IS NULL AND f.destination_type IN ('global','home','contact','article','category') AND (f.destination_type NOT IN ('article','category') OR (f.destination_type='article' AND EXISTS (SELECT 1 FROM {$wpdb->prefix}hc_articles la WHERE la.id=f.destination_id AND {$faq_article_live})) OR (f.destination_type='category' AND EXISTS (SELECT 1 FROM {$wpdb->prefix}hc_categories lc WHERE lc.id=f.destination_id AND {$faq_category_live})))";
  $faq_content=$wpdb->get_row("SELECT COUNT(*) AS total,COALESCE(SUM(CHAR_LENGTH(COALESCE(f.question,''))+CHAR_LENGTH(COALESCE(f.answer,''))),0) AS characters FROM {$wpdb->prefix}hc_faqs f WHERE {$faq_where}",ARRAY_A);
  $enabled_types=class_exists('HC_AI')?HC_AI::enabled_ai_post_types():array();$wp_content=array('total'=>0,'characters'=>0);
  if($enabled_types){
   $marks=implode(',',array_fill(0,count($enabled_types),'%s'));
   $wp_content=$wpdb->get_row($wpdb->prepare("SELECT COUNT(*) AS total,COALESCE(SUM(CHAR_LENGTH(COALESCE(p.post_title,''))+CHAR_LENGTH(COALESCE(p.post_excerpt,''))+CHAR_LENGTH(COALESCE(p.post_content,''))),0) AS characters FROM {$wpdb->posts} p WHERE p.post_status='publish' AND p.post_password='' AND p.post_type IN ({$marks})",$enabled_types),ARRAY_A);
  }
  $characters=absint($content['characters']??0)+absint($faq_content['characters']??0)+absint($wp_content['characters']??0);
  $tokens=(int)ceil($characters/4);$rate=(float)get_option('hc_ai_embedding_cost_per_million',0);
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
   'published_articles'=>absint($content['total']??0),'published_faqs'=>absint($faq_content['total']??0),'public_wordpress_posts'=>absint($wp_content['total']??0),'estimated_characters'=>$characters,'estimated_tokens'=>$tokens,
   'cost_per_million_usd'=>$rate,'estimated_embedding_cost_usd'=>$cost,'last_job_articles_per_minute'=>$last_rate,
   'average_job_articles_per_minute'=>$average_rate,'active_job_eta_seconds'=>$active_eta,'active_job_elapsed_seconds'=>$active_elapsed,
   'jobs'=>$jobs?:array(),'schedule_frequency'=>sanitize_key((string)get_option('hc_ai_index_schedule_frequency','off')),
   'schedule_next_run'=>wp_next_scheduled('hc_ai_scheduled_reindex')?:0,
   'schedule_last_result'=>(string)get_option('hc_ai_index_schedule_last_result','')
  ));
 }
 private static function table($name){global $wpdb;return $wpdb->prefix.'hc_ai_index_'.$name;}
 /**
  * Columns added by later Index Manager capabilities. Keep this list independent
  * of the stored version so partially upgraded/previously mis-versioned databases
  * can be repaired without dropping or rebuilding source records.
  */
 private static function schema_columns(){
  return array(
   'sources'=>array(
    'expected_vector_count'=>'int(10) unsigned NOT NULL DEFAULT 0',
    'actual_vector_count'=>'int(10) unsigned NOT NULL DEFAULT 0',
    'missing_vector_count'=>'int(10) unsigned NOT NULL DEFAULT 0',
    'unexpected_vector_count'=>'int(10) unsigned NOT NULL DEFAULT 0',
    'metadata_mismatch_count'=>'int(10) unsigned NOT NULL DEFAULT 0',
    'vector_health_status'=>"varchar(24) NOT NULL DEFAULT 'unknown'",
    'vector_audit_at'=>'datetime DEFAULT NULL',
    'vector_health_error'=>'text NULL',
    'quality_score'=>'smallint(5) unsigned NOT NULL DEFAULT 0',
    'checked_at'=>'datetime DEFAULT NULL'
   ),
   'jobs'=>array(
    'filter_mode'=>"varchar(24) NOT NULL DEFAULT ''",
    'filter_category_id'=>'bigint(20) unsigned NOT NULL DEFAULT 0',
    'last_cursor'=>'bigint(20) unsigned NOT NULL DEFAULT 0',
    'index_dimension'=>'int(10) unsigned NOT NULL DEFAULT 0',
    'index_total_vector_count'=>'bigint(20) unsigned NOT NULL DEFAULT 0',
    'namespace_vector_count'=>'bigint(20) unsigned NOT NULL DEFAULT 0',
    'audit_namespace'=>"varchar(191) NOT NULL DEFAULT ''",
    'index_fullness'=>'decimal(10,8) DEFAULT NULL',
    'stats_captured_at'=>'datetime DEFAULT NULL'
   )
  );
 }
 private static function required_columns(){
  return array(
   'sources'=>array('id','source_type','source_id','title','category_id','status','chunks','stale_chunks','content_hash','source_updated_at','indexed_at','error','vector_ids','chunker_version','expected_vector_count','actual_vector_count','missing_vector_count','unexpected_vector_count','metadata_mismatch_count','vector_health_status','vector_audit_at','vector_health_error','quality_score','checked_at'),
   'jobs'=>array('id','job_type','status','total','processed','succeeded','failed','last_cursor','filter_mode','filter_category_id','last_error','index_dimension','index_total_vector_count','namespace_vector_count','audit_namespace','index_fullness','stats_captured_at','started_at','updated_at','completed_at'),
   'job_items'=>array('id','job_id','source_type','source_id','status','attempts','error','updated_at')
  );
 }
 private static function required_indexes(){
  return array(
   'sources'=>array('PRIMARY','source_lookup','status','category_id','source_updated_at'),
   'jobs'=>array('PRIMARY','status','started_at'),
   'job_items'=>array('PRIMARY','job_source','job_status')
  );
 }
 /** Return true only when all manager tables, columns and indexes exist. */
 private static function schema_is_complete(){
  global $wpdb;
  foreach(self::required_columns() as $name=>$required){
   $table=self::table($name);
   $found=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)));
   if($found!==$table)return false;
   $columns=$wpdb->get_col('SHOW COLUMNS FROM '.$table,0);
   if(!is_array($columns))return false;
   foreach($required as $column)if(!in_array($column,$columns,true))return false;
  }
  foreach(self::required_indexes() as $name=>$required){
   $table=self::table($name);
   $rows=$wpdb->get_results('SHOW INDEX FROM '.$table,ARRAY_A);
   if(!is_array($rows))return false;
   $found=array();
   foreach($rows as $row){
    $key=(string)($row['Key_name']??'');
    if($key!=='')$found[$key]=true;
   }
   foreach($required as $key)if(!isset($found[$key]))return false;
  }
  return true;
 }
 /** Add a single absent field and verify the real table after each change. */
 private static function ensure_schema_columns($table,$required){
  global $wpdb;
  $columns=$wpdb->get_col('SHOW COLUMNS FROM '.$table,0);
  if(!is_array($columns)){
   error_log('HC AI Index Manager: could not inspect columns for '.$table.'. '.$wpdb->last_error);
   return false;
  }
  foreach($required as $column=>$definition){
   if(in_array($column,$columns,true))continue;
   $result=$wpdb->query("ALTER TABLE {$table} ADD COLUMN {$column} {$definition}");
   $columns=$wpdb->get_col('SHOW COLUMNS FROM '.$table,0);
   if(is_array($columns)&&in_array($column,$columns,true))continue;
   if($result===false)error_log('HC AI Index Manager: could not add '.$column.' to '.$table.'. '.$wpdb->last_error);
   else error_log('HC AI Index Manager: '.$column.' was not visible after migration on '.$table.'. '.$wpdb->last_error);
   return false;
  }
  return true;
 }
 /** Copy old cursors without dropping the legacy column or changing job history. */
 private static function migrate_legacy_job_cursor(){
  global $wpdb;
  $table=self::table('jobs');
  $columns=$wpdb->get_col('SHOW COLUMNS FROM '.$table,0);
  if(!is_array($columns))return false;
  if(in_array('cursor',$columns,true)&&in_array('last_cursor',$columns,true)){
   $result=$wpdb->query("UPDATE {$table} SET last_cursor = `cursor` WHERE last_cursor = 0 AND `cursor` <> 0");
   if($result===false){
    error_log('HC AI Index Manager: could not copy legacy job cursors to last_cursor. '.$wpdb->last_error);
    return false;
   }
  }
  return true;
 }
 public static function install(){
  global $wpdb;
  if(version_compare((string)get_option('hc_ai_index_manager_db_version','0'),self::DB_VERSION,'>=')&&self::schema_is_complete())return true;
  require_once ABSPATH.'wp-admin/includes/upgrade.php';
  $c=$wpdb->get_charset_collate();
  $s=self::table('sources');
  $j=self::table('jobs');
  $i=self::table('job_items');

  // dbDelta parses one column or one index per physical line.
  dbDelta("CREATE TABLE {$s} (
   id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
   source_type varchar(32) NOT NULL DEFAULT 'helpcenter_article',
   source_id varchar(191) NOT NULL,
   title varchar(255) NOT NULL DEFAULT '',
   category_id bigint(20) unsigned NOT NULL DEFAULT 0,
   status varchar(24) NOT NULL DEFAULT 'not_indexed',
   chunks int(10) unsigned NOT NULL DEFAULT 0,
   stale_chunks int(10) unsigned NOT NULL DEFAULT 0,
   content_hash char(64) NOT NULL DEFAULT '',
   source_updated_at datetime DEFAULT NULL,
   indexed_at datetime DEFAULT NULL,
   error text NULL,
   vector_ids longtext NULL,
   chunker_version varchar(32) NOT NULL DEFAULT '',
   expected_vector_count int(10) unsigned NOT NULL DEFAULT 0,
   actual_vector_count int(10) unsigned NOT NULL DEFAULT 0,
   missing_vector_count int(10) unsigned NOT NULL DEFAULT 0,
   unexpected_vector_count int(10) unsigned NOT NULL DEFAULT 0,
   metadata_mismatch_count int(10) unsigned NOT NULL DEFAULT 0,
   vector_health_status varchar(24) NOT NULL DEFAULT 'unknown',
   vector_audit_at datetime DEFAULT NULL,
   vector_health_error text NULL,
   quality_score smallint(5) unsigned NOT NULL DEFAULT 0,
   checked_at datetime DEFAULT NULL,
   PRIMARY KEY  (id),
   UNIQUE KEY source_lookup (source_type,source_id),
   KEY status (status),
   KEY category_id (category_id),
   KEY source_updated_at (source_updated_at)
  ) {$c};");

  dbDelta("CREATE TABLE {$j} (
   id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
   job_type varchar(32) NOT NULL DEFAULT 'full_reindex',
   status varchar(24) NOT NULL DEFAULT 'queued',
   total int(10) unsigned NOT NULL DEFAULT 0,
   processed int(10) unsigned NOT NULL DEFAULT 0,
   succeeded int(10) unsigned NOT NULL DEFAULT 0,
   failed int(10) unsigned NOT NULL DEFAULT 0,
   last_cursor bigint(20) unsigned NOT NULL DEFAULT 0,
   filter_mode varchar(24) NOT NULL DEFAULT '',
   filter_category_id bigint(20) unsigned NOT NULL DEFAULT 0,
   last_error text NULL,
   index_dimension int(10) unsigned NOT NULL DEFAULT 0,
   index_total_vector_count bigint(20) unsigned NOT NULL DEFAULT 0,
   namespace_vector_count bigint(20) unsigned NOT NULL DEFAULT 0,
   audit_namespace varchar(191) NOT NULL DEFAULT '',
   index_fullness decimal(10,8) DEFAULT NULL,
   stats_captured_at datetime DEFAULT NULL,
   started_at datetime NOT NULL,
   updated_at datetime NOT NULL,
   completed_at datetime DEFAULT NULL,
   PRIMARY KEY  (id),
   KEY status (status),
   KEY started_at (started_at)
  ) {$c};");

  dbDelta("CREATE TABLE {$i} (
   id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
   job_id bigint(20) unsigned NOT NULL,
   source_type varchar(32) NOT NULL DEFAULT 'helpcenter_article',
   source_id varchar(191) NOT NULL,
   status varchar(24) NOT NULL DEFAULT 'queued',
   attempts smallint(5) unsigned NOT NULL DEFAULT 0,
   error text NULL,
   updated_at datetime NOT NULL,
   PRIMARY KEY  (id),
   UNIQUE KEY job_source (job_id,source_type,source_id),
   KEY job_status (job_id,status)
  ) {$c};");

  foreach(array($s,$j,$i) as $table){
   $found=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)));
   if($found!==$table){
    error_log('HC AI Index Manager: could not create '.$table.'. '.$wpdb->last_error);
    return false;
   }
  }
  foreach(self::schema_columns() as $name=>$columns){
   if(!self::ensure_schema_columns(self::table($name),$columns))return false;
  }
  if(!self::migrate_legacy_job_cursor())return false;
  if(!self::schema_is_complete()){
   error_log('HC AI Index Manager: schema verification failed after dbDelta and additive repair. '.$wpdb->last_error);
   return false;
  }
  update_option('hc_ai_index_manager_db_version',self::DB_VERSION,false);
  $legacy=get_option('hc_ai_article_index_manifest',array());
  if(is_array($legacy))foreach($legacy as $id=>$entry)if(is_array($entry))self::store_entry(absint($entry['article_id']??$id),$entry);
  update_option('hc_ai_index_manager_manifest_backfilled',current_time('mysql'),false);
  return true;
 }
 /**
  * Verify and repair the registry schema before AJAX handlers read or mutate rows.
  * Called during hc_boot and again from admin_check as a fail-closed guard.
  */
 private static function ensure_schema_ready(){
  if(self::$schema_ready)return true;
  self::install();
  self::$schema_ready=self::schema_is_complete();
  if(!self::$schema_ready){
   global $wpdb;
   error_log('HC AI Index Manager: registry schema is still incomplete after repair. '.$wpdb->last_error);
  }
  return self::$schema_ready;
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
 /** Read an exact source registry record without assuming an article ID. */
 public static function get_source_record($source_type,$source_id){
  global $wpdb;$type=sanitize_key((string)$source_type);$id=sanitize_text_field((string)$source_id);
  if($type===''||$id==='')return null;
  $row=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::table('sources').' WHERE source_type=%s AND source_id=%s',$type,$id),ARRAY_A);
  if(!$row)return null;$vectors=json_decode((string)($row['vector_ids']??''),true);$row['vector_ids']=is_array($vectors)?array_values(array_filter(array_map('sanitize_text_field',$vectors))):array();return $row;
 }
 public static function record_extended_source($record,$status,$chunks,$error='',$stale_chunks=0,$vector_ids=null){
  global $wpdb;if(!is_array($record))return false;
  $type=sanitize_key((string)($record['source_type']??''));$id=sanitize_text_field((string)($record['source_id']??''));if(!in_array($type,array('helpcenter_faq','wordpress_post'),true)||$id==='')return false;
  $old=self::get_source_record($type,$id);$vectors=is_array($vector_ids)?array_values(array_filter(array_map('sanitize_text_field',$vector_ids))):($old['vector_ids']??array());
  $status=sanitize_key((string)$status);
  return $wpdb->replace(self::table('sources'),array(
   'source_type'=>$type,'source_id'=>$id,'title'=>sanitize_text_field((string)($record['title']??'')),
   'category_id'=>absint($record['category_id']??0),'status'=>$status,
   'chunks'=>max(0,absint($chunks)),'stale_chunks'=>max(0,absint($stale_chunks)),
   'content_hash'=>sanitize_text_field((string)(in_array($status,array('failed','retry_wait'),true)?($old['content_hash']??''):($record['content_hash']??''))),
   'source_updated_at'=>self::datetime($record['updated_at']??($old['source_updated_at']??'')),
   'indexed_at'=>$status==='indexed'?current_time('mysql'):($status==='not_indexed'?null:self::datetime($old['indexed_at']??'')),
   'error'=>sanitize_textarea_field((string)$error),
   'vector_ids'=>wp_json_encode($vectors),'chunker_version'=>sanitize_key((string)($record['chunker_version']??'extended-v1')),
   'expected_vector_count'=>count($vectors)?count($vectors):max(0,absint($chunks)),
   'actual_vector_count'=>0,'missing_vector_count'=>0,'unexpected_vector_count'=>0,'metadata_mismatch_count'=>0,
   'vector_health_status'=>'unknown','vector_audit_at'=>null,'vector_health_error'=>'',
   'quality_score'=>0,'checked_at'=>current_time('mysql')
  ));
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
   'status'=>in_array($status,array('indexed','failed','retry_wait','not_indexed','unindex_pending'),true)?$status:'failed',
   'attempts'=>1,'error'=>sanitize_textarea_field((string)($entry['error']??'')),'updated_at'=>current_time('mysql')));
 }
 private static function acquire_job_start_lock(){
  global $wpdb;
  $key='hc_ai_index_job_start_lock';$value=(string)time().'|'.wp_generate_password(32,false,false);
  if(!add_option($key,$value,'','no')){
   $existing=(string)get_option($key,'');$parts=explode('|',$existing,2);$started=absint($parts[0]??0);
   if($started>0&&$started<time()-120){
    $claimed=$wpdb->query($wpdb->prepare(
     "UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND option_value=%s",
     maybe_serialize($value),$key,maybe_serialize($existing)
    ));
    if((int)$claimed!==1)return new WP_Error('hc_ai_job_start_busy','Another job-start request acquired the lock first. Try again.');
    wp_cache_delete($key,'options');wp_cache_delete('notoptions','options');
   }else return new WP_Error('hc_ai_job_start_busy','Another indexing or audit operation is being started. Try again when it finishes.');
  }
  return array('key'=>$key,'value'=>$value);
 }
 private static function release_job_start_lock($lock){
  global $wpdb;if(!is_array($lock)||empty($lock['key'])||empty($lock['value']))return;
  $wpdb->query($wpdb->prepare(
   "DELETE FROM {$wpdb->options} WHERE option_name=%s AND option_value=%s",
   $lock['key'],maybe_serialize($lock['value'])
  ));
  wp_cache_delete($lock['key'],'options');wp_cache_delete('notoptions','options');
 }
 public static function begin_job($type,$total,$filter_mode='',$filter_category_id=0,$allow_retry_lock=false){
  global $wpdb;$lock=self::acquire_job_start_lock();if(is_wp_error($lock))return 0;
  try{
   $active=absint(get_option(self::ACTIVE_JOB,0));
   if($active){
    $existing=$wpdb->get_row($wpdb->prepare('SELECT job_type,status FROM '.self::table('jobs').' WHERE id=%d',$active),ARRAY_A);
    if($existing&&$existing['job_type']==='targeted_reindex'&&in_array((string)$existing['status'],array('complete','cancelled','error','superseded'),true)){
     delete_option(self::ACTIVE_JOB);
    }elseif($existing&&in_array((string)$existing['status'],array('running','paused','queued','error'),true))return 0;
    else delete_option(self::ACTIVE_JOB);
   }
   // A lost active-job option must not allow a second job to supersede a live row.
   $orphan=$wpdb->get_var("SELECT id FROM ".self::table('jobs')." WHERE job_type IN ('full_reindex','scheduled_full_reindex','targeted_reindex') AND status IN ('running','paused','queued') ORDER BY id DESC LIMIT 1");
   if($orphan)return 0;
   $audit_id=absint(get_option('hc_ai_index_vector_audit_active_job_id',0));
   if($audit_id){
    $audit=$wpdb->get_var($wpdb->prepare('SELECT id FROM '.self::table('jobs')." WHERE id=%d AND job_type='vector_audit' AND status='running'",$audit_id));
    if($audit)return 0;
   }
   $orphan_audit=$wpdb->get_var("SELECT id FROM ".self::table('jobs')." WHERE job_type='vector_audit' AND status='running' ORDER BY id DESC LIMIT 1");
   if($orphan_audit)return 0;
   if(!$allow_retry_lock){
    $retry_lock=(string)get_option('hc_ai_index_targeted_retry_lock','');
    if($retry_lock!==''){$parts=explode('|',$retry_lock,2);$started=absint($parts[0]??0);if($started>0&&$started>=time()-3600)return 0;}
   }
   $now=current_time('mysql');
   $inserted=$wpdb->insert(self::table('jobs'),array(
    'job_type'=>sanitize_key($type),'status'=>'running','total'=>max(0,absint($total)),
    'filter_mode'=>sanitize_key($filter_mode),'filter_category_id'=>absint($filter_category_id),
    'started_at'=>$now,'updated_at'=>$now
   ));
   $id=(int)$wpdb->insert_id;if(!$inserted||!$id)return 0;
   update_option(self::ACTIVE_JOB,$id,false);
   if(absint(get_option(self::ACTIVE_JOB,0))!==$id){
    $wpdb->update(self::table('jobs'),array('status'=>'error','last_error'=>'The job could not claim the active-job pointer.','updated_at'=>current_time('mysql'),'completed_at'=>current_time('mysql')),array('id'=>$id));
    return 0;
   }
   return $id;
  }finally{self::release_job_start_lock($lock);}
 }
 public static function sync_active_job(){
  global $wpdb;$id=absint(get_option(self::ACTIVE_JOB,0));if(!$id)return;
  $job=$wpdb->get_row($wpdb->prepare('SELECT id,job_type,status,last_cursor,last_error,updated_at FROM '.self::table('jobs').' WHERE id=%d',$id),ARRAY_A);
  if(!$job){delete_option(self::ACTIVE_JOB);return;}
  $counts=$wpdb->get_row($wpdb->prepare('SELECT COUNT(*) processed,SUM(status=%s) succeeded,SUM(status IN (%s,%s)) failed FROM '.self::table('job_items').' WHERE job_id=%d','indexed','failed','retry_wait',$id),ARRAY_A);
  $is_full=in_array((string)$job['job_type'],array('full_reindex','scheduled_full_reindex'),true);
  $status=$is_full?sanitize_key((string)get_option('hc_ai_index_status','running')):sanitize_key((string)$job['status']);
  if(!in_array($status,array('running','paused','error','complete','cancelled'),true))$status='running';
  $terminal=in_array($status,array('complete','cancelled'),true);$now=current_time('mysql');
  $cursor=$is_full?absint(get_option('hc_ai_index_cursor',0)):absint($job['last_cursor']??0);
  $last_error=$is_full?sanitize_textarea_field((string)get_option('hc_ai_index_last_error','')):sanitize_textarea_field((string)($job['last_error']??''));
  $update=array(
   'status'=>$status,'processed'=>absint($counts['processed']??0),
   'succeeded'=>absint($counts['succeeded']??0),'failed'=>absint($counts['failed']??0),
   'last_cursor'=>$cursor,'last_error'=>$last_error,'completed_at'=>$terminal?$now:null
  );
  // Job History refreshes this method for display. Only full-index progress is
  // derived from legacy options; targeted retry updated_at is its last real
  // processing timestamp and must not be refreshed by a read-only dashboard poll.
  if($is_full)$update['updated_at']=$now;
  $wpdb->update(self::table('jobs'),$update,array('id'=>$id));
  if($terminal)delete_option(self::ACTIVE_JOB);
 }
 private static function admin_check(){
  if(!current_user_can('manage_options')||!wp_verify_nonce($_POST['nonce']??'','hc_nonce'))wp_send_json_error(array('message'=>'Unauthorized'),403);
  if(!self::ensure_schema_ready())wp_send_json_error(array('message'=>'The AI Index Manager database schema is incomplete and could not be repaired. No indexing or unindexing action was started. Check the WordPress PHP error log for the failed table/column migration, then retry.'),503);
 }
 private static function live_sql($alias='a'){return class_exists('HC_Lifecycle')?HC_Lifecycle::sql_article_live($alias):"{$alias}.status='published' AND {$alias}.deleted_at IS NULL";}
 private static function conditions($query,$status,$category,$after=0){
  global $wpdb;$w=array(self::live_sql('a'));$p=array();
  if($query!==''){$like='%'.$wpdb->esc_like($query).'%';$w[]='(a.title LIKE %s OR a.slug LIKE %s OR CAST(a.id AS CHAR) LIKE %s)';array_push($p,$like,$like,$like);}
  $s='';switch($status){
   case 'indexed':$s="s.status='indexed' AND s.source_updated_at IS NOT NULL AND s.source_updated_at>=a.updated_at";break;
   case 'outdated':$s="s.status='indexed' AND (s.source_updated_at IS NULL OR s.source_updated_at<a.updated_at)";break;
   case 'failed':$s="s.status='failed'";break;case 'retry_wait':$s="s.status='retry_wait'";break;case 'unindex_pending':$s="s.status='unindex_pending'";break;
   case 'not_indexed':$s="(s.id IS NULL OR s.status='not_indexed')";break;
   case 'needs_attention':$s="(s.status IN ('failed','retry_wait','unindex_pending') OR (s.status='indexed' AND (s.source_updated_at IS NULL OR s.source_updated_at<a.updated_at)))";break;
  }if($s!=='')$w[]=$s;if($category){$w[]='a.category_id=%d';$p[]=$category;}if($after){$w[]='a.id>%d';$p[]=$after;}
  return array(implode(' AND ',$w),$p);
 }
 public static function ajax_list_sources(){
  self::admin_check();global $wpdb;
  $page=max(1,absint($_POST['page']??1));$per=max(10,min(100,absint($_POST['per_page']??25)));
  $query=sanitize_text_field(wp_unslash($_POST['query']??''));$status=sanitize_key($_POST['status']??'all');
  if(!in_array($status,array('all','indexed','outdated','failed','retry_wait','unindex_pending','not_indexed','needs_attention'),true))$status='all';
  $category=absint($_POST['category_id']??0);
  list($where,$params)=self::conditions($query,$status,$category);
  $join=' LEFT JOIN '.self::table('sources')." s ON s.source_type='helpcenter_article' AND s.source_id=CAST(a.id AS CHAR)";
  $from=' FROM '.$wpdb->prefix.'hc_articles a'.$join;
  $count='SELECT COUNT(*)'.$from.' WHERE '.$where;
  $count_sql=$params?$wpdb->prepare($count,$params):$count;
  $count_value=$wpdb->get_var($count_sql);
  if($wpdb->last_error!=='')wp_send_json_error(array('message'=>'The article registry count query failed: '.sanitize_text_field($wpdb->last_error)),500);
  if($count_value===null||$count_value===false)wp_send_json_error(array('message'=>'The article registry could not verify the number of matching published articles. Refresh and try again.'),500);
  $total=max(0,(int)$count_value);
  $pages=max(1,(int)ceil($total/$per));
  // Search/status/category changes can make a previously valid page fall outside
  // the new result set. Never query beyond the current last page.
  if($page>$pages)$page=1;

  $sql="SELECT a.id,a.title,a.slug,a.category_id,a.updated_at,c.name category_name,COALESCE(s.status,'not_indexed') stored_status,s.chunks,s.stale_chunks,s.error,s.indexed_at,s.vector_health_status,s.expected_vector_count,s.actual_vector_count,s.missing_vector_count,s.unexpected_vector_count,s.metadata_mismatch_count,s.vector_audit_at,s.vector_health_error,
   CASE WHEN s.id IS NULL OR s.status='not_indexed' THEN 'not_indexed' WHEN s.status IN ('failed','retry_wait','unindex_pending') THEN s.status
   WHEN s.status='indexed' AND (s.source_updated_at IS NULL OR s.source_updated_at<a.updated_at) THEN 'outdated' ELSE s.status END index_status,
   CASE WHEN s.id IS NULL OR s.chunks>0 OR s.status IN ('indexed','unindex_pending') THEN 1 ELSE 0 END can_unindex
   {$from} LEFT JOIN {$wpdb->prefix}hc_categories c ON c.id=a.category_id WHERE {$where}
   ORDER BY a.updated_at DESC,a.id DESC LIMIT %d OFFSET %d";
  $params2=$params;$params2[]=$per;$params2[]=($page-1)*$per;
  $rows=$wpdb->get_results($wpdb->prepare($sql,$params2),ARRAY_A);
  // A live schema can change between the request bootstrap and this read (for
  // example after a multisite blog switch or a partially completed upgrade).
  // Repair the exact source table and retry once when MySQL reports a missing
  // registry column. Never continue to indexing/unindexing with a failed query.
  if($wpdb->last_error!==''&&stripos($wpdb->last_error,'Unknown column')!==false&&stripos($wpdb->last_error,'s.')!==false){
   $source_columns=self::schema_columns()['sources']??array();
   if($source_columns&&self::ensure_schema_columns(self::table('sources'),$source_columns)){
    $rows=$wpdb->get_results($wpdb->prepare($sql,$params2),ARRAY_A);
   }else{
    wp_send_json_error(array('message'=>'The article registry schema is missing required columns and automatic repair failed. No indexing or unindexing action was started. Check the WordPress PHP error log for the failed ALTER TABLE operation.'),503);
   }
  }
  if($wpdb->last_error!=='')wp_send_json_error(array('message'=>'The article registry found matching records but could not load their rows: '.sanitize_text_field($wpdb->last_error)),500);
  if(!is_array($rows))wp_send_json_error(array('message'=>'The article registry returned an invalid row set. No indexing actions were started; refresh and try again.'),500);

  // A count/row mismatch can happen during concurrent publication changes. Recount
  // and retry once; do not show a misleading empty-state message for a failed query.
  if(!$rows&&$total>0){
   $count_value=$wpdb->get_var($count_sql);
   if($wpdb->last_error!=='')wp_send_json_error(array('message'=>'The article registry could not refresh its result count: '.sanitize_text_field($wpdb->last_error)),500);
   if($count_value===null||$count_value===false)wp_send_json_error(array('message'=>'The article registry could not verify whether matching articles still exist.'),500);
   $total=max(0,(int)$count_value);$pages=max(1,(int)ceil($total/$per));
   if($page>$pages)$page=1;
   if($total>0){
    $params2=$params;$params2[]=$per;$params2[]=($page-1)*$per;
    $rows=$wpdb->get_results($wpdb->prepare($sql,$params2),ARRAY_A);
    if($wpdb->last_error!=='')wp_send_json_error(array('message'=>'The article registry still cannot read matching rows: '.sanitize_text_field($wpdb->last_error)),500);
    if(!is_array($rows))wp_send_json_error(array('message'=>'The article registry returned an invalid row set after refresh.'),500);
    if(!$rows)wp_send_json_error(array('message'=>'The registry count still reports '.$total.' matching published articles, but the row query returned none. The list has been stopped rather than displaying a false “no matches” result. Check the WordPress database error log and refresh.'),500);
   }
  }

  $cats=$wpdb->get_results("SELECT id,name FROM {$wpdb->prefix}hc_categories WHERE status='published' AND deleted_at IS NULL ORDER BY name ASC LIMIT 300",ARRAY_A);
  if($wpdb->last_error!=='')wp_send_json_error(array('message'=>'Article categories could not be loaded: '.sanitize_text_field($wpdb->last_error)),500);
  if(!is_array($cats))wp_send_json_error(array('message'=>'Article categories returned an invalid result. Refresh and try again.'),500);
  $summary=$wpdb->get_row("SELECT COUNT(*) total,SUM(s.status='indexed' AND s.source_updated_at IS NOT NULL AND s.source_updated_at>=a.updated_at) indexed,
   SUM(s.status='indexed' AND (s.source_updated_at IS NULL OR s.source_updated_at<a.updated_at)) outdated,SUM(s.status IN ('failed','retry_wait')) failed,SUM(s.status='unindex_pending') unindex_pending,SUM(s.id IS NULL OR s.status='not_indexed') not_indexed
   FROM {$wpdb->prefix}hc_articles a {$join} WHERE ".self::live_sql('a'),ARRAY_A);
  if($wpdb->last_error!=='')wp_send_json_error(array('message'=>'The article registry summary query failed: '.sanitize_text_field($wpdb->last_error)),500);
  wp_send_json_success(array('items'=>$rows,'total'=>$total,'page'=>$page,'per_page'=>$per,'pages'=>$pages,
   'categories'=>$cats,'summary'=>array_map('absint',(array)$summary)));
 }
 private static function allowed_extended_source_type($type){
  return in_array(sanitize_key((string)$type),array('helpcenter_faq','wordpress_post'),true)?sanitize_key((string)$type):'';
 }
 public static function ajax_save_wp_source_types(){
  self::admin_check();$available=class_exists('HC_AI')?HC_AI::public_ai_post_types():array();
  $raw=wp_unslash($_POST['post_types']??'');$submitted=is_array($raw)?$raw:preg_split('/[,;\s]+/',(string)$raw);
  $selected=array_values(array_unique(array_filter(array_map('sanitize_key',(array)$submitted),function($type)use($available){return isset($available[$type]);})));
  update_option('hc_ai_wp_source_types',$selected,false);
  wp_send_json_success(array('post_types'=>$selected,'message'=>$selected?'Enabled WordPress source types: '.implode(', ',$selected).'.':'WordPress content indexing is disabled. FAQs remain available.'));
 }
 public static function ajax_list_extended_sources(){
  self::admin_check();global $wpdb;$type=self::allowed_extended_source_type($_POST['source_type']??'');
  if(!$type)wp_send_json_error(array('message'=>'Choose FAQs or WordPress content.'),400);
  $page=max(1,absint($_POST['page']??1));$per=max(10,min(50,absint($_POST['per_page']??20)));
  $query=sanitize_text_field(wp_unslash($_POST['query']??''));$filter=sanitize_key($_POST['status']??'all');
  if(!in_array($filter,array('all','indexed','outdated','failed','not_indexed','retry_wait','unindex_pending'),true))$filter='all';
  $registry=self::table('sources');$items=array();$total=0;$public_types=class_exists('HC_AI')?HC_AI::public_ai_post_types():array();$enabled_types=class_exists('HC_AI')?HC_AI::enabled_ai_post_types():array();
  // Pending rows must remain visible even when the FAQ is now hidden/deleted or the
  // WordPress post is now private/unpublished. Read these directly from the registry.
  if($filter==='unindex_pending'){
   $extra_join=$type==='helpcenter_faq'
    ?' LEFT JOIN '.$wpdb->prefix.'hc_faqs f ON f.id=CAST(s.source_id AS UNSIGNED)'
    :' LEFT JOIN '.$wpdb->posts.' p ON p.ID=CAST(s.source_id AS UNSIGNED)';
   $title_expr=$type==='helpcenter_faq'?"COALESCE(NULLIF(f.question,''),s.title)":"COALESCE(NULLIF(p.post_title,''),s.title)";
   $updated_expr=$type==='helpcenter_faq'?'COALESCE(f.updated_at,s.source_updated_at)':'COALESCE(p.post_modified,s.source_updated_at)';
   $where="s.source_type=%s AND s.status=%s";$pending_args=array($type,'unindex_pending');
   if($query!==''){$like='%'.$wpdb->esc_like($query).'%';$where.=' AND (s.title LIKE %s OR s.source_id LIKE %s)';$pending_args[]=$like;$pending_args[]=$like;}
   $total=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$registry} s {$extra_join} WHERE {$where}",$pending_args));
   $pending_sql="SELECT s.source_id,{$title_expr} display_title,{$updated_expr} display_updated,
     s.chunks,s.stale_chunks,s.error,s.indexed_at,s.vector_health_status,s.actual_vector_count,
     s.expected_vector_count,s.missing_vector_count,s.unexpected_vector_count,s.metadata_mismatch_count,
     s.vector_ids FROM {$registry} s {$extra_join} WHERE {$where}
     ORDER BY s.checked_at DESC,s.source_id DESC LIMIT %d OFFSET %d";
   $pending_select_args=array_merge($pending_args,array($per,($page-1)*$per));
   $pending_rows=$wpdb->get_results($wpdb->prepare($pending_sql,$pending_select_args),ARRAY_A);
   foreach((array)$pending_rows as $row){
    $items[]=array(
     'source_type'=>$type,'source_id'=>(string)$row['source_id'],
     'title'=>sanitize_text_field((string)($row['display_title']??'')),
     'url'=>'','updated_at'=>(string)($row['display_updated']??''),
     'status'=>'unindex_pending','chunks'=>absint($row['chunks']),'stale_chunks'=>absint($row['stale_chunks']),
     'indexed_at'=>(string)($row['indexed_at']??''),'error'=>(string)($row['error']??''),
     'vector_health_status'=>(string)($row['vector_health_status']??'unknown'),
     'actual_vector_count'=>absint($row['actual_vector_count']),'expected_vector_count'=>absint($row['expected_vector_count']),
     'missing_vector_count'=>absint($row['missing_vector_count']),'unexpected_vector_count'=>absint($row['unexpected_vector_count']),
     'metadata_mismatch_count'=>absint($row['metadata_mismatch_count']),'can_unindex'=>1
    );
   }
   wp_send_json_success(array('items'=>$items,'total'=>$total,'page'=>$page,'per_page'=>$per,
    'pages'=>max(1,(int)ceil($total/$per)),'post_types'=>array_values($public_types),'enabled_post_types'=>$enabled_types,
    'message'=>'Pending vector cleanup remains available even when the original public source is no longer visible.'));
  }
  if($type==='helpcenter_faq'){
   $faq_table=$wpdb->prefix.'hc_faqs';$where=array("f.status='published'","f.deleted_at IS NULL");
   if($query!==''){$like='%'.$wpdb->esc_like($query).'%';$where[]='(f.question LIKE %s OR f.answer LIKE %s OR CAST(f.id AS CHAR) LIKE %s)';$params=array($like,$like,$like);}else $params=array();
   if(class_exists('HC_Lifecycle')){
    $article_live=HC_Lifecycle::sql_article_live('la');$category_live=HC_Lifecycle::sql_category_live('lc');
    $where[]="(f.destination_type NOT IN ('article','category') OR (f.destination_type='article' AND EXISTS (SELECT 1 FROM {$wpdb->prefix}hc_articles la WHERE la.id=f.destination_id AND {$article_live})) OR (f.destination_type='category' AND EXISTS (SELECT 1 FROM {$wpdb->prefix}hc_categories lc WHERE lc.id=f.destination_id AND {$category_live})))";
   }
   $join=' LEFT JOIN '.$registry." s ON s.source_type='helpcenter_faq' AND s.source_id=CAST(f.id AS CHAR)";
   if($filter==='indexed')$where[]="s.status='indexed' AND s.source_updated_at=f.updated_at";
   elseif($filter==='outdated')$where[]="s.status='indexed' AND (s.source_updated_at IS NULL OR s.source_updated_at<>f.updated_at)";
   elseif(in_array($filter,array('failed','retry_wait','unindex_pending'),true))$where[]=$wpdb->prepare('s.status=%s',$filter);
   elseif($filter==='not_indexed')$where[]="(s.id IS NULL OR s.status='not_indexed')";
   $where_sql=implode(' AND ',$where);
   $count_sql="SELECT COUNT(*) FROM {$faq_table} f {$join} WHERE {$where_sql}";
   $total=(int)($params?$wpdb->get_var($wpdb->prepare($count_sql,$params)):$wpdb->get_var($count_sql));
   $sql="SELECT f.id,f.question title,f.destination_type,f.destination_id,f.updated_at,COALESCE(s.status,'not_indexed') stored_status,s.chunks,s.stale_chunks,s.error,s.indexed_at,s.content_hash registry_hash,s.vector_ids,s.vector_health_status,s.actual_vector_count,s.expected_vector_count,s.missing_vector_count,s.unexpected_vector_count,s.metadata_mismatch_count
    FROM {$faq_table} f {$join} WHERE {$where_sql} ORDER BY f.updated_at DESC,f.id DESC LIMIT %d OFFSET %d";
   $args=$params;$args[]=$per;$args[]=($page-1)*$per;$rows=$wpdb->get_results($wpdb->prepare($sql,$args),ARRAY_A);
   foreach((array)$rows as $row){
    $record=HC_AI::extended_source_for_manager('helpcenter_faq',$row['id']);
    if(is_wp_error($record))continue;
    $status=(string)$row['stored_status'];if($status==='indexed'&&(!hash_equals((string)$row['registry_hash'],(string)$record['content_hash'])||(string)$row['updated_at']!==(string)$record['updated_at']))$status='outdated';
    if($filter!=='all'&&$filter!==$status)continue;
    $items[]=array('source_type'=>$type,'source_id'=>(string)$row['id'],'title'=>$record['title'],'url'=>$record['url'],'updated_at'=>$record['updated_at'],'status'=>$status,'chunks'=>absint($row['chunks']),'stale_chunks'=>absint($row['stale_chunks']),'indexed_at'=>(string)$row['indexed_at'],'error'=>(string)$row['error'],'vector_health_status'=>(string)$row['vector_health_status'],'actual_vector_count'=>absint($row['actual_vector_count']),'expected_vector_count'=>absint($row['expected_vector_count']),'missing_vector_count'=>absint($row['missing_vector_count']),'unexpected_vector_count'=>absint($row['unexpected_vector_count']),'metadata_mismatch_count'=>absint($row['metadata_mismatch_count']),'can_unindex'=>(!empty(json_decode((string)($row['vector_ids']??''),true))||absint($row['chunks']??0)>0||$status==='unindex_pending')?1:0);
   }
  }else{
   if(!$enabled_types){wp_send_json_success(array('items'=>array(),'total'=>0,'page'=>$page,'per_page'=>$per,'pages'=>1,'post_types'=>array_values($public_types),'enabled_post_types'=>array(),'message'=>'Enable one or more public WordPress post types before listing them.'));}
   $post_table=$wpdb->posts;$type_marks=implode(',',array_fill(0,count($enabled_types),'%s'));
   $where=array("p.post_status='publish'","p.post_password=''","p.post_type IN ({$type_marks})");
   $args=array_values($enabled_types);
   if($query!==''){$like='%'.$wpdb->esc_like($query).'%';$where[]='(p.post_title LIKE %s OR p.post_excerpt LIKE %s OR p.post_content LIKE %s OR CAST(p.ID AS CHAR) LIKE %s)';array_push($args,$like,$like,$like,$like);}
   if($filter==='indexed')$where[]="s.status='indexed' AND s.source_updated_at=p.post_modified";
   elseif($filter==='outdated')$where[]="s.status='indexed' AND (s.source_updated_at IS NULL OR s.source_updated_at<>p.post_modified)";
   elseif(in_array($filter,array('failed','retry_wait','unindex_pending'),true)){$where[]='s.status=%s';$args[]=$filter;}
   elseif($filter==='not_indexed')$where[]="(s.id IS NULL OR s.status='not_indexed')";
   $join=' LEFT JOIN '.$registry." s ON s.source_type=%s AND s.source_id=CAST(p.ID AS CHAR)";
   $count_sql="SELECT COUNT(*) FROM {$post_table} p {$join} WHERE ".implode(' AND ',$where);
   $count_args=array_merge(array('wordpress_post'),$args);
   $total=(int)$wpdb->get_var($wpdb->prepare($count_sql,$count_args));
   $select_sql="SELECT p.ID,p.post_type,p.post_title,p.post_modified,s.status stored_status,s.chunks,s.stale_chunks,s.error,s.indexed_at,s.content_hash registry_hash,s.source_updated_at,s.vector_ids,s.vector_health_status,s.actual_vector_count,s.expected_vector_count,s.missing_vector_count,s.unexpected_vector_count,s.metadata_mismatch_count
    FROM {$post_table} p {$join} WHERE ".implode(' AND ',$where)." ORDER BY p.post_modified DESC,p.ID DESC LIMIT %d OFFSET %d";
   $select_args=array_merge(array('wordpress_post'),$args,array($per,($page-1)*$per));
   $rows=$wpdb->get_results($wpdb->prepare($select_sql,$select_args),ARRAY_A);
   foreach((array)$rows as $row){
    $record=HC_AI::extended_source_for_manager('wordpress_post',$row['ID']);
    if(is_wp_error($record))continue;
    $status=(string)($row['stored_status']??'not_indexed');
    if($status==='indexed'&&(!hash_equals((string)$row['registry_hash'],(string)$record['content_hash'])||(string)$row['post_modified']!==(string)$record['updated_at']))$status='outdated';
    if($filter!=='all'&&$filter!==$status)continue;
    $items[]=array('source_type'=>$type,'source_id'=>(string)$row['ID'],'title'=>$record['title'],'url'=>$record['url'],'updated_at'=>$record['updated_at'],'status'=>$status,'chunks'=>absint($row['chunks']??0),'stale_chunks'=>absint($row['stale_chunks']??0),'indexed_at'=>(string)($row['indexed_at']??''),'error'=>(string)($row['error']??''),'vector_health_status'=>(string)($row['vector_health_status']??'unknown'),'actual_vector_count'=>absint($row['actual_vector_count']??0),'expected_vector_count'=>absint($row['expected_vector_count']??0),'missing_vector_count'=>absint($row['missing_vector_count']??0),'unexpected_vector_count'=>absint($row['unexpected_vector_count']??0),'metadata_mismatch_count'=>absint($row['metadata_mismatch_count']??0),'can_unindex'=>(!empty(json_decode((string)($row['vector_ids']??''),true))||absint($row['chunks']??0)>0||$status==='unindex_pending')?1:0,'post_type'=>$record['post_type']);
   }

  }
  wp_send_json_success(array('items'=>$items,'total'=>$total,'page'=>$page,'per_page'=>$per,'pages'=>max(1,(int)ceil($total/$per)),'post_types'=>array_values($public_types),'enabled_post_types'=>$enabled_types));
 }
 public static function ajax_index_extended_sources(){
  self::admin_check();global $wpdb;$type=self::allowed_extended_source_type($_POST['source_type']??'');
  if(!$type||!class_exists('HC_AI')||!HC_AI::enabled())wp_send_json_error(array('message'=>'Choose a supported source type and verify AI/Pinecone settings.'),400);
  $active=absint(get_option(self::ACTIVE_JOB,0));if($active){$job=$wpdb->get_row($wpdb->prepare('SELECT status,job_type FROM '.self::table('jobs').' WHERE id=%d',$active),ARRAY_A);if($job&&in_array($job['status'],array('running','paused','error','queued'),true))wp_send_json_error(array('message'=>'An index job ('.$job['job_type'].') is '.$job['status'].'. Finish or resume it before indexing additional sources.'),409);}
  $raw=wp_unslash($_POST['source_ids']??'');$ids=is_array($raw)?$raw:explode(',',(string)$raw);$ids=array_values(array_unique(array_filter(array_map('absint',$ids))));
  if(!$ids||count($ids)>5)wp_send_json_error(array('message'=>'Select between 1 and 5 sources per request. Smaller batches protect provider limits.'),400);
  $ok=0;$errors=array();$last=array();$retry_wait=false;
  foreach($ids as $id){$result=HC_AI::index_extended_source_for_manager($type,$id);if(is_wp_error($result)){$errors[]='#'.$id.': '.$result->get_error_message();if($result->get_error_code()==='hc_ai_rate_limited'){$retry_wait=true;break;}}else{$ok++;$last[]=$id;}}
  wp_send_json_success(array('indexed'=>$ok,'selected'=>count($ids),'indexed_ids'=>$last,'errors'=>$errors,'retry_wait'=>$retry_wait,'message'=>$errors?'Indexed '.$ok.' of '.count($ids).' sources. '.implode(' | ',array_slice($errors,0,3)):'Successfully indexed '.$ok.' source(s).'));
 }
 public static function ajax_unindex_extended_sources(){
  self::admin_check();$type=self::allowed_extended_source_type($_POST['source_type']??'');if(!$type||!class_exists('HC_AI')||!HC_AI::enabled())wp_send_json_error(array('message'=>'Choose a supported source type and verify Pinecone settings.'),400);
  $raw=wp_unslash($_POST['source_ids']??'');$ids=is_array($raw)?$raw:explode(',',(string)$raw);$ids=array_values(array_unique(array_filter(array_map('absint',$ids))));
  if(!$ids||count($ids)>10)wp_send_json_error(array('message'=>'Select between 1 and 10 sources per unindex request.'),400);
  $done=0;$errors=array();foreach($ids as $id){$result=HC_AI::unindex_extended_source_for_manager($type,$id);if(is_wp_error($result))$errors[]='#'.$id.': '.$result->get_error_message();else $done++;}
  wp_send_json_success(array('unindexed'=>$done,'selected'=>count($ids),'errors'=>$errors,'message'=>$errors?'Unindexed '.$done.' of '.count($ids).' sources. '.implode(' | ',array_slice($errors,0,3)):'Unindexed '.$done.' source(s).'));
 }

 public static function ajax_jobs(){
  self::admin_check();global $wpdb;if(get_option(self::ACTIVE_JOB))self::sync_active_job();
  $jobs=$wpdb->get_results('SELECT id,job_type,status,total,processed,succeeded,failed,last_cursor,filter_mode,filter_category_id,last_error,started_at,updated_at,completed_at FROM '.self::table('jobs').' ORDER BY id DESC LIMIT 25',ARRAY_A);
  // Keep the established AJAX field name while avoiding a reserved SQL identifier.
  foreach((array)$jobs as &$job){$job['cursor']=absint($job['last_cursor']??0);unset($job['last_cursor']);}
  unset($job);
  $failed=array();if($jobs)$failed=$wpdb->get_results($wpdb->prepare('SELECT source_type,source_id,status,error,updated_at FROM '.self::table('job_items').' WHERE job_id=%d AND status IN (%s,%s,%s) ORDER BY updated_at DESC LIMIT 20',absint($jobs[0]['id']),'failed','retry_wait','unindex_pending'),ARRAY_A);
  $now=time();$retry_lock=(string)get_option('hc_ai_index_targeted_retry_lock','');$retry_parts=explode('|',$retry_lock,2);$retry_started=absint($retry_parts[0]??0);
  $retry_request_active=$retry_started>0&&$retry_started>=$now-3600;foreach((array)$jobs as &$job){$started=strtotime((string)$job['started_at']);$end=in_array($job['status'],array('running','paused','queued'),true)?$now:(strtotime((string)($job['completed_at']?:$job['updated_at']))?:$now);$elapsed=max(0,$end-($started?:$now));$processed=absint($job['processed']);$rate=$elapsed>0?round($processed*60/$elapsed,2):0;$job['duration_seconds']=$elapsed;$job['articles_per_minute']=$rate;$job['eta_seconds']=(in_array($job['status'],array('running','paused','queued'),true)&&$rate>0)?(int)ceil(max(0,absint($job['total'])-$processed)*60/$rate):null;
   $job['can_stop_legacy_retry']=$job['job_type']==='targeted_reindex'&&in_array($job['status'],array('running','queued'),true)&&trim((string)($job['filter_mode']??''))===''&&!$retry_request_active&&strtotime((string)$job['updated_at'])>0&&strtotime((string)$job['updated_at'])<$now-3600;}unset($job);
  wp_send_json_success(array('jobs'=>$jobs?:array(),'latest_failed'=>$failed?:array(),'active_job_id'=>absint(get_option(self::ACTIVE_JOB,0)),'retry_request_active'=>$retry_request_active,'schedule_frequency'=>sanitize_key((string)get_option('hc_ai_index_schedule_frequency','off')),'schedule_next_run'=>wp_next_scheduled('hc_ai_scheduled_reindex')?:0,'schedule_last_result'=>(string)get_option('hc_ai_index_schedule_last_result','')));
 }
 public static function ajax_control(){
  self::admin_check();global $wpdb;$op=sanitize_key($_POST['operation']??'');$hook=class_exists('HC_AI')?HC_AI::CRON:'hc_ai_index_batch';$batch_busy=false;
  if(in_array($op,array('pause','resume','continue','cancel'),true)){
   $guard=class_exists('HC_AI')?HC_AI::full_index_control_guard($op==='resume'):new WP_Error('hc_ai_missing','AI index manager is unavailable.');
   if(is_wp_error($guard))wp_send_json_error(array('message'=>$guard->get_error_message()),409);
  }
  if($op==='pause'){if(get_option('hc_ai_index_status')!=='running')wp_send_json_error(array('message'=>'There is no running full-index job to pause.'));
   update_option('hc_ai_index_paused',1,false);update_option('hc_ai_index_status','paused',false);wp_clear_scheduled_hook($hook);
  }elseif($op==='resume'){if(!class_exists('HC_AI')||!HC_AI::enabled())wp_send_json_error(array('message'=>'Enable AI search and verify Pinecone settings before resuming.'));
   if(!in_array((string)get_option('hc_ai_index_status'),array('paused','error'),true))wp_send_json_error(array('message'=>'Only a paused or interrupted full-index job can be resumed.'));
   update_option('hc_ai_index_paused',0,false);update_option('hc_ai_index_cancelled',0,false);update_option('hc_ai_index_status','running',false);update_option('hc_ai_index_last_error','',false);if(!wp_next_scheduled($hook))wp_schedule_single_event(time()+5,$hook);
  }elseif($op==='continue'){
   if(!class_exists('HC_AI')||!HC_AI::enabled())wp_send_json_error(array('message'=>'Enable AI search and verify Pinecone settings before continuing.'));
   if((string)get_option('hc_ai_index_status')!=='running')wp_send_json_error(array('message'=>'Full indexing is not running. Use Resume or start a new full index.'));
   $result=HC_AI::index_batch(5);
   if(is_wp_error($result)){if($result->get_error_code()==='hc_ai_batch_busy')$batch_busy=true;else wp_send_json_error(array('message'=>'The next batch stopped: '.$result->get_error_message()));}
  }elseif($op==='cancel'){if(!in_array((string)get_option('hc_ai_index_status'),array('running','paused','error'),true))wp_send_json_error(array('message'=>'There is no active full-index job to cancel.'));
   update_option('hc_ai_index_paused',0,false);update_option('hc_ai_index_cancelled',1,false);update_option('hc_ai_index_status','cancelled',false);wp_clear_scheduled_hook($hook);
  }else wp_send_json_error(array('message'=>'Unsupported index operation.'),400);
  do_action('hc_ai_index_batch_updated');
  $messages=array('pause'=>'Indexing paused. Last successful cursor preserved.','resume'=>'Indexing resumed from the last successful article.','continue'=>'Processed the next safe batch.','cancel'=>'Full indexing cancelled; existing vectors were retained.');
  $live_sql=class_exists('HC_Lifecycle')?HC_Lifecycle::sql_article_live('a'):"a.status='published' AND a.deleted_at IS NULL";
  $cursor=absint(get_option('hc_ai_index_cursor',0));$total=absint(get_option('hc_ai_index_total',0));
  $remaining=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}hc_articles a WHERE {$live_sql} AND a.id>%d",$cursor));
  $status=sanitize_key((string)get_option('hc_ai_index_status','not_started'));
  $processed=max(0,$total-$remaining);$progress=$total>0?min(100,(int)round($processed*100/$total)):($status==='complete'?100:0);
  wp_send_json_success(array('message'=>$messages[$op],'busy'=>$batch_busy,'index_status'=>$status,'cursor'=>$cursor,'total'=>$total,'remaining'=>$remaining,'progress_percent'=>$progress));
 }
 public static function ajax_retry_batch(){
  self::admin_check();global $wpdb;
  // Prevent two tabs/admins from starting or advancing different retry jobs at once.
  $retry_lock_key='hc_ai_index_targeted_retry_lock';
  $retry_lock_token=wp_generate_password(32,false,false);
  $retry_lock_value=(string)time().'|'.$retry_lock_token;
  if(!add_option($retry_lock_key,$retry_lock_value,'','no')){
   $existing_retry_lock=(string)get_option($retry_lock_key,'');$retry_parts=explode('|',$existing_retry_lock,2);
   $retry_started=absint($retry_parts[0]??0);
   if($retry_started>0&&$retry_started<time()-3600){
    $reclaimed=$wpdb->query($wpdb->prepare(
     "UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND option_value=%s",
     maybe_serialize($retry_lock_value),$retry_lock_key,maybe_serialize($existing_retry_lock)
    ));
    if((int)$reclaimed!==1)wp_send_json_error(array('message'=>'Another retry request acquired the job lock. Refresh the job status and try again.'),409);
    wp_cache_delete($retry_lock_key,'options');wp_cache_delete('notoptions','options');
   }else{
    wp_send_json_error(array('message'=>'Another targeted retry batch is already running. This request was not started.'),409);
   }
  }
  register_shutdown_function(function()use($wpdb,$retry_lock_key,&$retry_lock_value){
   $wpdb->query($wpdb->prepare(
    "DELETE FROM {$wpdb->options} WHERE option_name=%s AND option_value=%s",
    $retry_lock_key,maybe_serialize($retry_lock_value)
   ));
   wp_cache_delete($retry_lock_key,'options');wp_cache_delete('notoptions','options');
  });
  $audit_id=absint(get_option('hc_ai_index_vector_audit_active_job_id',0));if($audit_id){$audit=$wpdb->get_row($wpdb->prepare('SELECT status FROM '.self::table('jobs').' WHERE id=%d AND job_type=%s',$audit_id,'vector_audit'),ARRAY_A);if($audit&&$audit['status']==='running')wp_send_json_error(array('message'=>'A read-only Pinecone vector audit is running. Wait for it to finish before starting a re-index.'),409);delete_option('hc_ai_index_vector_audit_active_job_id');}if(!class_exists('HC_AI')||!HC_AI::enabled())wp_send_json_error(array('message'=>'Enable AI search and verify Pinecone and embedding settings first.'));
  $mode=sanitize_key($_POST['mode']??'failed');if(!in_array($mode,array('failed','retry_wait','outdated','not_indexed','needs_attention','all','category'),true))$mode='failed';
  $cat=absint($_POST['category_id']??0);if($mode==='category'&&!$cat)wp_send_json_error(array('message'=>'Choose a category first.'));if($mode==='category')$mode='all';
  $job=absint($_POST['job_id']??0);$after=0;$batch=max(1,min(10,absint($_POST['batch_size']??5)));
  if($job){
   $resume=$wpdb->get_row($wpdb->prepare('SELECT id,job_type,status,last_cursor,filter_mode,filter_category_id FROM '.self::table('jobs').' WHERE id=%d',$job),ARRAY_A);
   if(!$resume||$resume['job_type']!=='targeted_reindex'||!in_array($resume['status'],array('running','queued'),true))
    wp_send_json_error(array('message'=>'This targeted retry job is no longer resumable. Refresh the job history and start a new retry.'),409);
   // Stored scope and database cursor are authoritative. Old pre-1.2 jobs have an
   // empty filter_mode and retain the legacy client-supplied scope for compatibility.
   if(!empty($resume['filter_mode'])){
    $stored_mode=sanitize_key((string)$resume['filter_mode']);
    if(!in_array($stored_mode,array('failed','retry_wait','outdated','not_indexed','needs_attention','all'),true))
     wp_send_json_error(array('message'=>'This retry job contains an invalid saved filter. Start a new retry.'),409);
    $mode=$stored_mode;$cat=absint($resume['filter_category_id']??0);
   }
   $after=absint($resume['last_cursor']??0);
   $active=absint(get_option(self::ACTIVE_JOB,0));
   if($active&&$active!==$job){
    $active_row=$wpdb->get_row($wpdb->prepare('SELECT job_type,status FROM '.self::table('jobs').' WHERE id=%d',$active),ARRAY_A);
    if($active_row&&in_array($active_row['status'],array('running','paused','error','queued'),true))
     wp_send_json_error(array('message'=>'Another index job ('.$active_row['job_type'].') already owns the active-job pointer. Finish, resume or cancel it before resuming this retry.'),409);
    delete_option(self::ACTIVE_JOB);$active=0;
   }
   $guard=class_exists('HC_AI')?HC_AI::index_operation_guard_for_manager($job,true):new WP_Error('hc_ai_missing','AI index manager is unavailable.');
   if(is_wp_error($guard))wp_send_json_error(array('message'=>$guard->get_error_message()),409);
   update_option(self::ACTIVE_JOB,$job,false);
  }else{
   $guard=class_exists('HC_AI')?HC_AI::index_operation_guard_for_manager(0,true):new WP_Error('hc_ai_missing','AI index manager is unavailable.');
   if(is_wp_error($guard))wp_send_json_error(array('message'=>$guard->get_error_message()),409);
   list($cw,$ca)=self::conditions('',$mode,$cat);$cs='SELECT COUNT(*) FROM '.$wpdb->prefix.'hc_articles a LEFT JOIN '.self::table('sources')." s ON s.source_type='helpcenter_article' AND s.source_id=CAST(a.id AS CHAR) WHERE {$cw}";
   $total=(int)($ca?$wpdb->get_var($wpdb->prepare($cs,$ca)):$wpdb->get_var($cs));$job=self::begin_job('targeted_reindex',$total,$mode,$cat,true);if(!$job)wp_send_json_error(array('message'=>'Could not create a retry job.'));}
  list($where,$args)=self::conditions('',$mode,$cat,$after);$sql='SELECT a.id FROM '.$wpdb->prefix.'hc_articles a LEFT JOIN '.self::table('sources')." s ON s.source_type='helpcenter_article' AND s.source_id=CAST(a.id AS CHAR) WHERE {$where} ORDER BY a.id ASC LIMIT %d";$args[]=$batch;$ids=$wpdb->get_col($wpdb->prepare($sql,$args));
  $done=0;$ok=0;$fail=0;$last=$after;$error='';foreach((array)$ids as $id){
   $id=absint($id);$r=HC_AI::index_article_for_manager($id);$done++;$last=$id;
   // Renew ownership after each article. A lost lease stops before updating the job cursor.
   $renewed_retry_lock=(string)time().'|'.$retry_lock_token;
   $renewed=$wpdb->query($wpdb->prepare(
    "UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND option_value=%s",
    maybe_serialize($renewed_retry_lock),$retry_lock_key,maybe_serialize($retry_lock_value)
   ));
   if((int)$renewed!==1)wp_send_json_error(array('message'=>'This retry batch lost its lock. The database cursor was not advanced; the last article can be safely retried.'),409);
   $retry_lock_value=$renewed_retry_lock;wp_cache_delete($retry_lock_key,'options');wp_cache_delete('notoptions','options');
   if(is_wp_error($r)){$fail++;$error='Article #'.$id.': '.$r->get_error_message();if($r->get_error_code()==='hc_ai_rate_limited')break;}else $ok++;
  }
  list($rw,$ra)=self::conditions('',$mode,$cat,$last);$rs='SELECT COUNT(*) FROM '.$wpdb->prefix.'hc_articles a LEFT JOIN '.self::table('sources')." s ON s.source_type='helpcenter_article' AND s.source_id=CAST(a.id AS CHAR) WHERE {$rw}";
  $remaining=(int)($ra?$wpdb->get_var($wpdb->prepare($rs,$ra)):$wpdb->get_var($rs));$counts=$wpdb->get_row($wpdb->prepare('SELECT COUNT(*) processed,SUM(status=%s) succeeded,SUM(status IN (%s,%s)) failed FROM '.self::table('job_items').' WHERE job_id=%d','indexed','failed','retry_wait',$job),ARRAY_A);
  if(!$ids&&$remaining>0)$error='The retry query returned no rows although the remaining count is non-zero. The job was closed instead of being left active; refresh the source list and start a new retry.';
  $status=$error?'error':($remaining?'running':'complete');$now=current_time('mysql');$wpdb->update(self::table('jobs'),array('status'=>$status,'processed'=>absint($counts['processed']??0),'succeeded'=>absint($counts['succeeded']??0),'failed'=>absint($counts['failed']??0),'last_cursor'=>$last,'last_error'=>$error,'updated_at'=>$now,'completed_at'=>in_array($status,array('complete','error'),true)?$now:null),array('id'=>$job));
  if(in_array($status,array('complete','error'),true))delete_option(self::ACTIVE_JOB);
  wp_send_json_success(array('job_id'=>$job,'processed'=>$done,'succeeded'=>$ok,'failed'=>$fail,'after_id'=>$last,'remaining'=>$remaining,'status'=>$status,'message'=>$error?:($remaining?'Batch complete; more articles remain.':'Re-index job completed.')));
 }
 public static function ajax_cancel_legacy_retry(){
  self::admin_check();global $wpdb;$job_id=absint($_POST['job_id']??0);
  if(!$job_id)wp_send_json_error(array('message'=>'Choose a targeted retry job to stop.'),400);
  // Share the exact request lock used by the retry endpoint so Cancel cannot race a resume.
  $retry_lock_key='hc_ai_index_targeted_retry_lock';
  $retry_lock_token=wp_generate_password(32,false,false);
  $retry_lock_value=(string)time().'|'.$retry_lock_token;
  if(!add_option($retry_lock_key,$retry_lock_value,'','no')){
   $existing=(string)get_option($retry_lock_key,'');$parts=explode('|',$existing,2);$started=absint($parts[0]??0);
   if($started>0&&$started<time()-3600){
    $claimed=$wpdb->query($wpdb->prepare(
     "UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND option_value=%s",
     maybe_serialize($retry_lock_value),$retry_lock_key,maybe_serialize($existing)
    ));
    if((int)$claimed!==1)wp_send_json_error(array('message'=>'Another retry or cancel request acquired the lock first. Refresh Job History and try again.'),409);
    wp_cache_delete($retry_lock_key,'options');wp_cache_delete('notoptions','options');
   }else wp_send_json_error(array('message'=>'A retry request is still processing. Wait for it to finish before stopping a legacy job.'),409);
  }
  $error='';$message='';
  try{
   $row=$wpdb->get_row($wpdb->prepare('SELECT id,job_type,status,filter_mode,updated_at FROM '.self::table('jobs').' WHERE id=%d',$job_id),ARRAY_A);
   if(!$row||$row['job_type']!=='targeted_reindex'||!in_array($row['status'],array('running','queued'),true)||trim((string)$row['filter_mode'])!=='')
    $error='Only an interrupted pre-1.2 targeted retry with no saved filter can be stopped here.';
   if($error===''){
    $last_updated=strtotime((string)$row['updated_at']);
    if(!$last_updated||$last_updated>=time()-3600)
     $error='This legacy retry was updated within the last hour. It may still be processing; wait an hour from its last update before stopping it. No Pinecone vectors were changed.';
   }
   $active=absint(get_option(self::ACTIVE_JOB,0));
   if($error===''&&$active&&$active!==$job_id){
    $active_row=$wpdb->get_row($wpdb->prepare('SELECT job_type,status FROM '.self::table('jobs').' WHERE id=%d',$active),ARRAY_A);
    if($active_row&&in_array($active_row['status'],array('running','paused','error','queued'),true))
     $error='Another index job ('.$active_row['job_type'].') owns the active-job pointer. This legacy retry was not changed.';
   }
   if($error===''){
    $now=current_time('mysql');
    $updated=$wpdb->update(self::table('jobs'),array(
     'status'=>'cancelled','last_error'=>'Legacy retry stopped after upgrade because its original filter/category was not saved. No Pinecone vectors were deleted; start a new retry using the current registry filter.',
     'updated_at'=>$now,'completed_at'=>$now
    ),array('id'=>$job_id,'job_type'=>'targeted_reindex','status'=>$row['status']));
    if((int)$updated!==1)$error='The legacy retry state changed before it could be stopped. Refresh Job History and try again; no Pinecone vectors were changed.';
    elseif($active===$job_id){delete_option(self::ACTIVE_JOB);$message='Legacy retry stopped safely. No Pinecone vectors were deleted. You can now start a new retry with the desired filter.';}
    else $message='Legacy retry record closed safely. No Pinecone vectors were deleted. You can now start a new retry with the desired filter.';
   }
  }finally{
   $wpdb->query($wpdb->prepare(
    "DELETE FROM {$wpdb->options} WHERE option_name=%s AND option_value=%s",
    $retry_lock_key,maybe_serialize($retry_lock_value)
   ));
   wp_cache_delete($retry_lock_key,'options');wp_cache_delete('notoptions','options');
  }
  if($error!=='')wp_send_json_error(array('message'=>$error),409);
  wp_send_json_success(array('job_id'=>$job_id,'message'=>$message));
 }

 public static function ajax_integrity(){
  self::admin_check();global $wpdb;$join=' LEFT JOIN '.self::table('sources')." s ON s.source_type='helpcenter_article' AND s.source_id=CAST(a.id AS CHAR)";
  $sql="SELECT COUNT(*) total,SUM(s.id IS NULL OR s.status='not_indexed') not_indexed,
   SUM(s.status='indexed' AND s.source_updated_at IS NOT NULL AND s.source_updated_at>=a.updated_at) current_indexed,
   SUM(s.status='indexed' AND (s.source_updated_at IS NULL OR s.source_updated_at<a.updated_at)) outdated,
   SUM(s.status='failed') failed,SUM(s.status='retry_wait') retry_wait,SUM(s.status='unindex_pending') unindex_pending,SUM(COALESCE(s.stale_chunks,0)) stale_chunks
   FROM {$wpdb->prefix}hc_articles a {$join} WHERE ".self::live_sql('a');
  $summary=$wpdb->get_row($sql,ARRAY_A);$orphan=(int)$wpdb->get_var('SELECT COUNT(*) FROM '.self::table('sources')." s LEFT JOIN {$wpdb->prefix}hc_articles a ON a.id=CAST(s.source_id AS UNSIGNED) WHERE s.source_type='helpcenter_article' AND a.id IS NULL");
  $vector_summary=$wpdb->get_row("SELECT
   SUM(vector_health_status='verified') verified,SUM(vector_health_status='missing') missing,
   SUM(vector_health_status='mismatch') mismatch,SUM(vector_health_status='stale') stale,
   SUM(vector_health_status='source_hidden') source_hidden,SUM(vector_health_status='source_unavailable') source_unavailable,
   SUM(vector_health_status='unverifiable') unverifiable,SUM(vector_health_status='recent') recent,SUM(vector_health_status='unknown') unaudited
   FROM ".self::table('sources')." WHERE source_type IN ('helpcenter_article','helpcenter_faq','wordpress_post') AND status='indexed'",ARRAY_A);
  $extended_summary=$wpdb->get_results("SELECT source_type,COUNT(*) total,SUM(status='indexed') indexed,SUM(status='failed') failed,SUM(status='retry_wait') retry_wait,SUM(status='unindex_pending') unindex_pending FROM ".self::table('sources')." WHERE source_type IN ('helpcenter_faq','wordpress_post') GROUP BY source_type",ARRAY_A);
  $extended_counts=array();foreach((array)$extended_summary as $source_row)$extended_counts[sanitize_key((string)$source_row['source_type'])]=array_map('absint',$source_row);
  $orphaned_extended=(int)$wpdb->get_var("SELECT COUNT(*) FROM ".self::table('sources')." s LEFT JOIN {$wpdb->prefix}hc_faqs f ON s.source_type='helpcenter_faq' AND f.id=CAST(s.source_id AS UNSIGNED) LEFT JOIN {$wpdb->posts} p ON s.source_type='wordpress_post' AND p.ID=CAST(s.source_id AS UNSIGNED) WHERE (s.source_type='helpcenter_faq' AND f.id IS NULL) OR (s.source_type='wordpress_post' AND p.ID IS NULL)");
  wp_send_json_success(array('summary'=>array_map('absint',(array)$summary),'extended_sources'=>$extended_counts,'vector_health'=>array_map('absint',(array)$vector_summary),'orphaned_registry_rows'=>$orphan,'orphaned_extended_source_rows'=>$orphaned_extended,'message'=>'Local article and extended-source state plus last recorded Pinecone audit results checked. Run a fresh vector audit to verify live documents.'));
 }
 /** Start a read-only comparison between source manifests and live Pinecone documents. */
 public static function ajax_vector_audit_start(){
  self::admin_check();global $wpdb;
  if(!class_exists('HC_AI')||!HC_AI::enabled())wp_send_json_error(array('message'=>'Enable AI search and verify Pinecone settings before auditing vectors.'));
  $lock=self::acquire_job_start_lock();
  if(is_wp_error($lock))wp_send_json_error(array('message'=>$lock->get_error_message()),409);
  $error='';$job_id=0;$total=0;$snapshot=array();
  try{
   $index_job=absint(get_option(self::ACTIVE_JOB,0));
   if($index_job){
    $active=$wpdb->get_row($wpdb->prepare('SELECT job_type,status FROM '.self::table('jobs').' WHERE id=%d',$index_job),ARRAY_A);
    if($active&&in_array($active['status'],array('running','paused','error','queued'),true))
     $error='An indexing job ('.$active['job_type'].') is '.$active['status'].'. Finish or resume it before auditing the Pinecone namespace.';
   }
   if($error===''){
    $orphan=$wpdb->get_row("SELECT id,job_type,status FROM ".self::table('jobs')." WHERE job_type IN ('full_reindex','scheduled_full_reindex','targeted_reindex') AND status IN ('running','paused','queued') ORDER BY id DESC LIMIT 1",ARRAY_A);
    if($orphan)$error='Index job #'.absint($orphan['id']).' ('.$orphan['job_type'].') is '.$orphan['status'].' but has no active-job pointer. Resume it before auditing.';
   }
   if($error===''&&in_array((string)get_option('hc_ai_index_status',''),array('running','paused','error'),true))
    $error='The legacy full-index state is '.sanitize_key((string)get_option('hc_ai_index_status')).'. Resume or cancel it before auditing.';
   if($error===''){
    $retry_lock=(string)get_option('hc_ai_index_targeted_retry_lock','');
    if($retry_lock!==''){$parts=explode('|',$retry_lock,2);$started=absint($parts[0]??0);if($started>0&&$started>=time()-3600)$error='A targeted retry request is still processing. Wait for it to finish before auditing.';}
   }
   $audit_job=absint(get_option('hc_ai_index_vector_audit_active_job_id',0));
   if($error===''&&$audit_job){
    $active=$wpdb->get_row($wpdb->prepare('SELECT status FROM '.self::table('jobs').' WHERE id=%d',$audit_job),ARRAY_A);
    if($active&&$active['status']==='running')$error='A Pinecone vector audit is already running.';
    else delete_option('hc_ai_index_vector_audit_active_job_id');
   }
   if($error===''){
    $orphan_audit=$wpdb->get_var("SELECT id FROM ".self::table('jobs')." WHERE job_type='vector_audit' AND status='running' ORDER BY id DESC LIMIT 1");
    if($orphan_audit)$error='Pinecone audit job #'.absint($orphan_audit).' is already running. Reconcile it before starting another audit.';
   }
   if($error===''){
    $snapshot=HC_AI::index_audit_snapshot_for_manager();
    if(is_wp_error($snapshot))$error=$snapshot->get_error_message();
   }
   if($error===''){
    $total=(int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM '.self::table('sources')." WHERE source_type IN (%s,%s,%s) AND status=%s",'helpcenter_article','helpcenter_faq','wordpress_post','indexed'));
    $now=current_time('mysql');
    $inserted=$wpdb->insert(self::table('jobs'),array(
     'job_type'=>'vector_audit','status'=>$total?'running':'complete','total'=>$total,
     'processed'=>0,'succeeded'=>0,'failed'=>0,'last_cursor'=>0,'last_error'=>'',
     'index_dimension'=>absint($snapshot['index_dimension']??0),
     'index_total_vector_count'=>absint($snapshot['index_total_vector_count']??0),
     'namespace_vector_count'=>absint($snapshot['namespace_vector_count']??0),
     'audit_namespace'=>sanitize_text_field((string)($snapshot['audit_namespace']??'')),
     'index_fullness'=>isset($snapshot['index_fullness'])?(float)$snapshot['index_fullness']:null,
     'stats_captured_at'=>self::datetime($snapshot['stats_captured_at']??''),
     'started_at'=>$now,'updated_at'=>$now,'completed_at'=>$total?null:$now
    ));
    $job_id=(int)$wpdb->insert_id;
    if(!$inserted||!$job_id)$error='Could not create the Pinecone vector-audit job.';
    else{
     update_option('hc_ai_index_vector_audit_last_job_id',$job_id,false);
     if($total)update_option('hc_ai_index_vector_audit_active_job_id',$job_id,false);
    }
   }
  }finally{self::release_job_start_lock($lock);}
  if($error!=='')wp_send_json_error(array('message'=>$error),409);
  if(!$total)wp_send_json_success(array('job'=>array('id'=>$job_id,'status'=>'complete','total'=>0,'processed'=>0,'succeeded'=>0,'failed'=>0,'progress_percent'=>100,
   'index_dimension'=>absint($snapshot['index_dimension']??0),'index_total_vector_count'=>absint($snapshot['index_total_vector_count']??0),
   'namespace_vector_count'=>absint($snapshot['namespace_vector_count']??0),'audit_namespace'=>(string)($snapshot['audit_namespace']??''),
   'stats_captured_at'=>(string)($snapshot['stats_captured_at']??'')),'message'=>'No indexed HelpCenter article, FAQ or WordPress sources need verification. Pinecone namespace statistics were captured.'));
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
  $counts=$wpdb->get_row("SELECT COUNT(*) processed,SUM(status IN ('verified','recent','unverifiable')) succeeded,SUM(status IN ('missing','mismatch','stale','source_hidden','source_unavailable','error')) failed FROM ".self::table('job_items')." WHERE job_id=".(int)$job_id,ARRAY_A);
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
  $cursor=absint($job['last_cursor']);$batch_size=max(1,min(10,absint($batch_size)));
  $sources=$wpdb->get_results($wpdb->prepare(
   'SELECT id,source_type,source_id,title,chunks,vector_ids,content_hash,chunker_version,indexed_at FROM '.self::table('sources').
   ' WHERE source_type IN (%s,%s,%s) AND status=%s AND id>%d ORDER BY id ASC LIMIT %d',
   'helpcenter_article','helpcenter_faq','wordpress_post','indexed',$cursor,$batch_size
  ),ARRAY_A);
  if(!$sources){self::finish_vector_audit($job_id,'complete');return self::vector_audit_job_result($job_id,'Pinecone vector audit completed.');}

  $grouped=array();
  foreach($sources as $source){
   $type=sanitize_key((string)$source['source_type']);
   $id=sanitize_text_field((string)$source['source_id']);
   if(!isset($grouped[$type]))$grouped[$type]=array();
   $grouped[$type][$id]=$id;
  }
  $documents_by_source=array();
  foreach($grouped as $type=>$ids){
   $token='';$pages=0;
   do{
    $response=HC_AI::fetch_source_documents_for_audit($type,array_values($ids),$token);
    if(is_wp_error($response)){
     self::finish_vector_audit($job_id,'error',$response->get_error_message());
     return new WP_Error('hc_ai_vector_fetch',$response->get_error_message());
    }
    if(!array_key_exists('documents',$response)||!is_array($response['documents'])){
     self::finish_vector_audit($job_id,'error','Pinecone returned a successful response without a valid documents collection. No missing-vector conclusion was recorded.');
     return new WP_Error('hc_ai_vector_audit_response','Pinecone returned an unexpected document-fetch response. The audit stopped without marking documents missing.');
    }
    foreach($response['documents'] as $document_id=>$document){
     if(!is_array($document))continue;
     $document_type=sanitize_key((string)($document['source_type']??''));
     if($document_type==='')$document_type='helpcenter_article';
     $document_source_id=sanitize_text_field((string)($document['source_id']??''));
     if($document_type==='helpcenter_article'&&$document_source_id==='')$document_source_id=(string)absint($document['article_id']??0);
     if($document_source_id==='')continue;
     $key=$document_type.':'.$document_source_id;
     if(!isset($documents_by_source[$key]))$documents_by_source[$key]=array();
     $documents_by_source[$key][(string)$document_id]=$document;
    }
    $pagination=$response['pagination']??array();$token=is_array($pagination)?sanitize_text_field((string)($pagination['next']??'')):'';
    $pages++;
    if($token&&$pages>=10){
     self::finish_vector_audit($job_id,'error','Pinecone returned more than ten document-fetch pages for one source family batch. The audit stopped rather than report an incomplete comparison.');
     return new WP_Error('hc_ai_vector_audit_pages','The Pinecone fetch result exceeded the safe page limit.');
    }
   }while($token!=='');
  }

  $last_cursor=$cursor;
  foreach($sources as $source){
   $source_row_id=(int)$source['id'];$type=sanitize_key((string)$source['source_type']);$source_id=sanitize_text_field((string)$source['source_id']);
   $last_cursor=max($last_cursor,$source_row_id);$source_key=$type.':'.$source_id;
   $expected=json_decode((string)($source['vector_ids']??''),true);
   if(!is_array($expected))$expected=array();
   $expected=array_values(array_unique(array_filter(array_map('sanitize_text_field',$expected))));
   $actual_docs=$documents_by_source[$source_key]??array();$actual_ids=array_keys($actual_docs);$actual_count=count($actual_ids);
   $expected_count=count($expected)?count($expected):absint($source['chunks']);
   $missing=0;$unexpected=0;$metadata_mismatch=0;$error='';$audit_status='verified';
   $indexed_time=(string)($source['indexed_at']??'');$indexed_epoch=$indexed_time!==''?strtotime(get_gmt_from_date($indexed_time)):false;
   if($indexed_epoch&&$indexed_epoch>(time()-300)){
    $audit_status='recent';$error='Not yet verified: Pinecone may take a short time to expose a newly upserted or changed document.';
   }elseif(!$expected||trim((string)$source['chunker_version'])===''||trim((string)$source['content_hash'])===''){
    $audit_status='unverifiable';$error='The source is missing exact vector IDs, a content fingerprint or chunker-version metadata. Re-index it to enable exact document-level verification.';
   }else{
    $missing_ids=array_values(array_diff($expected,$actual_ids));$missing=count($missing_ids);
    $unexpected_ids=array_values(array_diff($actual_ids,$expected));$unexpected=count($unexpected_ids);
    $dimension=absint(HC_AI::configured_vector_dimension_for_audit());$expected_hash=(string)$source['content_hash'];$expected_chunker=(string)$source['chunker_version'];
    foreach($expected as $expected_id){
     if(!isset($actual_docs[$expected_id]))continue;
     $document=$actual_docs[$expected_id];
     if($type==='helpcenter_article'){
      if(absint($document['article_id']??0)!==absint($source_id))$metadata_mismatch++;
     }else{
      if(sanitize_key((string)($document['source_type']??''))!==$type)$metadata_mismatch++;
      if((string)($document['source_id']??'')!==$source_id)$metadata_mismatch++;
     }
     if($expected_hash!==''&&(!isset($document['content_hash'])||!hash_equals($expected_hash,(string)$document['content_hash'])))$metadata_mismatch++;
     if($expected_chunker!==''&&(!isset($document['chunker_version'])||$expected_chunker!==(string)$document['chunker_version']))$metadata_mismatch++;
     if($dimension>0&&(!isset($document['embedding_dimension'])||absint($document['embedding_dimension'])!==$dimension))$metadata_mismatch++;
    }
    if($missing>0)$audit_status='missing';elseif($unexpected>0||$metadata_mismatch>0)$audit_status='mismatch';else $audit_status='verified';
    if($audit_status==='missing')$error=$missing.' expected Pinecone document(s) were not returned.';
    elseif($audit_status==='mismatch')$error=($unexpected?'Unexpected documents: '.$unexpected.'. ':'').($metadata_mismatch?'Metadata mismatches: '.$metadata_mismatch.'.':'');
   }
   $live_fingerprint=HC_AI::live_source_fingerprint_for_audit($type,$source_id);
   if(is_array($live_fingerprint)){
    $live_status=sanitize_key((string)($live_fingerprint['status']??''));
    if($live_status==='source_hidden'){
     $audit_status='source_hidden';
     $error='The source is no longer public or no longer eligible for customer retrieval. Review and unindex its recorded vectors. '.(string)($live_fingerprint['reason']??'');
     $error.=' Pinecone comparison: '.$actual_count.' document(s) found; '.$missing.' expected ID(s) missing.';
    }elseif($live_status==='source_unavailable'){
     $audit_status='source_unavailable';
     $error='The current source could not be verified. No automatic cleanup was attempted. '.(string)($live_fingerprint['reason']??'');
    }elseif($live_status==='current'&&trim((string)($source['content_hash']??''))!==''&&!hash_equals((string)$source['content_hash'],(string)($live_fingerprint['content_hash']??''))){
     $audit_status='stale';
     $error='Live source content has changed since this registry version was indexed. Re-index this source. '.($error!==''?$error:'The saved Pinecone vectors may still match the previous source version.');
    }
   }else{
    $audit_status='source_unavailable';
    $error='The current source fingerprint could not be read. No automatic cleanup was attempted.';
   }
   $wpdb->update(self::table('sources'),array(
    'expected_vector_count'=>$expected_count,'actual_vector_count'=>$actual_count,'missing_vector_count'=>$missing,
    'unexpected_vector_count'=>$unexpected,'metadata_mismatch_count'=>$metadata_mismatch,'vector_health_status'=>$audit_status,
    'vector_audit_at'=>current_time('mysql'),'vector_health_error'=>sanitize_textarea_field($error),'checked_at'=>current_time('mysql')
   ),array('id'=>$source_row_id));
   $wpdb->replace(self::table('job_items'),array(
    'job_id'=>$job_id,'source_type'=>$type,'source_id'=>$source_id,'status'=>$audit_status,
    'attempts'=>1,'error'=>sanitize_textarea_field($error),'updated_at'=>current_time('mysql')
   ));
  }
  $now=current_time('mysql');
  $counts=$wpdb->get_row(
   "SELECT COUNT(*) processed,SUM(status IN ('verified','recent','unverifiable')) succeeded,SUM(status IN ('missing','mismatch','stale','source_hidden','source_unavailable','error')) failed FROM ".self::table('job_items')." WHERE job_id=".(int)$job_id,
   ARRAY_A
  );
  $remaining=(int)$wpdb->get_var($wpdb->prepare(
   'SELECT COUNT(*) FROM '.self::table('sources').' WHERE source_type IN (%s,%s,%s) AND status=%s AND id>%d',
   'helpcenter_article','helpcenter_faq','wordpress_post','indexed',$last_cursor
  ));
  $status=$remaining>0?'running':'complete';
  $wpdb->update(self::table('jobs'),array(
   'status'=>$status,'processed'=>absint($counts['processed']??0),'succeeded'=>absint($counts['succeeded']??0),
   'failed'=>absint($counts['failed']??0),'last_cursor'=>$last_cursor,'updated_at'=>$now,'completed_at'=>$status==='complete'?$now:null
  ),array('id'=>$job_id));
  if($status==='complete'){delete_option('hc_ai_index_vector_audit_active_job_id');wp_clear_scheduled_hook('hc_ai_vector_audit_batch');}
  elseif(!wp_next_scheduled('hc_ai_vector_audit_batch'))wp_schedule_single_event(time()+15,'hc_ai_vector_audit_batch');
  return self::vector_audit_job_result($job_id,$status==='complete'?'Pinecone vector audit completed.':'Pinecone vector audit batch completed; more sources remain.');
 }

 private static function vector_audit_job_result($job_id,$message=''){
  global $wpdb;$job=$wpdb->get_row($wpdb->prepare('SELECT id,status,total,processed,succeeded,failed,last_cursor,last_error,started_at,updated_at,completed_at,index_dimension,index_total_vector_count,namespace_vector_count,audit_namespace,index_fullness,stats_captured_at FROM '.self::table('jobs').' WHERE id=%d',$job_id),ARRAY_A);
  if(!$job)return array('job'=>null,'problems'=>array(),'message'=>$message);
  $job['progress_percent']=absint($job['total'])>0?(int)floor(absint($job['processed'])*100/absint($job['total'])):100;
  $health=$wpdb->get_row(
   "SELECT SUM(status='verified') verified,SUM(status='recent') recent,SUM(status='unverifiable') unverifiable,SUM(status='missing') missing,SUM(status='mismatch') mismatch,SUM(status='stale') stale,SUM(status='source_hidden') source_hidden,SUM(status='source_unavailable') source_unavailable,SUM(status='error') error FROM ".self::table('job_items')." WHERE job_id=".(int)$job_id,
   ARRAY_A
  );
  foreach(array('verified','recent','unverifiable','missing','mismatch','stale','source_hidden','source_unavailable','error') as $health_key)$job[$health_key.'_count']=absint($health[$health_key]??0);
  $problems=$wpdb->get_results($wpdb->prepare('SELECT source_type,source_id,status,error,updated_at FROM '.self::table('job_items').' WHERE job_id=%d AND status IN (%s,%s,%s,%s,%s,%s) ORDER BY updated_at DESC LIMIT 12',$job_id,'missing','mismatch','stale','source_hidden','source_unavailable','error'),ARRAY_A);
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
