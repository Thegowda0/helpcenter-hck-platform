import fs from 'node:fs';
import vm from 'node:vm';

const source = fs.readFileSync('helpcenter-hck-platform/helpcenter/admin/operations-console.php', 'utf8')
  .replace(/<\\?php[\\s\\S]*?\\?>/g, 'test');
const scripts = [...source.matchAll(/<script\\b[^>]*>([\\s\\S]*?)<\\/script>/gi)];
const inlineScripts = scripts.filter(match => {
  const openingEnd = source.indexOf('>', match.index);
  const opening = source.slice(match.index, openingEnd + 1);
  return !/\\bsrc\\s*=/.test(opening) && match[1].trim().length > 0;
});
if (!inlineScripts.length) throw new Error('No Operations Console inline scripts were found.');

for (let index = 0; index < inlineScripts.length; index++) {
  new vm.Script(inlineScripts[index][1], { filename: 'operations-console-inline-' + (index + 1) + '.js' });
}

console.log('Operations Console inline JavaScript syntax passed (' + inlineScripts.length + ' script blocks).');
