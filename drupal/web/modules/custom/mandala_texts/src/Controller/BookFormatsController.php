<?php

declare(strict_types=1);

namespace Drupal\mandala_texts\Controller;

use Drupal\Component\Utility\Html;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Cache\CacheableResponse;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Render\Element;
use Drupal\Core\Render\Markup;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Routing\TrustedRedirectResponse;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\Core\Url;
use Drupal\mandala_texts\BookJson;
use Drupal\mandala_texts\BookMeta;
use Drupal\mandala_texts\BookRenderer;
use Drupal\node\NodeInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A book's alternative formats (Sprint 5 TX23, ADR 021 decision 6).
 *
 * Raw text, Voyant, PubReader and embed, at /texts/{nid}/text|voyant|
 * pubreader|embed. Any page nid stands for its whole book, as D7. The route
 * checks the requested node's view access (entity-access endpoint
 * convention); each format also needs the book root to be viewable, else 404
 * as /api/json, since every format shows the book. All of them are built
 * from BookRenderer, so they show the same pages as the book page: each page
 * access-checked on its own, a hidden page's subtree kept (ADR 021).
 */
class BookFormatsController extends ControllerBase {

  /**
   * D7 shanti_texts_node_embed()'s inline style, dropped by ?nostyle.
   */
  public const EMBED_STYLE = '<style>'
    . 'div.shanti-texts-embed-container { position: relative; width: 100%; }'
    . 'div.shanti-texts-embed-body { float: left; width: 65%; } div.shanti-texts-embed-sidebar { float: right; width: 34%; margin-left: 0.5rem; padding-top: 1.5rem;} '
    . 'div.toc-wrapper { background-color: #efefef; padding: 3px; border-radius: 10px; } div.toc-wrapper h3 { margin-left: 0.5rem; margin-bottom: -0.5rem;} div.toc-wrapper ul { padding: 0 0 0 20px; }'
    . 'div.bibl-wrapper h3 { margin-left: 0.5rem; margin-bottom: 0rem;} div.shanti-texts-embed-container figure.image {margin: 8px;}'
    . 'div.clearfix { clear: both; height: 0px; }'
    . '</style>';

  public function __construct(
    protected BookRenderer $bookRenderer,
    protected BookMeta $bookMeta,
    protected BookJson $bookJson,
    protected RendererInterface $renderer,
    protected ModuleExtensionList $moduleList,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('mandala_texts.book_renderer'),
      $container->get('mandala_texts.book_meta'),
      $container->get('mandala_texts.book_json'),
      $container->get('renderer'),
      $container->get('extension.list.module'),
    );
  }

  /**
   * Raw text: D7 shanti_texts_node_ajax_text, the text Voyant reads.
   *
   * The whole-book sections without Contents and without the KMaps tags
   * (D7 leaked their popover text, ADR 021), whitespace collapsed, then tags
   * stripped. Served as text/html like D7, which leaves entities as they are.
   */
  public function text(NodeInterface $node): CacheableResponse {
    $cache = new CacheableMetadata();
    $root = $this->root($node, $cache);
    $built = $this->bookRenderer->build((int) $root->id());
    $cache->addCacheableDependency($built['cache']);
    $sections = $built['sections'];
    foreach (Element::children($sections) as $nid) {
      unset($sections[$nid]['kmaps']);
    }
    $html = (string) $this->renderer->renderInIsolation($sections);
    $cache->addCacheableDependency(CacheableMetadata::createFromRenderArray($sections));

    $response = new CacheableResponse(self::rawText($html), 200, [
      'Content-Type' => 'text/html; charset=utf-8',
      'X-Content-Type-Options' => 'nosniff',
    ]);
    $response->addCacheableDependency($cache);
    return $response;
  }

  /**
   * D7's raw-text transform: collapse whitespace, then strip tags.
   */
  public static function rawText(string $html): string {
    $html = preg_replace('/\s{2,}/u', ' ', trim($html));
    $html = preg_replace("/\n{2,}/", "\n", $html);
    return strip_tags($html);
  }

  /**
   * Voyant: D7 shanti_texts_voyant, a redirect with the raw text as input.
   *
   * Voyant's server fetches the raw text as an anonymous visitor, so a
   * private book gives it nothing; whether the WAF lets it through is the
   * post-migration check in issue #408.
   */
  public function voyant(NodeInterface $node): TrustedRedirectResponse {
    $cache = new CacheableMetadata();
    $this->root($node, $cache);
    $input = Url::fromRoute('mandala_texts.text', ['node' => $node->id()], ['absolute' => TRUE])->toString(TRUE);
    $target = Url::fromUri('https://voyant-tools.org/', ['query' => ['input' => $input->getGeneratedUrl()]])->toString();
    $response = new TrustedRedirectResponse($target);
    $response->addCacheableDependency($cache->addCacheableDependency($input));
    return $response;
  }

  /**
   * PubReader: D7 book_pubreader, the bundled NCBI PubReader3.
   *
   * Served outside the theme, as D7's delivery callback did. One nested
   * <section id="node-<anchor>"> per page with an h<depth> title (D7
   * book-pubreader-node-html.tpl.php), holding the page's text and notes.
   * Unlike D7, a hidden page's visible subtree stays (ADR 021, one access
   * rule for every format).
   */
  public function pubreader(NodeInterface $node, Request $request): CacheableResponse {
    $cache = new CacheableMetadata();
    $root = $this->root($node, $cache);
    $built = $this->bookRenderer->build((int) $root->id());
    $cache->addCacheableDependency($built['cache']);

    $depths = array_map(static fn (array $page) => $page['depth'], $built['pages']);
    [$closeBefore, $closeAtEnd] = self::nesting($depths);
    $contents = ['#suffix' => Markup::create(str_repeat("</section>\n", $closeAtEnd))];
    foreach ($built['pages'] as $nid => $page) {
      $id = 'node-' . Html::escape($page['anchor']);
      $tag = 'h' . min($page['depth'], 6);
      $contents[$nid] = array_intersect_key($built['sections'][$nid]['content'], ['body' => TRUE, 'notes' => TRUE]) + [
        '#prefix' => Markup::create(str_repeat("</section>\n", $closeBefore[$nid])
          . '<section id="' . $id . '" class="sec">' . "\n  <$tag id=\"$id-title\" class=\"head\">"
          . Html::escape((string) $page['node']->label()) . "</$tag>\n  "),
        '#suffix' => Markup::create("\n"),
      ];
    }

    $site = $this->config('system.site');
    $cache->addCacheableDependency($site);
    $base = $request->getBasePath() . '/' . $this->moduleList->getPath('mandala_texts');
    $page = [
      '#theme' => 'mandala_texts_pubreader',
      '#title' => (string) $root->label(),
      '#contents' => $contents,
      '#pubreader_path' => $base . '/pubreader',
      '#css_path' => $base . '/css/pubreader.css',
      '#site_name' => (string) $site->get('name'),
    ];
    $html = (string) $this->renderer->renderInIsolation($page);
    $cache->addCacheableDependency(CacheableMetadata::createFromRenderArray($page));

    $response = new CacheableResponse($html, 200, ['Content-Type' => 'text/html; charset=utf-8']);
    $response->addCacheableDependency($cache);
    return $response;
  }

  /**
   * How many </section> to close before each page, and at the end.
   *
   * @param int[] $depths
   *   Shown pages in outline order, nid => depth.
   *
   * @return array
   *   [nid => count before that page's <section>, count after the last].
   */
  public static function nesting(array $depths): array {
    $open = [];
    $before = [];
    foreach ($depths as $nid => $depth) {
      $count = 0;
      while ($open && end($open) >= $depth) {
        array_pop($open);
        $count++;
      }
      $before[$nid] = $count;
      $open[] = $depth;
    }
    return [$before, count($open)];
  }

  /**
   * Embed: D7 shanti_texts_node_embed, the book as an HTML fragment.
   *
   * The whole book for any page nid (Than, 2026-12-11; D7 returned an empty
   * body for a page, since its view filtered by book id), with D7's embed
   * row markup, Contents, About and Views. ?nostyle drops the inline style;
   * ?callback= (or json_wrf) answers JSONP with the fragment as a JSON
   * string, rendered as the anonymous user for the reason BookJson gives.
   * Plain HTML allows any origin, as D7.
   */
  public function embed(NodeInterface $node, Request $request): CacheableResponse {
    $callback = BookJson::callback($request);
    $account = $callback !== NULL ? new AnonymousUserSession() : NULL;
    $cache = (new CacheableMetadata())
      ->addCacheContexts(['url.query_args:nostyle', 'url.query_args:callback', 'url.query_args:json_wrf']);
    $root = $this->root($node, $cache, $account);

    $render = function () use ($root, $cache): string {
      $built = $this->bookRenderer->build((int) $root->id(), TRUE);
      $cache->addCacheableDependency($built['cache']);
      return '<div class="shanti-texts-embed-body"><div>' . $this->bookRenderer->sectionsHtml($built) . '</div></div>'
        . '<div class="shanti-texts-embed-sidebar">'
        . '<div class="toc-wrapper"><h3>' . $this->t('Contents') . '</h3>' . BookRenderer::contentsList($built['toc']) . '</div>'
        . '<div class="bibl-wrapper"><h3>' . $this->t('About') . '</h3>' . $this->bookMeta->html($root, $cache) . '</div>'
        . '<div class="views-wrapper"><h3>' . $this->t('Views') . '</h3>' . BookRenderer::viewsLinks((int) $root->id()) . '</div>'
        . '</div>';
    };
    $inner = $account !== NULL ? $this->bookJson->asAnonymous($render) : $render();
    $style = $request->query->has('nostyle') ? '' : self::EMBED_STYLE;
    $html = '<div class="shanti-texts-embed-container">' . $style . $inner . '<div class="clearfix"></div></div>';

    if ($callback === NULL) {
      $response = new CacheableResponse($html, 200, ['Content-Type' => 'text/html; charset=utf-8']);
    }
    else {
      $response = new CacheableResponse(
        $callback . '(' . json_encode($html, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) . ');',
        200,
        ['Content-Type' => 'text/javascript; charset=utf-8'],
      );
    }
    $response->headers->set('Access-Control-Allow-Origin', '*');
    $response->addCacheableDependency($cache);
    return $response;
  }

  /**
   * The book root of a node, which it and the viewer must be able to see.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The requested node (the route has checked it for the current user).
   * @param \Drupal\Core\Cache\CacheableMetadata $cache
   *   Collects the access results' cacheability.
   * @param \Drupal\Core\Session\AccountInterface|null $account
   *   Check as this account instead of the current user.
   *
   * @throws \Symfony\Component\HttpKernel\Exception\NotFoundHttpException
   *   Not in a book, or the node or root is hidden (404 as /api/json: never
   *   confirm a hidden book exists).
   */
  protected function root(NodeInterface $node, CacheableMetadata $cache, ?AccountInterface $account = NULL): NodeInterface {
    $bid = $this->bookRenderer->bookId($node);
    $root = $bid === NULL ? NULL : ($bid === (int) $node->id() ? $node : $this->entityTypeManager()->getStorage('node')->load($bid));
    $cache->addCacheableDependency($node)->addCacheTags($bid !== NULL ? ['bid:' . $bid] : []);
    if (!$root instanceof NodeInterface) {
      throw new NotFoundHttpException();
    }
    $cache->addCacheableDependency($root);
    foreach ([$node, $root] as $checked) {
      $access = $checked->access('view', $account, TRUE);
      $cache->addCacheableDependency($access);
      if (!$access->isAllowed()) {
        throw new NotFoundHttpException();
      }
    }
    return $root;
  }

}
