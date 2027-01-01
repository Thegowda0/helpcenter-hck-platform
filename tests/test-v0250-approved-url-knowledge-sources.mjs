import assert from 'node:assert/strict';
import fs from 'node:fs';

const read=(path)=>fs.readFileSync(new URL('../'+path,import.meta.url),'utf8');
const root='helpcenter-hck-platform/';
const ai=read(root+'helpcenter/class-hc-ai.php');
const rag=read(root+'helpcenter/class-hc-ai-upgrades.php');
const platform=read(root+'helpcenter/class-hc-ai-platform.php');
const ui=read(root+'helpcenter/admin/operations/config-ai-knowledgebase.php');
const plugin=read(root+'helpcenter-hck-platform.php');

assert.ok(ai.includes("wp_ajax_hc_ai_index_approved_url"),'Approved URL ingestion is registered as an administrator AJAX action.');
const urlStart=ai.indexOf('private static function normalize_approved_source_url(');
const urlEnd=ai.indexOf('public static function get_manual_training_record(',urlStart);
assert.ok(urlStart>=0&&urlEnd>urlStart,'A dedicated approved URL validator exists.');
const urlValidator=ai.slice(urlStart,urlEnd);
assert.ok(urlValidator.includes("!== 'https'")||urlValidator.includes("!=='https'"),'Only HTTPS URLs can be approved.');
assert.ok(urlValidator.includes("isset($parts['user'])||isset($parts['pass'])"),'URL user/password credentials are rejected.');
assert.ok(urlValidator.includes("(int)$parts['port']!==443"),'Non-standard HTTPS ports are rejected.');
assert.ok(urlValidator.includes('token|secret|password|passwd|auth|session|signature|jwt|bearer'),'Sensitive query parameter names are rejected.');
assert.ok(urlValidator.includes('(^|[_-])key($|[_-])'),'Generic key query parameters are rejected as credential-bearing URLs.');

const fetchStart=ai.indexOf('private static function fetch_approved_url_content(');
const fetchEnd=ai.indexOf('public static function index_approved_url()',fetchStart);
assert.ok(fetchStart>=0&&fetchEnd>fetchStart,'Approved URL page fetcher exists.');
const fetcher=ai.slice(fetchStart,fetchEnd);
assert.ok(fetcher.includes('wp_safe_remote_get('),'URL fetching uses WordPress safe HTTP, not a direct arbitrary request.');
assert.ok(fetcher.includes("'redirection'=>0"),'Redirects are not followed implicitly.');
assert.ok(fetcher.includes("'reject_unsafe_urls'=>true"),'WordPress unsafe/local URL rejection is enabled.');
assert.ok(fetcher.includes("'limit_response_size'=>1572864"),'Downloads are bounded to 1.5 MB.');
assert.ok(fetcher.includes("array('text/html','text/plain')"),'Only HTML and plain text content types are accepted.');
assert.ok(fetcher.includes("application/pdf"),'PDF URLs receive an explicit unsupported-parser error, not a false successful index.');
assert.ok(fetcher.includes('LIBXML_NONET'),'HTML parsing blocks network access to external XML entities/resources.');
assert.ok(fetcher.includes('//script|//style|//noscript|//nav|//footer|//aside|//form|//iframe'),'Executable/navigation/form markup is removed before text extraction.');
assert.ok(fetcher.includes("mb_strlen($body_text)>20000"),'Pages exceeding the 20,000-character embedding budget are rejected rather than silently truncated.');
assert.ok(fetcher.includes('fewer than 100 characters'),'Very thin pages are rejected rather than indexed as useful knowledge.');

const recordStart=ai.indexOf('public static function approved_url_training_records_for_retrieval(');
const recordEnd=ai.indexOf('public static function is_current_approved_url_training(',recordStart);
const recordReader=ai.slice(recordStart,recordEnd);
assert.ok(recordReader.includes("($row['source_type']??'')!=='approved_url'"),'Only approved URL records are returned to RAG.');
assert.ok(recordReader.includes("($row['status']??'')!=='indexed'"),'Indexing and pending-delete approved URL rows cannot enter RAG.');
assert.ok(recordReader.includes("preg_match('/^[a-f0-9]{64}$/',$hash)"),'Approved URL records require a stored SHA-256 content fingerprint.');
assert.ok(recordReader.includes("($row['chunker_version']??'')!=='manual-url-v1'"),'Approved URL source records must carry the known URL-ingestion chunker version.');

const indexStart=ai.indexOf('public static function index_approved_url()');
const indexEnd=ai.indexOf('public static function index_article_for_manager(',indexStart);
assert.ok(indexStart>=0&&indexEnd>indexStart,'Approved URL indexing endpoint exists.');
const indexer=ai.slice(indexStart,indexEnd);
assert.ok(indexer.indexOf("'status'=>'indexing'")<indexer.indexOf("'/documents/upsert'"),'A local non-retrievable reservation is saved before the Pinecone upsert.');
assert.ok(indexer.includes("'content_type'=>'manual','source_type'=>'approved_url'"),'Approved URL vectors use the existing manual-knowledge content family with an explicit approved_url source type.');
assert.ok(indexer.includes("'chunker_version'=>'manual-url-v1'"),'Approved URL vectors use their explicit ingestion chunker version.');
assert.ok(indexer.includes("if(count($items)>=300)"),'The source library enforces its 300-record cap without silently dropping older vector records.');
assert.ok(indexer.includes("'training_id'=>$id")&&indexer.includes("'content_hash'=>$content_hash")&&indexer.includes("'url'=>$url"),'Each URL vector carries the stable training ID, URL and content fingerprint.');
assert.ok(indexer.includes("$accepted!==count($vectors)"),'Partial Pinecone acceptance is not reported as a successful URL index.');
assert.ok(indexer.includes("array('ids'=>$vector_ids)"),'Failed/partial URL upserts attempt exact-ID cleanup only.');
assert.ok(indexer.includes("'status']='unindex_pending'"),'Unconfirmed partial cleanup remains visible and excluded from retrieval.');
assert.ok(indexer.includes("$row['status']='indexed'"),'Source status is persisted only after the full Pinecone upsert is accepted.');
assert.ok(indexer.includes("self::is_current_approved_url_training($id,$url,$content_hash)"),'The source is marked successful only when its local approved record matches the URL and fingerprint.');
assert.ok(indexer.includes("Replacement indexed, but old-vector cleanup failed"),'When replacing a URL, old vectors are deleted only after the replacement is accepted and failures remain pending.');

const urlCitationStart=ai.indexOf('public static function is_current_public_extended_source_url($url)');
const urlCitationEnd=ai.indexOf('public static function validate_extended_sources_for_retrieval',urlCitationStart);
const urlCitation=ai.slice(urlCitationStart,urlCitationEnd);
assert.ok(urlCitation.indexOf('self::normalize_approved_source_url($url)')<urlCitation.indexOf('self::same_site_public_url($url)'), 'External URL citations are checked against the explicit allowlist before same-site FAQ/WP URL validation.');
assert.ok(urlCitation.includes("($row['status']??'')==='indexed'"),'External approved URL citation is allowed only while its source record is indexed.');
assert.ok(urlCitation.includes("self::normalize_approved_source_url($row['url']??'')===$approved_url"),'The citation URL must exactly match the indexed approved URL record.');

const liveStart=rag.indexOf('private static function live_article_hits(');
const liveEnd=rag.indexOf('private static function keyword_article_hits(',liveStart);
const live=rag.slice(liveStart,liveEnd);
assert.ok(live.includes('approved_url_training_records_for_retrieval'),'Pinecone manual URL hits are matched against the local approved URL registry.');
assert.ok(live.includes("(string) ($fields['chunker_version'] ?? '') !== 'manual-url-v1'"),'RAG excludes approved URL vectors with an unknown chunker version.');
assert.ok(live.includes("$hit['_hc_approved_url_verified'] = true"),'The live RAG filter marks only matching URL records as approved.');
assert.ok(live.includes("$fields['url'] = '';"),'Legacy manual text is forced to remain URL-less; vector metadata cannot add an arbitrary citation.');
assert.ok(live.includes("($row['status']??'')==='indexed'")||live.includes('approved_manual_current'),'Only indexed URL records are returned as approved current sources.');

const queryStart=rag.indexOf('private static function query_once(');
const queryEnd=rag.indexOf('private static function ',queryStart+30);
const query=rag.slice(queryStart,queryEnd);
assert.ok(query.includes("sanitize_key((string) ($meta['source_type'] ?? ''))"),'RAG compatibility checks the manual source subtype.');
assert.ok(query.includes("empty($hit['_hc_approved_url_verified'])"),'An approved URL vector is rejected unless the live source filter verified it.');
assert.ok(query.includes('is_current_approved_url_training('),'RAG rechecks the exact URL and content hash before accepting the manual URL passage.');
assert.ok(query.includes("(string) ($meta['chunker_version'] ?? '') !== 'manual-url-v1'"),'RAG requires the approved URL ingestion chunker on each vector.');

const retrievalStart=ai.indexOf('public static function test_retrieval()');
const retrievalEnd=ai.indexOf('private static function set_article_manifest',retrievalStart);
const retrieval=ai.slice(retrievalStart,retrievalEnd);
assert.ok(retrieval.includes("$approved_manual?'Approved URL'"),'Admin retrieval diagnostics identify approved URL passages distinctly.');
assert.ok(retrieval.includes("'url'=>$approved_manual?$url:($manual?'':$url)"),'Admin retrieval diagnostics reveal a link only for the verified approved URL source.');
assert.ok(platform.includes('HC_AI::is_current_public_extended_source_url($url)'),'Conversation citation validation uses the approved URL allowlist as part of the public knowledge URL gate.');

assert.ok(ui.includes('id="hcAiApprovedUrl"'),'Operations UI includes an approved HTTPS URL field.');
assert.ok(ui.includes('id="hcAiIndexApprovedUrl"'),'Operations UI includes a dedicated Fetch & Index action.');
assert.ok(ui.includes('hc_ai_index_approved_url'),'Frontend action posts to the dedicated admin endpoint.');
assert.ok(ui.includes('PDF URLs are not indexed by this control'),'The UI explains the real PDF parser limitation.');
assert.ok(ui.includes("esc_url($tr['url'])"),'The manual source list renders approved URL links with URL escaping.');
assert.ok(ui.includes('PDF text into Manual Knowledge'),'The UI provides an honest supported fallback for PDF content.');

const header=(plugin.match(/^\s*\* Version:\s*([^\s]+)/m)||[])[1]||'';
const runtime=(plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/)||[])[1]||'';
assert.match(header, /^\d+\.\d+\.\d+$/);
assert.equal(runtime,header);
console.log('PASS: v0.2.50 approved HTTPS URL ingestion, safe extraction, vector cleanup, RAG allowlisting, citations and Operations UI.');
