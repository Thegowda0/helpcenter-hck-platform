import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";
const here=path.dirname(fileURLToPath(import.meta.url));
const root=path.resolve(here,"../../helpcenter-hck-platform");
const out=path.resolve(here,"../dist");
if(!fs.existsSync(root)) throw new Error("Plugin source directory not found: "+root);
const entries=[];
const skip=new Set(["vendor",".git","node_modules","storage"]);
function walk(dir){for(const d of fs.readdirSync(dir,{withFileTypes:true})){if(d.name.startsWith(".")||skip.has(d.name))continue;const p=path.join(dir,d.name);if(d.isDirectory())walk(p);else if(/\.(php|js)$/.test(d.name))scan(p)}}
function add(type,name,file,line,cls=""){entries.push({type,name,file:path.relative(root,file).replaceAll(path.sep,"/"),line,class:cls})}
function scan(file){const lines=fs.readFileSync(file,"utf8").split(/\r?\n/);let cls="";
for(let i=0;i<lines.length;i++){const l=lines[i];let m;
if(/\.php$/.test(file)){
if((m=l.match(/\b(?:abstract\s+|final\s+|readonly\s+)?class\s+([A-Za-z_][\w]*)/))){cls=m[1];add("PHP class",cls,file,i+1)}
if((m=l.match(/\bfunction\s+&?\s*([A-Za-z_][\w]*)\s*\(/)))add(cls?"PHP method":"PHP function",m[1],file,i+1,cls);
if((m=l.match(/\badd_(action|filter)\s*\(\s*['"]([^'"]+)['"]/)))add("WordPress hook",m[1]+": "+m[2],file,i+1,cls);
if((m=l.match(/\bwp_ajax_(nopriv_)?([A-Za-z0-9_]+)/)))add("AJAX action","wp_ajax_"+(m[1]||"")+m[2],file,i+1,cls);
if((m=l.match(/\b(?:HC_Core::)?(get_setting|update_setting)\s*\(\s*(['"])([^'"]+)\2/)))add("HelpCenter setting",m[1]+": "+m[3],file,i+1,cls);
if((m=l.match(/\b(get_option|update_option|add_option|delete_option)\s*\(\s*(['"])([^'"]+)\2/)))add("WordPress option",m[1]+": "+m[3],file,i+1,cls);
if((m=l.match(/\bregister_setting\s*\(\s*(['"])([^'"]+)\1\s*,\s*(['"])([^'"]+)\3/)))add("Registered setting",m[2]+": "+m[4],file,i+1,cls);
if((m=l.match(/\badd_shortcode\s*\(\s*(['"])([^'"]+)\1/)))add("Shortcode",m[2],file,i+1,cls);
if((m=l.match(/\bregister_rest_route\s*\(\s*(['"])([^'"]+)\1\s*,\s*(['"])([^'"]+)\3/)))add("REST route",m[2]+" "+m[4],file,i+1,cls);
if((m=l.match(/\badd_rewrite_rule\s*\(\s*(['"])([^'"]+)\1/)))add("Rewrite route",m[2],file,i+1,cls);
if((m=l.match(/\badmin_post_(nopriv_)?([A-Za-z0-9_]+)/)))add("Admin-post action","admin_post_"+(m[1]||"")+m[2],file,i+1,cls);
if((m=l.match(/\bwp_schedule_(?:single_)?event\s*\([^,]*,[^,]*,\s*(['"])([^'"]+)\1/)))add("Scheduled event",m[2],file,i+1,cls);
if((m=l.match(/\bWP_CLI::add_command\s*\(\s*(['"])([^'"]+)\1/)))add("WP-CLI command",m[2],file,i+1,cls);
}else{
if((m=l.match(/\b(?:async\s+)?function\s+([A-Za-z_$][\w$]*)\s*\(/)))add("JavaScript function",m[1],file,i+1);
if((m=l.match(/\b(?:const|let|var)\s+([A-Za-z_$][\w$]*)\s*=\s*(?:async\s*)?(?:\([^)]*\)|[A-Za-z_$][\w$]*)\s*=>/)))add("JavaScript function",m[1],file,i+1);
}}}
walk(root);
const unique=[...new Map(entries.map(e=>[e.type+"|"+e.file+"|"+e.line+"|"+e.name,e])).values()].sort((a,b)=>a.file.localeCompare(b.file)||a.line-b.line);
const pluginMain=path.join(root,"helpcenter-hck-platform.php");let sourceVersion="SOURCE DOCS";
if(fs.existsSync(pluginMain)){const m=fs.readFileSync(pluginMain,"utf8").match(/Version:\s*([0-9.]+)/i);if(m)sourceVersion="PLUGIN "+m[1]}
fs.rmSync(out,{recursive:true,force:true});fs.mkdirSync(out,{recursive:true});
for(const f of ["index.html","styles.css","app.js","docs.json","categories.json","changelog.json","_redirects"])fs.copyFileSync(path.join(here,"..",f),path.join(out,f));
const adminOut=path.join(out,"admin");
fs.mkdirSync(adminOut,{recursive:true});
fs.copyFileSync(path.join(here,"..","admin","index.html"),path.join(adminOut,"index.html"));
fs.writeFileSync(path.join(out,"reference.json"),JSON.stringify({generatedAt:new Date().toISOString(),sourceVersion,entries:unique}));
fs.writeFileSync(path.join(out,"build-meta.json"),JSON.stringify({sourceVersion,entryCount:unique.length,generatedAt:new Date().toISOString()}));
console.log("Built author portal with "+unique.length+" source reference entries from "+root);
