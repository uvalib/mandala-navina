<?php

declare(strict_types=1);

namespace Drupal\Tests\mandala_av_transcripts\Kernel;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\KernelTests\KernelTestBase;
use Drupal\mandala_av_transcripts\Entity\AvTcu;
use Drupal\mandala_av_transcripts\Entity\AvTranscript;
use Drupal\mandala_av_transcripts\Index\TranscriptIndexRetry;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The retry table: queueing, backoff, giving up, re-queueing, cron.
 *
 * Real indexer and database; the sink is a recorder that can be made to fail,
 * and the clock is set by the test.
 */
#[CoversClass(TranscriptIndexRetry::class)]
#[Group('mandala_av_transcripts')]
#[RunTestsInSeparateProcesses]
class TranscriptIndexRetryTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'field', 'file', 'node', 'text', 'options', 'mandala_av_transcripts'];

  /**
   * The test clock, in Unix seconds.
   */
  private int $now = 1_800_000_000;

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
    foreach ([10, 20, 30] as $trid) {
      $node = Node::create(['type' => 'video', 'title' => "Video $trid"]);
      $node->save();
      AvTranscript::create(['id' => $trid, 'node' => $node->id()])->setTiers(['content_bod'])->save();
      AvTcu::create(['id' => $trid * 10 + 1, 'transcript' => $trid, 'sequence' => 0, 'start' => '1.000'])
        ->setTiers(['content_bod' => "t$trid"])
        ->save();
    }
    RecordingSolrSink::reset();
  }

  /**
   * The service under test, on the test clock.
   */
  private function retry(): TranscriptIndexRetry {
    $time = $this->createMock(TimeInterface::class);
    $time->method('getCurrentTime')->willReturnCallback(fn () => $this->now);
    return new TranscriptIndexRetry(
      $this->container->get('database'),
      $this->container->get('mandala_av_transcripts.indexer'),
      $time,
      $this->container->get('logger.channel.mandala_av_transcripts'),
    );
  }

  /**
   * One row by transcript id, or NULL.
   */
  private function row(TranscriptIndexRetry $retry, int $trid): ?array {
    foreach ($retry->rows() as $row) {
      if ((int) $row['transcript_id'] === $trid) {
        return array_map(fn ($v) => is_numeric($v) ? (int) $v : $v, $row);
      }
    }
    return NULL;
  }

  /**
   * Backoff doubles from 15 minutes and is capped at 3 hours.
   */
  public function testDelaySchedule(): void {
    $this->assertSame([900, 1800, 3600, 7200, 10800, 10800], array_map(
      [TranscriptIndexRetry::class, 'delay'], [1, 2, 3, 4, 5, 6]));
  }

  /**
   * A queued transcript is due at once; a successful retry removes it.
   */
  public function testRetrySucceeds(): void {
    $retry = $this->retry();
    $retry->enqueue(10, 'down');
    $this->assertSame(['pending' => 1, 'due' => 1, 'failed' => 0, 'oldest' => $this->now], $retry->summary());

    $result = $retry->processDue();
    $this->assertSame(['tried' => 1, 'succeeded' => 1, 'gave_up' => 0, 'stopped' => FALSE], $result);
    $this->assertSame([['replace', [10, ['tcu-11-101']], 1000]], RecordingSolrSink::$calls);
    $this->assertSame([], $retry->rows());
  }

  /**
   * A failure counts an attempt, backs off, and stops the run there.
   */
  public function testFailureBacksOffAndStopsTheRun(): void {
    $retry = $this->retry();
    $retry->enqueue(10, 'down');
    $retry->enqueue(20, 'down');
    RecordingSolrSink::$fail = 'still down';

    $result = $retry->processDue();
    $this->assertSame(['tried' => 1, 'succeeded' => 0, 'gave_up' => 0, 'stopped' => TRUE], $result);
    $first = $this->row($retry, 10);
    $this->assertSame(1, $first['attempts']);
    $this->assertSame($this->now + 900, $first['next_attempt']);
    $this->assertSame('still down', $first['last_error']);
    $this->assertSame(0, $this->row($retry, 20)['attempts'], 'The run stopped before 20.');

    // Next run: 20 is due, 10 is not yet.
    RecordingSolrSink::$fail = NULL;
    $result = $retry->processDue();
    $this->assertSame(['tried' => 1, 'succeeded' => 1, 'gave_up' => 0, 'stopped' => FALSE], $result);
    $this->assertNull($this->row($retry, 20));
    $this->assertNotNull($this->row($retry, 10));
    $this->assertSame(['pending' => 1, 'due' => 0, 'failed' => 0, 'oldest' => $this->now], $retry->summary());
  }

  /**
   * After MAX_ATTEMPTS failures a row is marked failed and no longer tried.
   */
  public function testGivesUpAfterMaxAttempts(): void {
    $retry = $this->retry();
    $retry->enqueue(10, 'down');
    RecordingSolrSink::$fail = 'rejected';
    for ($i = 1; $i <= TranscriptIndexRetry::MAX_ATTEMPTS; $i++) {
      $result = $retry->processDue();
      $this->assertSame(1, $result['tried'], "Run $i tried the row.");
      $this->assertSame($i === TranscriptIndexRetry::MAX_ATTEMPTS ? 1 : 0, $result['gave_up']);
      $this->now += TranscriptIndexRetry::BACKOFF_MAX;
    }
    $row = $this->row($retry, 10);
    $this->assertSame(1, $row['failed']);
    $this->assertSame(TranscriptIndexRetry::MAX_ATTEMPTS, $row['attempts']);
    $this->assertSame(['tried' => 0, 'succeeded' => 0, 'gave_up' => 0, 'stopped' => FALSE], $retry->processDue());
    $this->assertSame(['pending' => 0, 'due' => 0, 'failed' => 1], array_diff_key($retry->summary(), ['oldest' => 1]));
  }

  /**
   * A new failure keeps a pending row's backoff but revives a failed row.
   */
  public function testEnqueueOnExistingRows(): void {
    $retry = $this->retry();
    $retry->enqueue(10, 'down');
    RecordingSolrSink::$fail = 'down';
    $retry->processDue();
    $this->now += 60;
    $retry->enqueue(10, 'edited again');
    $row = $this->row($retry, 10);
    $this->assertSame(1, $row['attempts'], 'Pending: attempts kept.');
    $this->assertSame($this->now - 60 + 900, $row['next_attempt'], 'Pending: due time kept.');
    $this->assertSame('edited again', $row['last_error']);

    $this->container->get('database')->update(TranscriptIndexRetry::TABLE)->fields(['failed' => 1, 'attempts' => 5])->execute();
    $retry->enqueue(10, 'new edit');
    $row = $this->row($retry, 10);
    $this->assertSame([0, 0, $this->now], [$row['failed'], $row['attempts'], $row['next_attempt']], 'Failed: revived, due now.');
  }

  /**
   * Re-queueing: every failed row, or named transcripts (added if absent).
   */
  public function testRetryRequeues(): void {
    $retry = $this->retry();
    $retry->enqueue(10, 'down');
    $retry->enqueue(20, 'down');
    $this->container->get('database')->update(TranscriptIndexRetry::TABLE)
      ->fields(['failed' => 1, 'attempts' => 5, 'next_attempt' => 0])->execute();
    $this->now += 100;

    $this->assertSame(2, $retry->retry());
    $row = $this->row($retry, 10);
    $this->assertSame([0, 0, $this->now], [$row['failed'], $row['attempts'], $row['next_attempt']]);

    $this->assertSame(2, $retry->retry([30, 30, 20]));
    $this->assertSame('Queued by hand.', $this->row($retry, 30)['last_error']);
    $this->assertSame('down', $this->row($retry, 20)['last_error'], 'An existing row keeps its error.');
    $this->assertSame(3, $retry->summary()['due']);
  }

  /**
   * With no core URL, a run does nothing and counts nothing.
   */
  public function testUnconfiguredDoesNothing(): void {
    $retry = $this->retry();
    $retry->enqueue(10, 'down');
    RecordingSolrSink::$configured = FALSE;
    $this->assertSame(['tried' => 0, 'succeeded' => 0, 'gave_up' => 0, 'stopped' => FALSE], $retry->processDue());
    $this->assertSame(0, $this->row($retry, 10)['attempts']);
    $this->assertSame([], RecordingSolrSink::$calls);
  }

  /**
   * A soft-deleted transcript's retry removes its documents.
   */
  public function testRetryOfDeletedTranscriptDeletes(): void {
    $retry = $this->retry();
    $this->container->get('database')->update('av_transcript')->fields(['deleted' => 1])->condition('id', 30)->execute();
    $retry->enqueue(30, 'delete failed');
    $retry->processDue();
    $this->assertSame([['replace', [30, []], 1000]], RecordingSolrSink::$calls);
  }

  /**
   * Cron runs the due rows through the service.
   */
  public function testCronRunsTheQueue(): void {
    $this->container->get('mandala_av_transcripts.index_retry')->enqueue(20, 'down');
    $this->container->get('module_handler')->invoke('mandala_av_transcripts', 'cron');
    $this->assertSame([['replace', [20, ['tcu-11-201']], 1000]], RecordingSolrSink::$calls);
    $this->assertSame([], $this->container->get('mandala_av_transcripts.index_retry')->rows());
  }

}
