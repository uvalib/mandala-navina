<?php

namespace Drupal\mandala_legacy_redirect\EventSubscriber;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ExtensionPathResolver;
use Drupal\Core\Routing\TrustedRedirectResponse;
use Drupal\Core\Session\AccountSwitcherInterface;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\Core\Url;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Redirects a legacy D7 nid URL to the migrated D11 entity (ADR 016).
 *
 * D7 nids are unique per legacy site, not globally, so /node/{nid} is
 * ambiguous without the host it was served from. The ALB forwards each legacy
 * hostname to this site with Host untouched, and settings.php deliberately
 * does not trust X-Forwarded-Host, so getHost() is the raw Host header.
 *
 * Besides the bare /node/{nid}, a site's own D7 nid-bearing paths are mapped
 * to their D11 routes (LEGACY_PATHS; the Texts formats, ADR 021 decision 6).
 *
 * On a legacy hostname a matched path that does not resolve is a 404, never a
 * fall-through: falling through would serve whichever unrelated D11 node
 * happens to carry that id.
 */
class LegacyHostRedirectSubscriber implements EventSubscriberInterface {

  /**
   * D7 path shapes carrying a D7 nid.
   *
   * Regex (group 1 = the D7 nid) => [site token the shape belongs to, or NULL
   * for every legacy site; D11 node route taking {node}, or NULL for the
   * entity's canonical URL, or 'file:{module}/{path}' for a fixed file that
   * needs no lookup]. A shape scoped to a site is left alone on the other
   * sites' hosts.
   */
  const LEGACY_PATHS = [
    '#^/node/([1-9][0-9]*)/?$#' => [NULL, NULL],
    // Texts (D7 shanti_texts and book_pubreader menus, ADR 021 decision 6).
    // node_ajax was D7's alias of node_embed (drupal_goto, query kept).
    '#^/shanti_texts/node_json/([1-9][0-9]*)/?$#' => ['texts', 'mandala_node_api.node_json'],
    '#^/shanti_texts/node_(?:embed|ajax)/([1-9][0-9]*)/?$#' => ['texts', 'mandala_texts.embed'],
    '#^/shanti_texts/node_ajax_text/([1-9][0-9]*)/?$#' => ['texts', 'mandala_texts.text'],
    '#^/shanti_texts/voyant/([1-9][0-9]*)/?$#' => ['texts', 'mandala_texts.voyant'],
    '#^/book_pubreader/([1-9][0-9]*)/?$#' => ['texts', 'mandala_texts.pubreader'],
    // D7 sent every nid, real or not, to one generic icon.
    '#^/shanti_texts/node_thumb/([1-9][0-9]*)/?$#' => ['texts', 'file:mandala_texts/images/generic-texts-icon.png'],
  ];

  /**
   * Targets that answer cross-origin requests, so their redirect must too.
   *
   * A CORS fetch checks every redirect hop, so without this the 301 itself
   * would be blocked before the browser reaches the target's own header.
   */
  const CORS_ROUTES = ['mandala_node_api.node_json', 'mandala_texts.embed'];

  public function __construct(
    protected ConfigFactoryInterface $configFactory,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected LoggerInterface $logger,
    protected AccountSwitcherInterface $accountSwitcher,
    protected ExtensionPathResolver $extensionPathResolver,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    // Before RouterListener (32), so the path is not routed as a D11 node.
    return [KernelEvents::REQUEST => ['onRequest', 40]];
  }

  /**
   * Matches a legacy path shape.
   *
   * @return array|null
   *   [D7 nid, site token or NULL, D11 route or NULL], or NULL for any other
   *   path.
   */
  public static function match(string $path): ?array {
    foreach (self::LEGACY_PATHS as $pattern => [$site, $route]) {
      if (preg_match($pattern, $path, $m)) {
        return [$m[1], $site, $route];
      }
    }
    return NULL;
  }

  /**
   * Returns the legacy nid for a bare-nid path, or NULL for any other path.
   */
  public static function legacyNid(string $path): ?string {
    $match = self::match($path);
    return $match && $match[2] === NULL ? $match[0] : NULL;
  }

  /**
   * Maps a request host to its field_legacy_site token, or NULL.
   */
  public static function siteForHost(string $host, array $hosts): ?string {
    $host = strtolower($host);
    foreach ($hosts as $row) {
      if (strtolower($row['host']) === $host) {
        return $row['site'];
      }
    }
    return NULL;
  }

  /**
   * Whether the request asks for JSONP, which D11 answers as anonymous.
   */
  public static function isJsonp(Request $request): bool {
    return (bool) ($request->query->get('callback') || $request->query->get('json_wrf'));
  }

  public function onRequest(RequestEvent $event): void {
    if (!$event->isMainRequest()) {
      return;
    }
    $request = $event->getRequest();
    // Cheap early exit: path shape first, so other requests pay nothing.
    $match = self::match($request->getPathInfo());
    if ($match === NULL) {
      return;
    }
    [$nid, $shapeSite, $route] = $match;
    $config = $this->configFactory->get('mandala_legacy_redirect.settings');
    $site = self::siteForHost($request->getHost(), $config->get('hosts') ?? []);
    if ($site === NULL || ($shapeSite !== NULL && $shapeSite !== $site)) {
      return;
    }
    $base = rtrim((string) $config->get('canonical_base_url'), '/');

    if ($route !== NULL && str_starts_with($route, 'file:')) {
      [$module, $file] = explode('/', substr($route, 5), 2);
      $path = '/' . $this->extensionPathResolver->getPath('module', $module) . '/' . $file;
      // 302 as D7's drupal_goto, so a later per-book thumbnail can replace it.
      $response = new TrustedRedirectResponse($base . $path, 302);
      $response->addCacheableDependency($config);
      $event->setResponse($response);
      return;
    }

    // JSONP targets render as anonymous (BookJson::callback), so resolve as
    // anonymous too: a cross-site script tag carries the visitor's cookies,
    // and the redirect must not confirm a private page the target would hide.
    $anonymous = $route !== NULL && self::isJsonp($request);
    if ($anonymous) {
      $this->accountSwitcher->switchTo(new AnonymousUserSession());
    }
    try {
      $entity = $this->lookup($site, $nid, $route === NULL ? ['node', 'group'] : ['node']);
    }
    finally {
      if ($anonymous) {
        $this->accountSwitcher->switchBack();
      }
    }
    if ($entity === NULL) {
      $this->logger->notice('No D11 entity for legacy @site path @path (host @host).', [
        '@site' => $site, '@path' => $request->getPathInfo(), '@host' => $request->getHost(),
      ]);
      throw new NotFoundHttpException();
    }

    if ($route === NULL) {
      $url = $entity->toUrl()->toString();
    }
    else {
      // Keep the query: D7's formats read ?nostyle, ?callback and json_wrf.
      $url = Url::fromRoute($route, ['node' => $entity->id()], ['query' => $request->query->all()])->toString();
    }
    // Trusted: the target comes from site config, not from the request.
    $response = new TrustedRedirectResponse($base . $url, 301);
    // The page cache keeps anonymous redirects; drop them when the entity or
    // the host mapping changes.
    $response->addCacheableDependency($entity);
    $response->addCacheableDependency($config);
    if (in_array($route, self::CORS_ROUTES, TRUE)) {
      $response->headers->set('Access-Control-Allow-Origin', '*');
    }
    $event->setResponse($response);
  }

  /**
   * Resolves (site, legacy nid) to an entity via the ADR 017 key.
   *
   * Entity types in order (nodes, then groups for migrated collections).
   * Access-checked twice (query and loaded entity), so an entity the requester
   * cannot see is a 404, not a redirect that confirms it exists.
   */
  protected function lookup(string $site, string $nid, array $types): ?EntityInterface {
    foreach ($types as $type) {
      if (!$this->entityTypeManager->hasDefinition($type)) {
        continue;
      }
      $ids = $this->entityTypeManager->getStorage($type)->getQuery()
        ->accessCheck(TRUE)
        ->condition('field_legacy_site', $site)
        ->condition('field_legacy_nid', $nid)
        ->range(0, 2)
        ->execute();
      if (count($ids) > 1) {
        $this->logger->error('Ambiguous legacy key @site/@nid matches @type @ids.', [
          '@site' => $site, '@nid' => $nid, '@type' => $type, '@ids' => implode(',', $ids),
        ]);
        return NULL;
      }
      if ($ids) {
        $entity = $this->entityTypeManager->getStorage($type)->load(reset($ids));
        // The query's access check does not cover per-entity access such as
        // unpublished status, so check the loaded entity as well.
        return $entity && $entity->access('view') ? $entity : NULL;
      }
    }
    return NULL;
  }

}
