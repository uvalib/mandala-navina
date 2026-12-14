<?php

declare(strict_types=1);

namespace Drupal\mandala_texts;

use Drupal\Component\Utility\Html;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;

/**
 * Renders a whole Texts book the way D7 did (ADR 021 decision 2, TX20 core).
 *
 * One renderer for every consumer: the book page (TX20), /api/json's
 * full_markup and toc_links, and the raw text, embed and PubReader formats
 * (TX23), so all of them show the same pages to the same viewer.
 *
 * Port of the Spike 13 S2-S4 prototype (WholeBookController on the spike
 * branch), which matched D7's section order, markup and Contents:
 * - The outline is read from the flat {book} table, not Book's tree API,
 *   which drops a hidden parent with its whole subtree (S3: 1,410 published
 *   D7 pages would vanish). Each page is access-checked on its own.
 * - Sibling order is Book's own key: weight, then title, then nid.
 * - Markup is what live D7 serves: the shanti_sarvaka_texts theme's
 *   single_text_body row template (checked on live D7 14679, 2026-12-11),
 *   which overrides the view's field rewrite that Spike 13 copied. Each
 *   section carries the page's language (field_dc_lang_code, else the
 *   book's) and its KMaps tags, with newlines between elements (the raw
 *   text needs them to keep words apart, S6).
 * - A section also gets a second, empty anchor with its D11 nid (Than,
 *   2026-12-11), so the React reader's #shanti-texts-{Solr id} jumps work
 *   once Solr ids are D11 nids (TX8), unless that id is another page's D7
 *   anchor in the same book.
 * - Anchors use the D7 nid (field_legacy_nid), so deep links such as
 *   #shanti-texts-14209 keep working; a D11-made page has no D7 nid and uses
 *   its D11 nid.
 * - Contents is D7's single_text_toc in views_tree shape: pages below the
 *   root, and a page whose parent is not shown moves to the top level (S4).
 * - Cacheability is the S3 `full` declaration: the tags and max-age of every
 *   outline page and its access result, hidden pages included; per-user
 *   contexts dropped; the membership context added instead. Book invalidates
 *   bid:<bid> whenever the outline changes.
 */
class BookRenderer {

  /**
   * Contexts that decide which pages a viewer sees (ADR 021, S3 `full`).
   *
   * Never user.group_permissions: it does not vary by membership here.
   */
  public const CACHE_CONTEXTS = [
    'user.permissions',
    'user.roles:authenticated',
    'user.mandala_collection_memberships',
  ];

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected Connection $database,
    protected RendererInterface $renderer,
  ) {}

  /**
   * The book id (root nid) of a node, or NULL when it is in no book.
   */
  public function bookId(NodeInterface $node): ?int {
    $bid = $this->database->select('book', 'b')
      ->fields('b', ['bid'])
      ->condition('b.nid', $node->id())
      ->execute()
      ->fetchField();
    return $bid ? (int) $bid : NULL;
  }

  /**
   * Builds the whole book for the current user.
   *
   * @param int $bid
   *   The book id.
   * @param bool $embed
   *   Use D7's embed row markup (single_text_body panel_pane_embed: the id on
   *   the section div, no -all wrapper) for the embed format.
   *
   * @return array
   *   - sections: render array of the page sections (D7 single_text_body).
   *   - contents: render array of the Contents list (D7 single_text_toc).
   *   - toc: Contents rows, nid => [anchor, pid, title, lang] (contentsList).
   *   - pages: visible pages in outline order,
   *     nid => [anchor, depth, node, lang].
   *   - lang: the book's language code ('en' when it has none).
   *   - cache: the CacheableMetadata already applied to both render arrays.
   */
  public function build(int $bid, bool $embed = FALSE): array {
    $rows = $this->database->select('book', 'b')
      ->fields('b', ['nid', 'pid', 'weight', 'depth'])
      ->condition('b.bid', $bid)
      ->execute()
      ->fetchAllAssoc('nid', \PDO::FETCH_ASSOC);
    $nodes = $this->entityTypeManager->getStorage('node')->loadMultiple(array_keys($rows));
    $titles = array_map(static fn (NodeInterface $n) => (string) $n->label(), $nodes);
    $outline = self::order(array_intersect_key($rows, $nodes), $titles);

    $cache = (new CacheableMetadata())
      ->addCacheTags(['bid:' . $bid])
      ->addCacheContexts(self::CACHE_CONTEXTS);
    // D7 shanti_texts_get_lang_code(): the page's own, else the book's,
    // else en.
    $bookLang = (isset($nodes[$bid]) ? self::langCode($nodes[$bid]) : '') ?: 'en';
    $anchors = [];
    foreach ($outline as $nid => $depth) {
      $anchors[self::anchor($nodes[$nid])] = TRUE;
    }
    $sections = [];
    $pages = [];
    foreach ($outline as $nid => $depth) {
      $node = $nodes[$nid];
      $access = $node->access('view', NULL, TRUE);
      // Hidden pages count too: one that becomes visible must refresh this.
      $cache->addCacheTags($access->getCacheTags())
        ->addCacheTags($node->getCacheTags())
        ->mergeCacheMaxAge($access->getCacheMaxAge())
        ->addCacheContexts(array_diff($access->getCacheContexts(), ['user']));
      if (!$access->isAllowed()) {
        continue;
      }
      $anchor = self::anchor($node);
      $lang = self::langCode($node) ?: $bookLang;
      $alias = (string) $nid !== $anchor && !isset($anchors[(string) $nid]) ? (string) $nid : NULL;
      $pages[$nid] = ['anchor' => $anchor, 'depth' => $depth, 'node' => $node, 'lang' => $lang];
      $sections[$nid] = $this->section($node, $anchor, $depth, $lang, $alias, $embed);
    }

    $toc = [];
    foreach ($pages as $nid => $page) {
      if ($page['depth'] > 1) {
        $toc[$nid] = [
          'anchor' => $page['anchor'],
          'pid' => (int) $rows[$nid]['pid'],
          'title' => $titles[$nid],
          'lang' => $page['lang'],
        ];
      }
    }
    $root = isset($pages[$bid]) ? ['anchor' => $pages[$bid]['anchor'], 'title' => $titles[$bid]] : NULL;

    $contents = ['#markup' => Markup::create(self::contents($toc, $root))];
    $cache->applyTo($sections);
    $cache->applyTo($contents);
    return [
      'sections' => $sections,
      'contents' => $contents,
      'toc' => $toc,
      'pages' => $pages,
      'lang' => $bookLang,
      'cache' => $cache,
    ];
  }

  /**
   * Renders build()'s sections to an HTML string, with its attachments lost.
   *
   * For consumers that send HTML outside a Drupal page (JSON, raw text).
   */
  public function sectionsHtml(array $built): string {
    $sections = $built['sections'];
    return (string) $this->renderer->renderInIsolation($sections);
  }

  /**
   * Renders build()'s Contents to an HTML string.
   */
  public function contentsHtml(array $built): string {
    $contents = $built['contents'];
    return (string) $this->renderer->renderInIsolation($contents);
  }

  /**
   * The Views pane: D7's single_text_views, three links to a book's formats.
   *
   * D7's labels, titles and order (PubReader, Voyant, raw text), each opening
   * in a new tab; the raw-text link is absolute, as D7's. Targets are the
   * ADR 021 decision 6 routes (TX23), not D7's paths. Markup is live D7's:
   * the shanti_sarvaka_texts theme's record table (see BookMeta), one
   * colspan=2 row per link, classed by the view's field ids nothing,
   * nothing_1 and nothing_3.
   */
  public static function viewsLinks(int $bid): string {
    $links = [
      ['nothing', 'pubreader', 'View in PubReader', 'View book in NIH PubReader', FALSE],
      ['nothing_1', 'voyant', 'View in Voyant', 'View book in Voyant tools', FALSE],
      ['nothing_3', 'text', 'View as raw text', NULL, TRUE],
    ];
    $out = '';
    foreach ($links as [$id, $format, $label, $title, $absolute]) {
      $url = Url::fromUserInput('/texts/' . $bid . '/' . $format, ['absolute' => $absolute])->toString();
      $out .= '<tr class="shanti-texts-field ' . $id . '"><td colspan="2" class="shanti-texts-field-content">'
        . '<a href="' . Html::escape($url) . '"' . ($title ? ' title="' . $title . '"' : '') . ' target="_blank">' . $label . '</a>'
        . '</td></tr>';
    }
    return '<div><table class="shanti-texts-record-table table"><tbody>' . $out . '</tbody></table></div>';
  }

  /**
   * One page's section, as live D7's single_text_body row.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The page.
   * @param string $anchor
   *   Its anchor id (D7 nid, else D11 nid).
   * @param int $depth
   *   Its outline depth.
   * @param string $lang
   *   Its language code.
   * @param string|null $alias
   *   A second anchor id (the D11 nid), or NULL for none.
   * @param bool $embed
   *   D7's embed row markup instead of the page's.
   */
  protected function section(NodeInterface $node, string $anchor, int $depth, string $lang, ?string $alias = NULL, bool $embed = FALSE): array {
    $id = Html::escape($anchor);
    $langAttr = $lang !== '' ? ' lang="' . Html::escape($lang) . '"' : '';
    $title = '<div class="shanti-texts-section-title text-level-' . $depth . '">'
      . Html::escape((string) $node->label()) . "</div>\n";
    $open = $embed
      ? '<div id="shanti-texts-' . $id . '" class="shanti-texts-section text-level-' . $depth . '"' . $langAttr . ">\n" . $title
      : '<div id="shanti-texts-' . $id . '-all" class="shanti-texts-section text-level-' . $depth . '"' . $langAttr . ">\n"
        . '<div id="shanti-texts-' . $id . '">' . "\n" . $title . "</div>\n";
    $section = [
      '#prefix' => Markup::create("\n" . '<a name="shanti-texts-' . $id . '"></a>'
        . ($alias !== NULL ? '<a name="shanti-texts-' . Html::escape($alias) . '"></a>' : '') . "\n" . $open),
      '#suffix' => Markup::create("</div>\n"),
      'content' => [
        '#prefix' => Markup::create('<div class="shanti-texts-section-content">'),
        '#suffix' => Markup::create("</div>\n"),
      ],
    ];
    if ($node->hasField('field_book_content') && !$node->get('field_book_content')->isEmpty()) {
      $item = $node->get('field_book_content')->first();
      // An element, not check_markup(), so the filters' attachments (the
      // footnote dialog library) reach the page.
      $section['content']['body'] = [
        '#type' => 'processed_text',
        '#text' => (string) $item->value,
        '#format' => $item->format,
      ];
      $notes = NotesList::forNode($node, $this->renderer);
      if ($notes !== '') {
        $section['content']['notes'] = [
          '#markup' => Markup::create($notes),
          '#cache' => ['tags' => ['config:filter.format.footnote']],
        ];
      }
    }
    // D7 printed the page's Subjects, Places and Terms after its content.
    $kmaps = [];
    foreach (['field_kmap_term', 'field_kmap_places', 'field_kmap_terms'] as $field) {
      if ($node->hasField($field) && !$node->get($field)->isEmpty()) {
        $kmaps[$field] = $node->get($field)->view(['label' => 'hidden', 'type' => 'kmap_popover_formatter']);
      }
    }
    if ($kmaps) {
      $section['kmaps'] = $kmaps + [
        '#prefix' => Markup::create('<div class="shanti-texts-section-kmaps">'),
        '#suffix' => Markup::create("</div>\n"),
      ];
    }
    return $section;
  }

  /**
   * A page's own language code (field_dc_lang_code), or ''.
   */
  public static function langCode(NodeInterface $node): string {
    if ($node->hasField('field_dc_lang_code') && !$node->get('field_dc_lang_code')->isEmpty()) {
      return (string) $node->get('field_dc_lang_code')->value;
    }
    return '';
  }

  /**
   * The anchor id of a page: its D7 nid, or its D11 nid if made in D11.
   */
  public static function anchor(NodeInterface $node): string {
    if ($node->hasField('field_legacy_nid') && !$node->get('field_legacy_nid')->isEmpty()) {
      return (string) $node->get('field_legacy_nid')->value;
    }
    return (string) $node->id();
  }

  /**
   * Orders outline rows depth-first in Book's sibling order.
   *
   * @param array $rows
   *   nid => ['pid' => int, 'weight' => int, 'depth' => int]. The root's pid
   *   is 0.
   * @param string[] $titles
   *   nid => title.
   *
   * @return int[]
   *   nid => depth, parents before children, siblings by weight, title, nid
   *   (Book's key: 50000 + weight, title, nid, sorted as a string). A row
   *   whose parent is missing is unreachable and left out, as in Book.
   */
  public static function order(array $rows, array $titles): array {
    $children = [];
    foreach ($rows as $nid => $row) {
      $key = (50000 + (int) $row['weight']) . ' ' . ($titles[$nid] ?? '') . ' ' . $nid;
      $children[(int) $row['pid']][$key] = (int) $nid;
    }
    $flat = [];
    $walk = static function (int $pid) use (&$walk, &$children, &$flat, $rows): void {
      if (empty($children[$pid])) {
        return;
      }
      ksort($children[$pid]);
      foreach ($children[$pid] as $nid) {
        $flat[$nid] = (int) $rows[$nid]['depth'];
        $walk($nid);
      }
    };
    $walk(0);
    return $flat;
  }

  /**
   * The Contents block for /api/json: root link, then contentsList().
   *
   * @param array $toc
   *   Shown pages below the root, in outline order:
   *   nid => ['anchor' => string, 'pid' => int, 'title' => string,
   *   'lang' => string (optional)].
   * @param array|null $root
   *   ['anchor' => string, 'title' => string] when the root is shown.
   */
  public static function contents(array $toc, ?array $root): string {
    $head = '';
    if ($root !== NULL) {
      $head = '<div class="shanti-texts-toc-root"><a href="#shanti-texts-' . Html::escape($root['anchor']) . '">'
        . Html::escape($root['title']) . '</a></div>';
    }
    return '<div id="shanti-texts-toc">' . $head . self::contentsList($toc) . '</div>';
  }

  /**
   * The Contents list, shaped like live D7's single_text_toc (views_tree).
   *
   * A page whose parent is not shown moves to the top level (S4).
   *
   * @param array $toc
   *   As contents().
   * @param string[] $controls
   *   Optional HTML after each page's link (the book page's edit buttons),
   *   keyed by nid.
   */
  public static function contentsList(array $toc, array $controls = []): string {
    $byParent = [];
    foreach ($toc as $nid => $row) {
      $byParent[isset($toc[$row['pid']]) ? $row['pid'] : 0][] = $nid;
    }
    $list = static function (int $parent) use (&$list, $byParent, $toc, $controls): string {
      if (empty($byParent[$parent])) {
        return '';
      }
      $out = '<ul>';
      foreach ($byParent[$parent] as $nid) {
        $id = Html::escape($toc[$nid]['anchor']);
        $lang = ($toc[$nid]['lang'] ?? '') !== '' ? ' lang="' . Html::escape($toc[$nid]['lang']) . '"' : '';
        $out .= '<li><a' . $lang . ' href="#shanti-texts-' . $id . '" id="shanti-texts-toc-' . $id . '">'
          . Html::escape($toc[$nid]['title']) . '</a>' . ($controls[$nid] ?? '') . $list($nid) . '</li>';
      }
      return $out . '</ul>';
    };
    return $list(0);
  }

}
