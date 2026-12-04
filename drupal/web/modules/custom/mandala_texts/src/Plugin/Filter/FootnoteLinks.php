<?php

namespace Drupal\mandala_texts\Plugin\Filter;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\filter\Attribute\Filter;
use Drupal\filter\FilterProcessResult;
use Drupal\filter\Plugin\FilterBase;
use Drupal\filter\Plugin\FilterInterface;

/**
 * Adds the Texts footnote script to text with footnotes (Sprint 5 TX15).
 *
 * The TX15 body transform stores each citation as a plain
 * <footnotes data-value data-text> tag and leaves its note where the author
 * put it, with id txn-… (ADR 021 section 3, variant A). Nothing linking the
 * two can be stored on the citation: CKEditor 5 keeps only those two
 * attributes and drops anything wrapped around the tag (tested 2026-12-03).
 * So the script attached here links each citation to its note by text when
 * the page is shown, and opens the note in a dialog when the citation is
 * clicked (mandala_texts/footnotes). The markup itself is not changed.
 */
#[Filter(
  id: 'mandala_texts_footnote_links',
  title: new TranslatableMarkup('Texts footnote links'),
  description: new TranslatableMarkup('Adds the script that links Texts footnote citations to their notes and shows a note in a dialog when its citation is clicked.'),
  type: FilterInterface::TYPE_TRANSFORM_REVERSIBLE,
  weight: 10,
)]
class FootnoteLinks extends FilterBase {

  /**
   * {@inheritdoc}
   */
  public function process($text, $langcode) {
    $result = new FilterProcessResult($text);
    if (str_contains($text, 'js-footnote-citation') || str_contains($text, 'tx-fn-note')) {
      $result->addAttachments(['library' => ['mandala_texts/footnotes']]);
    }
    return $result;
  }

  /**
   * {@inheritdoc}
   */
  public function tips($long = FALSE) {
    return NULL;
  }

}
