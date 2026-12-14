<?php

declare(strict_types=1);

namespace Drupal\Tests\mandala_av_transcripts\Kernel;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\KernelTests\KernelTestBase;
use Drupal\mandala_av_transcripts\Entity\AvTcu;
use Drupal\mandala_av_transcripts\Entity\AvTranscript;
use Drupal\mandala_av_transcripts\Index\TranscriptIndexRetry;
use Drupal\mandala_av_transcripts\Index\TranscriptIndexSubscriber;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Log\AbstractLogger;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * What reaches the transcript core when transcripts and units change.
 *
 * Real entity saves, the real notifier, indexer and subscriber; only the sink
 * is a recorder (TranscriptSolrSinkTest covers the HTTP side).
 */
#[CoversClass(TranscriptIndexSubscriber::class)]
#[Group('mandala_av_transcripts')]
#[RunTestsInSeparateProcesses]
class TranscriptIndexSubscriberTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'field', 'file', 'node', 'text', 'options', 'mandala_av_transcripts'];

  /**
   * Warning and error messages logged, after placeholder substitution.
   */
  private \ArrayObject $errors;

  /**
   * {@inheritdoc}
   */
  public function register(ContainerBuilder $container): void {
    parent::register($container);
    $container->getDefinition('mandala_av_transcripts.solr_sink')->setClass(RecordingSolrSink::class);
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

    $this->errors = new \ArrayObject();
    $this->container->get('logger.factory')->addLogger(new class($this->errors) extends AbstractLogger {

      /**
       * Collects into the given list.
       */
      public function __construct(private \ArrayObject $errors) {}

      /**
       * {@inheritdoc}
       */
      public function log($level, string|\Stringable $message, array $context = []): void {
        // The channel hands loggers RFC levels (3 = error, 4 = warning).
        if (in_array($level, ['error', 'warning', 3, 4], TRUE)) {
          $placeholders = array_filter($context, fn ($value, $key) => is_scalar($value) && str_starts_with((string) $key, '@'), ARRAY_FILTER_USE_BOTH);
          $this->errors[] = strtr((string) $message, $placeholders);
        }
      }

    });

    // Transcript 10 with units 101 and 102, set up before recording starts.
    $this->transcript(10, ['content_bod']);
    $this->unit(10, 101, 0, ['content_bod' => 'a']);
    $this->unit(10, 102, 1, ['content_bod' => 'b']);
    RecordingSolrSink::reset();
  }

  /**
   * Creates a transcript on a new node.
   */
  private function transcript(int $id, array $tiers): AvTranscript {
    $node = Node::create(['type' => 'video', 'title' => "Video $id"]);
    $node->save();
    $transcript = AvTranscript::create(['id' => $id, 'node' => $node->id()]);
    $transcript->setTiers($tiers);
    $transcript->save();
    return $transcript;
  }

  /**
   * Creates a unit.
   */
  private function unit(int $trid, int $id, int $sequence, array $tiers): AvTcu {
    $unit = AvTcu::create([
      'id' => $id,
      'transcript' => $trid,
      'sequence' => $sequence,
      'start' => $sequence . '.000',
      'end' => ($sequence + 1) . '.000',
    ]);
    $unit->setTiers($tiers);
    $unit->save();
    return $unit;
  }

  /**
   * Loads an entity fresh from storage.
   */
  private function load(string $type, int $id): AvTranscript|AvTcu {
    $storage = $this->container->get('entity_type.manager')->getStorage($type);
    $storage->resetCache([$id]);
    return $storage->load($id);
  }

  /**
   * A new unit and an edited unit are each written alone, with commitWithin.
   */
  public function testUnitSaveWritesThatUnit(): void {
    $this->unit(10, 103, 2, ['content_bod' => 'c']);
    $unit = $this->load('av_tcu', 101);
    $unit->setTiers(['content_bod' => 'a2']);
    $unit->save();
    $this->assertSame([
      ['add', ['tcu-11-103'], TranscriptIndexSubscriber::COMMIT_WITHIN],
      ['add', ['tcu-11-101'], TranscriptIndexSubscriber::COMMIT_WITHIN],
    ], RecordingSolrSink::$calls);
  }

  /**
   * Soft-deleting or deleting a unit deletes its document; restoring re-adds.
   */
  public function testUnitDeleteRemovesThatUnit(): void {
    $unit = $this->load('av_tcu', 101);
    $unit->setDeleted(TRUE);
    $unit->save();
    $unit = $this->load('av_tcu', 101);
    $unit->setDeleted(FALSE);
    $unit->save();
    $this->load('av_tcu', 102)->delete();
    $this->assertSame([
      ['deleteIds', ['tcu-11-101'], TranscriptIndexSubscriber::COMMIT_WITHIN],
      ['add', ['tcu-11-101'], TranscriptIndexSubscriber::COMMIT_WITHIN],
      ['deleteIds', ['tcu-11-102'], TranscriptIndexSubscriber::COMMIT_WITHIN],
    ], RecordingSolrSink::$calls);
  }

  /**
   * A transcript save re-writes the whole transcript (tiers, node).
   */
  public function testTranscriptSaveReplacesTheTranscript(): void {
    $transcript = $this->load('av_transcript', 10);
    $transcript->setTiers(['content_bod', 'ts_content_eng']);
    $transcript->save();
    $this->assertSame([
      ['replace', [10, ['tcu-11-101', 'tcu-11-102']], TranscriptIndexSubscriber::COMMIT_WITHIN],
    ], RecordingSolrSink::$calls);
  }

  /**
   * Soft-delete removes the transcript's documents; restore writes them back.
   */
  public function testSoftDeleteAndRestore(): void {
    $lifecycle = $this->container->get('mandala_av_transcripts.lifecycle');
    $lifecycle->softDelete($this->load('av_transcript', 10));
    $this->assertSame([
      ['deleteTranscript', 10, TranscriptIndexSubscriber::COMMIT_WITHIN],
    ], RecordingSolrSink::$calls);

    RecordingSolrSink::$calls = [];
    $lifecycle->restore($this->load('av_transcript', 10));
    // The transcript save and the lifecycle's UNITS_REPLACED each re-write it;
    // the second is redundant but harmless (the same documents).
    $this->assertNotEmpty(RecordingSolrSink::$calls);
    foreach (RecordingSolrSink::$calls as $call) {
      $this->assertSame(['replace', [10, ['tcu-11-101', 'tcu-11-102']], TranscriptIndexSubscriber::COMMIT_WITHIN], $call);
    }
  }

  /**
   * Bulk unit work inside suppressed() becomes one write per transcript.
   */
  public function testSuppressedBulkWorkIsOneWrite(): void {
    $this->container->get('mandala_av_transcripts.change_notifier')->suppressed(function (): void {
      $this->unit(10, 103, 2, ['content_bod' => 'c']);
      $this->load('av_tcu', 101)->delete();
    });
    $this->assertSame([
      ['replace', [10, ['tcu-11-102', 'tcu-11-103']], TranscriptIndexSubscriber::COMMIT_WITHIN],
    ], RecordingSolrSink::$calls);
  }

  /**
   * Nothing is written while a migration runs.
   *
   * That includes what is released at its end; writing resumes when the last
   * overlapping migration ends.
   */
  public function testNothingIsWrittenWhileMigrating(): void {
    $dispatcher = $this->container->get('event_dispatcher');
    $notifier = $this->container->get('mandala_av_transcripts.change_notifier');
    $dispatcher->dispatch(new Event(), 'migrate.pre_import');
    $dispatcher->dispatch(new Event(), 'migrate.pre_rollback');
    $notifier->hold();
    $this->unit(10, 103, 2, ['content_bod' => 'c']);
    // The T5 migration subscriber releases its hold on POST_IMPORT (priority
    // 0); this one ends suppression later (priority -1000). Simulate the
    // release from inside a POST_IMPORT listener at the default priority.
    $dispatcher->addListener('migrate.post_import', fn () => $notifier->release());
    $dispatcher->dispatch(new Event(), 'migrate.post_import');
    $this->assertSame([], RecordingSolrSink::$calls, 'Still suppressed: one migration remains.');

    $dispatcher->dispatch(new Event(), 'migrate.post_rollback');
    $this->unit(10, 104, 3, ['content_bod' => 'd']);
    $this->assertSame([
      ['add', ['tcu-11-104'], TranscriptIndexSubscriber::COMMIT_WITHIN],
    ], RecordingSolrSink::$calls);
  }

  /**
   * An unconfigured core (DDEV, CI) means no writes at all.
   */
  public function testUnconfiguredWritesNothing(): void {
    RecordingSolrSink::$configured = FALSE;
    $this->unit(10, 103, 2, ['content_bod' => 'c']);
    $this->load('av_transcript', 10)->save();
    $this->assertSame([], RecordingSolrSink::$calls);
  }

  /**
   * A failed write is queued for retry and logged, and the save stands.
   */
  public function testFailedWriteIsQueuedAndTheSaveStands(): void {
    RecordingSolrSink::$fail = 'Solr is down';
    $this->unit(10, 103, 2, ['content_bod' => 'c']);
    $this->assertNotNull($this->load('av_tcu', 103), 'The unit was saved.');
    $this->assertCount(1, $this->errors);
    $this->assertStringContainsString('Solr is down', $this->errors[0]);
    $this->assertStringContainsString('Queued for retry', $this->errors[0]);

    $rows = $this->container->get('mandala_av_transcripts.index_retry')->rows();
    $this->assertCount(1, $rows);
    $this->assertSame(10, (int) $rows[0]['transcript_id']);
    $this->assertSame(0, (int) $rows[0]['failed']);
    $this->assertSame('Solr is down', $rows[0]['last_error']);

    // A second failure for the same transcript keeps the one row.
    $this->unit(10, 104, 3, ['content_bod' => 'd']);
    $this->assertCount(1, $this->container->get('mandala_av_transcripts.index_retry')->rows());
  }

  /**
   * A successful whole-transcript write clears its retry row.
   *
   * A unit write does not: the rest of the transcript may still be stale.
   */
  public function testWholeTranscriptSuccessClearsTheRetryRow(): void {
    $retry = $this->container->get('mandala_av_transcripts.index_retry');
    $retry->enqueue(10, 'earlier failure');
    $this->unit(10, 103, 2, ['content_bod' => 'c']);
    $this->assertCount(1, $retry->rows(), 'A unit write leaves the row.');
    $this->load('av_transcript', 10)->save();
    $this->assertSame([], $retry->rows(), 'A transcript write clears it.');
  }

  /**
   * A transcript rolled back with its save leaves no retry row behind.
   */
  public function testRolledBackSaveLeavesNoRetryRow(): void {
    RecordingSolrSink::$fail = 'Solr is down';
    $transaction = $this->container->get('database')->startTransaction();
    $this->unit(10, 103, 2, ['content_bod' => 'c']);
    $transaction->rollBack();
    unset($transaction);
    $this->assertSame([], $this->container->get('mandala_av_transcripts.index_retry')->rows());
  }

}
