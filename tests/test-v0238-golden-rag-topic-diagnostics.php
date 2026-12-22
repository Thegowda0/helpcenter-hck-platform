<?php
/**
 * Pure regression tests for topic and expected-article Golden Dataset diagnostics.
 * Run from the repository root with: php tests/test-v0238-golden-rag-topic-diagnostics.php
 */
define('ABSPATH', __DIR__ . '/../');
require_once __DIR__ . '/../helpcenter-hck-platform/helpcenter/class-hc-ai-upgrades.php';

$check = function($condition, $message) {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "PASS: {$message}\n";
};

$cases = array(
    array('topic' => 'Account access', 'expected_article_id' => 101, 'expected' => 'Article #101 · Password reset', 'rank' => 1, 'initial_rank' => 1, 'top_score' => 0.62, 'crag_pass' => 1, 'rewrite_count' => 0),
    array('topic' => 'account access', 'expected_article_id' => 101, 'expected' => 'Article #101 · Password reset', 'rank' => 0, 'initial_rank' => 0, 'top_score' => 0.25, 'crag_pass' => 2, 'rewrite_count' => 1),
    array('topic' => 'Billing', 'expected_article_id' => 202, 'expected' => 'Article #202 · Billing details', 'rank' => 0, 'initial_rank' => 0, 'top_score' => 0.21, 'crag_pass' => 2, 'rewrite_count' => 1),
    array('topic' => 'billing', 'expected_article_id' => 202, 'expected' => 'Article #202 · Billing details', 'rank' => 2, 'initial_rank' => 0, 'top_score' => 0.48, 'crag_pass' => 2, 'rewrite_count' => 2),
    array('topic' => 'Shipping', 'expected_article_id' => 303, 'expected' => 'Article #303 · Delivery information', 'rank' => 1, 'initial_rank' => 1, 'top_score' => 0.58, 'crag_pass' => 1, 'rewrite_count' => 0)
);

$report = HC_RAG_Enhancements::calculate_benchmark_segments($cases, 0.35, 4);
$topics = array();
foreach ($report['topics'] as $topic) $topics[strtolower($topic['topic'])] = $topic;
$check(count($report['topics']) === 3, 'topic labels are grouped case-insensitively');
$check($topics['account access']['cases'] === 2 && $topics['account access']['hits'] === 1 && $topics['account access']['accuracy'] === 0.5, 'topic summary reports case count and hit rate');
$check($topics['billing']['crag_initial_misses'] === 2 && $topics['billing']['crag_recovered'] === 1 && $topics['billing']['crag_persisted_misses'] === 1, 'topic summary separates CRAG recoveries from unresolved misses');
$check($topics['shipping']['accuracy'] === 1.0, 'well-performing topic remains visible');

$articles = array();
foreach ($report['article_gaps'] as $article) $articles[$article['expected_article_id']] = $article;
$check(count($report['article_gaps']) === 3, 'expected article diagnostics are grouped by published target ID');
$check($articles[101]['cases'] === 2 && $articles[101]['hits'] === 1 && $articles[101]['misses'] === 1, 'article gap report identifies repeatedly missed targets');
$check($articles[202]['crag_recovered'] === 1 && $articles[202]['crag_persisted_misses'] === 1, 'article report preserves recovery outcome details');
$check($report['article_gaps'][count($report['article_gaps']) - 1]['expected_article_id'] === 303, 'article results are ordered with weakest hit rates first');

$recovery = HC_RAG_Enhancements::calculate_benchmark_metrics(array(
    array('rank' => 1, 'initial_rank' => 1, 'crag_pass' => 2, 'rewrite_count' => 1, 'top_score' => 0.6),
    array('rank' => 2, 'initial_rank' => 0, 'crag_pass' => 2, 'rewrite_count' => 1, 'top_score' => 0.5),
    array('rank' => 0, 'initial_rank' => 0, 'crag_pass' => 2, 'rewrite_count' => 2, 'top_score' => 0.2)
), 0.35, 4);
$check($recovery['second_pass_count'] === 3, 'executed rewrite passes remain visible in the attempt count');
$skipped = HC_RAG_Enhancements::calculate_benchmark_metrics(array(array('rank' => 0, 'initial_rank' => 0, 'crag_pass' => 2, 'rewrite_count' => 0, 'top_score' => 0.0)), 0.35, 4);
$check($skipped['second_pass_count'] === 0 && $skipped['crag_initial_miss_count'] === 0, 'a CRAG pass with no executed rewrite is not reported as a retry or persistent miss');
$check($recovery['crag_initial_miss_count'] === 2 && $recovery['crag_recovered_count'] === 1 && $recovery['crag_persisted_miss_count'] === 1, 'an initially retrieved target is not incorrectly counted as a CRAG recovery');

$unlabelled = HC_RAG_Enhancements::calculate_benchmark_segments(array(
    array('topic' => '', 'expected_article_id' => 404, 'expected' => 'Article #404', 'rank' => 0, 'initial_rank' => 0, 'top_score' => 0.1)
), 0.35, 4);
$check($unlabelled['topics'][0]['topic'] === 'Unlabelled', 'cases without a topic remain included in an Unlabelled segment');

echo "All v0.2.38 Golden Dataset topic and article diagnostic regressions passed.\n";
