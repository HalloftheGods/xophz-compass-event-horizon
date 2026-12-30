/**
 * Member search route (GET /youmeos/v1/users): a signed-in member never receives, or can
 * confirm, another member's email address or raw login. Runs on the host PHP with WordPress stubbed.
 *
 *   chemx test wp-content/plugins/xophz-compass-event-horizon/tests/users-search.test.mjs
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const PLUGINS = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const API = `${PLUGINS}/xophz-compass-event-horizon/includes/api/class-xophz-compass-event-horizon`;
const XP = `${PLUGINS}/xophz-compass-xp/includes/class-xophz-compass-xp-public`;

// get_users() mimics WP_User_Query: "*term*" is a case-insensitive LIKE over search_columns.
const STUBS = `
define('ABSPATH', '/');
class WP_REST_Request { public $p; function __construct($p) { $this->p = $p; } function get_param($k) { return $this->p[$k] ?? null; } }
function usr($id, $login, $email, $slug, $name) { return (object) ['ID' => $id, 'user_login' => $login, 'user_email' => $email, 'user_nicename' => $slug, 'display_name' => $name]; }
$GLOBALS['users'] = [
  usr(1, 'pat@example.com', 'pat@example.com', 'member-1a2b3c4d', 'pat@example.com'),
  usr(2, 'sam@example.com', 'sam@example.com', 'samexample-com', 'Sam'),
  usr(3, 'secretlogin', 'nova@hidden.test', 'nova', 'Nova Reyes'),
  usr(4, 'joselogin', 'jose@hidden.test', 'jose', 'José'),
];
function get_users($q) {
  $hits = array_values(array_filter($GLOBALS['users'], function ($u) use ($q) {
    if (empty($q['search'])) return true;
    $term = remove_accents(trim($q['search'], '*'));
    foreach ($q['search_columns'] as $c) { if (false !== stripos(remove_accents($u->$c), $term)) return true; }
    return false;
  }));
  usort($hits, fn($a, $b) => strcasecmp($a->display_name, $b->display_name));
  return array_slice($hits, (($q['paged'] ?? 1) - 1) * $q['number'], $q['number']);
}
function current_user_can($cap) { return 'list_users' === $cap && $GLOBALS['is_admin']; }
function remove_accents($s) { return str_replace(['é', 'É'], ['e', 'E'], $s); }
function sanitize_text_field($s) { return trim((string) $s); }
function sanitize_title($s) { return trim(preg_replace('/[^a-z0-9-]/', '', str_replace('.', '-', strtolower($s))), '-'); }
function get_user_meta($id, $k, $s = false) { return ''; }
function get_avatar_url($id) { return 'https://hall.test/avatar/' . $id; }
function rest_ensure_response($d) { return $d; }
if (!function_exists('mb_substr')) { function mb_substr($s, $start, $len = null) { return substr($s, $start, $len); } }
`;

function search(term, { withXp = true, isAdmin = false, setup = '' } = {}) {
  const xp = withXp ? `require '${XP}-name.php'; require '${XP}-handle.php';` : '';
  const script = `${STUBS} ${xp} require '${API}-profile.php'; require '${API}-tasks.php';
    $GLOBALS['is_admin'] = ${isAdmin}; ${setup}
    $api = new Xophz_Compass_Event_Horizon_Tasks();
    echo json_encode($api->get_users(new WP_REST_Request(['search' => ${JSON.stringify(term)}])));`;
  const run = spawnSync('php', ['-r', script], { encoding: 'utf8' });
  assert.equal(run.status, 0, run.stderr || run.stdout);
  return JSON.parse(run.stdout);
}

const ids = (rows) => rows.map((row) => row.id).sort();

for (const withXp of [true, false]) {
  const label = withXp ? 'with the XP plugin' : 'without the XP plugin';

  test(`the member list carries no email or raw login (${label})`, () => {
    const rows = search('', { withXp });
    assert.deepEqual(ids(rows), [1, 2, 3, 4]);
    assert.doesNotMatch(JSON.stringify(rows), /@example|@hidden|example-com|secretlogin|joselogin/);
    assert.ok(rows.every((row) => !('email' in row)));
  });

  test(`a member cannot find anyone by email, login or email-derived value (${label})`, () => {
    const terms = ['nova@hidden.test', 'hidden.test', 'secretlogin', 'pat@example.com', 'example', 'samexample-com', '@'];
    for (const term of terms) {
      assert.deepEqual(search(term, { withXp }), [], term);
    }
  });
}

test('the share picker still finds people by public name or handle', () => {
  const [nova] = search('reyes');
  assert.deepEqual(
    [nova.id, nova.name, nova.username, nova.display_name, nova.initials, nova.avatar],
    [3, 'Nova Reyes', 'nova', 'Nova Reyes (@nova)', 'NR', 'https://hall.test/avatar/3']
  );
  assert.deepEqual(ids(search('NOVA')), [3]);
  assert.deepEqual(ids(search('member-1a')), [1]);
  assert.deepEqual(ids(search('jose')), [4]);
});

test('a member with no safe handle is labelled by name alone', () => {
  const [sam] = search('sam');
  assert.deepEqual([sam.id, sam.username, sam.display_name], [2, '', 'Sam']);
});

test('members hidden from a search do not crowd out visible matches', () => {
  const setup = `for ($i = 100; $i < 350; $i++) { $GLOBALS['users'][] = usr($i, "a$i@nova.test", "a$i@nova.test", "member-$i", "a$i@nova.test"); }`;
  assert.deepEqual(ids(search('nova', { setup })), [3]);
});

test('an admin can search by email or login, but the response still carries neither', () => {
  for (const term of ['nova@hidden.test', 'secretlogin']) {
    const rows = search(term, { isAdmin: true });
    assert.deepEqual(ids(rows), [3]);
    assert.doesNotMatch(JSON.stringify(rows), /@hidden|secretlogin/);
  }
});
