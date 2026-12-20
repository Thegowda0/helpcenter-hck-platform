import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const read = (relative) => fs.readFileSync(new URL('../' + relative, import.meta.url), 'utf8');
const ai = read('helpcenter-hck-platform/helpcenter/class-hc-ai.php');
const plugin = read('helpcenter-hck-platform/helpcenter-hck-platform.php');

const headerVersion = (plugin.match(/^\\s*\\* Version:\\s*([^\\s]+)/m) || [])[1] || '';
const runtimeVersion = (plugin.match(/define\\('HC_PLATFORM_VERSION',\\s*'([^']+)'\\)/) || [])[1] || '';
assert.equal(headerVersion, '0.1.205', 'plugin header is bumped to v0.1.205');
assert.equal(runtimeVersion, headerVersion, 'runtime updater version matches plugin header');

const widgetStart = ai.indexOf('public static function widget()');
const styleStart = ai.indexOf('<style>', widgetStart);
const styleEnd = ai.indexOf('</style>', styleStart);
const scriptMarker = '<script data-cfasync="false">';
const scriptStart = ai.indexOf(scriptMarker, styleEnd);
const scriptEnd = ai.indexOf('</script>', scriptStart);
assert.ok(widgetStart >= 0 && styleStart > widgetStart && styleEnd > styleStart, 'customer widget has its active stylesheet');
assert.ok(scriptStart > styleEnd && scriptEnd > scriptStart, 'customer widget has its active renderer script');

const css = ai.slice(styleStart, styleEnd);
const script = ai.slice(scriptStart + scriptMarker.length, scriptEnd);
new vm.Script(script, { filename: 'HC_AI customer widget inline script' });

const groupingStart = script.indexOf('function hcApplyChatGrouping()');
const groupingEnd = script.indexOf('function add(text,who,sources', groupingStart);
assert.ok(groupingStart >= 0 && groupingEnd > groupingStart, 'chat grouping function is present');
const grouping = script.slice(groupingStart, groupingEnd);

assert.match(grouping, /node\\.querySelectorAll\\(':scope > \\.hc-ai-sender-label,:scope > \\.msg-bubble > \\.hc-ai-sender-label/);
assert.match(grouping, /node\\.insertBefore\\(senderLabel,bubbleNode\\)/);
assert.match(grouping, /previous\\.senderId===item\\.senderId/, 'grouping compares stable sender identity, not display name alone');
assert.match(grouping, /!hasComparableTime\\|\\|\\(delta>=0&&delta<=300000\\)/, 'legacy timestamps do not force duplicate sender headings; valid timestamps retain the five-minute boundary');
assert.match(grouping, /node\\.remove\\(\\);/, 'empty legacy transcript rows are removed from the visible DOM');

assert.match(script, /function hcHasRenderablePayload\\(content,sources\\)/);
assert.match(script, /if\\(shouldRender!==false&&!hasRenderableContent\\)return null;/, 'empty assistant/user records are skipped but intentionally empty typing placeholders remain');
assert.match(script, /function hcHasRenderableMessage\\(node\\)/);
assert.match(script, /hcHasRenderableMessage\\(node\\)\\)count\\+\\+/, 'New conversation threshold counts only renderable message rows');
assert.match(script, /var canStartNew=!supportMode&&count>=12/, 'existing twelve-message threshold and human-mode restriction remain unchanged');

const formatterStart = script.indexOf('function hcFormatBubbleTime(value)');
const formatterEnd = script.indexOf('function hcHasRenderablePayload', formatterStart);
const formatter = script.slice(formatterStart, formatterEnd);
assert.match(formatter, /if\\(!stamp\\)return ''/, 'invalid timestamps stay blank instead of being displayed as the current time');

assert.match(css, /header\\.hc-ai-header > #hc-ai-header-tools:not\\(\\[hidden\\]\\)/, 'history/New row is an in-flow header child');
assert.match(css, /#hc-ai-header-tools\\[hidden\\].*display:none!important/s, 'hidden header tools cannot float into the transcript');
assert.match(script, /root\\.dataset\\.botName/);
assert.match(script, /root\\.dataset\\.botIcon/);
assert.match(script, /function showEscalationForm\\(anchorMessage\\)/);
assert.match(script, /box\\.__hcAnchorMessage=anchorMessage/);
assert.match(script, /applyAiRealtimeMessage/);
assert.match(script, /function hcApplyChatGrouping/);
assert.match(script, /function sendFeedback/);

console.log('PASS: v0.1.205 transcript label idempotency, empty-message filtering, safe timestamps, New threshold and preserved chat features.');
