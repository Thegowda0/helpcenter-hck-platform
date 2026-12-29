<?php
/**
 * Contextual documentation registry and reusable help-link renderer.
 * Documentation IDs are stable URL anchors; keep them backwards compatible.
 */
if (!defined('ABSPATH')) exit;

final class HC_Documentation {
    public static function url($topic = '') {
        $url = home_url('/helpcenter/admin/documentation/');
        return $topic !== '' ? $url . '#hc-doc-' . sanitize_title($topic) : $url;
    }

    public static function help_icon($topic, $label = 'More information') {
        $topic = sanitize_title($topic);
        return '<a class="hc-doc-help" href="' . esc_url(self::url($topic)) . '" aria-label="' . esc_attr($label) . '" title="' . esc_attr($label) . '"><i class="fa-solid fa-circle-info" aria-hidden="true"></i></a>';
    }

    public static function topics() {
        return array(
            array('id'=>'start-here','group'=>'Getting started','title'=>'Start here: how the platform fits together','summary'=>'Understand the two products, the shared agent layer, and the safest setup order.','purpose'=>'The plugin contains two distinct customer-support products: HelpCenter and HCK Tickets. They share selected staff identity, availability and workload coordination, but keep their own customer routes, records, queues and transcripts.','setup'=>array('Install and activate the combined plugin ZIP.','Confirm that no legacy theme loader or duplicate HelpCenter plugin is active.','Open Support Overview and complete the configuration checks for each integration.','Create a test agent and verify the correct product permissions before inviting customers.'),'caution'=>'Do not delete legacy tables or switch storage backends just because an integration has been provisioned.'),
            array('id'=>'architecture','group'=>'Getting started','title'=>'System architecture and data ownership','summary'=>'What each subsystem owns and how requests move through the platform.','purpose'=>'WordPress and MySQL remain the authoritative identity and write layer in the current architecture. HelpCenter owns knowledge articles, FAQs and AI conversations. HCK owns tickets and its ticket transcripts. Ably provides realtime delivery; Cloudflare currently provides private file storage and an optional, guarded transcript-read mirror.','setup'=>array('Use HelpCenter for knowledge content, bot conversations and live HelpCenter support.','Use HCK for ticket lifecycle, customer ticket portal and ticket-specific SLA/history.','Use Support Overview for shared operational settings and agent workload.','Treat external integrations as optional until their health checks pass.')),
            array('id'=>'knowledge-base','group'=>'Knowledge & AI','title'=>'Knowledge Base: articles, categories and FAQs','summary'=>'Create and maintain the content the search and AI systems can use.','purpose'=>'Articles, categories and FAQs are managed as separate content types. Published content is displayed to visitors and can be eligible for AI indexing according to source and indexing settings.','setup'=>array('Create categories before assigning articles where practical.','Write articles with clear titles, headings and actionable steps.','Review publication status and canonical URLs.','Use revisions to inspect or restore earlier editorial content.')),
            array('id'=>'ai-providers','group'=>'Knowledge & AI','title'=>'AI providers and model configuration','summary'=>'Choose and configure supported AI and embedding providers.','purpose'=>'The AI platform connects configured providers to chat generation, embeddings and retrieval workflows. Chat model and embedding model are separate choices; their limits, dimensions and supported APIs must match the selected provider.','setup'=>array('Open Support Overview → AI configuration.','Choose the provider and model for each capability.','Enter credentials in the protected settings fields; never put secrets in source code or public documentation.','Run the available connection/model checks and send a controlled test prompt.')),
            array('id'=>'sources','group'=>'Knowledge & AI','title'=>'Knowledge sources and source eligibility','summary'=>'Which records can be indexed and how source changes are detected.','purpose'=>'The source registry identifies supported content families and tracks their live source identity/fingerprint. Eligibility is evaluated before indexing and retrieval; a source can exist in WordPress without being eligible for AI answers.','setup'=>array('Review the enabled source families in AI Index Manager.','Confirm public/published state and source-specific eligibility.','Preview a source before indexing it.','Re-index changed content when its fingerprint or content version changes.')),
            array('id'=>'indexing','group'=>'Knowledge & AI','title'=>'AI Index Manager: full indexing and batches','summary'=>'Index all eligible sources safely, including large collections.','purpose'=>'The Index Manager processes eligible sources in bounded, resumable jobs. Job state, cursor, ownership and progress are persisted so a long run can continue after a request ends.','setup'=>array('Open Support Overview → AI Index.','Run a source preview and check the estimated eligible count.','Start a full index and allow scheduled/worker batches to continue.','Monitor processed, skipped, failed and remaining counts; use resume after a recoverable interruption.','Use targeted retry for failed sources and verify the final registry status.')),
            array('id'=>'reindex-unindex','group'=>'Knowledge & AI','title'=>'Re-index, retry and unindex safely','summary'=>'Refresh changed content without accidentally removing good vectors.','purpose'=>'Re-index refreshes the vector representation of a source. Retry is for a failed or interrupted item. Unindex removes the managed vector representation only when the source is tracked and the operation is authorized. These actions are not interchangeable.','setup'=>array('Inspect the source row and its last indexing error first.','Use retry for transient failures; use re-index when source content changed.','Review the preview/count before bulk operations.','Run a read-only vector audit after major changes.')),
            array('id'=>'vector-audit','group'=>'Knowledge & AI','title'=>'Pinecone namespace health and vector audit','summary'=>'Understand missing, extra, mismatched and delayed vectors.','purpose'=>'The audit compares the local source registry with vector-store evidence. Pinecone statistics and document-level checks can be eventually consistent, so an immediate mismatch is not always proof of permanent data loss.','setup'=>array('Confirm the configured index, namespace and embedding dimension.','Capture namespace/index statistics.','Run the document-level audit where supported.','Review missing, unexpected and metadata-mismatch counts before taking corrective action.','Repeat the audit after the provider consistency window if results may be delayed.'),'caution'=>'An audit is diagnostic. Do not delete vectors or reset an index simply to clear a warning.'),
            array('id'=>'rag','group'=>'Knowledge & AI','title'=>'RAG retrieval, ranking and answer grounding','summary'=>'How the bot finds relevant site knowledge and forms an answer.','purpose'=>'Retrieval-augmented generation searches eligible indexed content, ranks evidence and supplies selected chunks to the language model. The bot should answer from verified site evidence and preserve source citations; low-confidence retrieval should not be presented as certainty.','setup'=>array('Keep the source corpus current and audit index health.','Tune retrieval and reranking thresholds using representative questions.','Use golden-question benchmarks and inspect failed topics.','Review citation accuracy and fallback/handoff behaviour after changing prompts or thresholds.')),
            array('id'=>'cache','group'=>'Knowledge & AI','title'=>'Semantic Q&A cache and cache invalidation','summary'=>'Why repeated questions can be faster and how stale answers are prevented.','purpose'=>'The semantic cache can reuse a previously verified answer when similarity and source freshness requirements pass. Cached answers must be invalidated when referenced source content changes.','setup'=>array('Enable only after the underlying retrieval and citation path is healthy.','Check similarity threshold and the namespace used by the cache.','Verify source-change invalidation and cache hit/miss diagnostics.','Disable the cache temporarily when debugging a retrieval regression.')),
            array('id'=>'bot-customization','group'=>'Knowledge & AI','title'=>'Bot customization and customer chat appearance','summary'=>'Configure identity, theme, palette, welcome text and chat behaviour.','purpose'=>'Saved backend customization is intended to be the source of truth for the customer widget. Preview the visitor experience after changing theme, identity, bubble colours or launcher settings.','setup'=>array('Open the Bot Customization section.','Set bot name, avatar, welcome message and theme.','Adjust visitor, bot and agent bubble styling.','Use desktop and mobile previews, then save and test on the public HelpCenter page.')),
            array('id'=>'support-operations','group'=>'Support operations','title'=>'Support Overview / Command Center','summary'=>'The central workspace for configuration, teams, workload and operations.','purpose'=>'Support Overview is the unified supervisor workspace. It brings together HelpCenter and HCK operations without merging their customer records or ticket transcripts.','setup'=>array('Open /support-operations/ as an administrator or authorized supervisor.','Use the left navigation to select the relevant product or configuration area.','Save settings in their own product section and verify the saved state.','Use the status/health panels to confirm integrations before enabling dependent workflows.')),
            array('id'=>'agents','group'=>'Support operations','title'=>'Agents, roles, availability and capacity','summary'=>'Manage who can access each product and how much work they can hold.','purpose'=>'Agent identity is shared where appropriate, but product permissions and ticket ownership remain product-specific. Capacity checks protect assignment, claim and reopen operations from overfilling an agent.','setup'=>array('Create or invite an agent and assign only the required roles.','Confirm HelpCenter and HCK handling permissions separately.','Set availability and capacity policies.','Test assignment with a non-production ticket/conversation.')),
            array('id'=>'queues','group'=>'Support operations','title'=>'Queues, assignment and handoff policies','summary'=>'Understand manual assignment, auto assignment and bot-to-human handoff.','purpose'=>'Queue policy determines whether new work waits for manual assignment or is assigned automatically. Human handoff can wait for an agent or follow configured timeout behaviour.','setup'=>array('Review HelpCenter and HCK assignment settings independently.','Choose manual or automatic assignment for each product.','Set handoff timeout and fallback behaviour.','Test a customer escalation and confirm the resulting owner and audit history.')),
            array('id'=>'agent-desk','group'=>'Support operations','title'=>'Agent Desk: conversations, replies and private notes','summary'=>'How agents work with live HelpCenter conversations and HCK tickets.','purpose'=>'The Agent Desk displays customer context, transcript, assignment and available actions. Public replies are visible to the customer; private notes are internal and must never be sent as customer messages.','setup'=>array('Sign in through the Support Agent portal.','Open an assigned conversation or ticket and verify its product/status.','Use public reply for customer communication and private note for internal context.','Confirm attachments and message delivery state before closing the item.')),
            array('id'=>'realtime','group'=>'Support operations','title'=>'Realtime messaging, typing and presence','summary'=>'How Ably and fallback synchronization keep conversations current.','purpose'=>'Ably is used for low-latency events. Durable records remain in the database; realtime events notify connected clients and should not be treated as the only copy of a message. HTTP synchronization/recovery paths help reconcile missed events.','setup'=>array('Configure Ably credentials and required channel capabilities.','Run connection and publish/subscribe diagnostics.','Test two separate browser sessions.','Check database transcript persistence when investigating a missing realtime event.')),
            array('id'=>'notifications','group'=>'Support operations','title'=>'Email, browser and in-app notifications','summary'=>'Configure notification recipients, permissions, sounds and delivery checks.','purpose'=>'Notification channels have separate permission and delivery requirements. A deliberately disabled channel or missing recipient can result in a skipped notification; that does not mean the underlying ticket or message was skipped.','setup'=>array('Review event toggles and recipient rules.','Verify sender/from settings and agent/customer addresses.','Grant browser notification permission where required.','Use preview/test controls and inspect delivery/outbox diagnostics.')),
            array('id'=>'hck-tickets','group'=>'HCK tickets','title'=>'HCK ticket lifecycle and customer portal','summary'=>'Create, assign, reply, prioritize, close and reopen HCK tickets.','purpose'=>'HCK is the dedicated ticket product with its own ticket table, customer portal, transcript and lifecycle. Ticket state changes should be auditable and must respect role and capacity checks.','setup'=>array('Configure ticket categories, statuses, customer access and email templates.','Create a test ticket from the customer portal.','Assign it to an eligible HCK agent and send a public reply.','Test private notes, attachments, close and reopen policies.')),
            array('id'=>'sla','group'=>'HCK tickets','title'=>'SLA, reminders and automatic closure','summary'=>'How service targets and scheduled ticket actions are configured.','purpose'=>'SLA settings define target intervals and escalation/reminder behaviour. Scheduled automation depends on reliable WordPress/server cron execution and valid lifecycle conditions.','setup'=>array('Set business hours and target response/resolution intervals.','Configure reminder and auto-close rules with valid combinations.','Verify cron is running and inspect dispatch history.','Test with a dedicated ticket before enabling aggressive automation.')),
            array('id'=>'cloudflare','group'=>'Infrastructure','title'=>'Cloudflare Worker, D1, R2 and queues','summary'=>'Set up infrastructure safely and understand what is and is not migrated.','purpose'=>'Cloudflare provisioning and live-data mirroring are separate from enabling R2 attachment storage or D1 transcript reads. In the current shadow phase, WordPress/MySQL remains authoritative for writes and the mirror can fall back to MySQL.','setup'=>array('Enter a scoped Cloudflare API token and account ID in the infrastructure settings.','Provision or verify the Worker, D1 database, R2 bucket and queues.','Start/resume shadow migration and flush pending outbox events.','Verify counts and sample checksums before enabling transcript reads.','Use the rollback control to return reads to MySQL if health degrades.'),'caution'=>'Never publish API tokens, Worker secrets, signed attachment URLs or private R2 object keys.'),
            array('id'=>'attachments','group'=>'Infrastructure','title'=>'Attachments, private files and retention','summary'=>'How customer uploads are staged, stored, downloaded and cleaned up.','purpose'=>'Attachments use ownership and access checks. Depending on configuration, objects may be stored locally or in private R2 storage. Cleanup must preserve files referenced by durable ticket/message records.','setup'=>array('Configure allowed file types, size limits and storage destination.','Test upload, preview and download as both customer and agent.','Confirm private files are not publicly enumerable.','Review retention and orphan cleanup logs before changing retention windows.')),
            array('id'=>'security','group'=>'Administration','title'=>'Security, permissions, secrets and safe operations','summary'=>'Important safety rules for administrators and maintainers.','purpose'=>'The platform uses WordPress capabilities, product-specific authorization, nonces, transactional writes and guarded external integrations. Do not bypass these controls when customizing or diagnosing the system.','setup'=>array('Use least-privilege administrator and supervisor accounts.','Keep provider credentials in protected settings, not GitHub or browser code.','Use staging for risky bulk operations and schema changes.','Back up the database and files before maintenance.','Keep plugin, PHP and WordPress versions within supported requirements.')),
            array('id'=>'troubleshooting','group'=>'Administration','title'=>'Troubleshooting and diagnostics','summary'=>'A safe order for investigating common failures.','purpose'=>'Start with the narrowest relevant diagnostic: page load, permissions, database schema, provider health, queue state, then realtime/browser behaviour. Preserve logs and identifiers when escalating.','setup'=>array('Record the affected page, user role, timestamp and exact error.','Check plugin version and whether CI/release checks passed.','Use the relevant health/audit panel and inspect server PHP logs.','Do not repeatedly click destructive actions or reset an index to clear an error.','Retest the original workflow after applying a fix.')),
            array('id'=>'developer-reference','group'=>'Developer reference','title'=>'Developer reference: classes, hooks and extension points','summary'=>'How the codebase is organized and where to extend it safely.','purpose'=>'Core PHP classes are grouped under helpcenter/ and hck-ticket/. The main plugin bootstrap loads the modules; rewrite/router files map requests to templates; AJAX handlers enforce capability and nonce checks. Tests under the repository tests/ directory protect critical behaviours.','setup'=>array('Start with the plugin bootstrap and the relevant module loader.','Trace the route or AJAX action to its handler, then to persistence and rendering.','Preserve separate HelpCenter and HCK data models and permission checks.','Add a focused regression test for every bug fix or new workflow.','Update this guide when adding a setting, route, AJAX action, scheduled event or user-facing control.')),
        );
    }

    /**
     * Build a live technical inventory from the classes and functions loaded by this plugin.
     * This is an index, not a substitute for human-written behavioural documentation.
     */
    public static function api_inventory() {
        $inventory = array('classes'=>array(),'functions'=>array());
        foreach (get_declared_classes() as $class_name) {
            if (!preg_match('/^(HC_|HCK_)/', $class_name)) continue;
            try {
                $reflection = new ReflectionClass($class_name);
                $methods = array();
                foreach ($reflection->getMethods() as $method) {
                    if ($method->getDeclaringClass()->getName() !== $class_name) continue;
                    $methods[] = array(
                        'name'=>$method->getName(),
                        'visibility'=>$method->isPublic() ? 'public' : ($method->isProtected() ? 'protected' : 'private'),
                        'static'=>$method->isStatic(),
                        'summary'=>self::doc_summary($method->getDocComment()),
                        'line'=>$method->getStartLine(),
                    );
                }
                usort($methods, function($a,$b){ return strcasecmp($a['name'],$b['name']); });
                $inventory['classes'][] = array('name'=>$class_name,'file'=>str_replace(ABSPATH,'',$reflection->getFileName() ?: ''),'methods'=>$methods);
            } catch (Throwable $e) {
                continue;
            }
        }
        usort($inventory['classes'], function($a,$b){ return strcasecmp($a['name'],$b['name']); });
        $functions = get_defined_functions();
        foreach (($functions['user'] ?? array()) as $function_name) {
            if (!preg_match('/^(hc_|hck_|hc_platform_)/i', $function_name)) continue;
            try {
                $reflection = new ReflectionFunction($function_name);
                $inventory['functions'][] = array(
                    'name'=>$function_name,
                    'file'=>str_replace(ABSPATH,'',$reflection->getFileName() ?: ''),
                    'line'=>$reflection->getStartLine(),
                    'summary'=>self::doc_summary($reflection->getDocComment()),
                    'parameters'=>array_map(function($parameter){ return '
        foreach (self::topics() as $topic) if ($topic['id'] === sanitize_title($id)) return $topic;
        return null;
    }
}
.$parameter->getName().($parameter->isOptional() ? ' (optional)' : ''); }, $reflection->getParameters()),
                );
            } catch (Throwable $e) {
                continue;
            }
        }
        usort($inventory['functions'], function($a,$b){ return strcasecmp($a['name'],$b['name']); });
        return $inventory;
    }

    private static function doc_summary($comment) {
        $comment = trim(preg_replace('/^\\s*\\/\\*\\*?|\\*\\/\\s*$/', '', (string) $comment));
        if ($comment === '') return 'No inline description yet. See the related module guide and source.';
        $lines = preg_split('/\\R/', $comment);
        foreach ($lines as $line) {
            $line = trim(preg_replace('/^\\s*\\*\\s?/', '', $line));
            if ($line !== '' && $line[0] !== '@') return sanitize_text_field($line);
        }
        return 'See source documentation.';
    }

    public static function topic($id) {
        foreach (self::topics() as $topic) if ($topic['id'] === sanitize_title($id)) return $topic;
        return null;
    }
}
