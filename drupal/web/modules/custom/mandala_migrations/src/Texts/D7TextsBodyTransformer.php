<?php

namespace Drupal\mandala_migrations\Texts;

use Drupal\Component\Utility\Html;

/**
 * Migration-time body transform for one D7 Texts book (Sprint 5 TX15).
 *
 * Input: the book's pages in outline order, keyed by D7 nid. Output: each
 * page's new body. Per page:
 *
 * 1. A whole-XHTML-document wrapper is stripped (Spike 13 S5 finding 4: its
 *    "<title/>" swallows the page when full_html renders it).
 * 2. Footnotes are rewritten (ADR 021 section 3, variant A). D7 Texts holds
 *    three footnote schemes, all treated the same way:
 *    - 'nb': D7's own. Citation <a name="nbK" href="#nK">, definition
 *      <div class="footnote"><a name="nK"/><a href="#nbK">[K]</a> text</div>.
 *      Keys are strings ("12", "-b7-1").
 *    - 'ftn'/'edn': Word paste. Citation <a href="#_ftnN" name="_ftnrefN">,
 *      definition <div id="ftnN"><p><a href="#_ftnrefN" name="_ftnN">[N]</a>
 *      text</p></div>. Endnotes use edn.
 *    - 'sdfootnote'/'sdendnote': LibreOffice paste. Citation
 *      <a class="sdfootnoteanc" name="sdfootnoteNanc" href="#sdfootnoteNsym">,
 *      definition <div id="sdfootnoteN"><p><a class="sdfootnotesym"
 *      name="sdfootnoteNsym" href="#sdfootnoteNanc">N</a> text</p></div>.
 *    A citation resolves to the first definition of its key on the same page
 *    or a later one, in outline order (Spike 13 S5 finding 1: anthology
 *    chapters restart their numbering). A resolved citation becomes a plain
 *    <footnotes data-value data-text> tag whose data-text is its definition's
 *    text; the definition stays where it is, gets id txn-…, and its back-link
 *    points at txc-…, the id the page script gives its first citation. Nothing
 *    else is stored on the citation: CKEditor 5 keeps only those two
 *    attributes, so the script finds a citation's note by that text when the
 *    page is shown (mandala_texts/footnotes). Ids carry the D7 nid, so they
 *    are unique across the whole-book page, where D7's own anchors repeat. An
 *    unresolved citation is left as D7 has it.
 * 3. The text is Unicode-normalized to NFC.
 *
 * A page with no footnotes and no wrapper only gets NFC, so its markup is not
 * re-serialized.
 */
class D7TextsBodyTransformer {

  /**
   * Pages whose citations are numbered off from their notes, by D7 nid.
   *
   * Scheme => number added to each citation key on that page. D7 53946
   * ("Social Impacts and Benefits of Compassion", book 53866) was pasted with
   * its own Word numbering 1-8, but its notes are 48-55 on the book's notes
   * page; read in order, each citing sentence matches its note (checked
   * 2026-12-09). Without this, its citations would open the book's notes 1-8.
   */
  const CITATION_KEY_OFFSETS = [
    53946 => ['ftn' => 47],
  ];

  /**
   * Transforms one book.
   *
   * @param array<int, string> $pages
   *   D7 nid => body HTML, in outline order.
   *
   * @return array{pages: array<int, string>, stats: array<int, array<string, int>>, links: array<int, array<int, array{0: string, 1: string}>>}
   *   'pages': D7 nid => new body. 'stats': D7 nid => counts of citations,
   *   resolved, unresolved, definitions and uncited definitions, per page with
   *   any footnote markup. 'links': D7 nid => the page's resolved citations
   *   in document order, each [citation id, definition id] (the resolution
   *   the page script has to reproduce; for verification).
   */
  public static function transformBook(array $pages): array {
    $docs = [];
    $parsed = [];
    $order = [];
    foreach ($pages as $nid => $html) {
      $order[$nid] = count($order);
      $unwrapped = self::unwrap((string) $html);
      if (!self::mayHaveFootnotes($unwrapped)) {
        $docs[$nid] = $unwrapped === $html ? NULL : $unwrapped;
        continue;
      }
      $dom = Html::load($unwrapped);
      $p = self::parse($dom);
      if (!$p['cites'] && !$p['defs']) {
        // A false positive of the pre-check: keep the markup as stored.
        $docs[$nid] = $unwrapped === $html ? NULL : $unwrapped;
        continue;
      }
      foreach (self::CITATION_KEY_OFFSETS[$nid] ?? [] as $scheme => $offset) {
        foreach ($p['cites'] as &$cite) {
          [$s, $k] = explode(':', $cite['key'], 2);
          if ($s === $scheme && ctype_digit($k)) {
            $cite['key'] = $s . ':' . ((int) $k + $offset);
          }
        }
        unset($cite);
      }
      $docs[$nid] = $dom;
      $parsed[$nid] = $p;
    }

    // Definitions by key, in outline then document order.
    $defsByKey = [];
    foreach ($parsed as $nid => $p) {
      foreach ($p['defs'] as $i => $def) {
        $defsByKey[$def['key']][] = [$nid, $i];
      }
    }

    // Resolve, and assign ids. A definition's back-link goes to its first
    // citation.
    $stats = [];
    $backlink = [];
    foreach ($parsed as $nid => &$p) {
      $used = [];
      foreach ($p['defs'] as &$def) {
        $def['id'] = self::uniqueId('txn-' . $nid . '-' . self::idKey($def['key']), $used);
      }
      unset($def);
      $stats[$nid] = ['citations' => count($p['cites']), 'resolved' => 0, 'unresolved' => 0, 'definitions' => count($p['defs']), 'uncited' => 0];
    }
    unset($p);
    foreach ($parsed as $nid => &$p) {
      $used = [];
      foreach ($p['cites'] as &$cite) {
        $cite['id'] = self::uniqueId('txc-' . $nid . '-' . self::idKey($cite['key']), $used);
        $cite['def'] = NULL;
        foreach ($defsByKey[$cite['key']] ?? [] as [$defNid, $i]) {
          if ($order[$defNid] >= $order[$nid]) {
            $cite['def'] = [$defNid, $i];
            $backlink[$defNid][$i] ??= $cite['id'];
            break;
          }
        }
        $stats[$nid][$cite['def'] ? 'resolved' : 'unresolved']++;
      }
      unset($cite);
    }
    unset($p);

    // Rewrite definitions first: a citation's data-text is the definition's
    // text without its back-link, taken before the back-link is rewritten.
    $texts = [];
    $links = [];
    foreach ($parsed as $nid => $p) {
      $containers = array_column($p['defs'], 'container');
      foreach ($p['defs'] as $i => $def) {
        $others = array_filter($containers, fn($c) => $c !== $def['container']);
        $texts[$nid][$i] = self::definitionText($def, $others);
      }
    }
    foreach ($parsed as $nid => $p) {
      foreach ($p['defs'] as $i => $def) {
        if (!isset($backlink[$nid][$i])) {
          $stats[$nid]['uncited']++;
        }
        self::rewriteDefinition($def, $backlink[$nid][$i] ?? NULL);
      }
      foreach ($p['cites'] as $cite) {
        if ($cite['def']) {
          [$defNid, $i] = $cite['def'];
          self::rewriteCitation($cite, $texts[$defNid][$i]);
          $links[$nid][] = [$cite['id'], $parsed[$defNid]['defs'][$i]['id']];
        }
      }
    }

    $out = [];
    foreach ($pages as $nid => $html) {
      $doc = $docs[$nid];
      if ($doc instanceof \DOMDocument) {
        $html = Html::serialize($doc);
      }
      elseif (is_string($doc)) {
        $html = $doc;
      }
      $out[$nid] = self::nfc((string) $html);
    }
    // Pages without footnote markup carry no stats.
    $stats = array_filter($stats, fn($s) => $s['citations'] || $s['definitions']);
    return ['pages' => $out, 'stats' => $stats, 'links' => $links];
  }

  /**
   * Strips a whole-XHTML-document wrapper (opened, and in D7 never closed).
   */
  public static function unwrap(string $html): string {
    if (preg_match('/^\s*(?:<\?xml[^>]*>\s*)?(?:<!DOCTYPE[^>]*>\s*)?<html\b.*?<body[^>]*>/is', $html, $m)) {
      $html = preg_replace('/<\/body>\s*<\/html>\s*$/i', '', substr($html, strlen($m[0])));
    }
    return $html;
  }

  /**
   * NFC-normalizes, leaving the string untouched when it already is.
   */
  public static function nfc(string $html): string {
    if ($html === '' || \Normalizer::isNormalized($html, \Normalizer::FORM_C)) {
      return $html;
    }
    $normalized = \Normalizer::normalize($html, \Normalizer::FORM_C);
    return $normalized === FALSE ? $html : $normalized;
  }

  /**
   * Cheap pre-check, so most pages skip the DOM round trip.
   */
  protected static function mayHaveFootnotes(string $html): bool {
    return (bool) preg_match('/(?:name|href)\s*=\s*"#?(?:nb|_ftn|_edn|sdfootnote|sdendnote)/i', $html);
  }

  /**
   * Classifies an anchor: [role, key] or NULL.
   *
   * Role 'cite', 'def' (the element that names the definition) or 'back'
   * (the definition's link back to the citation). In the Word and
   * LibreOffice schemes one element is both 'def' and 'back'.
   */
  protected static function classify(\DOMElement $a): ?array {
    $name = $a->getAttribute('name') ?: $a->getAttribute('id');
    $href = $a->getAttribute('href');
    if ($name !== '') {
      if (preg_match('/^nb(.+)$/', $name, $m)) {
        return ['cite', 'nb:' . $m[1]];
      }
      if (preg_match('/^_(ftn|edn)ref(\d+)$/', $name, $m)) {
        return ['cite', $m[1] . ':' . $m[2]];
      }
      if (preg_match('/^(sdfootnote|sdendnote)(\d+)anc$/', $name, $m)) {
        return ['cite', $m[1] . ':' . $m[2]];
      }
      if (preg_match('/^_(ftn|edn)(\d+)$/', $name, $m)) {
        return ['def', $m[1] . ':' . $m[2]];
      }
      if (preg_match('/^(sdfootnote|sdendnote)(\d+)sym$/', $name, $m)) {
        return ['def', $m[1] . ':' . $m[2]];
      }
      // D7 scheme definition anchor: n + key, inside div.footnote (checked
      // by the caller; "nb…" is a citation, matched above).
      if (preg_match('/^n(.+)$/', $name, $m) && self::inFootnoteDiv($a)) {
        return ['def', 'nb:' . $m[1]];
      }
    }
    if (preg_match('/^#nb(.+)$/', $href, $m) && self::inFootnoteDiv($a)) {
      return ['back', 'nb:' . $m[1]];
    }
    // Citations written with only an href (no name).
    if ($name === '') {
      if (preg_match('/^#_(ftn|edn)(\d+)$/', $href, $m)) {
        return ['cite', $m[1] . ':' . $m[2]];
      }
      if (preg_match('/^#(sdfootnote|sdendnote)(\d+)sym$/', $href, $m)) {
        return ['cite', $m[1] . ':' . $m[2]];
      }
      if (preg_match('/^#_(ftn|edn)ref(\d+)$/', $href, $m)) {
        return ['def', $m[1] . ':' . $m[2]];
      }
      if (preg_match('/^#(sdfootnote|sdendnote)(\d+)anc$/', $href, $m)) {
        return ['def', $m[1] . ':' . $m[2]];
      }
    }
    return NULL;
  }

  /**
   * Citations and definitions of one page, in document order.
   */
  protected static function parse(\DOMDocument $dom): array {
    $xp = new \DOMXPath($dom);
    $cites = [];
    $defs = [];
    $byContainer = [];
    foreach (iterator_to_array($xp->query('//a')) as $a) {
      $c = self::classify($a);
      if (!$c) {
        continue;
      }
      [$role, $key] = $c;
      if ($role === 'cite') {
        $cites[] = ['key' => $key, 'el' => $a];
        continue;
      }
      $container = self::container($a, $key);
      $h = spl_object_id($container);
      if (!isset($byContainer[$h])) {
        $byContainer[$h] = count($defs);
        $defs[] = ['key' => $key, 'container' => $container, 'def' => NULL, 'back' => NULL];
      }
      $d = &$defs[$byContainer[$h]];
      // nb: the 'def' anchor and the 'back' link are two elements. Word and
      // LibreOffice: one element is both.
      if ($role === 'def' && !$d['def']) {
        $d['def'] = $a;
        if (!str_starts_with($key, 'nb:')) {
          $d['back'] = $a;
        }
      }
      elseif ($role === 'back' && !$d['back']) {
        $d['back'] = $a;
      }
      unset($d);
    }
    return ['cites' => $cites, 'defs' => self::rekeyByDivId($defs)];
  }

  /**
   * Gives a mislabeled Word or LibreOffice definition its div's key.
   *
   * D7 49446 (and its copy 49621) has endnotes 1-3 in div#edn1-3, each
   * labeled name="_edn4": the label is wrong and the div is right. Such a
   * definition was found outside a div of its own key (container() fell back
   * to its paragraph). It takes the key of the nearest enclosing div of the
   * same scheme, keeping its paragraph as container (49446's div#edn1 also
   * holds the "Footnotes" heading), but only when no other
   * definition on the page has that key, so a well-formed page never changes.
   *
   * One left without a div of its own (49621 starts its endnotes with note 1
   * bare, labeled _edn4) while another definition of its key sits in that
   * key's div is marked mislabeled, so no citation resolves to it: citation 4
   * opens the real note 4, and citation 1 stays as D7 has it.
   */
  protected static function rekeyByDivId(array $defs): array {
    $keys = array_count_values(array_column($defs, 'key'));
    $inOwnDiv = fn(array $def) => !empty($def['rekeyed']) || $def['container']->getAttribute('id') === str_replace(':', '', $def['key']);
    foreach ($defs as &$def) {
      [$scheme] = explode(':', $def['key'], 2);
      if ($scheme === 'nb' || $inOwnDiv($def)) {
        continue;
      }
      for ($el = $def['def']?->parentNode; $el instanceof \DOMElement; $el = $el->parentNode) {
        if ($el->tagName === 'div' && preg_match('/^' . $scheme . '(\d+)$/', $el->getAttribute('id'), $m)) {
          $key = $scheme . ':' . $m[1];
          if (!isset($keys[$key])) {
            $keys[$def['key']]--;
            $keys[$key] = 1;
            $def['key'] = $key;
            $def['rekeyed'] = TRUE;
          }
          break;
        }
      }
    }
    unset($def);
    $ownKeys = [];
    foreach ($defs as $def) {
      if (!str_starts_with($def['key'], 'nb:') && $inOwnDiv($def)) {
        $ownKeys[$def['key']] = TRUE;
      }
    }
    foreach ($defs as &$def) {
      if (isset($ownKeys[$def['key']]) && !$inOwnDiv($def)) {
        [$scheme, $k] = explode(':', $def['key'], 2);
        $def['key'] = $scheme . ':mislabeled-' . $k;
      }
    }
    unset($def);
    return $defs;
  }

  /**
   * The element holding a definition's text.
   */
  protected static function container(\DOMElement $a, string $key): \DOMElement {
    if (str_starts_with($key, 'nb:')) {
      return self::inFootnoteDiv($a);
    }
    // Word: div#ftnN / div#ednN; LibreOffice: div#sdfootnoteN / div#sdendnoteN.
    $divId = str_replace(':', '', $key);
    $p = NULL;
    for ($el = $a->parentNode; $el instanceof \DOMElement; $el = $el->parentNode) {
      if ($el->tagName === 'div' && $el->getAttribute('id') === $divId) {
        return $el;
      }
      if (!$p && in_array($el->tagName, ['p', 'li', 'div'], TRUE)) {
        $p = $el;
      }
    }
    return $p ?? ($a->parentNode instanceof \DOMElement ? $a->parentNode : $a);
  }

  /**
   * The enclosing div.footnote (D7 scheme), or NULL.
   */
  protected static function inFootnoteDiv(\DOMElement $a): ?\DOMElement {
    for ($el = $a->parentNode; $el instanceof \DOMElement; $el = $el->parentNode) {
      if ($el->tagName === 'div' && preg_match('/(^|\s)footnote(\s|$)/', $el->getAttribute('class'))) {
        return $el;
      }
    }
    return NULL;
  }

  /**
   * A definition's text as HTML: its container without the back-link.
   *
   * Many D7 rows write <a name="nN"/>, which HTML does not self-close, so the
   * definition text ends up inside that anchor (S5 finding 3): the 'def'
   * anchor's children are kept, only the anchor itself goes.
   *
   * Other definitions' containers inside this one are left out: Word
   * endnotes are often stored as <p><div id="edn1">…</p><p><div id="edn2">…
   * with the divs never closed, so the parser nests every later endnote inside
   * the first one (D7 67317, 2026-12-03).
   *
   * @param \DOMElement[] $others
   *   The page's other definition containers.
   */
  protected static function definitionText(array $def, array $others = []): string {
    $dom = $def['container']->ownerDocument;
    $html = '';
    $skip = array_merge([$def['back']], $others);
    $holdsSkipped = function (\DOMElement $el) use ($skip): bool {
      foreach ($skip as $node) {
        if ($node && $node !== $el && self::containsNode($el, $node)) {
          return TRUE;
        }
      }
      return FALSE;
    };
    $walk = function (\DOMNode $parent) use (&$walk, &$html, $def, $dom, $skip, $holdsSkipped) {
      foreach ($parent->childNodes as $child) {
        if (in_array($child, $skip, TRUE)) {
          continue;
        }
        if ($child === $def['def']) {
          $walk($child);
          continue;
        }
        if ($child instanceof \DOMElement && $holdsSkipped($child)) {
          // Descend into the wrapper of a left-out node (e.g. the <p> around
          // the back-link in a Word definition) to drop only that node.
          $html .= '<' . $child->tagName . '>';
          $walk($child);
          $html .= '</' . $child->tagName . '>';
          continue;
        }
        $html .= $dom->saveHTML($child);
      }
    };
    $walk($def['container']);
    $html = preg_replace('/\s+/u', ' ', $html);
    // Leading non-breaking spaces and empty paragraphs left by the link.
    $html = preg_replace('/^(?:\s|&nbsp;|\x{00A0})+/u', '', $html);
    $html = preg_replace('/(<(p|span|sup)>)(?:\s|&nbsp;|\x{00A0})+/u', '$1', $html);
    // Wrappers emptied by a left-out node.
    do {
      $html = preg_replace('#<(p|div|span)>(?:\s|&nbsp;|\x{00A0})*</\1>#u', '', $html, -1, $n);
    } while ($n);
    return trim($html);
  }

  protected static function containsNode(\DOMNode $haystack, ?\DOMNode $needle): bool {
    for ($n = $needle; $n; $n = $n->parentNode) {
      if ($n === $haystack) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Gives a definition its id and points its back-link at its first citation.
   */
  protected static function rewriteDefinition(array $def, ?string $citationId): void {
    $container = $def['container'];
    $dom = $container->ownerDocument;
    $container->setAttribute('id', $def['id']);
    $class = trim($container->getAttribute('class') . ' tx-fn-note');
    $container->setAttribute('class', $class);

    $label = $def['back'] ? trim($def['back']->textContent) : '';
    if ($def['back']) {
      $link = $dom->createElement($citationId ? 'a' : 'span');
      $link->setAttribute('class', 'tx-fn-backlink');
      if ($citationId) {
        $link->setAttribute('href', '#' . $citationId);
      }
      $link->appendChild($dom->createTextNode($label !== '' ? $label : self::label($def['key'])));
      $def['back']->parentNode->replaceChild($link, $def['back']);
    }
    // nb: unwrap the separate definition anchor, keeping its children.
    if ($def['def'] && $def['def'] !== $def['back'] && $def['def']->parentNode) {
      $anchor = $def['def'];
      while ($anchor->firstChild) {
        $anchor->parentNode->insertBefore($anchor->firstChild, $anchor);
      }
      $anchor->parentNode->removeChild($anchor);
    }
  }

  /**
   * Replaces a citation with a footnotes tag carrying its definition's text.
   */
  protected static function rewriteCitation(array $cite, string $text): void {
    $a = $cite['el'];
    $dom = $a->ownerDocument;
    $value = trim(preg_replace('/[\[\]\s\x{00A0}]+/u', ' ', $a->textContent));
    if ($value === '') {
      $value = self::label($cite['key']);
    }
    // Only data-value and data-text: CKEditor 5 drops every other attribute
    // of the tag and any element wrapped around it (tested 2026-12-03), so
    // the link to the note is found by its text when the page is shown
    // (mandala_texts/footnotes).
    $fn = $dom->createElement('footnotes');
    $fn->setAttribute('data-value', $value);
    $fn->setAttribute('data-text', $text);

    // A <sup> holding only the citation goes too: the footnotes markup is
    // already a superscript.
    $target = $a;
    $parent = $a->parentNode;
    if ($parent instanceof \DOMElement && $parent->tagName === 'sup' && trim($parent->textContent) === trim($a->textContent)) {
      $target = $parent;
    }
    // Word wraps the label in <span class="MsoFootnoteReference">/<sup>
    // inside the anchor; textContent above already flattened it.
    $target->parentNode->replaceChild($fn, $target);
  }

  /**
   * The number shown for a key: its trailing digits, or the key.
   */
  protected static function label(string $key): string {
    $k = explode(':', $key, 2)[1] ?? $key;
    return preg_match('/(\d+)$/', $k, $m) ? $m[1] : $k;
  }

  /**
   * An id-safe form of a key ("nb:-b7-1" -> "nb-b7-1", "ftn:3" -> "ftn3").
   */
  protected static function idKey(string $key): string {
    [$scheme, $k] = explode(':', $key, 2) + [1 => ''];
    $k = trim(preg_replace('/[^A-Za-z0-9]+/', '-', $k), '-');
    return ($scheme === 'nb' ? '' : $scheme) . $k;
  }

  protected static function uniqueId(string $base, array &$used): string {
    $used[$base] = ($used[$base] ?? 0) + 1;
    return $used[$base] > 1 ? $base . '-' . $used[$base] : $base;
  }

}
