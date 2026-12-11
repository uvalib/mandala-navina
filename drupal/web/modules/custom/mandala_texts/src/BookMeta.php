<?php

declare(strict_types=1);

namespace Drupal\mandala_texts;

use Drupal\Component\Utility\Html;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\node\NodeInterface;

/**
 * A book's Description pane: D7's single_text_meta view (TX20, TX23).
 *
 * Used for /api/json's bibl_summary and the book page's Description tab.
 * Same fields, order, labels and rewrites as D7's panel_pane_default display
 * (the DB override, which wins over the feature's code default):
 * featured image + description (no label), Collection, Visibility, Author,
 * Editor, Translator, Year published, Original year published, Language,
 * Subjects, Places, Terms (KMaps popovers, whose kmap-tag-group markup the
 * React app turns into its own popovers), UID, DOI (label always shown),
 * Journal Title/Volume/Issue, Pages, PDF, Rights and the Creative Commons
 * licence (no label). An empty field is left out, except UID and DOI.
 *
 * Deviation (ADR 008, display only): D7's Views printed each label as bare
 * text against the field's own markup; here each field is a
 * div.views-field with its label in span.views-label, so the theme can style
 * it. Values come from D11's own field formatters.
 */
class BookMeta {

  /**
   * D7 OG group_access labels for a collection's field_group_access.
   */
  protected const GROUP_ACCESS = [
    0 => 'Public - accessible to all site users',
    1 => 'Private - accessible only to group members',
  ];

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected RendererInterface $renderer,
  ) {}

  /**
   * The pane's HTML for a book root, adding its cacheability to $cache.
   */
  public function html(NodeInterface $root, CacheableMetadata $cache): string {
    $cache->addCacheableDependency($root);
    $rows = [];

    $lead = $this->field($root, 'field_general_featured_image', 'image', ['image_style' => 'medium'], $cache)
      . $this->field($root, 'field_dc_description', 'text_default', [], $cache);
    if ($lead !== '') {
      $rows[] = $this->row('dc-description', '', $lead);
    }

    $collection = $this->collection($root, $cache);
    if ($collection !== NULL) {
      $rows[] = $this->row('og-collection-ref', 'Collection', '<a href="' . Html::escape($collection->toUrl()->toString()) . '">' . Html::escape((string) $collection->label()) . '</a>');
    }
    $rows[] = $this->row('group-content-access', 'Visibility', Html::escape($this->visibility($root, $collection)));

    foreach ([
      'field_book_author' => 'Author',
      'field_book_editor' => 'Editor',
      'field_book_translator' => 'Translator',
    ] as $field => $label) {
      $this->add($rows, $field, $label, $this->field($root, $field, 'string', [], $cache));
    }
    foreach ([
      'field_dc_date_publication_year' => 'Year published',
      'field_dc_date_orginial_year' => 'Original year published',
    ] as $field => $label) {
      $this->add($rows, $field, $label, $this->year($root, $field));
    }
    foreach ([
      'field_language_kmap' => 'Language',
      'field_kmap_term' => 'Subjects',
      'field_kmap_places' => 'Places',
      'field_kmap_terms' => 'Terms',
    ] as $field => $label) {
      $this->add($rows, $field, $label, $this->field($root, $field, 'kmap_popover_formatter', [], $cache));
    }

    // D7 printed its own nid here; the D11 nid takes its place.
    $rows[] = $this->row('nid', 'UID', 'mandala-texts-' . $root->id());
    $doi = $this->value($root, 'field_doi');
    $rows[] = $this->row('doi', 'DOI', $doi === NULL ? '' : '<a href="' . Html::escape($doi) . '" target="_blank">' . Html::escape($doi) . '</a>');

    foreach ([
      'field_journal_title' => 'Journal Title',
      'field_journal_volume' => 'Journal Volume',
      'field_journal_issue' => 'Journal Issue',
      'field_pages' => 'Pages',
    ] as $field => $label) {
      $this->add($rows, $field, $label, $this->field($root, $field, 'string', [], $cache));
    }

    $this->add($rows, 'field_external_pdf', 'PDF', $this->pdf($root));
    $this->add($rows, 'field_dc_rights_general', 'Rights', $this->field($root, 'field_dc_rights_general', 'text_default', [], $cache));
    $this->add($rows, 'field_dc_rights_creativecommons', '', $this->field($root, 'field_dc_rights_creativecommons', 'list_default', [], $cache));

    return '<div class="view view-single-text-meta view-id-single_text_meta view-display-id-panel_pane_default">'
      . '<div class="view-content"><div>' . implode('', $rows) . '</div></div></div>';
  }

  /**
   * Adds a row unless its content is empty.
   */
  protected function add(array &$rows, string $field, string $label, string $content): void {
    if (trim($content) !== '') {
      $rows[] = $this->row(str_replace(['field_', '_'], ['', '-'], $field), $label, $content);
    }
  }

  /**
   * One field's row.
   */
  protected function row(string $name, string $label, string $content): string {
    return '<div class="views-field views-field-' . $name . '">'
      . ($label !== '' ? '<span class="views-label">' . Html::escape($label) . '</span> ' : '')
      . '<div class="field-content">' . $content . '</div></div>';
  }

  /**
   * A field rendered by a D11 formatter with its label hidden, or ''.
   */
  protected function field(NodeInterface $node, string $field, string $formatter, array $settings, CacheableMetadata $cache): string {
    if (!$node->hasField($field) || $node->get($field)->isEmpty()) {
      return '';
    }
    $build = $node->get($field)->view(['label' => 'hidden', 'type' => $formatter, 'settings' => $settings]);
    $html = (string) $this->renderer->renderInIsolation($build);
    $cache->addCacheableDependency(CacheableMetadata::createFromRenderArray($build));
    return $html;
  }

  /**
   * A datetime field shown as its year only (D7 format_type year_only).
   */
  protected function year(NodeInterface $node, string $field): string {
    $value = $this->value($node, $field);
    return $value === NULL ? '' : Html::escape(substr($value, 0, 4));
  }

  /**
   * D7's PDF rewrite: an external PDF link, else View | Download links.
   */
  protected function pdf(NodeInterface $node): string {
    $external = $this->value($node, 'field_external_pdf');
    if ($external !== NULL) {
      return '<a href="' . Html::escape($external) . '">PDF Version</a>';
    }
    if (!$node->hasField('field_pdf_version') || !($file = $node->get('field_pdf_version')->entity)) {
      return '';
    }
    $url = Html::escape($file->createFileUrl());
    return '<a href="' . $url . '" target="_blank">View</a> | <a href="' . $url . '" download>Download</a>';
  }

  /**
   * D7's Visibility: the book's own setting, else its collection's + "(default)".
   */
  protected function visibility(NodeInterface $root, ?object $collection): string {
    $own = (int) ($this->value($root, 'field_group_content_access') ?? 0);
    if ($own !== 0) {
      $allowed = options_allowed_values($root->get('field_group_content_access')->getFieldDefinition()->getFieldStorageDefinition(), $root);
      return (string) ($allowed[$own] ?? $own);
    }
    $group = $collection && $collection->hasField('field_group_access') && !$collection->get('field_group_access')->isEmpty()
      ? (int) $collection->get('field_group_access')->value
      : 0;
    return (self::GROUP_ACCESS[$group] ?? (string) $group) . ' (default)';
  }

  /**
   * The book's collection or subcollection group, if any.
   */
  protected function collection(NodeInterface $root, CacheableMetadata $cache): ?object {
    $storage = $this->entityTypeManager->getStorage('group_relationship');
    foreach ($storage->loadByEntity($root) as $relationship) {
      $group = $relationship->getGroup();
      if (in_array($group->bundle(), ['collection', 'subcollection'], TRUE) && $group->access('view')) {
        $cache->addCacheableDependency($group)->addCacheableDependency($relationship);
        return $group;
      }
    }
    $cache->addCacheTags(['group_relationship_list:plugin:group_node:book']);
    return NULL;
  }

  /**
   * A single-value field's main value, or NULL.
   */
  protected function value(NodeInterface $node, string $field): ?string {
    if (!$node->hasField($field) || $node->get($field)->isEmpty()) {
      return NULL;
    }
    $item = $node->get($field)->first();
    $value = $item->getValue()[$item->mainPropertyName()] ?? NULL;
    return $value === NULL || $value === '' ? NULL : (string) $value;
  }

}
