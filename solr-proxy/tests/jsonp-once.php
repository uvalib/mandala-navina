<?php
/**
 * Regression test: a JSONP answer is wrapped in the callback exactly once.
 *
 * Background: setParams() forwarded every query parameter to Solr, json.wrf included, so
 * Solr wrapped its answer in the callback and Searcher::jsonp() wrapped it again:
 * cb(cb({...})). The inner call returns undefined, so the client's handler receives
 * undefined. The React transcript viewer and other JSONP clients send json.wrf on every
 * request. Found by T4 phase 6 (2026-12-14) on the dev proxy, for every core; the legacy
 * proxy had fixed it on 2026-10-30.
 *
 * The fixture server stands in for Solr: like Solr, it wraps its answer in json.wrf when
 * it receives one, and it echoes the query string it got.
 *
 * Run inside the image (see pipeline/buildspec.yml, smoke test 9):
 *   docker run --rm -v "$PWD/solr-proxy/tests:/tests:ro" \
 *     -e SOLR_BASEURL=http://smoke.invalid:8080 -e DEFAULT_RETURL=https://smoke.invalid/home \
 *     <image> php /tests/jsonp-once.php
 * Exit 0 = pass. PROXY_DIR overrides the proxy code location (default /var/www/html).
 */

chdir(getenv('PROXY_DIR') ?: '/var/www/html');
require 'Searcher.php';

function fail(string $m): void { fwrite(STDERR, "TEST FAIL: $m\n"); exit(1); }

$dir = sys_get_temp_dir() . '/jsonptest-' . getmypid();
mkdir($dir);
file_put_contents("$dir/router.php", <<<'PHP'
<?php
$qs = $_SERVER['QUERY_STRING'] ?? '';
// Parsed by hand: parse_str() would turn "json.wrf" into "json_wrf".
$cb = null;
foreach (explode('&', $qs) as $pair) {
    [$k, $v] = array_pad(explode('=', $pair, 2), 2, '');
    if ($k === 'json.wrf') { $cb = urldecode($v); }
}
$body = json_encode(['received' => $qs, 'response' => ['numFound' => 0, 'docs' => []]]);
header('Content-Type: ' . ($cb ? 'text/plain' : 'application/json'));
echo $cb ? "$cb($body)" : $body;
PHP);

$port = 19000 + (getmypid() % 1000);
$proc = proc_open(['php', '-S', "127.0.0.1:$port", "$dir/router.php"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
register_shutdown_function(function () use ($proc, $dir) {
    proc_terminate($proc);
    array_map('unlink', glob("$dir/*"));
    @rmdir($dir);
});
for ($i = 0, $up = false; $i < 50 && !$up; $i++) {
    $up = (bool) @fsockopen('127.0.0.1', $port, $en, $es, 0.2);
    if (!$up) { usleep(100000); }
}
if (!$up) { fail('local fixture server did not start'); }

$passed = [];
foreach (['json.wrf', 'json_wrf'] as $name) {
    $s = new Searcher(3600, false, "http://127.0.0.1:$port");
    $results = $s->search("q=is_trid:1605&rows=1000&wt=json&$name=cb4test", false);
    $decoded = json_decode($results, true);
    if (!is_array($decoded)) {
        fail("$name: Solr's answer is not plain JSON, so Solr wrapped it (got " . substr($results, 0, 40) . ')');
    }
    if (str_contains($decoded['received'], 'wrf')) {
        fail("$name: the callback was forwarded to Solr ({$decoded['received']})");
    }
    $s->wrapper = 'cb4test';
    ob_start();
    @$s->jsonp();   // @: header() cannot be sent from the CLI; only the body matters here
    $out = ob_get_clean();
    if ($out !== "cb4test($results)") {
        fail("$name: expected the callback once, got " . substr($out, 0, 40));
    }
    $passed[] = "ok: $name\n";
}
echo implode('', $passed);
echo "smoke: JSONP callback applied exactly once (json.wrf, json_wrf)\n";
