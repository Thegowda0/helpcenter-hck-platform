import assert from 'node:assert/strict';
import worker from '../helpcenter-hck-platform/cloudflare-worker/src/index.js';

class MockStatement {
  constructor(db, sql, source = 'database') { this.db = db; this.sql = sql; this.source = source; this.args = []; }
  bind(...args) { this.args = args; return this; }
  async all() { return this.db.all(this.sql, this.args); }
  async first() { return this.db.first(this.sql, this.args); }
}

class MockD1Session {
  constructor(db, bookmark) { this.db = db; this.bookmark = bookmark || ''; }
  prepare(sql) { return new MockStatement(this.db, sql, 'session'); }
  batch(statements) { return this.db.batch(statements, 'session'); }
  getBookmark() {
    this.db.bookmarkVersion++;
    return { bookmark: 'mock-d1-bookmark-' + this.db.bookmarkVersion };
  }
}

class MockD1 {
  constructor() {
    this.live = new Map();
    this.tombstones = new Map();
    this.lastSessionBookmark = '';
    this.bookmarkVersion = 0;
  }
  key(type, id) { return type + ':' + id; }
  withSession(bookmark) {
    this.lastSessionBookmark = bookmark || '';
    return new MockD1Session(this, bookmark);
  }
  prepare(sql) { return new MockStatement(this, sql, 'database'); }
  async batch(statements, expectedSource = 'session') {
    assert.ok(statements.every(statement => statement.source === expectedSource), 'every batched statement must be prepared by the same D1 session');
    const results = [];
    for (const statement of statements) {
      const sql = statement.sql;
      const a = statement.args;
      if (sql.startsWith('INSERT INTO live_records')) {
        const key = this.key(a[0], a[1]);
        const tombstone = this.tombstones.get(key);
        const existing = this.live.get(key);
        const allowedByTombstone = !tombstone || Number(a[4]) > tombstone.revision;
        const allowedByExisting = !existing || Number(a[4]) >= existing.revision;
        let changes = 0;
        if (allowedByTombstone && allowedByExisting) {
          this.live.set(key, {
            record_type:a[0],record_id:a[1],parent_id:a[2],sort_order:a[3],
            revision:a[4],updated_at:a[5],deleted_at:a[6],payload_json:a[7],
            checksum_sha256:a[8],synced_at:'now'
          });
          changes = 1;
        }
        results.push({meta:{changes}});
      } else if (sql.startsWith('DELETE FROM live_record_tombstones')) {
        const key = this.key(a[0], a[1]);
        const tombstone = this.tombstones.get(key);
        let changes = 0;
        if (tombstone && tombstone.revision < Number(a[2])) {
          this.tombstones.delete(key);
          changes = 1;
        }
        results.push({meta:{changes}});
      } else if (sql.startsWith('INSERT INTO live_record_tombstones')) {
        const key = this.key(a[0], a[1]);
        const existing = this.tombstones.get(key);
        const revision = Math.max(Number(a[2]), existing ? existing.revision : 0);
        this.tombstones.set(key,{revision,deleted_at:'now'});
        results.push({meta:{changes:1}});
      } else if (sql.startsWith('DELETE FROM live_records')) {
        const key = this.key(a[0], a[1]);
        const existing = this.live.get(key);
        let changes = 0;
        if (existing && existing.revision <= Number(a[2])) {
          this.live.delete(key);
          changes = 1;
        }
        results.push({meta:{changes}});
      } else {
        throw new Error('Unexpected D1 batch SQL: ' + sql);
      }
    }
    return results;
  }
  async all(sql, args) {
    if (sql.includes('GROUP BY record_type')) {
      const counts = new Map();
      for (const row of this.live.values()) {
        const key = row.record_type;
        counts.set(key,(counts.get(key)||0)+1);
      }
      return {results:[...counts.entries()].sort().map(([record_type,records])=>({record_type,records}))};
    }
    if (sql.includes('FROM live_records WHERE')) {
      const type=args[0];
      let idx=1;
      let parent='';
      if (sql.includes('parent_id = ?')) parent=args[idx++];
      let after=0,before=0;
      if (sql.includes('sort_order > ?')) after=Number(args[idx++]);
      if (sql.includes('sort_order < ?')) before=Number(args[idx++]);
      const limit=Number(args[idx]);
      let rows=[...this.live.values()].filter(row=>row.record_type===type);
      if (parent) rows=rows.filter(row=>row.parent_id===parent);
      if (after) rows=rows.filter(row=>Number(row.sort_order)>after);
      if (before) rows=rows.filter(row=>Number(row.sort_order)<before);
      const desc=sql.includes('ORDER BY sort_order DESC');
      rows.sort((a,b)=>(Number(a.sort_order)-Number(b.sort_order))*(desc?-1:1) || (Number(a.record_id)-Number(b.record_id))*(desc?-1:1));
      return {results:rows.slice(0,limit)};
    }
    throw new Error('Unexpected D1 all SQL: ' + sql);
  }
  async first(sql) {
    if (sql.includes('FROM live_records')) return {records:this.live.size};
    if (sql.includes('FROM live_record_tombstones')) return {records:this.tombstones.size};
    throw new Error('Unexpected D1 first SQL: ' + sql);
  }
}

const db=new MockD1();
const env={HCK_API_SECRET:'test-secret',DB:db};
async function call(path,method='GET',body,authorized=true,bookmark='') {
  const headers={};
  if (authorized) headers.Authorization='Bearer test-secret';
  if (bookmark) headers['x-d1-bookmark']=bookmark;
  if (body!==undefined) headers['Content-Type']='application/json';
  return worker.fetch(new Request('https://worker.test'+path,{
    method,headers,body:body===undefined?undefined:JSON.stringify(body)
  }),env);
}

const unauthorized=await call('/v1/live/status','GET',undefined,false);
assert.equal(unauthorized.status,401,'live API must reject unauthenticated requests');

const original={type:'hck_message',id:'77',parent_id:'12',sort_order:77,revision:0,updated_at:'2026-12-11 10:00:00',payload:{id:'77',ticket_id:'12',message:'original'}};
const upsert=await call('/v1/live/upsert','POST',{records:[original]});
assert.equal(upsert.status,202,'initial upsert should be accepted');
assert.equal(upsert.headers.get('x-d1-bookmark'),'mock-d1-bookmark-1','D1 write should return its session bookmark');
assert.equal(db.live.size,1,'initial record should be stored');

const deletion=await call('/v1/live/delete','POST',{records:[{type:'hck_message',id:'77',revision:5}]});
assert.equal(deletion.status,202,'delete tombstone should be accepted');
assert.equal(db.live.size,0,'delete should remove the live row');
assert.equal(db.tombstones.get('hck_message:77').revision,5,'delete revision should be persisted');

const stale=await call('/v1/live/upsert','POST',{records:[{...original,revision:4,payload:{id:'77',ticket_id:'12',message:'stale backfill'}}]});
assert.equal(stale.status,202,'stale retry should be safely acknowledged');
assert.equal(db.live.size,0,'older upsert must not resurrect deleted data');
assert.equal(db.tombstones.get('hck_message:77').revision,5,'newer tombstone must remain');

const newer=await call('/v1/live/upsert','POST',{records:[{...original,revision:6,payload:{id:'77',ticket_id:'12',message:'new version'}}]});
assert.equal(newer.status,202,'newer source revision should be accepted');
assert.ok(newer.headers.get('x-d1-bookmark'),'newer write should return a D1 session bookmark');
assert.equal(db.live.size,1,'newer revision may recreate the record');
assert.equal(db.tombstones.size,0,'newer revision should retire the old tombstone');

const bookmark=newer.headers.get('x-d1-bookmark');
const read=await call('/v1/live/records?type=hck_message&parent_id=12&limit=10','GET',undefined,true,bookmark);
assert.equal(db.lastSessionBookmark,bookmark,'read session must continue from the previous write bookmark');
assert.equal(read.headers.get('x-d1-bookmark'),'mock-d1-bookmark-5','read bookmark object must be normalized to a real token string');
assert.equal(read.status,200,'authenticated transcript read should succeed');
const readBody=await read.json();
assert.equal(readBody.count,1);
assert.equal(readBody.items[0].payload.message,'new version');

const status=await call('/v1/live/status');
const statusBody=await status.json();
assert.equal(statusBody.total_records,1);
assert.equal(statusBody.tombstones,0);

console.log('Cloudflare Worker live-data tests passed.');
