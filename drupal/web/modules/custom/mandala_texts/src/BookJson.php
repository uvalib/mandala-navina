<?php

declare(strict_types=1);

namespace Drupal\mandala_texts;

use Drupal\Core\Cache\CacheableJsonResponse;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Cache\CacheableResponse;
use Drupal\Core\Cache\CacheableResponseInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountSwitcherInterface;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\node\NodeInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The /api/json document of a Texts book (Sprint 5 TX23, ADR 021 decision 5).
 *
 * Port of D7 shanti_texts_node_json(), which the React app (mandala-om,
 * TextsViewer via useMandala) fetches from the Solr record's url_json:
 * - Any page nid collapses to its book root, as D7 did.
 * - The fields the React app reads keep D7's names: nid, title, alias,
 *   book.mlid, full_markup, toc_links, bibl_summary, views_links. The rest is
 *   curated, not D7's raw node dump (same choice as Images' /api/json).
 * - JSONP through ?callback= or ?json_wrf=, as D7, because the React app
 *   calls Texts by direct cross-origin JSONP. Scoped to books (Than,
 *   2026-12-11); Images' missing JSONP is a separate deferred note.
 *
 * JSONP is answered with anonymous access only. A <script> request carries
 * the session cookie whenever the calling page is same-site (SameSite=Lax:
 * any *.virginia.edu page), so a JSONP answer computed for the logged-in
 * viewer could hand a private book to a third-party page. Plain JSON, which a
 * browser only lets a cross-origin page read through CORS without
 * credentials, keeps the viewer's own access.
 */
class BookJson {

  /**
   * A JSONP callback name: identifiers and dots only (D7 used check_plain).
   */
  public const CALLBACK_PATTERN = '/^[A-Za-z_$][A-Za-z0-9_$]*(\.[A-Za-z_$][A-Za-z0-9_$]*)*$/';

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected BookRenderer $bookRenderer,
    protected BookMeta $bookMeta,
    protected AccountSwitcherInterface $accountSwitcher,
  ) {}

  /**
   * The response for a book node (root or page) the route let through.
   */
  public function response(NodeInterface $node, Request $request): Response&CacheableResponseInterface {
    $callback = self::callback($request);
    $bid = $this->bookRenderer->bookId($node);
    if ($bid === NULL) {
      throw new NotFoundHttpException();
    }
    $root = (int) $node->id() === $bid ? $node : $this->entityTypeManager->getStorage('node')->load($bid);
    if (!$root instanceof NodeInterface) {
      throw new NotFoundHttpException();
    }

    $cache = (new CacheableMetadata())
      ->addCacheableDependency($node)
      ->addCacheableDependency($root)
      ->addCacheContexts(['url.query_args:callback', 'url.query_args:json_wrf']);
    $account = $callback !== NULL ? new AnonymousUserSession() : NULL;
    foreach ([$node, $root] as $checked) {
      $access = $checked->access('view', $account, TRUE);
      $cache->addCacheableDependency($access);
      if (!$access->isAllowed()) {
        // 404, as D7's shanti_general_api_check(): never confirm it exists.
        throw new NotFoundHttpException();
      }
    }

    $data = $this->data($root, $callback !== NULL, $cache);
    if ($callback === NULL) {
      $response = new CacheableJsonResponse($data);
    }
    else {
      $response = new CacheableResponse(
        $callback . '(' . json_encode($data, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) . ');',
        200,
        ['Content-Type' => 'text/javascript; charset=utf-8'],
      );
    }
    $response->headers->set('Access-Control-Allow-Origin', '*');
    $response->addCacheableDependency($cache);
    return $response;
  }

  /**
   * The JSONP callback name, or NULL for plain JSON.
   */
  public static function callback(Request $request): ?string {
    $callback = (string) ($request->query->get('callback') ?: $request->query->get('json_wrf') ?: '');
    if ($callback === '') {
      return NULL;
    }
    if (strlen($callback) > 128 || !preg_match(self::CALLBACK_PATTERN, $callback)) {
      throw new BadRequestHttpException('Invalid callback.');
    }
    return $callback;
  }

  /**
   * The document for a book root.
   *
   * @param bool $anonymous
   *   Render the book as the anonymous user (JSONP).
   */
  protected function data(NodeInterface $root, bool $anonymous, CacheableMetadata $cache): array {
    $render = fn () => [
      $this->bookRenderer->build((int) $root->id()),
      $this->bookMeta->html($root, $cache),
    ];
    [$built, $meta] = $anonymous ? $this->asAnonymous($render) : $render();
    $cache->addCacheableDependency($built['cache']);

    $toc = [];
    foreach ($built['pages'] as $nid => $page) {
      $toc[] = [
        'nid' => $nid,
        'title' => $page['node']->label(),
        'depth' => $page['depth'],
        'anchor' => 'shanti-texts-' . $page['anchor'],
      ];
    }

    $data = [
      'nid' => (int) $root->id(),
      'uuid' => $root->uuid(),
      'title' => $root->label(),
      'type' => 'book',
      'subtype' => 'book',
      'status' => (int) $root->isPublished(),
      'created' => gmdate('Y-m-d\TH:i:s\Z', (int) $root->getCreatedTime()),
      'changed' => gmdate('Y-m-d\TH:i:s\Z', (int) $root->getChangedTime()),
      'langcode' => $root->language()->getId(),
      'legacy_nid' => $this->value($root, 'field_legacy_nid'),
      'alias' => $root->toUrl()->setAbsolute()->toString(),
      // D11 Book has no menu links: a page's link id is its nid. TX8 must index
      // mlid_i/plid_i the same way, since the React Contents matches them.
      'book' => ['bid' => (int) $root->id(), 'mlid' => (int) $root->id(), 'plid' => 0],
      'toc' => $toc,
      'featured_image' => $this->fileUrl($root, 'field_general_featured_image'),
      'pdf' => $this->fileUrl($root, 'field_pdf_version'),
      'external_pdf' => $this->value($root, 'field_external_pdf'),
      'full_markup' => $this->bookRenderer->sectionsHtml($built),
      'toc_links' => $this->bookRenderer->contentsHtml($built),
      'bibl_summary' => $meta,
      'views_links' => BookRenderer::viewsLinks((int) $root->id()),
    ];
    return array_filter($data, static fn ($v) => $v !== NULL && $v !== [] && $v !== '');
  }

  /**
   * Runs $fn as the anonymous user (also used by the embed format).
   */
  public function asAnonymous(callable $fn): mixed {
    $this->accountSwitcher->switchTo(new AnonymousUserSession());
    try {
      return $fn();
    }
    finally {
      $this->accountSwitcher->switchBack();
    }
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

  /**
   * The absolute URL of a file or image field's first file, or NULL.
   */
  protected function fileUrl(NodeInterface $node, string $field): ?string {
    if (!$node->hasField($field) || $node->get($field)->isEmpty()) {
      return NULL;
    }
    $file = $node->get($field)->entity;
    return $file ? $file->createFileUrl(FALSE) : NULL;
  }

}
