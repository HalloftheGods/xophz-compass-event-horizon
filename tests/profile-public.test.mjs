/**
 * Public profile route (#8087): an anonymous visitor never receives, or can confirm,
 * a member's email address or login. Runs on the host PHP with WordPress stubbed.
 *
 *   chemx test wp-content/plugins/xophz-compass-event-horizon/tests/profile-public.test.mjs
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const PLUGINS = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const API = `${PLUGINS}/xophz-compass-event-horizon/includes/api/class-xophz-compass-event-horizon-profile`;
const XP = `${PLUGINS}/xophz-compass-xp/includes/class-xophz-compass-xp-public`;

const STUBS = `
define('ABSPATH', '/');
class WP_Error { public $code; function __construct($c, $m = '', $d = []) { $this->code = $c; } }
class Req { public $p; function __construct($p) { $this->p = $p; } function get_param($k) { return $this->p[$k] ?? null; } }
function usr($id, $login, $email, $slug, $name) { return (object) ['ID' => $id, 'user_login' => $login, 'user_email' => $email, 'user_nicename' => $slug, 'display_name' => $name]; }
$GLOBALS['users'] = [
  usr(1, 'pat@example.com', 'pat@example.com', 'member-1a2b3c4d', 'pat@example.com'),
  usr(2, 'sam@example.com', 'sam@example.com', 'samexample-com', 'Sam'),
  usr(3, 'secretlogin', 'nova@example.com', 'nova', 'Nova'),
];
function get_user_by($f, $v) { $k = 'slug' === $f ? 'user_nicename' : 'user_login'; foreach ($GLOBALS['users'] as $u) { if ($u->$k === $v) return $u; } return false; }
function get_userdata($id) { foreach ($GLOBALS['users'] as $u) { if ($u->ID === $id) return $u; } return false; }
function get_user_meta($id, $k, $s = false) { return ''; }
if (!function_exists('mb_substr')) { function mb_substr($s, $start, $len = null) { return substr($s, $start, $len); } }
function home_url() { return 'https://hall.test'; }
function wp_parse_url($u, $c) { return parse_url($u, $c); }
function rest_ensure_response($d) { return $d; }
function register_rest_route($ns, $route, $args) { $GLOBALS['routes'][$route] = $args['permission_callback']; }
function sanitize_title($s) { return trim(preg_replace('/[^a-z0-9-]/', '', str_replace('.', '-', strtolower($s))), '-'); }
`;

function php(expression, { withXp }) {
  const xp = withXp ? `require '${XP}-name.php'; require '${XP}-handle.php';` : '';
  const script = `${STUBS} ${xp} require '${API}-rules.php'; require '${API}.php';
    $p = new Xophz_Compass_Event_Horizon_Profile();
    $get = function ($h) use ($p) { $r = $p->get_public_document(new Req(['handle' => $h])); return $r instanceof WP_Error ? $r->code : $r; };
    echo json_encode(${expression});`;
  const run = spawnSync('php', ['-r', script], { encoding: 'utf8' });
  assert.equal(run.status, 0, run.stderr || run.stdout);
  return JSON.parse(run.stdout);
}

for (const withXp of [true, false]) {
  const label = withXp ? 'with the XP plugin' : 'without the XP plugin';

  test(`never sends an email or login (${label})`, () => {
    const out = php(`[$get('member-1a2b3c4d'), $get('nova')]`, { withXp });
    assert.doesNotMatch(JSON.stringify(out), /example\.com|secretlogin/);
    assert.equal(out[1].owner.alias, 'nova');
    assert.equal(out[1].owner.displayName, 'Nova');
  });

  test(`email, login and email-derived handles all read as not found (${label})`, () => {
    const out = php(`[$get('pat@example.com'), $get('secretlogin'), $get('samexample-com'), $get('nobody')]`, { withXp });
    assert.deepEqual(out, Array(4).fill('profile_not_found'));
  });
}

test('a repaired handle resolves when the XP plugin can vouch for it', () => {
  const out = php(`$get('member-1a2b3c4d')`, { withXp: true });
  assert.deepEqual([out.owner.alias, out.owner.displayName], ['member-1a2b3c4d', 'Member']);
});

test('the route is for signed-in members only', () => {
  const out = php(`(function () use ($p) { $p->register_routes(); return $GLOBALS['routes']; })()`, { withXp: false });
  assert.deepEqual(Object.values(out), Array(3).fill('is_user_logged_in'));
});

test('the owner still sees their own login and name', () => {
  const out = php(`Xophz_Compass_Event_Horizon_Profile::assemble(1, 'owner')['owner']`, { withXp: true });
  assert.deepEqual([out.alias, out.displayName], ['pat@example.com', 'pat@example.com']);
});
