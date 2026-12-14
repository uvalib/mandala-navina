<?php

declare(strict_types=1);

namespace Drupal\Tests\mandala_av_transcripts\Kernel;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\KernelTests\KernelTestBase;
use Drupal\mandala_av_transcripts\Entity\AvTcu;
use Drupal\mandala_av_transcripts\Entity\AvTranscript;
use Drupal\mandala_av_transcripts\Index\TranscriptIndexAuditor;
use Drupal\mandala_av_transcripts\Index\TranscriptIndexRetry;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The audit: each kind of drift, the deep check, and the repair.
 *
 * Real database, indexer and auditor; the core is an array
 * (InMemorySolrSink). Drift is made the way it happens for real: a write that
 * never arrived (the database changed with the core left alone), or a core
 * changed behind the database's back.
 */
#[CoversClass(TranscriptIndexAuditor::class)]
#[Group('mandala_av_transcripts')]
#[RunTestsInSeparateProcesses]
class TranscriptIndexAuditorTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'field', 'file', 'node', 'text', 'options', 'mandala_av_transcripts'];

  /**
   * Node id by transcript id.
   *
   * @var array<int, int>
   */
  private array $nodes = [];

  /**
   * A node with no transcript.
   */
  private int $spareNode;

  /**
   * {@inheritdoc}
   */
  public function register(ContainerBuilder $container): void {
    parent::register($container);
    $container->getDefinition('mandala_av_transcripts.solr_sink')->setClass(InMemorySolrSink::class);
  }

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
    $this->installSchema('mandala_av_transcripts', [TranscriptIndexRetry::TABLE]);
    $this->installConfig(['node']);
    NodeType::create(['type' => 'video', 'name' => 'Video'])->save();
    // Transcripts 10, 20, 30, each with units {trid}1 and {trid}2.
    foreach ([10, 20, 30] as $trid) {
      $node = Node::create(['type' => 'video', 'title' => "Video $trid"]);
      $node->save();
      $this->nodes[$trid] = (int) $node->id();
      AvTranscript::create(['id' => $trid, 'node' => $node->id()])->setTiers(['content_bod'])->save();
      foreach ([1, 2] as $seq) {
        AvTcu::create(['id' => $trid * 10 + $seq, 'transcript' => $trid, 'sequence' => $seq, 'start' => "$seq.000"])
          ->setTiers(['content_bod' => "t$trid-$seq"])
          ->save();
      }
    }
    // A node with no transcript, to move one to (transcript:node is 1:1).
    $spare = Node::create(['type' => 'video', 'title' => 'Spare']);
    $spare->save();
    $this->spareNode = (int) $spare->id();
    // Start from a full index, as after index-all.
    InMemorySolrSink::reset();
    $this->container->get('mandala_av_transcripts.indexer')->indexAll();
    InMemorySolrSink::$commits = 0;
  }

  /**
   * The service under test.
   */
  private function auditor(): TranscriptIndexAuditor {
    return $this->container->get('mandala_av_transcripts.index_auditor');
  }

  /**
   * Ids in the core, sorted.
   *
   * @return string[]
   *   Document ids.
   */
  private static function ids(): array {
    $ids = array_keys(InMemorySolrSink::$docs);
    sort($ids);
    return $ids;
  }

  /**
   * A full index is in step, by counts and deep.
   */
  public function testInStep(): void {
    $report = $this->auditor()->audit(TRUE);
    $this->assertSame(3, $report['transcripts']);
    $this->assertSame(6, $report['units']);
    $this->assertSame(6, $report['documents']);
    $this->assertFalse(TranscriptIndexAuditor::hasDrift($report));
    $this->assertNull($report['fixed']);
  }

  /**
   * Each class of drift is reported; the report alone writes nothing.
   */
  public function testReportsEachClass(): void {
    $db = $this->container->get('database');
    // Missing: 10's documents were lost.
    unset(InMemorySolrSink::$docs['tcu-11-101'], InMemorySolrSink::$docs['tcu-11-102']);
    // Mismatched: a unit of 20 was soft-deleted and the write lost.
    $db->update('av_tcu')->fields(['deleted' => 1])->condition('id', 202)->execute();
    // Extra: 30 was soft-deleted and the write lost.
    $db->update('av_transcript')->fields(['deleted' => 1])->condition('id', 30)->execute();
    // Unattached: a document with no is_trid.
    InMemorySolrSink::$docs['stray'] = ['id' => 'stray'];
    $before = InMemorySolrSink::$docs;

    $report = $this->auditor()->audit();
    $this->assertSame([10 => 2], $report['missing']);
    $this->assertSame([20 => ['database' => 1, 'solr' => 2]], $report['mismatched']);
    $this->assertSame([30 => 2], $report['extra']);
    $this->assertSame(1, $report['unattached']);
    $this->assertSame([], $report['differs'], 'The deep check did not run.');
    $this->assertTrue(TranscriptIndexAuditor::hasDrift($report));
    $this->assertSame($before, InMemorySolrSink::$docs);
    $this->assertSame(0, InMemorySolrSink::$commits);
  }

  /**
   * Drift that keeps the counts equal is found only by the deep check.
   */
  public function testDeepFindsWhatCountsMiss(): void {
    $db = $this->container->get('database');
    // 10: unit 102's document lost, and a document for a unit that is gone.
    unset(InMemorySolrSink::$docs['tcu-11-102']);
    InMemorySolrSink::$docs['tcu-11-999'] = ['id' => 'tcu-11-999', 'is_trid' => 10, 'nid' => $this->nodes[10]];
    // 20: moved to another node, and the write lost.
    $db->update('av_transcript')->fields(['node' => $this->spareNode])->condition('id', 20)->execute();

    $quick = $this->auditor()->audit();
    $this->assertFalse(TranscriptIndexAuditor::hasDrift($quick), 'Counts agree.');

    $deep = $this->auditor()->audit(TRUE);
    $this->assertSame([
      10 => ['missing_units' => 1, 'extra_units' => 1, 'wrong_node' => 0],
      20 => ['missing_units' => 0, 'extra_units' => 0, 'wrong_node' => 2],
    ], $deep['differs']);
  }

  /**
   * A unit filed under the wrong transcript is wrong for both.
   */
  public function testDeepFindsUnitFiledUnderWrongTranscript(): void {
    // Unit 301 moved from 30 to 20 and unit 202 was soft-deleted, both writes
    // lost: the core still has 301 under 30, and 202. 20's counts agree.
    $this->container->get('database')->update('av_tcu')->fields(['transcript' => 20])->condition('id', 301)->execute();
    $this->container->get('database')->update('av_tcu')->fields(['deleted' => 1])->condition('id', 202)->execute();

    $quick = $this->auditor()->audit();
    $this->assertSame([30 => ['database' => 1, 'solr' => 2]], $quick['mismatched']);

    $deep = $this->auditor()->audit(TRUE);
    // 30 is already reported as mismatched; 20 only the deep check sees.
    $this->assertSame([20 => ['missing_units' => 1, 'extra_units' => 1, 'wrong_node' => 0]], $deep['differs']);
  }

  /**
   * The repair re-indexes what was reported, from the database, and commits.
   */
  public function testFixRepairsEverything(): void {
    $db = $this->container->get('database');
    unset(InMemorySolrSink::$docs['tcu-11-101'], InMemorySolrSink::$docs['tcu-11-102']);
    $db->update('av_tcu')->fields(['deleted' => 1])->condition('id', 202)->execute();
    $db->update('av_transcript')->fields(['deleted' => 1])->condition('id', 30)->execute();
    InMemorySolrSink::$docs['stray'] = ['id' => 'stray'];

    $report = $this->auditor()->audit(FALSE, TRUE);
    $this->assertSame(['transcripts' => 3, 'units' => 3, 'requests' => 1, 'unattached_deleted' => 1], $report['fixed']);
    $this->assertSame(['tcu-11-101', 'tcu-11-102', 'tcu-11-201'], self::ids());
    $this->assertSame(1, InMemorySolrSink::$commits);
    $this->assertFalse(TranscriptIndexAuditor::hasDrift($this->auditor()->audit(TRUE)));
  }

  /**
   * The deep repair fixes a stale node id and a wrong unit.
   */
  public function testDeepFix(): void {
    unset(InMemorySolrSink::$docs['tcu-11-102']);
    InMemorySolrSink::$docs['tcu-11-999'] = ['id' => 'tcu-11-999', 'is_trid' => 10, 'nid' => $this->nodes[10]];
    $this->container->get('database')->update('av_transcript')->fields(['node' => $this->spareNode])->condition('id', 20)->execute();

    $this->auditor()->audit(TRUE, TRUE);
    $this->assertNotContains('tcu-11-999', self::ids());
    $this->assertContains('tcu-11-102', self::ids());
    $this->assertSame($this->spareNode, InMemorySolrSink::$docs['tcu-11-201']['nid']);
    $this->assertFalse(TranscriptIndexAuditor::hasDrift($this->auditor()->audit(TRUE)));
  }

  /**
   * The repair clears the retry rows of what it re-indexed, and only those.
   */
  public function testFixClearsRetryRows(): void {
    $retry = $this->container->get('mandala_av_transcripts.index_retry');
    $retry->enqueue(10, 'lost');
    $retry->enqueue(20, 'lost');
    unset(InMemorySolrSink::$docs['tcu-11-101'], InMemorySolrSink::$docs['tcu-11-102']);

    $this->auditor()->audit(FALSE, TRUE);
    $this->assertSame([20], array_map('intval', array_column($retry->rows(), 'transcript_id')));
  }

  /**
   * With no core URL the audit refuses rather than reporting everything gone.
   */
  public function testUnconfiguredThrows(): void {
    $this->config('mandala_av_transcripts.settings')->set('solr_master_url', '')->save();
    $sink = $this->createMock(InMemorySolrSink::class);
    $sink->method('isConfigured')->willReturn(FALSE);
    $sink->expects($this->never())->method('transcriptCounts');
    $auditor = new TranscriptIndexAuditor(
      $this->container->get('database'),
      $this->container->get('mandala_av_transcripts.indexer'),
      $sink,
      $this->container->get('mandala_av_transcripts.index_retry'),
    );
    $this->expectException(\RuntimeException::class);
    $auditor->audit();
  }

}
