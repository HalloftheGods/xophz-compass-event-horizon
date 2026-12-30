/**
 * Task pack and comment responses (#8270): sharing a pack never reveals the email address or raw
 * login of its owner or collaborators. Runs on the host PHP with WordPress stubbed.
 *
 *   node --test wp-content/plugins/xophz-compass-event-horizon/tests/tasks-privacy.test.mjs
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const PLUGINS = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const API = `${PLUGINS}/xophz-compass-event-horizon/includes/api/class-xophz-compass-event-horizon`;
const XP = `${PLUGINS}/xophz-compass-xp/includes/class-xophz-compass-xp-public`;

const STUBS = `
define('ABSPATH', '/');
class WP_Error { public $code; function __construct($c, $m = '', $d = []) { $this->code = $c; } }
class WP_REST_Request implements ArrayAccess {
  public $p; function __construct($p) { $this->p = $p; }
  function get_param($k) { return $this->p[$k] ?? null; } function get_json_params() { return $this->p; }
  function offsetExists($k): bool { return isset($this->p[$k]); } function offsetGet($k): mixed { return $this->p[$k] ?? null; }
  function offsetSet($k, $v): void {} function offsetUnset($k): void {}
}
function usr($id, $login, $email, $slug, $name) { return (object) ['ID' => $id, 'user_login' => $login, 'user_email' => $email, 'user_nicename' => $slug, 'display_name' => $name]; }
$GLOBALS['users'] = [
  1 => usr(1, 'pat@example.com', 'pat@example.com', 'patexample-com', 'pat@example.com'),
  3 => usr(3, 'secretlogin', 'nova@hidden.test', 'nova', 'Nova Reyes'),
];
$GLOBALS['me'] = 3;
$GLOBALS['meta'] = ['_shared_with_users' => [1], '_share_token' => 'token'];
$GLOBALS['comments'] = [];
function get_post($id) { return (object) ['ID' => 9, 'post_type' => 'youmeos_task', 'post_author' => 3, 'post_title' => 'Pack', 'post_content' => '[]', 'post_date_gmt' => '2026-01-01 00:00:00', 'post_modified_gmt' => '2026-01-01 00:00:00']; }
function get_post_meta($id, $k, $s = false) { return $GLOBALS['meta'][$k] ?? ''; }
function get_userdata($id) { return $GLOBALS['users'][$id] ?? false; }
function get_user_meta($id, $k, $s = false) { return ''; }
function get_current_user_id() { return $GLOBALS['me']; }
function wp_get_current_user() { return get_userdata($GLOBALS['me']); }
function get_comments($q) { return $GLOBALS['comments']; }
function get_comment_meta($id, $k, $s = false) { return 'uuid'; }
function wp_insert_comment($d) { return 5; }
function update_comment_meta($id, $k, $v) {}
function current_time($t, $g = 0) { return '2026-01-01 00:00:00'; }
function mysql2date($f, $d) { return 1; }
function get_avatar_url($id) { return 'https://hall.test/avatar/' . $id; }
function sanitize_text_field($s) { return trim((string) $s); }
function sanitize_textarea_field($s) { return trim((string) $s); }
function sanitize_title($s) { return trim(preg_replace('/[^a-z0-9-]/', '', str_replace('.', '-', strtolower($s))), '-'); }
function rest_ensure_response($d) { return $d; }
if (!function_exists('mb_substr')) { function mb_substr($s, $start, $len = null) { return substr($s, $start, $len); } }
function comment($id, $uid, $author) { return (object) ['comment_ID' => $id, 'comment_content' => 'Hi', 'comment_author' => $author, 'user_id' => $uid, 'comment_date_gmt' => '2026-01-01 00:00:00']; }
`;

function call(expression, { withXp, setup = '' }) {
  const xp = withXp ? `require '${XP}-name.php'; require '${XP}-handle.php';` : '';
  const script = `${STUBS} ${xp} require '${API}-profile.php'; require '${API}-tasks.php'; ${setup}
    $api = new Xophz_Compass_Event_Horizon_Tasks();
    echo json_encode(${expression});`;
  const run = spawnSync('php', ['-r', script], { encoding: 'utf8' });
  assert.equal(run.status, 0, run.stderr || run.stdout);
  return JSON.parse(run.stdout);
}

const PRIVATE = /@example|@hidden|example-com|secretlogin/;

for (const withXp of [true, false]) {
  const label = withXp ? 'with the XP plugin' : 'without the XP plugin';

  test(`a pack names its people without an email or raw login (${label})`, () => {
    const pack = call(`$api->get_task(new WP_REST_Request(['id' => 9]))`, { withXp });
    assert.doesNotMatch(JSON.stringify(pack), PRIVATE);
    assert.ok(!('author_email' in pack));
    assert.deepEqual([pack.author_name, pack.shared_with], ['Nova Reyes', [1]]);
    assert.deepEqual(
      pack.collaborators.map((c) => [c.id, c.name, c.username, c.initials, c.role, 'email' in c]),
      [[3, 'Nova Reyes', 'nova', 'NR', 'owner', false], [1, 'Member', '', 'ME', 'editor', false]]
    );
  });

  test(`comments name their authors without an email (${label})`, () => {
    const setup = `$GLOBALS['comments'] = [comment(1, 3, 'Nova Reyes'), comment(2, 1, 'pat@example.com'), comment(3, 77, 'gone@example.com'), comment(4, 78, 'Old Friend')];`;
    const rows = call(`$api->get_task_comments(new WP_REST_Request(['id' => 9]))`, { withXp, setup });
    assert.deepEqual(rows.map((row) => row.author), ['Nova Reyes', 'Member', 'Member', 'Old Friend']);
  });

  test(`a new comment comes back without an email (${label})`, () => {
    const setup = `$GLOBALS['me'] = 1;`;
    const row = call(`$api->create_task_comment(new WP_REST_Request(['id' => 9, 'content' => 'Hi', 'task_uuid' => 'uuid']))`, { withXp, setup });
    assert.deepEqual([row.author, row.author_id], ['Member', 1]);
  });
}
