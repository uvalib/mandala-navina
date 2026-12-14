<?php

require_once 'check.php';
require_once __DIR__ . '/vendor/autoload.php';
require_once '/usr/local/etc/settings/creds.php';
require_once '/usr/local/etc/settings/paths.php';

/**
 * D11 hybrid proxy (ADR 014): visibility is read from a Drupal-written Redis
 * token (`mandala_solr_fq:{uid}`), never computed from a Solr membership
 * query. This eliminates the D7 proxy's circular dependency on kmassets for
 * its own access decisions (ADR 013).
 */
class Searcher {
    public ?int $session_length;
    public ?array $getvars;
    public ?string $sid;
    public ?int $uid;
    public bool $isLoggedIn = false;
    // FALSE when the request had neither a `sid` parameter nor a session cookie,
    // in which case no PHP session was started at all -- see setSession().
    public bool $sessionStarted = false;
    public string $solrurl = '';
    public ?string $wrapper;
    public ?string $results;
    public ?array $params;
    public ?string $visibilityFq = null;
    public bool $echoParams = false;
    public bool $debug = false;
    // Solr join local-params body (e.g. "from=trid_i to=is_trid fromIndex=kmassets") for cores
    // whose documents have no visibility fields and inherit access from another core. NULL for
    // kmassets/kmterms. See setVisibility().
    public ?string $joinAccess = null;
    private ?\Redis $redis = null;

    function __construct($slen = 3600, $dbug = false, $solr_url = null, $join_access = null) {
        $this->joinAccess = $join_access ?: null;
        $this->session_length = $slen;
        $this->debug = $dbug;
        $this->solrurl = $solr_url ?? 'https://fox.shanti.virginia.edu/cloud/solr/kmassets';
        $this->getvars = filter_input_array(INPUT_GET, FILTER_SANITIZE_STRING);
        if (empty($this->getvars)) { $this->getvars = array(); }
        $this->setSession();
    }

    public function setSession() {
        // PERFORMANCE: do NOT spawn a session for a caller that does not have one.
        //
        // Unauthenticated public search is the 90% case and must stay cheap (see
        // the design principle in ../README.md). This method used to call
        // session_start() unconditionally, so every anonymous request wrote a
        // session file that nothing would ever read — measured at 20 files for 20
        // requests — plus the later cost of PHP's session GC scanning them. It
        // scaled with bot traffic specifically, since bots send no cookies, which
        // is the worst possible shape.
        //
        // A session is only implicated when the caller supplies a `sid` parameter
        // or already holds a session cookie. Anonymous callers need none: they are
        // identified as not-logged-in here, and setVisibility() reaches the
        // anonymous filter from isLoggedIn === false without any session state.
        $has_sid    = array_key_exists('sid', $this->getvars);
        $has_cookie = isset($_COOKIE[session_name()]);

        if (!$has_sid && !$has_cookie) {
            $this->sessionStarted = false;
            $this->isLoggedIn     = false;
            $this->uid            = null;
            $this->sid            = null;
            return;
        }

        // Get the session id parameter from the GET array and load session if it exists
        if ($has_sid) {
            $sid = htmlspecialchars($this->getvars['sid']);
            unset($this->getvars['sid']);
            session_id($sid);
        }
        if ($has_cookie AND preg_match('/^[-,a-zA-Z0-9]{1,128}$/', $_COOKIE[session_name()])) {
            session_start();
        } elseif ($has_cookie) {
            unset($_COOKIE[session_name()]);
            session_start();
        } else {
            // a sid was supplied without a cookie
            session_start();
        }
        $this->sessionStarted = true;
        $this->isLoggedIn = isset($_SESSION['muid']);

        // Timeout session if last ping is longer ago than the session length
        if (isset($_SESSION['last_ping']) && (time() - $_SESSION['last_ping'] > $this->session_length)) {
            $this->endSession();
            session_start();
        }
        $_SESSION['last_ping'] = time(); // update last activity time stamp
        $this->sid = session_id();   // Set the sid property to whatever the sid is (whether new session or not)

        $sess_keys = array_keys($_SESSION);
        $this->uid = (in_array('muid', $sess_keys) && !empty($_SESSION['muid'])) ? (int) $_SESSION['muid'] : null;
        $this->isLoggedIn = !empty($this->uid);
    }

    /**
     * Reads the precomputed visibility `fq` for the current uid from Redis.
     * Drupal owns the full derivation (Group membership -> fq string) and
     * writes it on login / Group membership change / logout (ADR 014). The
     * proxy makes no Solr call and no membership decision of its own.
     *
     * NOTE: there is deliberately NO special case for uid 1 here. Deciding that
     * an administrator sees everything is an access decision, and ADR 013/014
     * put every access decision in Drupal — so Drupal writes a permissive token
     * for accounts it considers privileged, and this method just reads it like
     * any other. An earlier version short-circuited uid 1 to null here, which
     * (because null falls through to the anonymous filter below) actually gave
     * admin LESS access than a normal user, while four comments claimed the
     * opposite.
     */
    private function getVisibilityToken(): ?string {
        if (!$this->isLoggedIn) {
            return null;
        }
        $redis = $this->getRedis();
        if ($redis === null) {
            // Redis unreachable: fail closed to the anonymous filter rather
            // than granting unfiltered access (ADR 014 consequence).
            error_log("solr-proxy: Redis unavailable, falling back to anonymous visibility for uid {$this->uid}");
            return null;
        }
        $token = $redis->get("mandala_solr_fq:{$this->uid}");
        return $token !== false ? $token : null;
    }

    private function getRedis(): ?\Redis {
        global $REDIS_HOST, $REDIS_PORT;
        if ($this->redis !== null) {
            return $this->redis;
        }
        try {
            $redis = new \Redis();
            $redis->connect($REDIS_HOST, (int) $REDIS_PORT, 1.0); // 1s connect timeout
            $this->redis = $redis;
            return $this->redis;
        } catch (\RedisException $e) {
            error_log('solr-proxy: Redis connection failed: ' . $e->getMessage());
            return null;
        }
    }

    public function setParams($qstr, $filter_on) {
        $qpts = explode("?", $qstr);
        $qpts = (count($qpts) === 2) ? $qpts[1] : $qpts[0];
        $qpts = explode('&', $qpts);
        $this->params = array('fq'=> array());
        foreach($qpts as $qpt) {
            $ppts = explode('=', $qpt);
            if (count($ppts) === 2) {
                list($k, $v) = $ppts;
                // The JSONP callback is applied once, by jsonp(). Forwarding it makes Solr wrap its answer too,
                // giving cb(cb({...})): the inner call returns undefined, so the browser's handler gets undefined.
                // Ported from the legacy proxy (shanti-uva/mandala-solr-proxy 0bbe260, 2026-10-30).
                if ($k === 'json.wrf' || $k === 'json_wrf') {
                    continue;
                }
                if ($k === 'fq') {
                    $this->params['fq'][] = $v;
                } else {
                    $this->params[$k] = $v;
                }
            }
        }
        if ($filter_on) {
            $this->setVisibility();
        }
    }

    private function setVisibility() {
        // Sets visibility filter query for the query. This only works for asset searches.
        // Remove any visibility query facets sent in query string and set based on login status
        foreach($this->params['fq'] as $fqn => $fqv) {
            // Remove any attempt at setting visibility through query params
            if (strstr($fqv, 'visibility')) {
                unset($this->params['fq'][$fqn]);
            }
        }
        // No uid is special here. Every logged-in user's access is whatever
        // Drupal wrote to Redis for them -- including administrators, for whom
        // Drupal writes a permissive token (see VisibilityTokenBuilder). That is
        // ADR 014's premise: Drupal is the sole authority, the proxy only applies.
        if ($this->isLoggedIn && !empty($this->uid)) {
            $fq = $this->getVisibilityToken();
            if ($fq !== null) {
                $this->visibilityFq = $fq;
                $this->params['fq'][] = $this->wrapJoin($fq);
                return;
            }
            // No token in Redis (miss, or Redis down) -> fail closed to the
            // anonymous filter below rather than serving unfiltered results.
        }
        // Anonymous users, or a logged-in user with no Redis token yet:
        // visibility must be public (1) or else asset must be a kmap.
        $this->params['fq'][] = $this->wrapJoin("(visibility_i:1%20OR%20asset_type:(places%20subjects%20terms))");
    }

    /**
     * For a join-access core (the transcript core), turns a kmassets visibility fq into
     * "units whose kmassets document passes it". Pre-encoded like the fq strings themselves
     * ({ } and spaces as %7B %7D %20), because getQueryStr() concatenates them raw.
     * Other cores get the fq unchanged.
     */
    public function wrapJoin(string $fq): string {
        if ($this->joinAccess === null) {
            return $fq;
        }
        return '%7B!join%20' . str_replace(' ', '%20', $this->joinAccess) . '%7D' . $fq;
    }

    public function endSession() {
        // No session was started (anonymous caller, no sid/cookie) -- there is
        // nothing to tear down, and session_unset()/session_destroy() would both
        // warn if called with no active session.
        if (!$this->sessionStarted) {
            $this->isLoggedIn = false;
            return;
        }
        session_unset();     // unset $_SESSION variable for the run-time
        unset($_SESSION['muid']);  // unset specific variables to be sure
        session_destroy();   // destroy session data in storage
        unset($_COOKIE[session_name()]);
        $this->sessionStarted = false;
        $this->isLoggedIn = false;
    }


    public function getHttpCode($http_response_header)
    {
        if(is_array($http_response_header))
        {
            $parts=explode(' ',$http_response_header[0]);
            if(count($parts)>1) //HTTP/1.0 <code> <text>
                return intval($parts[1]); //Get code
        }
        return 400;
    }

    public function search(string $qstr, $filter_on=true) {
        $this->setParams($qstr, $filter_on);
        $safe_qtr = $this->getQueryStr();
        $surl = "$this->solrurl/select?$safe_qtr";
        // error_log("Search url: $surl");
        $results = @file_get_contents($surl, false, stream_context_create(
            array('ssl' => array(
                'verify_peer' => false,
                'verify_peer_name' => false
            ))
        ));
        if ($results === false) {
            // error_log("Results are false");
            $error = error_get_last();
            $results = array(
                "status" => "error",
                "message" => $error['message'],
                "query" => $safe_qtr,
            );

	    $retcode = $this->getHttpCode($http_response_header);
	    trigger_error("error: HTTP ".$retcode." : ".$error['message'],E_USER_WARNING);
            $results = json_encode($results);
	    http_response_code($retcode);
        }
        // Solr answers in UTF-8. Only transcode a body that is genuinely not valid
        // UTF-8. Do NOT use mb_detect_encoding() here: on PHP >= 8.1 it ranks the
        // candidates heuristically and can pick ISO-8859-1 for a valid UTF-8 body
        // (large or Tibetan-heavy responses), which double-encodes the whole response.
        $this->results = mb_check_encoding($results, 'UTF-8')
            ? $results
            : mb_convert_encoding($results, 'UTF-8', 'ISO-8859-1');

        return $this->results;
    }

    /**
     * SearchAPI : Returns a JSON or JSONP response to the current $_GET query
     */
    public function searchAPI() {
        $this->search($_SERVER['QUERY_STRING']);
        // if json_wrf is in query string, then it is JSONP, return such
        if (array_key_exists('json_wrf', $this->getvars)) {
            $this->wrapper = $this->getvars['json_wrf'];
            $this->jsonp();
        } else {
            $this->json();
        }
    }

    public function getQueryStr() {
        if (empty($this->params)) { return ''; }
        $qstr = '';
        foreach($this->params as $k => $v) {
            if ($k === 'fq') {
                foreach($v as $fqv) {
                    $qstr .= "&fq=$fqv";
                }
            } else {
                $qstr .= "&$k=$v";
            }
        }
        if($this->echoParams && !strstr($qstr, 'echoParams')) {
            $qstr .= "&echoParams=explicit";
        }
        // See $this->setVisibility() for private node searching when logged in
        return ltrim($qstr, '&');
    }

    public function getReturnUrl() {
        if (!empty($this->getvars['returl'])) {
            return $this->getvars['returl'];
        }
        // Fall back through the session only if one was actually started; a
        // logout with no session and no ?returl= would otherwise read an
        // undefined index. $DEFAULT_RETURL comes from paths.php.
        if ($this->sessionStarted && !empty($_SESSION['returl'])) {
            return $_SESSION['returl'];
        }
        global $DEFAULT_RETURL;
        return $DEFAULT_RETURL;
    }

    public function json() {
        header('Content-Type: application/json; charset=utf-8');
        if ($this->debug) {
            // error_log("results in json: " . $this->results);
            $out = json_decode($this->results, TRUE);
            if (empty($out['status']) || $out['status'] != "error") {
                $out['is_new'] = true;
                $out['is_logged_in'] = $this->isLoggedIn;
                if ($this->isLoggedIn) {
                    $out['uid'] = $this->uid;
                }
                $this->results = json_encode($out);
            }
        }
        echo $this->results;
    }

    public function jsonp() {
        header('Content-Type: application/javascript; charset=utf-8');
        echo "$this->wrapper($this->results)";
    }

}
