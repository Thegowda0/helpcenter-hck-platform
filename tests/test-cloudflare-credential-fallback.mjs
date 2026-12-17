import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import {fileURLToPath} from 'node:url';

const root=path.resolve(path.dirname(fileURLToPath(import.meta.url)),'..');
const source=fs.readFileSync(path.join(root,'helpcenter-hck-platform/hck-ticket/hck-cloudflare.php'),'utf8');
const urlStart=source.indexOf('function hck_cf_get_worker_url()');
const secretStart=source.indexOf('function hck_cf_secret_key()',urlStart);
const apiStart=source.indexOf('function hck_cf_get_api_secret()',secretStart);
const encryptStart=source.indexOf('function hck_cf_encrypt_api_secret()',apiStart);
assert.ok(urlStart>=0&&secretStart>urlStart&&apiStart>secretStart&&encryptStart>apiStart,'Cloudflare credential helpers exist');
const url=source.slice(urlStart,secretStart);
assert.match(url,/wp_http_validate_url\(\$candidate\)/,'saved Worker URLs are validated when read');
assert.ok(url.includes("preg_match('#^https://#i'"),'Worker bridge only accepts HTTPS URLs');
const api=source.slice(apiStart,encryptStart);
assert.match(api,/if\s*\(\$stored\s*===\s*''\)/,'legacy constant is used only when no admin-saved secret exists');
assert.match(api,/if\s*\(\$stored\s*===\s*''\)\s*\{[\s\S]*?HCK_CF_API_SECRET/,'legacy constant fallback is isolated to the empty-option branch');
const decryptPath=api.slice(api.indexOf("if (!function_exists('openssl_decrypt')"));
assert.doesNotMatch(decryptPath,/HCK_CF_API_SECRET/,'invalid saved credentials never fall back to the legacy constant');
assert.match(api,/openssl_decrypt/,'saved secret remains AES-GCM encrypted at rest');

const worker=fs.readFileSync(path.join(root,'helpcenter-hck-platform/cloudflare-worker/src/index.js'),'utf8');
assert.match(worker,/function constantTimeEqual/,'Worker compares secrets in constant time');
assert.match(worker,/if\s*\(!authorized\(request,\s*env\)\)/,'Worker authenticates before dispatching any route');
console.log('PASS: Cloudflare credentials fail closed and Worker requests remain authenticated');
