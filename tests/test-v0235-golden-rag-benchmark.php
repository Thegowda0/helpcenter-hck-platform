<?php
/**
 * Pure regression tests for Golden Dataset retrieval metrics.
 * Run from the repository root with: php tests/test-v0235-golden-rag-benchmark.php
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
    array('rank' => 1, 'initial_rank' => 1, 'top_score' => 0.62, 'crag_pass' => 1, 'rewrite_count' => 0),
    array('rank' => 3, 'initial_rank' => 0, 'top_score' => 0.45, 'crag_pass' => 2, 'rewrite_count' => 2),
    array('rank' => 0, 'initial_rank' => 0, 'top_score' => 0.22, 'crag_pass' => 2, 'rewrite_count' => 1),
    array('rank' => 0, 'initial_rank' => 0, 'top_score' => 0.50, 'crag_pass' => 1, 'rewrite_count' => 0)
);
$m = HC_RAG_Enhancements::calculate_benchmark_metrics($cases, 0.35, 4);

$check($m['total'] === 4 && $m['correct'] === 2, 'all validated test cases remain in the denominator, including retrieval misses');
$check($m['accuracy'] === 0.5, 'overall hit accuracy is calculated correctly');
$check($m['hit_at_1'] === 0.25 && $m['hit_at_3'] === 0.5 && $m['hit_at_k'] === 0.5 && $m['k'] === 4, 'top-1, top-3 and configured top-K hit rates are calculated correctly');
$check($m['mrr'] === 0.3333, 'mean reciprocal rank is calculated correctly');
$check($m['ndcg'] === 0.375, 'single-target nDCG is calculated correctly');
$check($m['threshold_passed'] === 3 && $m['threshold_pass_rate'] === 0.75, 'threshold pass count and rate use the raw retrieval top score');
$check($m['threshold_precision'] === 0.6667 && $m['threshold_recall'] === 1.0, 'threshold precision and recall are calculated independently');
$check($m['mean_top_score'] === 0.4475 && $m['mean_correct_score'] === 0.535 && $m['mean_incorrect_score'] === 0.36, 'score separation reports correct and incorrect cases without calling scores probabilities');
$check($m['second_pass_count'] === 2 && $m['second_pass_success_count'] === 1 && $m['rewrite_attempts'] === 3, 'CRAG second-pass recovery and rewrite activity are measured');
$check($m['crag_initial_miss_count'] === 2 && $m['crag_recovered_count'] === 1 && $m['crag_persisted_miss_count'] === 1, 'CRAG recovery counts only targets absent from the initial pass and distinguishes persistent misses');

$empty = HC_RAG_Enhancements::calculate_benchmark_metrics(array(), 0.35, 99);
$check($empty['total'] === 0 && $empty['accuracy'] === 0.0 && $empty['k'] === 8, 'empty datasets and out-of-range top-K settings fail safely');

$clamped = HC_RAG_Enhancements::calculate_benchmark_metrics(
    array(array('rank' => -5, 'top_score' => 8, 'crag_pass' => 0, 'rewrite_count' => -3)),
    0.01,
    0
);
$check($clamped['threshold'] === 0.1 && $clamped['hit_at_k'] === 0.0 && $clamped['threshold_passed'] === 1, 'metric inputs are clamped to safe score and top-K bounds');

echo "All v0.2.35 Golden Dataset metric regressions passed.\n";
