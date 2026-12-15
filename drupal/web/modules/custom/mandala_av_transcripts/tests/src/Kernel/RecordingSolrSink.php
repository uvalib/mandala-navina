<?php

declare(strict_types=1);

namespace Drupal\Tests\mandala_av_transcripts\Kernel;

use Drupal\mandala_av_transcripts\Index\TranscriptSolrSink;

/**
 * A transcript-core sink that records its writes instead of sending them.
 *
 * Swapped in for the real service so a Kernel test sees what the event
 * subscriber writes. Static, because the container builds the instance.
 */
class RecordingSolrSink extends TranscriptSolrSink {

  /**
   * Writes, in order: [method, argument, commitWithin].
   *
   * @var array<int, array{0: string, 1: mixed, 2: ?int}>
   */
  public static array $calls = [];

  /**
   * Whether the sink reports itself configured.
   */
  public static bool $configured = TRUE;

  /**
   * When set, every write throws this message.
   */
  public static ?string $fail = NULL;

  /**
   * {@inheritdoc}
   */
  public function isConfigured(): bool {
    return self::$configured;
  }

  /**
   * {@inheritdoc}
   */
  public function replaceTranscript(int $transcriptId, array $docs, ?int $commitWithin = NULL): void {
    $this->record('replace', [$transcriptId, array_column($docs, 'id')], $commitWithin);
  }

  /**
   * {@inheritdoc}
   */
  public function replaceTranscripts(array $transcriptIds, array $docs, ?int $commitWithin = NULL): void {
    $this->record('replaceMany', [$transcriptIds, array_column($docs, 'id')], $commitWithin);
  }

  /**
   * {@inheritdoc}
   */
  public function addDocuments(array $docs, ?int $commitWithin = NULL): void {
    $this->record('add', array_column($docs, 'id'), $commitWithin);
  }

  /**
   * {@inheritdoc}
   */
  public function deleteDocuments(array $ids, ?int $commitWithin = NULL): void {
    $this->record('deleteIds', array_values($ids), $commitWithin);
  }

  /**
   * {@inheritdoc}
   */
  public function deleteTranscript(int $transcriptId, ?int $commitWithin = NULL): void {
    $this->record('deleteTranscript', $transcriptId, $commitWithin);
  }

  /**
   * {@inheritdoc}
   */
  public function deleteAll(?int $commitWithin = NULL): void {
    $this->record('deleteAll', NULL, $commitWithin);
  }

  /**
   * {@inheritdoc}
   */
  public function commit(): void {
    $this->record('commit', NULL, NULL);
  }

  /**
   * Records one write, or throws if a failure is set.
   */
  private function record(string $method, mixed $argument, ?int $commitWithin): void {
    if (self::$fail !== NULL) {
      throw new \RuntimeException(self::$fail);
    }
    self::$calls[] = [$method, $argument, $commitWithin];
  }

  /**
   * Clears the record and restores the defaults.
   */
  public static function reset(): void {
    self::$calls = [];
    self::$configured = TRUE;
    self::$fail = NULL;
  }

}
