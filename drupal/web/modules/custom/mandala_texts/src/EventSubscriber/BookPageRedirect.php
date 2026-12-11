<?php

declare(strict_types=1);

namespace Drupal\mandala_texts\EventSubscriber;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Routing\LocalRedirectResponse;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\mandala_texts\BookRenderer;
use Drupal\node\NodeInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * A book page's URL redirects to its book root's anchor (ADR 021 decision 4).
 *
 * As D7's shanti_sarvaka_texts_preprocess_node: /node/15581 goes to the
 * root's URL with #shanti-texts-15581 (the D7 nid anchor), keeping the query
 * string (D7 kept ?s=). Runs after routing, so the page's own access check
 * has already passed: a viewer who cannot see the page gets 403, never a
 * redirect revealing its book. A viewer who can see the page but not the
 * root stays on the page, which then shows that page alone.
 */
class BookPageRedirect implements EventSubscriberInterface {

  public function __construct(
    protected RouteMatchInterface $routeMatch,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected BookRenderer $bookRenderer,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    // After the router (32), which has run the route's access check.
    return [KernelEvents::REQUEST => ['onRequest', 30]];
  }

  /**
   * Redirects a non-root book page's canonical route to the root's anchor.
   */
  public function onRequest(RequestEvent $event): void {
    if (!$event->isMainRequest() || $this->routeMatch->getRouteName() !== 'entity.node.canonical') {
      return;
    }
    $node = $this->routeMatch->getParameter('node');
    if (!$node instanceof NodeInterface || $node->bundle() !== 'book') {
      return;
    }
    $bid = $this->bookRenderer->bookId($node);
    if ($bid === NULL || $bid === (int) $node->id()) {
      return;
    }
    $root = $this->entityTypeManager->getStorage('node')->load($bid);
    if (!$root instanceof NodeInterface) {
      return;
    }
    $access = $root->access('view', NULL, TRUE);
    if (!$access->isAllowed()) {
      return;
    }
    $url = $root->toUrl('canonical', [
      'query' => $event->getRequest()->query->all(),
      'fragment' => 'shanti-texts-' . BookRenderer::anchor($node),
    ])->toString(TRUE);
    $response = new LocalRedirectResponse($url->getGeneratedUrl());
    $response->addCacheableDependency(
      (new CacheableMetadata())
        ->addCacheableDependency($url)
        ->addCacheableDependency($node)
        ->addCacheableDependency($root)
        ->addCacheableDependency($access)
        ->addCacheTags(['bid:' . $bid])
        ->addCacheContexts(['url.query_args'])
    );
    $event->setResponse($response);
  }

}
