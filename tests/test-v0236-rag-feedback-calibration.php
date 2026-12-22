<?php
/**
 * Pure regression tests for privacy-safe RAG feedback aggregates.
 * Run from the repository root with: php tests/test-v0236-rag-feedback-calibration.php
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

$groups = array(
    array('score_band' => 'under_020', 'query_count' => 4, 'positive_count' => 1, 'negative_count' => 2, 'mean_score' => 0.12),
    array('score_band' => '020_034', 'query_count' => 5, 'positive_count' => 2, 'negative_count' => 3, 'mean_score' => 0.28),
    array('score_band' => '035_049', 'query_count' => 10, 'positive_count' => 7, 'negative_count' => 3, 'mean_score' => 0.42),
    array('score_band' => '050_069', 'query_count' => 6, 'positive_count' => 4, 'negative_count' => 2, 'mean_score' => 0.58),
    array('score_band' => '070_plus', 'query_count' => 3, 'positive_count' => 1, 'negative_count' => 0, 'mean_score' => 0.80),
    array('score_band' => 'unknown', 'query_count' => 100, 'positive_count' => 100, 'negative_count' => 0, 'mean_score' => 0.99)
);
$report = HC_RAG_Enhancements::calculate_feedback_calibration($groups);

$check($report['total_queries'] === 28, 'aggregate query volume sums only recognized score bands');
$check($report['rated_queries'] === 25, 'rated volume includes only helpful and unhelpful feedback');
$check($report['feedback_coverage'] === 0.8929, 'overall feedback coverage is calculated correctly');
$check($report['positive_share'] === 0.6 && $report['negative_share'] === 0.4, 'overall helpful and unhelpful shares use submitted ratings only');

$bands = array();
foreach ($report['bands'] as $band) $bands[$band['key']] = $band;
$check($bands['under_020']['sample_suppressed'] === true && $bands['under_020']['query_count'] === null, 'score-band details are suppressed when fewer than five retrievals exist');
$check($bands['under_020']['feedback_suppressed'] === true && $bands['under_020']['negative_count'] === null, 'small feedback splits are suppressed');
$check($bands['020_034']['query_count'] === 5 && $bands['020_034']['mean_score'] === 0.28, 'eligible score bands expose only aggregate query counts and average scores');
$check($bands['020_034']['feedback_count'] === 5 && $bands['020_034']['negative_share'] === 0.6, 'feedback splits become visible at five ratings');
$check($bands['070_plus']['query_count'] === null && $bands['070_plus']['feedback_count'] === null, 'a band with fewer than five records does not leak its single rating');

$single_small_group = HC_RAG_Enhancements::calculate_feedback_calibration(array(
    array('score_band' => 'under_020', 'query_count' => 4, 'positive_count' => 2, 'negative_count' => 2, 'mean_score' => 0.10),
    array('score_band' => '020_034', 'query_count' => 6, 'positive_count' => 3, 'negative_count' => 3, 'mean_score' => 0.25),
    array('score_band' => '035_049', 'query_count' => 6, 'positive_count' => 3, 'negative_count' => 3, 'mean_score' => 0.40),
    array('score_band' => '050_069', 'query_count' => 6, 'positive_count' => 3, 'negative_count' => 3, 'mean_score' => 0.60),
    array('score_band' => '070_plus', 'query_count' => 6, 'positive_count' => 1, 'negative_count' => 3, 'mean_score' => 0.80)
));
$single_small_bands = array();
foreach ($single_small_group['bands'] as $band) $single_small_bands[$band['key']] = $band;
$hidden_query_count = 0;
$hidden_feedback_count = 0;
foreach ($single_small_group['bands'] as $band) {
    if ($band['query_count'] === null) $hidden_query_count++;
    if ($band['feedback_count'] === null) $hidden_feedback_count++;
}
$check($hidden_query_count >= 2, 'complementary suppression prevents a single small query band being inferred from the total');
$check($hidden_feedback_count >= 2, 'complementary suppression prevents a single small rating split being inferred from the total');

$empty = HC_RAG_Enhancements::calculate_feedback_calibration(array());
$check($empty['has_data'] === false && $empty['total_queries'] === null && $empty['rated_queries'] === null, 'empty datasets remain safely suppressed');

$clamped = HC_RAG_Enhancements::calculate_feedback_calibration(array(
    array('score_band' => '035_049', 'query_count' => 5, 'positive_count' => 99, 'negative_count' => 99, 'mean_score' => 9)
));
$clamped_band = $clamped['bands'][2];
$check($clamped_band['positive_count'] === 5 && $clamped_band['negative_count'] === 0 && $clamped_band['mean_score'] === 1.0, 'aggregate values are bounded before rendering');

echo "All v0.2.36 RAG feedback calibration regressions passed.\n";
