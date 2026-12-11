<?php

declare(strict_types=1);

namespace Drupal\Tests\mandala_av_transcripts\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\mandala_av_transcripts\Entity\AvTcu;
use Drupal\mandala_av_transcripts\Entity\AvTranscript;
use Drupal\mandala_av_transcripts\Index\TranscriptDocBuilder;
use Drupal\mandala_av_transcripts\Index\TranscriptIndexer;
use Drupal\mandala_av_transcripts\Index\TranscriptSolrSink;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * What the indexer reads from the database and hands to the sink.
 *
 * The sink is replaced by a recorder; TranscriptSolrSinkTest covers the HTTP
 * side, and the T4 plan's phase 2 notes record a full run against a real Solr.
 */
#[CoversClass(TranscriptIndexer::class)]
#[Group('mandala_av_transcripts')]
#[RunTestsInSeparateProcesses]
class TranscriptIndexerTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'field', 'file', 'node', 'text', 'options', 'mandala_av_transcripts'];

  /**
   * Sink calls, in order: [method, transcript ids, docs].
   *
   * @var array<int, array{0: string, 1: int[], 2: array}>
   */
  private array $calls = [];

  /**
   * The node of transcript 10.
   */
  private int $nid;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('file');
    $this->installEntitySchema('av_transcript');
    $this->installEntitySchema('av_tcu');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['node']);
    NodeType::create(['type' => 'video', 'name' => 'Video'])->save();

    // Transcript 10: three live units saved out of order, one soft-deleted.
    $this->nid = (int) $this->transcript(10, ['content_bod', 'ts_content_eng'])->get('node')->target_id;
    $this->unit(10, 103, 2, '9.000', ['content_bod' => 'c']);
    $this->unit(10, 101, 0, '1.000', ['content_bod' => 'a', 'ts_content_eng' => 'A']);
    $this->unit(10, 102, 1, '5.000', ['content_bod' => 'b']);
    $this->unit(10, 104, 3, '12.000', ['content_bod' => 'gone'], TRUE);
    // Transcript 20: two units. Transcript 30: soft-deleted, one unit.
    $this->transcript(20, ['dzo_bod']);
    $this->unit(20, 201, 0, '0.500', ['dzo_bod' => 'x']);
    $this->unit(20, 202, 1, '2.500', ['dzo_bod' => 'y']);
    $this->transcript(30, ['ts_content_eng'], TRUE);
    $this->unit(30, 301, 0, '1.000', ['ts_content_eng' => 'z']);
  }

  /**
   * Creates a transcript on a new node.
   */
  private function transcript(int $id, array $tiers, bool $deleted = FALSE): AvTranscript {
    $node = Node::create(['type' => 'video', 'title' => "Video $id"]);
    $node->save();
    $transcript = AvTranscript::create(['id' => $id, 'node' => $node->id()]);
    $transcript->setTiers($tiers);
    $transcript->save();
    if ($deleted) {
      // Flag directly: the lifecycle service would also flag the units.
      $this->container->get('database')->update('av_transcript')->fields(['deleted' => 1])->condition('id', $id)->execute();
    }
    return $transcript;
  }

  /**
   * Creates a unit.
   */
  private function unit(int $trid, int $id, int $sequence, string $start, array $tiers, bool $deleted = FALSE): void {
    $unit = AvTcu::create([
      'id' => $id,
      'transcript' => $trid,
      'sequence' => $sequence,
      'start' => $start,
      'end' => '0.000',
    ]);
    $unit->setTiers($tiers);
    $unit->setDeleted($deleted);
    $unit->save();
  }

  /**
   * An indexer whose sink records instead of writing.
   */
  private function indexer(): TranscriptIndexer {
    $this->calls = [];
    $sink = $this->createMock(TranscriptSolrSink::class);
    $sink->method('isConfigured')->willReturn(TRUE);
    $sink->method('replaceTranscript')->willReturnCallback(function (int $trid, array $docs): void {
      $this->calls[] = ['replace', [$trid], $docs];
    });
    $sink->method('replaceTranscripts')->willReturnCallback(function (array $trids, array $docs): void {
      $this->calls[] = ['replace', $trids, $docs];
    });
    $sink->method('deleteAll')->willReturnCallback(function (): void {
      $this->calls[] = ['deleteAll', [], []];
    });
    $sink->method('commit')->willReturnCallback(function (): void {
      $this->calls[] = ['commit', [], []];
    });
    return new TranscriptIndexer($this->container->get('database'), new TranscriptDocBuilder(), $sink);
  }

  /**
   * One transcript: live units only, in sequence order, with node and tiers.
   */
  public function testIndexTranscript(): void {
    $count = $this->indexer()->indexTranscript(10);
    $this->assertSame(3, $count);
    $this->assertCount(1, $this->calls);
    [$method, $trids, $docs] = $this->calls[0];
    $this->assertSame('replace', $method);
    $this->assertSame([10], $trids);
    $this->assertSame(['tcu-11-101', 'tcu-11-102', 'tcu-11-103'], array_column($docs, 'id'));
    $this->assertSame([$this->nid, $this->nid, $this->nid], array_column($docs, 'nid'));
    $this->assertSame(['content_bod', 'ts_content_eng'], $docs[0]['sm_has_tier']);
    $this->assertSame('A', $docs[0]['ts_content_eng']);
  }

  /**
   * A soft-deleted or missing transcript is replaced with nothing: removed.
   */
  public function testDeletedOrMissingTranscriptIsRemoved(): void {
    $indexer = $this->indexer();
    $this->assertSame(0, $indexer->indexTranscript(30));
    $this->assertSame(0, $indexer->indexTranscript(999));
    $this->assertSame([['replace', [30], []], ['replace', [999], []]], $this->calls);
  }

  /**
   * Index-all: live transcripts only, never split across requests, one commit.
   */
  public function testIndexAllBatchesWholeTranscripts(): void {
    // A batch size of 2 units: transcript 10 (3 units) must still go whole.
    $totals = $this->indexer()->indexAll(2, TRUE);
    $this->assertSame(['transcripts' => 2, 'units' => 5, 'requests' => 2], $totals);
    $this->assertSame(['deleteAll', 'replace', 'replace', 'commit'], array_column($this->calls, 0));
    $this->assertSame([10], $this->calls[1][1]);
    $this->assertCount(3, $this->calls[1][2]);
    $this->assertSame([20], $this->calls[2][1]);
    $this->assertSame(['tcu-11-201', 'tcu-11-202'], array_column($this->calls[2][2], 'id'));
  }

  /**
   * With room, several transcripts share one request.
   */
  public function testIndexAllPacksTranscripts(): void {
    $totals = $this->indexer()->indexAll(500);
    $this->assertSame(1, $totals['requests']);
    $this->assertSame(['replace', 'commit'], array_column($this->calls, 0));
    $this->assertSame([10, 20], $this->calls[0][1]);
  }

}
