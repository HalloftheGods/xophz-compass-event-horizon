/**
 * THEOS profile document: the pure rules of Xophz_Compass_Event_Horizon_Profile_Rules.
 * Runs on the host PHP, no WordPress needed.
 *
 *   chemx test wp-content/plugins/xophz-compass-event-horizon/tests/profile-rules.test.mjs
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const CLASS_FILE = path.resolve(
  path.dirname(fileURLToPath(import.meta.url)),
  '../includes/api/class-xophz-compass-event-horizon-profile-rules.php'
);

function php(expression) {
  const script = `define('ABSPATH', '/'); require '${CLASS_FILE}'; echo json_encode(${expression});`;
  const run = spawnSync('php', ['-r', script], { encoding: 'utf8' });
  assert.equal(run.status, 0, run.stderr || run.stdout);
  return JSON.parse(run.stdout);
}

const R = 'Xophz_Compass_Event_Horizon_Profile_Rules';
const sec = (id, type, visibility, extra = '') =>
  `['id'=>'${id}','type'=>'${type}','tab'=>'credentials','order'=>0,'visibility'=>'${visibility}','faces'=>['main']${extra}]`;
const claims = (...ids) => `,'claims'=>[${ids.map((i) => `['id'=>'${i}','label'=>'${i}','trust'=>['level'=>'claimed']]`).join(',')}]`;

test('public view drops connections and private sections', () => {
  const out = php(`${R}::filter_for_view([${sec('a', 'skills', 'public')}, ${sec('b', 'references', 'connections')}, ${sec('c', 'resources', 'private')}], 'public')`);
  assert.deepEqual(out.map((s) => s.id), ['a']);
});

test('connections view keeps connections, drops private', () => {
  const out = php(`${R}::filter_for_view([${sec('a', 'skills', 'public')}, ${sec('b', 'references', 'connections')}, ${sec('c', 'resources', 'private')}], 'connections')`);
  assert.deepEqual(out.map((s) => s.id), ['a', 'b']);
});

test('owner view keeps every section', () => {
  const out = php(`${R}::filter_for_view([${sec('a', 'skills', 'public')}, ${sec('c', 'resources', 'private')}], 'owner')`);
  assert.equal(out.length, 2);
});

test('highlight refs to a hidden section are pruned in public view', () => {
  const highlights = `['id'=>'highlights','type'=>'highlights','tab'=>'overview','order'=>0,'visibility'=>'public','faces'=>['main'],'data'=>['refs'=>['skills:s1','resources:r1']]]`;
  const out = php(`${R}::filter_for_view([${highlights}, ${sec('skills', 'skills', 'public', claims('s1'))}, ${sec('resources', 'resources', 'private', claims('r1'))}], 'public')`);
  const kept = out.find((s) => s.type === 'highlights');
  assert.deepEqual(kept.data.refs, ['skills:s1']);
});

test('highlight refs are capped at 5 and dangling refs dropped', () => {
  const out = php(`${R}::prune_highlight_refs(['skills:a','skills:b','skills:c','skills:d','skills:e','skills:f','skills:zzz'], [${sec('skills', 'skills', 'public', claims('a', 'b', 'c', 'd', 'e', 'f'))}])`);
  assert.deepEqual(out, ['skills:a', 'skills:b', 'skills:c', 'skills:d', 'skills:e']);
});

test('plain-string delta items become claimed claims with stable ids', () => {
  const out = php(`${R}::delta_items_to_claims(['Welding', ['title'=>'Licensed Electrician','issuer'=>'State board','detail'=>'Since 2019'], 'Welding'], 'credentials')`);
  assert.equal(out[0].label, 'Welding');
  assert.equal(out[0].trust.level, 'claimed');
  assert.equal(out[0].id, out[2].id);
  assert.equal(out[1].issuer, 'State board');
  assert.equal(out[1].detail, 'Since 2019');
  assert.match(out[1].id, /^credentials-[0-9a-f]{10}$/);
});

test('stat claims are emitted only for stats the record actually has', () => {
  assert.deepEqual(php(`${R}::stat_claims([], 'home.site')`), []);
  const out = php(`${R}::stat_claims(['level'=>4,'total_xp'=>1200], 'home.site')`);
  assert.deepEqual(out.map((c) => c.label), ['Level', 'XP']);
});

test('a placement whose type is not a string is dropped, not a crash', () => {
  assert.deepEqual(php(`${R}::sanitize_placements([['id'=>'x','type'=>['links']]], 'public')`), []);
});

test('links migrate into a new links placement when none is stored', () => {
  const out = php(`${R}::with_links_placement([['id'=>'about','type'=>'about','tab'=>'overview','order'=>0,'visibility'=>'public','faces'=>['main']]], [['platform'=>'github','url'=>'https://github.com/crew']], 'public')`);
  const links = out.find((p) => p.type === 'links');
  assert.deepEqual(links.data.links, [{ platform: 'github', url: 'https://github.com/crew' }]);
  assert.equal(out.length, 2);
});

test('links merge into the existing links placement', () => {
  const out = php(`${R}::with_links_placement([['id'=>'links','type'=>'links','tab'=>'links','order'=>0,'visibility'=>'public','faces'=>['main'],'data'=>['links'=>[['platform'=>'github','url'=>'https://github.com/crew']]]]], [['platform'=>'mastodon','url'=>'https://m.social/@crew'], ['platform'=>'github','url'=>'http://github.com/crew/']], 'public')`);
  assert.equal(out.length, 1);
  assert.deepEqual(out[0].data.links.map((l) => l.platform), ['github', 'mastodon']);
});

test('stat claims are verified by the issuing host', () => {
  const out = php(`${R}::stat_claims(['level'=>4,'total_xp'=>1200,'total_ap'=>30,'total_gp'=>7], 'home.site')`);
  assert.deepEqual(out.map((c) => c.label), ['Level', 'XP', 'AP', 'GP']);
  assert.deepEqual(out.map((c) => c.value), [4, 1200, 30, 7]);
  assert.deepEqual(out[0].trust, { level: 'verified', method: 'issuer', by: ['home.site'] });
});

test('no account claims without links', () => {
  assert.deepEqual(php(`${R}::account_claims('', '', 1000)`), []);
});

test('linked accounts are verified by their provider without tokens', () => {
  const out = php(`${R}::account_claims(['id'=>'42','username'=>'crewmate','access_token'=>'secret'], 'g-1', 1000)`);
  assert.deepEqual(out.map((c) => c.trust.by[0]), ['discord', 'google']);
  assert.equal(out[0].trust.method, 'oauth');
  assert.equal(out[0].trust.checkedAt, 1000000);
  assert.ok(!JSON.stringify(out).includes('secret'));
});

test('normalize_url treats http/https, www., trailing slash and case as equal', () => {
  const urls = ['https://www.GitHub.com/Crew/', 'http://github.com/crew', 'github.com/crew'];
  const out = php(`array_map([${R}::class, 'normalize_url'], ${JSON.stringify(urls).replace(/"/g, "'")})`);
  assert.equal(new Set(out).size, 1);
});

test('merge_links keeps the server item on a match and appends local-only', () => {
  const out = php(`${R}::merge_links([['platform'=>'github','url'=>'https://github.com/crew','label'=>'Server']], [['platform'=>'github','url'=>'http://www.github.com/crew/','label'=>'Local'], ['platform'=>'mastodon','url'=>'https://mastodon.social/@crew']])`);
  assert.deepEqual(out.map((l) => l.label ?? l.platform), ['Server', 'mastodon']);
});

test('merge_credentials matches on label and issuer', () => {
  const out = php(`${R}::merge_credentials([['title'=>'Electrician','issuer'=>'State']], [['label'=>'electrician','issuer'=>'state'], ['label'=>'Electrician','issuer'=>'Other state'], ['label'=>'Welding']])`);
  assert.deepEqual(out.map((c) => `${c.title}|${c.issuer ?? ''}`), ['Electrician|State', 'Electrician|Other state', 'Welding|']);
});

test('sanitize_placements drops unknown types and duplicate ids', () => {
  const out = php(`${R}::sanitize_placements([['id'=>'links','type'=>'links','tab'=>'links','order'=>0,'visibility'=>'bogus'], ['id'=>'links','type'=>'links'], ['id'=>'x','type'=>'guestbook']], 'connections')`);
  assert.equal(out.length, 1);
  assert.equal(out[0].visibility, 'connections');
  assert.deepEqual(out[0].faces, ['main']);
});

test('default placements cover every type at the given visibility', () => {
  const out = php(`${R}::default_placements('public')`);
  assert.deepEqual(out.map((p) => p.type), ['passport', 'about', 'highlights', 'credentials', 'skills', 'references', 'resources', 'links', 'accounts', 'stats', 'milestones']);
  assert.ok(out.every((p) => p.visibility === 'public' && p.id === p.type));
});
