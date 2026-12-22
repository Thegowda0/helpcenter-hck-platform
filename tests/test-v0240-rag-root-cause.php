<?php
/**
 * Pure regressions for administrator-only RAG root-cause classification.
 * Run from the repository root with: php tests/test-v0240-rag-root-cause.php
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
$classify = function($result, $threshold = 0.35, $top_k = 4) {
    return HC_RAG_Enhancements::classify_benchmark_root_cause($result, $threshold, $top_k)['code'];
};

$confidence = $classify(array(
    'expected_article_id' => 101,
    'candidate_scores' => array(array('article_id' => 101, 'score' => 0.22)),
    'success' => false
));
$check($confidence === 'confidence_gate', 'a reranked expected passage below the configured threshold is classified as confidence filtering');

$top_k_scores = array(
    array('article_id' => 11, 'score' => 0.95),
    array('article_id' => 12, 'score' => 0.90),
    array('article_id' => 13, 'score' => 0.85),
    array('article_id' => 14, 'score' => 0.80),
    array('article_id' => 115, 'score' => 0.75)
);
$check($classify(array('expected_article_id' => 115, 'candidate_scores' => $top_k_scores), 0.35, 4) === 'context_top_k', 'an eligible target ranked after the context passage limit is classified as a top-K miss');

$check($classify(array(
    'expected_article_id' => 120,
    'retrieval_diagnostics' => array(array(
        'dense_article_ids' => array(120),
        'dense_live_article_ids' => array(),
        'stale_content_fingerprint_ids' => array(120)
    ))
)) === 'stale_vector_fingerprint', 'a stale fingerprint for the exact expected article is distinguished from a generic recall miss');

$check($classify(array(
    'expected_article_id' => 121,
    'retrieval_diagnostics' => array(array(
        'dense_article_ids' => array(121),
        'dense_live_article_ids' => array(121),
        'embedding_model_mismatch_article_ids' => array(121)
    ))
)) === 'embedding_model_mismatch', 'a target-specific embedding provider/model/dimension mismatch is identified');

$check($classify(array(
    'expected_article_id' => 122,
    'retrieval_diagnostics' => array(array(
        'dense_article_ids' => array(122),
        'dense_live_article_ids' => array(122),
        'compatible_article_ids' => array(122),
        'reranked_article_ids' => array()
    ))
)) === 'reranker_failure', 'a compatible target omitted by the reranker is classified as a reranking failure');

$check($classify(array(
    'expected_article_id' => 123,
    'retrieval_diagnostics' => array(array(
        'keyword_article_ids' => array(123),
        'compatible_article_ids' => array(123),
        'reranked_article_ids' => array(123),
        'semantic_candidates' => 3,
        'keyword_candidates' => 1,
        'keyword_index_ready' => true,
        'keyword_retrieval_enabled' => true
    ))
)) === 'dense_retrieval_gap', 'a target returned by keyword search but not dense search is classified as a dense recall gap');

$check($classify(array(
    'expected_article_id' => 124,
    'retrieval_diagnostics' => array(array(
        'dense_article_ids' => array(124),
        'dense_live_article_ids' => array(124),
        'compatible_article_ids' => array(124),
        'reranked_article_ids' => array(124),
        'semantic_candidates' => 1,
        'keyword_candidates' => 0,
        'keyword_index_ready' => true,
        'keyword_retrieval_enabled' => true
    ))
)) === 'keyword_retrieval_gap', 'a target returned by vector search but not keyword search is classified as a lexical recall gap');

$check($classify(array(
    'expected_article_id' => 125,
    'retrieval_diagnostics' => array(array(
        'semantic_candidates' => 4,
        'keyword_candidates' => 2,
        'keyword_index_ready' => true,
        'keyword_retrieval_enabled' => true,
        'dense_article_ids' => array(1, 2, 3),
        'keyword_article_ids' => array(4, 5)
    ))
)) === 'candidate_recall_gap', 'a target absent from both sources is a candidate-recall gap, not an unproven missing-content claim');

$check($classify(array(
    'expected_article_id' => 126,
    'retrieval_diagnostics' => array(array('embedding_failed' => true))
)) === 'embedding_unavailable', 'embedding provider failures are distinguished from empty search results');

$check($classify(array(
    'expected_article_id' => 127,
    'retrieval_diagnostics' => array(array(
        'dense_retrieval_error' => 'pinecone_timeout',
        'keyword_retrieval_enabled' => true,
        'keyword_index_ready' => false
    ))
)) === 'source_unavailable', 'provider failure combined with an unavailable keyword index is classified as source unavailability');

$check($classify(array(
    'expected_article_id' => 128,
    'success' => true,
    'rank' => 1,
    'initial_rank' => 0,
    'crag_pass' => 2
)) === 'crag_recovered', 'successful recovery after an initial miss is reported separately');

$summary = HC_RAG_Enhancements::summarize_benchmark_root_causes(array(
    array('root_cause' => array('code' => 'confidence_gate', 'label' => 'Confidence gate', 'explanation' => 'Below threshold', 'next_step' => 'Review', 'severity' => 'warning')),
    array('root_cause' => array('code' => 'confidence_gate', 'label' => 'Confidence gate', 'explanation' => 'Below threshold', 'next_step' => 'Review', 'severity' => 'warning')),
    array('root_cause' => array('code' => 'candidate_recall_gap', 'label' => 'Candidate recall gap', 'explanation' => 'No source', 'next_step' => 'Review indexing', 'severity' => 'warning'))
));
$check($summary['case_count'] === 3 && $summary['total'] === 3 && $summary['category_count'] === 2, 'aggregate root-cause counts preserve the full case denominator');
$check($summary['rows'][0]['code'] === 'confidence_gate' && $summary['rows'][0]['count'] === 2, 'aggregate categories are ordered by highest case count');

echo "All v0.2.40 RAG root-cause diagnostics regressions passed.\n";
