import fs from 'node:fs';
import vm from 'node:vm';

const source = fs.readFileSync('helpcenter-hck-platform/helpcenter/admin/operations-console.php', 'utf8');
const scripts = [...source.matchAll(/<script\\b[^>]*>([\\s\\S]*?)<\\/script>/gi)];
if (!scripts.length) throw new Error('No Operations Console inline scripts were found.');

for (let index = 0; index < scripts.length; index++) {
  const javascript = scripts[index][1].replace(/<\\?php[\\s\\S]*?\\?>/g, '"test"');
  new vm.Script(javascript, { filename: 'operations-console-inline-' + (index + 1) + '.js' });
}

console.log('Operations Console inline JavaScript syntax passed (' + scripts.length + ' script blocks).');
