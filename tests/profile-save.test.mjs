/**
 * POST profile/sections (#8087): partial saves keep what they do not mention.
 * Runs on the host PHP with user meta kept in memory.
 *
 *   chemx test wp-content/plugins/xophz-compass-event-horizon/tests/profile-save.test.mjs
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const API = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../includes/api/class-xophz-compass-event-horizon-profile');

const STUBS = `
define('ABSPATH', '/');
$GLOBALS['meta'] = [];
class Req { public $p; function __construct($p) { $this->p = $p; } function get_json_params() { return $this->p; } }
function get_current_user_id() { return 1; }
function get_userdata($id) { return (object) ['ID' => 1, 'user_login' => 'nova', 'user_email' => '', 'user_nicename' => 'nova', 'display_name' => 'Nova']; }
function get_user_meta($id, $k, $s = false) { return $GLOBALS['meta'][$k] ?? ''; }
function update_user_meta($id, $k, $v) { $GLOBALS['meta'][$k] = $v; return true; }
function delete_user_meta($id, $k) { unset($GLOBALS['meta'][$k]); }
function home_url() { return 'https://hall.test'; }
function wp_parse_url($u, $c) { return parse_url($u, $c); }
function rest_ensure_response($d) { return $d; }
function sanitize_text_field($s) { return trim(strip_tags($s)); }
function sanitize_textarea_field($s) { return trim(strip_tags($s)); }
function sanitize_key($s) { return preg_replace('/[^a-z0-9_-]/', '', strtolower($s)); }
function esc_url_raw($u) { return preg_match('#^https?://#', $u) ? $u : ''; }
`;

/** Seeds user meta, posts the patch, and returns { meta, doc }. */
function save(seed, patch) {
  const encode = (value) => `json_decode(base64_decode('${Buffer.from(JSON.stringify(value)).toString('base64')}'), true)`;
  const script = `${STUBS} require '${API}-rules.php'; require '${API}.php';
    $GLOBALS['meta'] = ${encode(seed)};
    $doc = (new Xophz_Compass_Event_Horizon_Profile())->update_sections(new Req(${encode(patch)}));
    echo json_encode(['meta' => $GLOBALS['meta'], 'doc' => $doc]);`;
  const run = spawnSync('php', ['-d', 'display_errors=1', '-r', script], { encoding: 'utf8' });
  assert.equal(run.status, 0, run.stderr || run.stdout);
  return JSON.parse(run.stdout);
}

const SECTIONS = 'youmeos_profile_sections';
const DELTA = 'youmeos_delta_evolutions';
const placement = (type, visibility, extra = {}) => ({ id: type, type, tab: 'overview', order: 0, visibility, faces: ['main'], ...extra });
const visibilityOf = (doc) => Object.fromEntries(doc.sections.map((s) => [s.type, s.visibility]));

test('a save with only unknown section types keeps the stored privacy choices', () => {
  const seed = { [SECTIONS]: [placement('about', 'private'), placement('accounts', 'private')] };
  const { doc } = save(seed, { sections: [{ id: 'personas', type: 'personas', visibility: 'public', data: {} }] });
  assert.deepEqual(visibilityOf(doc), { about: 'private', accounts: 'private' });
});

test('an explicitly empty layout still resets to the defaults', () => {
  const { doc } = save({ [SECTIONS]: [placement('about', 'private')] }, { sections: [] });
  assert.equal(doc.sections.length, 11);
});

test('saving skills keeps issuers, other credential types and the plugin-wide title format', () => {
  const seed = { [DELTA]: { skills: [{ title: 'Welding', issuer: 'Trade School' }], references: [{ title: 'Ref' }] } };
  const { meta } = save(seed, { skills: [{ label: 'Welding', detail: 'TIG' }, { label: '<b>Vue</b>', detail: '' }, { label: ' ' }] });
  assert.deepEqual(meta[DELTA].skills, [{ title: 'Welding', issuer: 'Trade School', detail: 'TIG' }, { title: 'Vue' }]);
  assert.deepEqual(meta[DELTA].references, [{ title: 'Ref' }]);
  assert.deepEqual([meta[DELTA].credentials, meta[DELTA].resources], [[], []]);
});

test('saving links replaces the list, drops unsafe URLs and leaves other sections alone', () => {
  const seed = { [SECTIONS]: [placement('about', 'private'), placement('links', 'connections', { data: { links: [{ platform: 'web', url: 'https://old.test' }] } })] };
  const { doc } = save(seed, { links: [{ label: 'New', platform: 'web', url: 'https://new.test' }, { label: 'Bad', url: 'javascript:alert(1)' }] });
  assert.deepEqual(visibilityOf(doc), { about: 'private', links: 'connections' });
  assert.deepEqual(doc.sections[1].claims.map((c) => c.url), ['https://new.test']);
});

test('saving links adds the section when the layout has none', () => {
  const { doc } = save({ [SECTIONS]: [placement('about', 'private')] }, { links: [{ label: 'New', url: 'https://new.test' }] });
  assert.deepEqual(doc.sections.map((s) => [s.type, s.tab]), [['about', 'overview'], ['links', 'links']]);
});

test('saving about text changes only the fields sent and ignores non-text values', () => {
  const seed = { youmeos_mission_statement: 'Old', youmeos_nexos_statement: 'Stance' };
  const { meta } = save(seed, { about: { mission: '<i>New</i>', emission: ['x'] } });
  assert.equal(meta.youmeos_mission_statement, 'New');
  assert.equal(meta.youmeos_nexos_statement, 'Stance');
  assert.equal(meta.youmeos_noosphere_statement, undefined);
});
