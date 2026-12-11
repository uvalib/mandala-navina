<?php

declare(strict_types=1);

namespace Drupal\mandala_texts;

use Drupal\Component\Utility\Html;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;

/**
 * The book page: a book root's whole-book display (Sprint 5 TX20).
 *
 * Port of D7's shanti_sarvaka_texts node--book.tpl.php and its preprocess:
 * the whole book on the left; on the right the Contents, Description and
 * Views tabs, each headed by the book's title; the PDF icon (a local PDF
 * only, as D7) and the edit buttons in Contents. Non-root pages never reach
 * this: BookPageRedirect sends them to the root's anchor (ADR 021
 * decision 4).
 *
 * Edit buttons (D7 shanti_sarvaka_texts_get_edit_widget): a pencil for each
 * page the viewer may update, and a plus to add a page under it, for viewers
 * with "add content to books" who may create books. D7 also checked the
 * collection's OG permissions; here node update and create access carry the
 * Group rules. Anonymous viewers never get them, so their cached page varies
 * only by permissions.
 */
class BookPage {

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected BookRenderer $bookRenderer,
    protected BookMeta $bookMeta,
    protected AccountInterface $currentUser,
    protected FileUrlGeneratorInterface $fileUrlGenerator,
    protected ModuleExtensionList $moduleList,
  ) {}

  /**
   * The render array that replaces a book root's fields on its page.
   */
  public function build(NodeInterface $root): array {
    $bid = (int) $root->id();
    $built = $this->bookRenderer->build($bid);
    $cache = CacheableMetadata::createFromObject($built['cache']);

    $controls = $this->controls($built['pages'], $cache);
    $title = self::titleMarkup((string) $root->label());

    $page = [
      '#theme' => 'mandala_texts_book',
      '#body' => $built['sections'],
      '#title_markup' => Markup::create($title),
      '#root_anchor' => BookRenderer::anchor($root),
      '#lang' => $built['lang'],
      '#pdf_url' => $this->pdfUrl($root),
      '#pdf_icon' => '/' . $this->moduleList->getPath('mandala_texts') . '/images/pdf-icon.png',
      '#root_controls' => Markup::create($controls[$bid] ?? ''),
      '#toc' => Markup::create(BookRenderer::contentsList($built['toc'], $controls)),
      '#meta' => Markup::create($this->bookMeta->html($root, $cache)),
      '#views' => Markup::create(BookRenderer::viewsLinks($bid)),
      '#attached' => ['library' => ['mandala_texts/book-page']],
    ];
    $cache->applyTo($page);
    return $page;
  }

  /**
   * Edit buttons per visible page, nid => HTML, for viewers who may edit.
   */
  protected function controls(array $pages, CacheableMetadata $cache): array {
    $cache->addCacheContexts(['user.permissions']);
    if (!$this->currentUser->hasPermission('add content to books')) {
      return [];
    }
    $create = $this->entityTypeManager->getAccessControlHandler('node')
      ->createAccess('book', $this->currentUser, [], TRUE);
    $cache->addCacheableDependency($create);
    $controls = [];
    foreach ($pages as $nid => $page) {
      $update = $page['node']->access('update', $this->currentUser, TRUE);
      $cache->addCacheableDependency($update);
      $html = '';
      if ($update->isAllowed()) {
        $html .= $this->button(Url::fromRoute('entity.node.edit_form', ['node' => $nid]), 'Edit this page', 'shanticon-pencil');
      }
      if ($create->isAllowed()) {
        $html .= $this->button(Url::fromRoute('node.add', ['node_type' => 'book'], ['query' => ['parent' => $nid]]), 'Add a new page under this one', 'shanticon-plus-square-o');
      }
      if ($html !== '') {
        $controls[$nid] = '<span class="shanti-texts-section-controls">' . $html . '</span>';
      }
    }
    return $controls;
  }

  /**
   * One edit button, as D7's.
   */
  protected function button(Url $url, string $title, string $icon): string {
    return '<a href="' . Html::escape($url->toString()) . '" title="' . $title . '" class="text-edit-button">'
      . '<i class="icon ' . $icon . '" aria-hidden="true"></i></a>';
  }

  /**
   * The URL of the root's own PDF (field_pdf_version), or NULL.
   *
   * D7 showed the icon only for a local PDF, not field_external_pdf.
   */
  protected function pdfUrl(NodeInterface $root): ?string {
    if (!$root->hasField('field_pdf_version') || !($file = $root->get('field_pdf_version')->entity)) {
      return NULL;
    }
    return $this->fileUrlGenerator->generateString($file->getFileUri());
  }

  /**
   * A title as HTML with D7's __x__ italics.
   *
   * As D7's shanti_sarvaka_process_title_markup().
   */
  public static function titleMarkup(string $title): string {
    return preg_replace('/__(.+?)__/', '<em>$1</em>', Html::escape($title));
  }

}
