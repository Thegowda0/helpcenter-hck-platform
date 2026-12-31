import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';

const file = path.join(process.cwd(), 'helpcenter-hck-platform/helpcenter/admin/operations-console.php');
const source = fs.readFileSync(file, 'utf8');

const slaId = source.indexOf('id="hcops-sla-panel"');
const slaStart = slaId >= 0 ? source.lastIndexOf('<section', slaId) : -1;
const slaEnd = source.indexOf('</section>', slaId);
assert.ok(slaStart >= 0 && slaId > slaStart && slaEnd > slaId, 'HCK SLA panel must exist');
const slaPanel = source.slice(slaStart, slaEnd);
assert.ok(
  slaPanel.includes("defined('HCK_ADMIN') && is_file(HCK_ADMIN . 'sla.php')"),
  'HCK SLA include must verify the optional admin path and the actual template file'
);
assert.ok(
  slaPanel.includes("include HCK_ADMIN . 'sla.php';") &&
  slaPanel.includes('HCK SLA settings are unavailable because the HCK Ticket module or its SLA editor file did not load.'),
  'an unavailable HCK SLA editor must produce a visible fallback instead of an unsafe include'
);
assert.ok(
  slaPanel.indexOf("defined('HCK_ADMIN') && is_file(HCK_ADMIN . 'sla.php')") <
  slaPanel.indexOf("include HCK_ADMIN . 'sla.php';"),
  'the HCK SLA include must occur only after its path/file guard'
);

const responsiveStyle = source.indexOf('<style id="hcops-navigation-readable-medium-screen">');
const bodyClose = source.lastIndexOf('</body>');
const htmlClose = source.lastIndexOf('</html>');
assert.ok(responsiveStyle >= 0, 'responsive Operations navigation stylesheet must exist');
const responsiveStyleEnd = source.indexOf('</style>', responsiveStyle);
assert.ok(responsiveStyleEnd > responsiveStyle, 'responsive stylesheet must be closed');
assert.ok(responsiveStyle < bodyClose && responsiveStyleEnd < bodyClose,
  'responsive navigation CSS must be inside the document before </body>');
assert.ok(bodyClose >= 0 && htmlClose > bodyClose, 'document must close body before html');
assert.equal(source.slice(htmlClose + '</html>'.length).trim(), '',
  'no markup may be emitted after the closing html element');

const historyGuard = "defined('HCK_ADMIN') && is_file(HCK_ADMIN . 'operations/history-hck.php')";
assert.ok(source.includes(historyGuard),
  'HCK history is included only when the optional view file exists');
assert.ok(source.includes('HCK ticket history is unavailable because the HCK module or its history view file did not load.'),
  'a missing HCK history view produces a visible warning instead of an include warning');
console.log('Support Operations optional HCK panel and document structure checks passed.');
