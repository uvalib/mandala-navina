<?php

declare(strict_types=1);

namespace Drupal\Tests\mandala_av_transcripts\Unit;

use Drupal\mandala_av_transcripts\Index\TranscriptSolrSink;
use Drupal\Tests\UnitTestCase;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Query;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The requests the sink sends to Solr, and how it reports failure.
 */
#[CoversClass(TranscriptSolrSink::class)]
#[Group('mandala_av_transcripts')]
class TranscriptSolrSinkTest extends UnitTestCase {

  private const URL = 'http://solr.test:8080/solr/mandala-av-transcripts';

  private const OK = '{"responseHeader":{"status":0,"QTime":1}}';

  /**
   * Requests sent, in order.
   *
   * @var array<int, array{request: \Psr\Http\Message\RequestInterface}>
   */
  private array $history = [];

  /**
   * A sink whose HTTP client answers with the given responses, in order.
   */
  private function sink(array $responses, string $url = self::URL . '/'): TranscriptSolrSink {
    $this->history = [];
    $stack = HandlerStack::create(new MockHandler($responses));
    $stack->push(Middleware::history($this->history));
    $config = $this->getConfigFactoryStub(['mandala_av_transcripts.settings' => ['solr_master_url' => $url]]);
    return new TranscriptSolrSink(new Client(['handler' => $stack]), $config);
  }

  /**
   * Replace is one request: delete by is_trid, then each add, in order.
   */
  public function testReplaceTranscriptIsOneOrderedRequest(): void {
    $docs = [
      ['id' => 'tcu-11-1', 'is_trid' => 7, 'fts_start' => 0.0, 'content_bod' => 'བོད'],
      ['id' => 'tcu-11-2', 'is_trid' => 7, 'fts_start' => 1.5],
    ];
    $this->sink([new Response(200, [], self::OK)])->replaceTranscript(7, $docs, 1000);

    $this->assertCount(1, $this->history);
    $request = $this->history[0]['request'];
    $this->assertSame('POST', $request->getMethod());
    $this->assertSame(self::URL . '/update?commitWithin=1000', (string) $request->getUri());
    $this->assertSame('application/json', $request->getHeaderLine('Content-Type'));
    $body = (string) $request->getBody();
    $this->assertSame(
      '{"delete":{"query":"is_trid:(7)"},'
      . '"add":{"doc":{"id":"tcu-11-1","is_trid":7,"fts_start":0.0,"content_bod":"བོད"}},'
      . '"add":{"doc":{"id":"tcu-11-2","is_trid":7,"fts_start":1.5}}}',
      $body,
    );
  }

  /**
   * Bulk replace clears every listed transcript, including ones with no docs.
   */
  public function testReplaceTranscriptsClearsAllListed(): void {
    $this->sink([new Response(200, [], self::OK)])->replaceTranscripts([3, 4, 3], [['id' => 'tcu-11-9', 'is_trid' => 3]]);
    $request = $this->history[0]['request'];
    $this->assertSame(self::URL . '/update', (string) $request->getUri(), 'no commitWithin when none is given');
    $this->assertStringStartsWith('{"delete":{"query":"is_trid:(3 OR 4)"},"add":', (string) $request->getBody());
  }

  /**
   * Delete is a replace with nothing to add.
   */
  public function testDeleteTranscript(): void {
    $this->sink([new Response(200, [], self::OK)])->deleteTranscript(12);
    $this->assertSame('{"delete":{"query":"is_trid:(12)"}}', (string) $this->history[0]['request']->getBody());
  }

  /**
   * Counts per transcript come from one is_trid facet, as integers.
   */
  public function testTranscriptCounts(): void {
    $body = '{"response":{"numFound":6,"docs":[]},"facet_counts":{"facet_fields":{"is_trid":{"7":3,"12":2}}}}';
    $counts = $this->sink([new Response(200, [], $body)])->transcriptCounts();
    $this->assertSame(['total' => 6, 'counts' => [7 => 3, 12 => 2]], $counts);
    $query = Query::parse($this->history[0]['request']->getUri()->getQuery());
    $this->assertSame('is_trid', $query['facet.field']);
    $this->assertSame('-1', $query['facet.limit']);
    $this->assertSame('map', $query['json.nl']);
    $this->assertSame('0', $query['rows']);
  }

  /**
   * A count response without numFound throws rather than reading as empty.
   */
  public function testTranscriptCountsRejectsAnEmptyAnswer(): void {
    $this->expectException(\RuntimeException::class);
    $this->sink([new Response(200, [], '{}')])->transcriptCounts();
  }

  /**
   * The cursor follows nextCursorMark until it repeats.
   */
  public function testDocumentCursorPages(): void {
    $sink = $this->sink([
      new Response(200, [], '{"response":{"docs":[{"id":"a"},{"id":"b"}]},"nextCursorMark":"m1"}'),
      new Response(200, [], '{"response":{"docs":[{"id":"c"}]},"nextCursorMark":"m2"}'),
      new Response(200, [], '{"response":{"docs":[]},"nextCursorMark":"m2"}'),
    ]);
    $ids = array_column(iterator_to_array($sink->documentCursor(['id', 'is_trid'], 2), FALSE), 'id');
    $this->assertSame(['a', 'b', 'c'], $ids);
    $this->assertCount(3, $this->history);
    $marks = [];
    foreach ($this->history as $entry) {
      $query = Query::parse($entry['request']->getUri()->getQuery());
      $this->assertSame('id asc', $query['sort']);
      $this->assertSame('id,is_trid', $query['fl']);
      $marks[] = $query['cursorMark'];
    }
    $this->assertSame(['*', 'm1', 'm2'], $marks);
  }

  /**
   * Unattached documents are deleted by a query on a missing is_trid.
   */
  public function testDeleteUnattached(): void {
    $this->sink([new Response(200, [], self::OK)])->deleteUnattached();
    $this->assertSame('{"delete":{"query":"*:* -is_trid:[* TO *]"}}', (string) $this->history[0]['request']->getBody());
  }

  /**
   * Commit is an explicit hard commit.
   */
  public function testCommit(): void {
    $this->sink([new Response(200, [], self::OK)])->commit();
    $this->assertSame('{"commit":{}}', (string) $this->history[0]['request']->getBody());
  }

  /**
   * A Solr error response becomes an exception carrying Solr's message.
   */
  public function testSolrErrorThrows(): void {
    $sink = $this->sink([new Response(400, [], '{"responseHeader":{"status":400},"error":{"msg":"undefined field foo","code":400}}')]);
    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('HTTP 400): undefined field foo');
    $sink->replaceTranscript(1, [['id' => 'x', 'foo' => 1]]);
  }

  /**
   * A 200 whose body reports a non-zero status still fails.
   */
  public function testNonZeroStatusThrows(): void {
    $sink = $this->sink([new Response(200, [], '{"responseHeader":{"status":500}}')]);
    $this->expectException(\RuntimeException::class);
    $sink->commit();
  }

  /**
   * A transport failure becomes an exception.
   */
  public function testTransportErrorThrows(): void {
    $sink = $this->sink([new ConnectException('Connection refused', new Request('POST', self::URL))]);
    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Connection refused');
    $sink->commit();
  }

  /**
   * With no URL, indexing is off: not configured, and writes refuse.
   */
  public function testUnconfiguredRefuses(): void {
    $sink = $this->sink([], '');
    $this->assertFalse($sink->isConfigured());
    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('indexing is off');
    $sink->replaceTranscript(1, []);
  }

}
