<?php

namespace Drupal\mandala_texts;

use Drupal\Component\Utility\Html;
use Drupal\Core\Render\RendererInterface;
use Drupal\footnotes\FootnotesCollection;
use Drupal\node\NodeInterface;

/**
 * The per-page notes list of a D11-made Texts page (Sprint 5 TX15 part C).
 *
 * Pages made in D11 (by the splitter, or written in D11) keep each note only
 * inside its citation, as <footnotes data-value data-text>; the Footnotes
 * module's own list is off in full_html (footnotes_footer_disable, Spike 4b),
 * so without this list a reader sees notes one at a time in the dialog. Than
 * decided (2026-11-16, TX6) that such pages show the dialog AND a list, built
 * like Spike 4b Option 3: from the page's own stored text, not the module's
 * page-wide accumulator, so it is right under the render cache. Migrated D7
 * pages keep their notes where D7 has them and get no list (Than, 2026-12-09).
 *
 * Numbering uses the Footnotes module's own FootnotesCollection, fed the
 * citations in document order, as its filter does, so each list number equals
 * its citation's. List items are .tx-fn-note, so mandala_texts/footnotes links
 * each citation to its item by text and shows it in the dialog, and
 * .tx-fn-backlink, whose target id the script puts on the citation.
 */
class NotesList {

  /**
   * The list for a book page, or '' when it gets none.
   *
   * Only D11-made pages (no D7 legacy nid) get a list. Shared by the page view
   * (mandala_texts_node_view()) and the whole-book render (BookRenderer).
   */
  public static function forNode(NodeInterface $node, RendererInterface $renderer): string {
    if ($node->bundle() !== 'book'
      || !$node->hasField('field_legacy_nid')
      || !$node->get('field_legacy_nid')->isEmpty()
      || !$node->hasField('field_book_content')
      || $node->get('field_book_content')->isEmpty()) {
      return '';
    }
    return self::build(
      (string) $node->get('field_book_content')->value,
      'd11-' . $node->id(),
      function (string $text) use ($renderer): string {
        $element = [
          '#type' => 'processed_text',
          '#text' => $text,
          '#format' => 'footnote',
        ];
        return (string) $renderer->renderInIsolation($element);
      },
    );
  }

  /**
   * The list's HTML for one body, or '' when it has no citations.
   *
   * @param string $html
   *   The stored body (before filters).
   * @param string $idPrefix
   *   Prefix for the item ids, unique on the page, e.g. 'd11-123'.
   * @param callable $filterText
   *   fn(string $text): string, the note's text made safe for output (the
   *   Footnotes filter runs it through the `footnote` text format).
   */
  public static function build(string $html, string $idPrefix, callable $filterText): string {
    if (stripos($html, '<footnotes') === FALSE) {
      return '';
    }
    $dom = Html::load($html);
    $collection = new FootnotesCollection();
    $items = [];
    $n = 0;
    foreach ($dom->getElementsByTagName('footnotes') as $node) {
      /** @var \DOMElement $node */
      $text = $node->getAttribute('data-text');
      if ($text === '') {
        foreach ($node->childNodes as $child) {
          $text .= $dom->saveHTML($child);
        }
      }
      // Collapse off, as full_html's Footnotes filter has it.
      $fn = $collection->add($node->getAttribute('data-value'), $text, FALSE);
      $n++;
      $id = Html::cleanCssIdentifier($idPrefix . '-' . $n);
      $items[] = '<li class="footnotes__item-wrapper tx-fn-note" id="txn-' . $id . '">'
        . '<span class="footnotes__item-backlinks"><a class="footnotes__item-backlink tx-fn-backlink" href="#txc-' . $id . '">' . Html::escape((string) $fn['value']) . '</a></span> '
        . '<span class="footnotes__item-text">' . $filterText($text) . '</span></li>';
    }
    return $items ? '<ul class="footnotes tx-fn-list">' . implode('', $items) . '</ul>' : '';
  }

}
