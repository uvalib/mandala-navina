<?php

declare(strict_types=1);

namespace Drupal\Tests\mandala_legacy_redirect\Kernel;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\user\Entity\Role;
use Drupal\Core\Routing\TrustedRedirectResponse;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Tests host-aware resolution of legacy bare-nid URLs (ADR 016 / ADR 017).
 *
 * @group mandala_legacy_redirect
 */
#[RunTestsInSeparateProcesses]
class LegacyHostRedirectTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system', 'user', 'node', 'field', 'text', 'options', 'filter',
    'mandala_legacy_redirect', 'mandala_legacy_redirect_test',
  ];

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['system', 'node', 'filter', 'mandala_legacy_redirect']);
    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    FieldStorageConfig::create([
      'field_name' => 'field_legacy_site', 'entity_type' => 'node', 'type' => 'list_string',
      'settings' => ['allowed_values' => [
        'images' => 'Images', 'texts' => 'Texts', 'audio-video' => 'Audio-Video',
      ]],
    ])->save();
    FieldStorageConfig::create([
      'field_name' => 'field_legacy_nid', 'entity_type' => 'node', 'type' => 'integer',
      'settings' => ['unsigned' => TRUE],
    ])->save();
    foreach (['field_legacy_site', 'field_legacy_nid'] as $name) {
      FieldConfig::create(['field_name' => $name, 'entity_type' => 'node', 'bundle' => 'page'])->save();
    }
    // Anonymous (uid 0) may see published content, and nothing else.
    Role::create(['id' => 'anonymous', 'label' => 'Anonymous'])->save();
    user_role_grant_permissions('anonymous', ['access content']);
    $this->container->get('router.builder')->rebuild();
  }

  protected function node(string $site, int $nid, bool $published = TRUE): Node {
    $node = Node::create([
      'type' => 'page', 'title' => "$site $nid", 'status' => (int) $published,
      'field_legacy_site' => $site, 'field_legacy_nid' => $nid,
    ]);
    $node->save();
    return $node;
  }

  /**
   * Dispatches a request to the subscriber and returns its response, if any.
   */
  protected function handle(string $host, string $path) {
    $request = Request::create("http://$host$path");
    $event = new RequestEvent($this->container->get('kernel'), $request, HttpKernelInterface::MAIN_REQUEST);
    $this->container->get('mandala_legacy_redirect.subscriber')->onRequest($event);
    return $event->getResponse();
  }

  public function testRedirectsToEntityResolvedByHostAndLegacyNid(): void {
    $images = $this->node('images', 151);
    $av = $this->node('audio-video', 151);
    $this->assertNotSame($images->id(), $av->id());

    $response = $this->handle('av.mandala.library.virginia.edu', '/node/151');
    $this->assertInstanceOf(TrustedRedirectResponse::class, $response);
    $this->assertSame(301, $response->getStatusCode());
    $this->assertSame('https://mandala.library.virginia.edu/node/' . $av->id(), $response->getTargetUrl());

    $response = $this->handle('images.mandala.library.virginia.edu', '/node/151/');
    $this->assertSame('https://mandala.library.virginia.edu/node/' . $images->id(), $response->getTargetUrl());
  }

  public function testUnresolvedNidOnLegacyHostIs404NotFallThrough(): void {
    // A D11 node whose own nid equals the requested legacy nid must not be served.
    $node = $this->node('images', 999);
    $this->expectException(NotFoundHttpException::class);
    $this->handle('texts.mandala.library.virginia.edu', '/node/' . $node->id());
  }

  public function testHiddenEntityIs404NotRedirect(): void {
    $this->node('images', 5, FALSE);
    $this->expectException(NotFoundHttpException::class);
    $this->handle('images.mandala.library.virginia.edu', '/node/5');
  }

  public function testAmbiguousKeyIs404(): void {
    $this->node('images', 7);
    $this->node('images', 7);
    $this->expectException(NotFoundHttpException::class);
    $this->handle('images.mandala.library.virginia.edu', '/node/7');
  }

  public function testNonLegacyHostAndNonBareNidPathsAreUntouched(): void {
    $this->node('images', 151);
    $this->assertNull($this->handle('mandala.library.virginia.edu', '/node/151'));
    $this->assertNull($this->handle('mandala.ddev.site', '/node/151'));
    $this->assertNull($this->handle('images.mandala.library.virginia.edu', '/node/151/edit'));
    $this->assertNull($this->handle('images.mandala.library.virginia.edu', '/image/some-slug'));
  }


  /**
   * @dataProvider texts_formats
   */
  public function testTextsFormatPathsRedirectToD11Routes(string $path, string $target, bool $cors): void {
    $this->node('images', 42);
    $texts = $this->node('texts', 42);
    $response = $this->handle('texts.mandala.library.virginia.edu', $path);
    $this->assertInstanceOf(TrustedRedirectResponse::class, $response);
    $this->assertSame(301, $response->getStatusCode());
    $this->assertSame('https://mandala.library.virginia.edu' . sprintf($target, $texts->id()), $response->getTargetUrl());
    $this->assertSame($cors ? '*' : NULL, $response->headers->get('Access-Control-Allow-Origin'));
    $this->assertContains('node:' . $texts->id(), $response->getCacheableMetadata()->getCacheTags());
  }

  public static function texts_formats(): array {
    return [
      'node_json' => ['/shanti_texts/node_json/42', '/api/json/%d', TRUE],
      'node_embed keeps query' => ['/shanti_texts/node_embed/42?nostyle=1', '/texts/%d/embed?nostyle=1', TRUE],
      'node_ajax is node_embed' => ['/shanti_texts/node_ajax/42/', '/texts/%d/embed', TRUE],
      'node_ajax_text' => ['/shanti_texts/node_ajax_text/42', '/texts/%d/text', FALSE],
      'voyant' => ['/shanti_texts/voyant/42', '/texts/%d/voyant', FALSE],
      'book_pubreader' => ['/book_pubreader/42', '/texts/%d/pubreader', FALSE],
    ];
  }

  public function testTextsFormatPathsAreTextsHostOnly(): void {
    $this->node('images', 42);
    $this->node('texts', 42);
    $this->assertNull($this->handle('images.mandala.library.virginia.edu', '/shanti_texts/node_json/42'));
    $this->assertNull($this->handle('mandala.library.virginia.edu', '/book_pubreader/42'));
  }

  public function testUnresolvedTextsFormatPathIs404(): void {
    $node = $this->node('images', 43);
    $this->expectException(NotFoundHttpException::class);
    $this->handle('texts.mandala.library.virginia.edu', '/shanti_texts/node_embed/' . $node->id());
  }

  public function testJsonpResolvesAsAnonymous(): void {
    // Uid 1 bypasses every check, so take it before the real test user.
    $this->createUser();
    $this->setUpCurrentUser([], ['access content', 'bypass node access']);
    $hidden = $this->node('texts', 44, FALSE);

    // The signed-in editor is redirected to a page only they can see...
    $response = $this->handle('texts.mandala.library.virginia.edu', '/shanti_texts/node_embed/44');
    $this->assertSame('https://mandala.library.virginia.edu/texts/' . $hidden->id() . '/embed', $response->getTargetUrl());

    // ...but a JSONP request, answered as anonymous by the target, is a 404
    // here too, and the editor's session is restored afterwards.
    try {
      $this->handle('texts.mandala.library.virginia.edu', '/shanti_texts/node_json/44?callback=cb');
      $this->fail('JSONP for a hidden page must be a 404.');
    }
    catch (NotFoundHttpException) {
    }
    $this->assertTrue($this->container->get('current_user')->hasPermission('bypass node access'));
  }


  public function testNodeThumbRedirectsToGenericIconWithoutLookup(): void {
    // No node carries D7 nid 45: D7 answered every nid with the same icon.
    $response = $this->handle('texts.mandala.library.virginia.edu', '/shanti_texts/node_thumb/45');
    $this->assertSame(302, $response->getStatusCode());
    $this->assertSame(
      'https://mandala.library.virginia.edu/modules/custom/mandala_texts/images/generic-texts-icon.png',
      $response->getTargetUrl(),
    );
    $this->assertNull($this->handle('images.mandala.library.virginia.edu', '/shanti_texts/node_thumb/45'));
  }

}
