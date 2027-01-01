<?php
/**
 * Pure tests for confidence-threshold sweep metrics.
 * Run from the repository root with: php tests/test-v0239-rag-threshold-sweep.php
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
    array('expected_article_id' => 101, 'candidate_scores' => array(array('article_id' => 999, 'score' => 0.80), array('article_id' => 101, 'score' => 0.75))),
    array('expected_article_id' => 102, 'candidate_scores' => array(array('article_id' => 999, 'score' => 0.60), array('article_id' => 102, 'score' => 0.20))),
    array('expected_article_id' => 103, 'candidate_scores' => array(array('article_id' => 999, 'score' => 0.70), array('article_id' => 998, 'score' => 0.50))),
    array('expected_article_id' => 104, 'candidate_scores' => array(array('article_id' => 999, 'score' => 0.30), array('article_id' => 104, 'score' => 0.28)))
);

$sweep = HC_RAG_Enhancements::calculate_threshold_sweep($cases, 0.35);
$rows = array();
foreach ($sweep['rows'] as $row) $rows[number_format($row['threshold'], 3, '.', '')] = $row;

$check($sweep['sample_count'] === 4, 'all verified cases are included in the threshold sweep denominator');
$check($rows['0.350']['is_current'] === true, 'the exact live threshold is included and marked current');
$check($rows['0.350']['accepted_count'] === 3 && $rows['0.350']['true_positive_count'] === 1, 'accepted queries are distinguished from queries with an eligible expected article');
$check($rows['0.350']['false_positive_count'] === 2, 'accepted queries whose expected article falls below the gate count as false positives');
$check($rows['0.350']['coverage'] === 0.75 && $rows['0.350']['precision'] === 0.3333 && $rows['0.350']['recall'] === 0.25, 'coverage, precision and recall are independently calculated');
$check($rows['0.350']['f1'] === 0.2857, 'F1 is calculated from threshold precision and recall');
$check($rows['0.200']['true_positive_count'] === 3 && $rows['0.200']['precision'] === 0.75, 'a lower gate retains expected candidates that satisfy that score');
$check($sweep['recommendation'] === null && !$sweep['recommendation_available'], 'small datasets never produce a threshold recommendation');

$twenty = array();
for ($i = 0; $i < 5; $i++) {
    foreach ($cases as $case) $twenty[] = $case;
}
$enough = HC_RAG_Enhancements::calculate_threshold_sweep($twenty, 0.35);
$check($enough['sample_count'] === 20 && $enough['recommendation_available'], 'a recommendation is considered only after the minimum verified sample size');
$check($enough['recommendation']['threshold'] === 0.20, 'best-F1 ties prefer the candidate closest to the current production threshold');
$check($enough['recommendation']['method'] === 'best_f1_exploratory', 'the recommendation is explicitly marked exploratory');

$all_misses = array_fill(0, 20, array(
    'expected_article_id' => 9999,
    'candidate_scores' => array(array('article_id' => 1000, 'score' => 0.8))
));
$no_signal = HC_RAG_Enhancements::calculate_threshold_sweep($all_misses, 0.35);
$check(!$no_signal['recommendation_available'] && $no_signal['recommendation'] === null, 'no recommendation is emitted when every threshold has zero F1');

$passage_limited = HC_RAG_Enhancements::calculate_threshold_sweep(array(
    array('expected_article_id' => 505, 'candidate_scores' => array(
        array('article_id' => 101, 'score' => 0.95),
        array('article_id' => 101, 'score' => 0.90),
        array('article_id' => 202, 'score' => 0.85),
        array('article_id' => 303, 'score' => 0.84),
        array('article_id' => 505, 'score' => 0.83)
    ))
), 0.80, 4);
$passage_row = array_values(array_filter($passage_limited['rows'], function($row) { return !empty($row['is_current']); }))[0];
$check($passage_row['accepted_count'] === 1 && $passage_row['target_eligible_count'] === 0, 'top-K calibration counts passage slots, including repeated chunks from one article');

$inserted = HC_RAG_Enhancements::calculate_threshold_sweep($cases, 0.375);
$inserted_rows = array_filter($inserted['rows'], function($row) { return !empty($row['is_current']); });
$check(count($inserted_rows) === 1 && abs((float) array_values($inserted_rows)[0]['threshold'] - 0.375) < 0.0001, 'non-step-aligned live thresholds are included exactly once');

$clamped = HC_RAG_Enhancements::calculate_threshold_sweep(array(
    array('expected_article_id' => 1, 'candidate_scores' => array(array('article_id' => 1, 'score' => 9))),
    array('expected_article_id' => 2, 'candidate_scores' => array(array('article_id' => 2, 'score' => -1)))
), 0.02);
$clamped_rows = array_values(array_filter($clamped['rows'], function($row) { return !empty($row['is_current']); }));
$check($clamped['current_threshold'] === 0.10 && $clamped_rows[0]['accepted_count'] === 1, 'threshold and score inputs are clamped to safe ranges');

echo "All v0.2.39 RAG confidence-threshold sweep regressions passed.\n";
