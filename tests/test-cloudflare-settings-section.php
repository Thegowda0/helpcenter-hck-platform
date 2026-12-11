<?php
/**
 * Regression test: Cloudflare Infrastructure must not be nested inside R2 settings.
 */
$settingsFile = __DIR__ . '/../helpcenter-hck-platform/hck-ticket/admin/settings.php';
$source = file_get_contents($settingsFile);
if ($source === false) {
    fwrite(STDERR, "Could not read the HCK settings template.\n");
    exit(1);
}

$r2Marker = "<?php if (\$hck_settings_section === 'r2-storage'): ?>";
$cloudflareMarker = "<?php if (\$hck_settings_section === 'cloudflare'): ?>";
$r2Start = strpos($source, $r2Marker);
$cloudflareStart = strpos($source, $cloudflareMarker);

if ($r2Start === false || $cloudflareStart === false || $cloudflareStart <= $r2Start) {
    fwrite(STDERR, "Expected separate R2 and Cloudflare settings section guards.\n");
    exit(1);
}

$between = rtrim(substr($source, $r2Start, $cloudflareStart - $r2Start));
if (!str_ends_with($between, "<?php endif; ?>")) {
    fwrite(STDERR, "Cloudflare Infrastructure is still nested inside the R2 File Storage condition.\n");
    exit(1);
}

$cloudflareSection = substr($source, $cloudflareStart);
foreach (array(
    'value="hck_cf_save_cloudflare_account"',
    'name="account_id"',
    'name="cloudflare_token"',
    'name="database_name"',
    'id="hckCfProvision"',
    'id="hckCfLiveVerify"'
) as $required) {
    if (strpos($cloudflareSection, $required) === false) {
        fwrite(STDERR, "Cloudflare Infrastructure UI is missing expected control: {$required}\n");
        exit(1);
    }
}

echo "Cloudflare Infrastructure settings render in an independent section and include their expected controls.\n";
