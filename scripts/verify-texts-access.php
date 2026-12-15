<?php

/**
 * TX18: Texts access matches D7, account by account.
 *
 *   ddev drush php:script scripts/verify-texts-access.php
 *   D7DB=d7_texts ddev drush php:script scripts/verify-texts-access.php
 *
 * The oracle is D7's own node_access table, not a re-derivation of the rule:
 * a published book or asset_link is visible to an account if it carries the
 * `all` grant, or an og_access:node grant for a group the account belongs to.
 * An account's D7 groups are its active og_membership rows plus, through
 * og_subgroups, every descendant subcollection whose og_user_inheritance is 1.
 * D7's only node-access bypass role is administrator.
 *
 * D11's answer comes from what core actually enforces: a node_access-tagged
 * entity query (listings) for every account, and $node->access('view') (entity
 * pages) for anonymous and the non-member, checked node by node. D7 nids are
 * mapped to D11 through field_legacy_site + field_legacy_nid (ADR 017).
 *
 * Accounts: anonymous; an authenticated user with no Texts membership; every
 * D7 user with an active Texts membership; a content_editor; administrator.
 * Prints OK/FAIL lines and, on a mismatch, up to 10 example D7 nids.
 */

use Drupal\Core\Database\Database;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\Core\Session\UserSession;

ini_set('memory_limit', '2G');

$d7db = getenv('D7DB') ?: 'd7_texts';
$info = Database::getConnectionInfo('default')['default'];
$info['database'] = $d7db;
Database::addConnectionInfo('tx18verify_d7', 'default', $info);
$d7 = Database::getConnection('default', 'tx18verify_d7');
$d11 = Database::getConnection();
$etm = \Drupal::entityTypeManager();
$switcher = \Drupal::service('account_switcher');
$bundles = ['book', 'asset_link'];

// ---- D7 oracle -----------------------------------------------------------

$published = $d7->query("SELECT nid FROM {node} WHERE type IN ('book','asset_link') AND status = 1")->fetchCol();
$published = array_fill_keys(array_map('intval', $published), TRUE);

$public = [];
foreach ($d7->query("SELECT DISTINCT nid FROM {node_access} WHERE realm = 'all' AND grant_view = 1")->fetchCol() as $nid) {
  if (isset($published[(int) $nid])) {
    $public[(int) $nid] = TRUE;
  }
}

// group nid => [node nid => TRUE] for og_access:node view grants.
$byGroup = [];
foreach ($d7->query("SELECT nid, gid FROM {node_access} WHERE realm = 'og_access:node' AND grant_view = 1") as $r) {
  if (isset($published[(int) $r->nid])) {
    $byGroup[(int) $r->gid][(int) $r->nid] = TRUE;
  }
}

// og_subgroups: og_user_inheritance sits on the PARENT ("subgroups of this
// group will inherit its users"); og_subgroups_children_load_multiple() only
// descends from a group whose stored value is 1. A missing row counts as 0:
// _og_subgroups_get_field_matching() reads the field table, not the default.
$inherits = [];
foreach ($d7->query("SELECT entity_id, og_user_inheritance_value v FROM {field_data_og_user_inheritance} WHERE entity_type = 'node'") as $r) {
  $inherits[(int) $r->entity_id] = (int) $r->v === 1;
}
$children = [];
foreach ($d7->query("SELECT og.etid child, og.gid parent FROM {og_membership} og JOIN {node} n ON n.nid = og.etid WHERE og.entity_type = 'node' AND og.group_type = 'node' AND n.type IN ('collection','subcollection') AND og.state = 1") as $r) {
  if (!empty($inherits[(int) $r->parent])) {
    $children[(int) $r->parent][] = (int) $r->child;
  }
}
$expand = function (array $gids) use ($children): array {
  $seen = [];
  $queue = $gids;
  while ($queue) {
    $g = array_pop($queue);
    if (isset($seen[$g])) {
      continue;
    }
    $seen[$g] = TRUE;
    foreach ($children[$g] ?? [] as $c) {
      $queue[] = $c;
    }
  }
  return array_keys($seen);
};

$memberships = [];
foreach ($d7->query("SELECT etid uid, gid FROM {og_membership} WHERE entity_type = 'user' AND group_type = 'node' AND state = 1") as $r) {
  $memberships[(int) $r->uid][] = (int) $r->gid;
}
$d7Admins = array_map('intval', $d7->query("SELECT ur.uid FROM {users_roles} ur JOIN {role} r ON r.rid = ur.rid WHERE r.name = 'administrator'")->fetchCol());

$expectedFor = function (array $gids) use ($public, $byGroup, $expand): array {
  $set = $public;
  foreach ($expand($gids) as $g) {
    $set += $byGroup[$g] ?? [];
  }
  return $set;
};

// ---- D7 nid <-> D11 nid -------------------------------------------------

$toD11 = [];
$q = $d11->query("SELECT s.entity_id nid, n.field_legacy_nid_value legacy
  FROM {node__field_legacy_site} s
  JOIN {node__field_legacy_nid} n ON n.entity_id = s.entity_id
  JOIN {node_field_data} d ON d.nid = s.entity_id
  WHERE s.field_legacy_site_value = 'texts' AND d.type IN ('book','asset_link')");
foreach ($q as $r) {
  $toD11[(int) $r->legacy] = (int) $r->nid;
}
$toD7 = array_flip($toD11);

// ---- Known, decided deviations from D7's stored grants -------------------
//
// tx7b: pages TX7B moved into their book root's group set (decided 2026-12-02,
//   d7_texts_book_group_alignment). D7 left them group-less, so og_access fell
//   back to `all` even for private pages; D11 hides them like their root.
//   Only the hide direction is accounted for.
// stale: published nodes whose stored D7 grants are OG-only although D7's own
//   rule (og_subgroups_node_access_records_alter) now makes them public: the
//   node is on default access and no group above it is private. OG does not
//   re-grant content when a group's access changes, so these are grants left
//   from before a collection was made public. D11 follows the settings. Only
//   the show direction is accounted for.
$tx7b = [];
if ($d11->schema()->tableExists('migrate_map_d7_texts_book_group_alignment')) {
  foreach ($d11->query("SELECT sourceid1 FROM {migrate_map_d7_texts_book_group_alignment}")->fetchCol() as $nid) {
    $tx7b[(int) $nid] = TRUE;
  }
}
else {
  echo "  FAIL migrate_map_d7_texts_book_group_alignment is missing (run TX7B)\n";
}

$groupAccess = $d7->query("SELECT entity_id, group_access_value FROM {field_data_group_access} WHERE entity_type = 'node'")->fetchAllKeyed();
$contentAccess = $d7->query("SELECT entity_id, group_content_access_value FROM {field_data_group_content_access} WHERE entity_type = 'node'")->fetchAllKeyed();
$parentsOf = [];
foreach ($d7->query("SELECT etid, gid FROM {og_membership} WHERE entity_type = 'node' AND group_type = 'node' AND state = 1") as $r) {
  $parentsOf[(int) $r->etid][] = (int) $r->gid;
}
$anyPrivateAbove = function (int $nid) use (&$anyPrivateAbove, $parentsOf, $groupAccess): bool {
  foreach ($parentsOf[$nid] ?? [] as $g) {
    if ((int) ($groupAccess[$g] ?? 0) === 1 || $anyPrivateAbove($g)) {
      return TRUE;
    }
  }
  return FALSE;
};
$stale = [];
foreach ($published as $nid => $_) {
  if (!isset($public[$nid]) && (int) ($contentAccess[$nid] ?? 0) === 0 && !empty($parentsOf[$nid]) && !$anyPrivateAbove($nid)) {
    $stale[$nid] = TRUE;
  }
}
echo sprintf("  note %d TX7B-aligned nodes, %d nodes with stale D7 OG-only grants\n", count($tx7b), count($stale));

$unmapped = array_diff_key($published, $toD11);
echo $unmapped ? "  FAIL " . count($unmapped) . " published D7 nodes have no D11 node\n" : "  OK   all " . count($published) . " published D7 books/asset_links map to D11\n";

// ---- D11 actual ---------------------------------------------------------

$visibleByQuery = function ($account) use ($etm, $switcher, $bundles, $toD7): array {
  $switcher->switchTo($account);
  try {
    $nids = $etm->getStorage('node')->getQuery()
      ->accessCheck(TRUE)
      ->condition('type', $bundles, 'IN')
      ->condition('status', 1)
      ->execute();
  }
  finally {
    $switcher->switchBack();
  }
  $set = [];
  foreach ($nids as $nid) {
    if (isset($toD7[(int) $nid])) {
      $set[$toD7[(int) $nid]] = TRUE;
    }
  }
  return $set;
};

$visibleByEntityAccess = function ($account) use ($etm, $toD11): array {
  $storage = $etm->getStorage('node');
  $handler = $etm->getAccessControlHandler('node');
  $set = [];
  foreach (array_chunk($toD11, 500, TRUE) as $chunk) {
    foreach ($storage->loadMultiple(array_values($chunk)) as $node) {
      if ($node->isPublished() && $node->access('view', $account)) {
        $set[(int) $node->get('field_legacy_nid')->value] = TRUE;
      }
    }
    $storage->resetCache();
    $handler->resetCache();
  }
  return $set;
};

$fails = 0;
$compare = function (string $label, array $expected, array $actual) use (&$fails, $tx7b, $stale): void {
  $missing = array_diff_key($expected, $actual);
  $extra = array_diff_key($actual, $expected);
  $known = count(array_intersect_key($missing, $tx7b)) + count(array_intersect_key($extra, $stale));
  $missing = array_diff_key($missing, $tx7b);
  $extra = array_diff_key($extra, $stale);
  if (!$missing && !$extra) {
    echo sprintf("  OK   %-48s %5d visible%s\n", $label, count($actual), $known ? " ($known known deviations)" : '');
    return;
  }
  $fails++;
  echo sprintf("  FAIL %-48s expected %d, got %d (hidden but D7 shows: %d, shown but D7 hides: %d)\n",
    $label, count($expected), count($actual), count($missing), count($extra));
  if ($missing) {
    echo "       hidden e.g. D7 nids " . implode(',', array_slice(array_keys($missing), 0, 10)) . "\n";
  }
  if ($extra) {
    echo "       shown  e.g. D7 nids " . implode(',', array_slice(array_keys($extra), 0, 10)) . "\n";
  }
};

// Anonymous.
$anon = new AnonymousUserSession();
$compare('anonymous (query)', $public, $visibleByQuery($anon));
$compare('anonymous (entity access)', $public, $visibleByEntityAccess($anon));

// Authenticated, no Texts membership: same as anonymous (Texts has no UVA level).
$texts_gids = $d11->query("SELECT entity_id FROM {group__field_legacy_site} WHERE field_legacy_site_value = 'texts'")->fetchCol();
$nonMemberUid = (int) $d11->query("SELECT u.uid FROM {users_field_data} u
  WHERE u.uid > 1 AND u.status = 1
    AND u.uid NOT IN (SELECT entity_id FROM {user__roles})
    AND u.uid NOT IN (SELECT entity_id FROM {group_relationship_field_data} WHERE plugin_id = 'group_membership' AND gid IN (:g[]))
  ORDER BY u.uid LIMIT 1", [':g[]' => $texts_gids ?: [0]])->fetchField();
if ($nonMemberUid) {
  $user = $etm->getStorage('user')->load($nonMemberUid);
  $compare("non-member uid $nonMemberUid (query)", $public, $visibleByQuery($user));
  $compare("non-member uid $nonMemberUid (entity access)", $public, $visibleByEntityAccess($user));
}
else {
  echo "  FAIL no authenticated non-member account found\n";
  $fails++;
}

// Every D7 member, as the real (uid-preserved) D11 account.
$skipped = [];
foreach ($memberships as $uid => $gids) {
  $user = $etm->getStorage('user')->load($uid);
  if (!$user) {
    $skipped[] = "$uid (no D11 user)";
    continue;
  }
  $roles = array_diff($user->getRoles(), ['authenticated']);
  if (in_array($uid, $d7Admins, TRUE) || $roles) {
    // An administrator or role holder sees more for reasons other than
    // membership; covered by the role checks below.
    $skipped[] = "$uid (roles: " . implode('+', $roles ?: ['D7 administrator']) . ")";
    continue;
  }
  $compare("member uid $uid (" . count($gids) . " D7 groups, query)", $expectedFor($gids), $visibleByQuery($user));
}
if ($skipped) {
  echo "  note members not compared: " . implode(', ', $skipped) . "\n";
}

// Roles: both content_editor (ADR 015) and administrator see every published book.
$all = $published;
foreach (['content_editor', 'administrator'] as $role) {
  $session = new UserSession(['uid' => 999999999, 'roles' => ['authenticated', $role]]);
  $compare("role $role (query)", $all, $visibleByQuery($session));
}

echo $fails ? "RESULT FAIL ($fails)\n" : "RESULT OK\n";
