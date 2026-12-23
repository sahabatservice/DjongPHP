<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Autoload.php';

use DjongPHP\Batteries\AiClient;
use DjongPHP\Batteries\Auth;
use DjongPHP\Batteries\CircuitBreaker;
use DjongPHP\Batteries\Cors;
use DjongPHP\Batteries\Env;
use DjongPHP\Batteries\LiveHub;
use DjongPHP\Batteries\Logger;
use DjongPHP\Batteries\SQLite;
use DjongPHP\Batteries\Security;
use DjongPHP\Batteries\Telemetry;
use DjongPHP\Batteries\Totp;
use DjongPHP\Batteries\WebSocket;
use DjongPHP\Batteries\Webhooks;
use DjongPHP\Core\App;
use DjongPHP\Core\Context;
use DjongPHP\Core\Schema;

$passed = 0;
$failed = 0;

function test(string $name, callable $fn): void
{
    global $passed, $failed;
    try {
        $fn();
        echo "  PASS  {$name}\n";
        $passed++;
    } catch (Throwable $e) {
        echo "  FAIL  {$name}: {$e->getMessage()}\n";
        $failed++;
    }
}

function assertEq(mixed $actual, mixed $expected, string $msg = ''): void
{
    if ($actual !== $expected) {
        throw new RuntimeException($msg ?: ('Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true)));
    }
}

function removeTree(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    foreach (scandir($dir) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        $path = $dir . DIRECTORY_SEPARATOR . $entry;
        if (is_link($path) || is_file($path)) {
            unlink($path);
        } elseif (is_dir($path)) {
            removeTree($path);
        }
    }
    rmdir($dir);
}

echo "[DjongPHP] Running test suite...\n";

test('routing, params, query, and auto security headers', static function (): void {
    $app = new App(name: 'Test PHP App');
    $app->get('/users/:id', static function (Context $ctx): void {
        $ctx->json(['id' => $ctx->params['id'], 'role' => $ctx->query['role'] ?? null]);
    });
    $res = $app->handle('GET', '/users/7?role=admin');
    assertEq($res->status, 200);
    assertEq(json_decode($res->resBody, true), ['id' => '7', 'role' => 'admin']);
    assertEq($res->resHeaders['x-content-type-options'] ?? '', 'nosniff');
});

test('Zero-API RPC with schema validation', static function (): void {
    $app = new App();
    $app->action('math.add', Schema::object([
        'a' => Schema::number()->int(),
        'b' => Schema::number()->int(),
    ]), static fn (array $in) => ['sum' => $in['a'] + $in['b']]);

    $ok = $app->handle('POST', '/__djong/rpc/math.add', ['content-type' => 'application/json'], '{"a":4,"b":6}');
    assertEq($ok->status, 200);
    assertEq(json_decode($ok->resBody, true), ['ok' => true, 'data' => ['sum' => 10]]);

    $bad = $app->handle('POST', '/__djong/rpc/math.add', ['content-type' => 'application/json'], '{"a":"x","b":6}');
    assertEq($bad->status, 400);
});

test('plugin register, disable, enable, and unplug with teardown', static function (): void {
    $app = new App(autoSecurity: false);
    $tornDown = 0;
    $app->plugin([
        'name' => 'custom:tag',
        'setup' => static function (App $a) use (&$tornDown): callable {
            $a->use(static function (Context $ctx, callable $next): void {
                $ctx->resHeaders['x-tag'] = 'on';
                $next();
            }, 'custom:tag');
            return static function () use (&$tornDown): void { $tornDown++; };
        },
    ]);
    $app->get('/ping', static fn (Context $ctx) => $ctx->json(['ok' => true]));

    assertEq($app->handle('GET', '/ping')->resHeaders['x-tag'] ?? null, 'on');
    $app->disablePlugin('custom:tag');
    assertEq($app->handle('GET', '/ping')->resHeaders['x-tag'] ?? null, null);
    $app->enablePlugin('custom:tag');
    assertEq($app->handle('GET', '/ping')->resHeaders['x-tag'] ?? null, 'on');
    $app->unplug('custom:tag');
    assertEq($tornDown, 1);
});

test('MCP server and llms.txt', static function (): void {
    $app = new App(name: 'MCP PHP');
    $app->enableMcp();
    $app->action('echo', Schema::object(['msg' => Schema::string()->min(1)])->describe('Echo text'), static fn (array $in) => ['msg' => $in['msg']]);

    $llms = $app->handle('GET', '/__djong/llms.txt');
    assertEq(str_contains($llms->resBody, 'echo'), true);

    $call = $app->handle('POST', '/__djong/mcp', ['content-type' => 'application/json'], json_encode([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => ['name' => 'echo', 'arguments' => ['msg' => 'halo']],
    ]));
    assertEq($call->status, 200);
    $body = json_decode($call->resBody, true);
    assertEq($body['result']['structuredContent'], ['msg' => 'halo']);
});

test('SQLite migrations and CRUD', static function (): void {
    if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
        echo "    (skipped PDO sqlite: driver not enabled in php.ini)\n";
        return;
    }
    $sql = new SQLite(':memory:');
    $migs = [['id' => '001_items', 'sql' => 'CREATE TABLE items (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT);']];
    assertEq($sql->migrate($migs), ['001_items']);
    assertEq($sql->migrate($migs), []);
    $row = $sql->insert('items', ['name' => 'Djong']);
    assertEq($row['name'], 'Djong');
    assertEq(count($sql->query('SELECT * FROM items')), 1);
});

test('Auth password hashing, HMAC tokens, CSRF, rate limit, CSV, and NDJSON', static function (): void {
    $auth = new Auth('test-secret');
    $hash = $auth->hashPassword('secret123');
    assertEq($auth->verifyPassword('secret123', $hash), true);
    assertEq($auth->verifyPassword('wrong', $hash), false);

    $tok = $auth->signToken(['sub' => 'u1'], 60);
    assertEq($auth->verifyToken($tok)['sub'] ?? null, 'u1');

    $app = new App(maxBodyBytes: 64);
    $app->use(Security::csrfProtection());
    $app->use(Security::rateLimit(60, 2));
    $app->post('/save', static fn (Context $ctx) => $ctx->json(['ok' => true]));

    assertEq($app->handle('POST', '/save', ['host' => 'site.test', 'origin' => 'https://evil.test'])->status, 403);
    assertEq($app->handle('POST', '/save')->status, 200);
    assertEq($app->handle('POST', '/save')->status, 200);
    assertEq($app->handle('POST', '/save')->status, 429);
    assertEq($app->handle('POST', '/save', [], str_repeat('a', 100))->status, 413);

    $csv = Security::toCsv([['formula' => '=1+1', 'ok' => 'yes']]);
    assertEq(str_contains($csv, "'=1+1"), true);

    $ndjson = Security::toNdjson([['a' => 1], ['b' => 2]]);
    assertEq($ndjson, "{\"a\":1}\n{\"b\":2}\n");
});

test('Cache battery: set, get, getOrSet, TTL expiry, has, delete, clear', static function (): void {
    $app = new App();
    $cache = $app->cache();
    $cache->set('k1', 'v1', 60.0);
    assertEq($cache->has('k1'), true);
    assertEq($cache->get('k1'), 'v1');
    assertEq($cache->size(), 1);

    $calls = 0;
    $computed = $cache->getOrSet('k2', static function () use (&$calls): int {
        $calls++;
        return 42;
    }, 60.0);
    assertEq($computed, 42);
    assertEq($cache->getOrSet('k2', static function () use (&$calls): int {
        $calls++;
        return 99;
    }), 42);
    assertEq($calls, 1);

    $cache->set('short', 'bye', 0.01);
    usleep(20000);
    assertEq($cache->get('short', 'expired'), 'expired');
    assertEq($cache->has('short'), false);

    $cache->delete('k1');
    assertEq($cache->get('k1'), null);
    $cache->clear();
    assertEq($cache->size(), 0);
});

test('Jobs battery: priority order, retries, completion, and DLQ', static function (): void {
    $app = new App();
    $q = $app->queue();
    $order = [];
    $attempts = 0;

    $q->register('log', static function (string $label) use (&$order): string {
        $order[] = $label;
        return $label;
    });
    $q->register('flaky', static function () use (&$attempts): string {
        $attempts++;
        if ($attempts < 2) {
            throw new RuntimeException('transient');
        }
        return 'recovered';
    });
    $q->register('always_fail', static function (): never {
        throw new RuntimeException('boom');
    });

    $q->enqueue('log', 'low', priority: 1);
    $q->enqueue('log', 'high', priority: 10);
    $q->enqueue('flaky', null, priority: 5, maxRetries: 2);
    $q->enqueue('always_fail', null, priority: 0, maxRetries: 1);
    $q->enqueue('missing_handler', null, priority: 0);

    $summary = $q->processAll();
    assertEq($order, ['high', 'low']);
    assertEq($attempts, 2);
    assertEq($summary['processed'], 3);
    assertEq($summary['failed'], 2);
    assertEq($summary['dlq'], 2);
    assertEq(count($q->completed), 3);
});

test('I18n battery: catalogs, interpolation, Accept-Language, and fallback', static function (): void {
    $app = new App();
    $i18n = $app->i18n();
    $i18n->add('en', ['hi' => 'Hello, {name}!', 'only_en' => 'English only']);
    $i18n->add('id', ['hi' => 'Halo, {name}!']);

    assertEq($i18n->resolveLocale('id', 'en-US'), 'id');
    assertEq($i18n->resolveLocale(null, 'id-ID,id;q=0.9,en;q=0.8'), 'id');
    assertEq($i18n->resolveLocale(null, 'fr-FR'), 'en');
    assertEq($i18n->t('hi', 'id', ['name' => 'Sari']), 'Halo, Sari!');
    assertEq($i18n->t('only_en', 'id'), 'English only');
    assertEq($i18n->t('unknown.key', 'id'), 'unknown.key');
});

test('Events battery: exact, *, **, bare *, once, off, and unsubscribe', static function (): void {
    $app = new App();
    $events = $app->events();
    $seen = [];

    $unsub = $events->on('user.*', static function (mixed $p, string $name) use (&$seen): void {
        $seen[] = "single:{$name}";
    });
    $events->on('user.**', static function (mixed $p, string $name) use (&$seen): void {
        $seen[] = "deep:{$name}";
    });
    $events->once('*', static function (mixed $p, string $name) use (&$seen): void {
        $seen[] = "once:{$name}";
    });

    assertEq($events->emit('user.created', ['id' => 1]), 3);
    assertEq($events->emit('user.profile.updated'), 1);
    assertEq($seen, [
        'single:user.created',
        'deep:user.created',
        'once:user.created',
        'deep:user.profile.updated',
    ]);

    $unsub();
    assertEq($events->off('user.**'), 1);
    assertEq($events->count(), 0);
});

test('Rbac battery and Auth::middleware() integration', static function (): void {
    $app = new App(secret: 'rbac-secret');
    $app->rbac([
        'admin' => ['*'],
        'editor' => ['post:*', 'comment:read'],
        'viewer' => ['post:read'],
    ]);

    assertEq($app->rbac()->can('admin', 'anything:delete'), true);
    assertEq($app->rbac()->can('editor', 'post:write'), true);
    assertEq($app->rbac()->can('editor', 'comment:write'), false);
    assertEq($app->rbac()->can(['viewer', 'editor'], 'post:delete'), true);

    $app->use($app->auth()->middleware());
    $app->use($app->rbac()->require('post:write'));
    $app->post('/posts', static fn (Context $ctx) => $ctx->json(['ok' => true, 'sub' => $ctx->user['sub']]));

    assertEq($app->handle('POST', '/posts')->status, 401);

    $viewerToken = $app->auth()->signToken(['sub' => 'v1', 'role' => 'viewer'], 60);
    assertEq($app->handle('POST', '/posts', ['authorization' => "Bearer {$viewerToken}"])->status, 403);

    $editorToken = $app->auth()->signToken(['sub' => 'e1', 'role' => 'editor'], 60);
    $ok = $app->handle('POST', '/posts', ['authorization' => "Bearer {$editorToken}"]);
    assertEq($ok->status, 200);
    assertEq(json_decode($ok->resBody, true), ['ok' => true, 'sub' => 'e1']);
});

test('Totp battery: base32, RFC 6238 vector, drift verify, and otpauth URI', static function (): void {
    assertEq(Totp::base32Encode(''), '');
    assertEq(Totp::base32Decode(''), '');
    assertEq(Totp::base32Decode(Totp::base32Encode('DjongPHP!')), 'DjongPHP!');

    // RFC 6238 SHA-1 test vector for T=59 with ASCII secret "12345678901234567890"
    $rfcSecret = Totp::base32Encode('12345678901234567890');
    assertEq(Totp::code($rfcSecret, 59, 30, 8, 'sha1'), '94287082');

    $secret = Totp::generateSecret();
    $t = 1700000000;
    $code = Totp::code($secret, $t);
    assertEq(strlen($code), 6);
    assertEq(Totp::verify($secret, $code, window: 1, time: $t + 30), true);
    assertEq(Totp::verify($secret, '000000', window: 0, time: $t), $code === '000000');

    $uri = Totp::uri($secret, 'alice@example.com', 'DjongPHP');
    assertEq(str_starts_with($uri, 'otpauth://totp/DjongPHP%3Aalice%40example.com?secret='), true);
});

test('Env battery: parse, load without override, and load with override', static function (): void {
    $parsed = Env::parse("# comment\nexport APP_MODE=\"prod\\nline\"\nPLAIN=hello # inline comment\nSINGLE='keep # literal'\n");
    assertEq($parsed['APP_MODE'], "prod\nline");
    assertEq($parsed['PLAIN'], 'hello');
    assertEq($parsed['SINGLE'], 'keep # literal');

    $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'djong_env_' . bin2hex(random_bytes(4)) . '.env';
    file_put_contents($tmp, "DJONG_TEST_KEY=from_file\n");
    try {
        putenv('DJONG_TEST_KEY=preset');
        $_ENV['DJONG_TEST_KEY'] = 'preset';
        Env::load($tmp, override: false);
        assertEq(Env::get('DJONG_TEST_KEY'), 'preset');

        Env::load($tmp, override: true);
        assertEq(Env::get('DJONG_TEST_KEY'), 'from_file');
    } finally {
        unlink($tmp);
        putenv('DJONG_TEST_KEY');
        unset($_ENV['DJONG_TEST_KEY'], $_SERVER['DJONG_TEST_KEY']);
    }
});

test('Cors and Logger middlewares plus App::useDefaults()', static function (): void {
    $lines = [];
    $app = new App(autoSecurity: false);
    $app->useDefaults([
        'security' => ['allowedOrigins' => ['https://app.test']],
        'rateLimit' => ['windowSeconds' => 60, 'maxRequests' => 10],
        'cors' => ['origins' => ['https://app.test'], 'credentials' => true],
        'logger' => [
            'json' => true,
            'sink' => static function (string $line) use (&$lines): void {
                $lines[] = $line;
            },
        ],
    ]);
    $app->get('/hello', static fn (Context $ctx) => $ctx->json(['ok' => true]));

    assertEq($app->pluginList(), [
        'djong:security' => true,
        'djong:rate-limit' => true,
        'djong:cors' => true,
        'djong:logger' => true,
    ]);

    $preflight = $app->handle('OPTIONS', '/hello', [
        'origin' => 'https://app.test',
        'access-control-request-method' => 'GET',
    ]);
    assertEq($preflight->status, 204);
    assertEq($preflight->resHeaders['access-control-allow-origin'] ?? '', 'https://app.test');
    assertEq($preflight->resHeaders['access-control-allow-credentials'] ?? '', 'true');

    $blocked = $app->handle('OPTIONS', '/hello', [
        'origin' => 'https://evil.test',
        'access-control-request-method' => 'GET',
    ]);
    assertEq($blocked->status, 403);

    $ok = $app->handle('GET', '/hello', ['origin' => 'https://app.test']);
    assertEq($ok->status, 200);
    assertEq(count($lines) >= 1, true);
    $logged = json_decode($lines[count($lines) - 1], true);
    assertEq($logged['path'] ?? null, '/hello');
    assertEq($logged['status'] ?? null, 200);
});

test('FileRouter via App::loadRoutes() with static, dynamic, and catch-all precedence', static function (): void {
    $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'djong_routes_' . bin2hex(random_bytes(4));
    mkdir($dir . '/users', 0777, true);
    mkdir($dir . '/docs', 0777, true);
    file_put_contents($dir . '/index.php', "<?php return ['GET' => static fn (\$c) => \$c->json(['page' => 'home'])];");
    file_put_contents($dir . '/users/me.php', "<?php return ['GET' => static fn (\$c) => \$c->json(['user' => 'me'])];");
    file_put_contents($dir . '/users/[id].php', "<?php return ['GET' => static fn (\$c) => \$c->json(['user' => \$c->params['id']])];");
    file_put_contents($dir . '/docs/[...slug].php', "<?php return static fn (\$c) => \$c->json(['slug' => \$c->params['slug']]);");

    try {
        $app = new App();
        $app->loadRoutes($dir);

        assertEq(json_decode($app->handle('GET', '/')->resBody, true), ['page' => 'home']);
        assertEq(json_decode($app->handle('GET', '/users/me')->resBody, true), ['user' => 'me']);
        assertEq(json_decode($app->handle('GET', '/users/42')->resBody, true), ['user' => '42']);
        assertEq(json_decode($app->handle('GET', '/docs/a/b/c')->resBody, true), ['slug' => 'a/b/c']);
    } finally {
        removeTree($dir);
    }
});

test('StaticFiles via App::static() with MIME, HEAD, index.html, and traversal guard', static function (): void {
    $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'djong_static_' . bin2hex(random_bytes(4));
    mkdir($dir . '/sub', 0777, true);
    file_put_contents($dir . '/hello.txt', 'hello static');
    file_put_contents($dir . '/sub/index.html', '<h1>Sub</h1>');
    file_put_contents($dir . '/.env', 'SECRET=1');

    try {
        $app = new App();
        $app->static($dir, '/assets');

        $txt = $app->handle('GET', '/assets/hello.txt');
        assertEq($txt->status, 200);
        assertEq($txt->resBody, 'hello static');
        assertEq($txt->resHeaders['content-type'] ?? '', 'text/plain; charset=utf-8');

        $head = $app->handle('HEAD', '/assets/hello.txt');
        assertEq($head->status, 200);
        assertEq($head->resBody, '');

        $idx = $app->handle('GET', '/assets/sub');
        assertEq($idx->status, 200);
        assertEq($idx->resBody, '<h1>Sub</h1>');

        assertEq($app->handle('GET', '/assets/../composer.json')->status, 403);
        assertEq($app->handle('GET', '/assets/%2e%2e/composer.json')->status, 403);
        assertEq($app->handle('GET', '/assets/.env')->status, 403);
    } finally {
        removeTree($dir);
    }
});

test('Security SSRF guard validates external URLs and blocks private/internal targets', static function (): void {
    // Safe external URLs
    assertEq(Security::isSafeExternalUrl('https://example.com/webhook'), true);
    assertEq(Security::isSafeExternalUrl('http://hooks.example.org:8080/cb'), true);
    assertEq(Security::isSafeExternalUrl('https://8.8.8.8/resolve'), true);
    assertEq(Security::isSafeExternalUrl('https://[2606:4700:4700::1111]/'), true);

    // Unsafe schemes and malformed URLs
    assertEq(Security::isSafeExternalUrl(''), false);
    assertEq(Security::isSafeExternalUrl('file:///etc/passwd'), false);
    assertEq(Security::isSafeExternalUrl('ftp://example.com/file'), false);
    assertEq(Security::isSafeExternalUrl('gopher://127.0.0.1:6379/_INFO'), false);
    assertEq(Security::isSafeExternalUrl('javascript:alert(1)'), false);

    // Localhost, .local, 0.0.0.0, loopback
    assertEq(Security::isSafeExternalUrl('http://localhost/admin'), false);
    assertEq(Security::isSafeExternalUrl('http://localhost./admin'), false);
    assertEq(Security::isSafeExternalUrl('http://api.localhost/'), false);
    assertEq(Security::isSafeExternalUrl('http://printer.local/'), false);
    assertEq(Security::isSafeExternalUrl('http://0.0.0.0/'), false);
    assertEq(Security::isSafeExternalUrl('http://127.0.0.1/'), false);
    assertEq(Security::isSafeExternalUrl('http://127.1.2.3:8000/'), false);

    // RFC1918 private IPs & link-local cloud metadata
    assertEq(Security::isSafeExternalUrl('http://10.0.0.1/'), false);
    assertEq(Security::isSafeExternalUrl('http://172.16.0.1/'), false);
    assertEq(Security::isSafeExternalUrl('http://172.31.255.254/'), false);
    assertEq(Security::isSafeExternalUrl('http://192.168.1.1/'), false);
    assertEq(Security::isSafeExternalUrl('http://169.254.169.254/latest/meta-data/'), false);

    // IPv6 loopback, ULA, link-local, and IPv4-mapped IPv6
    assertEq(Security::isSafeExternalUrl('http://[::1]/'), false);
    assertEq(Security::isSafeExternalUrl('http://[::]/'), false);
    assertEq(Security::isSafeExternalUrl('http://[fc00::1]/'), false);
    assertEq(Security::isSafeExternalUrl('http://[fd12:3456:789a::1]/'), false);
    assertEq(Security::isSafeExternalUrl('http://[fe80::1]/'), false);
    assertEq(Security::isSafeExternalUrl('http://[::ffff:127.0.0.1]/'), false);
    assertEq(Security::isSafeExternalUrl('http://[::ffff:169.254.169.254]/'), false);

    // Numeric / hex IP bypasses
    assertEq(Security::isSafeExternalUrl('http://2130706433/'), false);
    assertEq(Security::isSafeExternalUrl('http://0x7f000001/'), false);
});

test('Security::secureHeaders supports CSP nonce, custom CSP, HSTS, and backward compatibility', static function (): void {
    $plain = new App(autoSecurity: false);
    $plain->use(Security::secureHeaders());
    $plain->get('/plain', static fn (Context $ctx) => $ctx->json(['nonce' => $ctx->cspNonce]));
    $rPlain = $plain->handle('GET', '/plain');
    assertEq($rPlain->resHeaders['x-content-type-options'] ?? '', 'nosniff');
    assertEq(isset($rPlain->resHeaders['content-security-policy']), false);
    assertEq(isset($rPlain->resHeaders['strict-transport-security']), false);
    assertEq(json_decode($rPlain->resBody, true)['nonce'], null);

    $strict = new App(autoSecurity: false);
    $strict->use(Security::secureHeaders(['csp' => true, 'hsts' => true]));
    $strict->get('/strict', static fn (Context $ctx) => $ctx->json(['nonce' => $ctx->cspNonce]));
    $r1 = $strict->handle('GET', '/strict');
    $r2 = $strict->handle('GET', '/strict');
    $n1 = json_decode($r1->resBody, true)['nonce'];
    $n2 = json_decode($r2->resBody, true)['nonce'];
    assertEq(is_string($n1) && strlen($n1) >= 20, true);
    assertEq($n1 !== $n2, true);
    assertEq(str_contains($r1->resHeaders['content-security-policy'] ?? '', "'nonce-{$n1}'"), true);
    assertEq($r1->resHeaders['strict-transport-security'] ?? '', 'max-age=31536000; includeSubDomains');

    $custom = new App(autoSecurity: false);
    $custom->use(Security::secureHeaders(['csp' => "default-src 'none'"]));
    $custom->get('/custom', static fn (Context $ctx) => $ctx->text('ok'));
    $rCustom = $custom->handle('GET', '/custom');
    assertEq($rCustom->resHeaders['content-security-policy'] ?? '', "default-src 'none'");
});

test('Auth token revocation (jti) and brute-force lockout', static function (): void {
    $auth = new Auth('enterprise-secret');
    $t1 = $auth->signToken(['sub' => 'u1'], 60);
    $t2 = $auth->signToken(['sub' => 'u1'], 60);
    $p1 = $auth->verifyToken($t1);
    $p2 = $auth->verifyToken($t2);

    assertEq(is_string($p1['jti'] ?? null) && $p1['jti'] !== '', true);
    assertEq($p1['jti'] !== $p2['jti'], true);
    assertEq($auth->isRevoked($p1['jti']), false);

    // Revoke by full token
    $auth->revokeToken($t1);
    assertEq($auth->isRevoked($p1['jti']), true);
    assertEq($auth->verifyToken($t1), null);
    assertEq($auth->verifyToken($t2)['sub'] ?? null, 'u1');

    // Revoke by raw jti
    $auth->revokeToken($p2['jti']);
    assertEq($auth->isRevoked($p2['jti']), true);
    assertEq($auth->verifyToken($t2), null);

    // Brute-force lockout (default 5 attempts, 900s lockout)
    $baseTime = 1700000000;
    for ($i = 1; $i <= 4; $i++) {
        assertEq($auth->recordFailedLogin('alice@example.com', $baseTime), $i);
        assertEq($auth->isLockedOut('alice@example.com', $baseTime), false);
    }
    assertEq($auth->recordFailedLogin('alice@example.com', $baseTime), 5);
    assertEq($auth->isLockedOut('alice@example.com', $baseTime), true);
    assertEq($auth->isLockedOut('alice@example.com', $baseTime + 899), true);
    assertEq($auth->isLockedOut('alice@example.com', $baseTime + 900), false);

    // Reset clears lockout immediately
    for ($i = 1; $i <= 5; $i++) {
        $auth->recordFailedLogin('bob@example.com', $baseTime);
    }
    assertEq($auth->isLockedOut('bob@example.com', $baseTime), true);
    $auth->resetLoginAttempts('bob@example.com');
    assertEq($auth->isLockedOut('bob@example.com', $baseTime), false);
});

test('Security::redactSecrets recursively masks secrets and wires into Logger', static function (): void {
    $input = [
        'user' => 'alice',
        'password' => 's3cr3t',
        'nested' => [
            'api_key' => 'k_123',
            'apiKey' => 'k_456',
            'x-api-key' => 'k_789',
            'authorization' => 'Bearer abc',
            'cookie' => 'sid=1',
            'set-cookie' => 'sid=2',
            'access_token' => 'tok_1',
            'client_secret' => 'sec_1',
            'safe' => 'visible',
        ],
    ];
    $redacted = Security::redactSecrets($input);
    assertEq($redacted['user'], 'alice');
    assertEq($redacted['password'], '[REDACTED]');
    assertEq($redacted['nested']['api_key'], '[REDACTED]');
    assertEq($redacted['nested']['apiKey'], '[REDACTED]');
    assertEq($redacted['nested']['x-api-key'], '[REDACTED]');
    assertEq($redacted['nested']['authorization'], '[REDACTED]');
    assertEq($redacted['nested']['cookie'], '[REDACTED]');
    assertEq($redacted['nested']['set-cookie'], '[REDACTED]');
    assertEq($redacted['nested']['access_token'], '[REDACTED]');
    assertEq($redacted['nested']['client_secret'], '[REDACTED]');
    assertEq($redacted['nested']['safe'], 'visible');

    $lines = [];
    $app = new App(autoSecurity: false);
    $app->use(Logger::middleware(
        sink: static function (string $line) use (&$lines): void { $lines[] = $line; },
        json: true,
        includeHeaders: true,
    ));
    $app->get('/secret', static fn (Context $ctx) => $ctx->json(['ok' => true]));
    $app->handle('GET', '/secret?token=leaked&page=2', [
        'authorization' => 'Bearer top-secret',
        'x-api-key' => 'key-999',
        'user-agent' => 'DjongTest',
    ]);

    $entry = json_decode($lines[0], true);
    assertEq($entry['query']['token'] ?? null, '[REDACTED]');
    assertEq($entry['query']['page'] ?? null, '2');
    assertEq($entry['headers']['authorization'] ?? null, '[REDACTED]');
    assertEq($entry['headers']['x-api-key'] ?? null, '[REDACTED]');
    assertEq($entry['headers']['user-agent'] ?? null, 'DjongTest');
});

test('Webhooks HMAC-SHA256 sign, verify with replay window, and SSRF target validation', static function (): void {
    $wh = new Webhooks('whsec_test_key');
    $payload = '{"event":"order.paid","id":42}';
    $ts = 1700000000;

    $signed = $wh->sign($payload, $ts);
    assertEq($signed['timestamp'], $ts);
    assertEq(str_starts_with($signed['signature'], 'sha256='), true);
    assertEq($signed['headers']['X-Djong-Signature'], $signed['signature']);
    assertEq($signed['headers']['X-Djong-Timestamp'], (string) $ts);

    assertEq($wh->verify($payload, $signed['signature'], $ts, 300, $ts + 120), true);
    assertEq($wh->verify($payload, $signed['signature'], $ts, 300, $ts + 301), false);
    assertEq($wh->verify($payload . '!', $signed['signature'], $ts, 300, $ts), false);
    assertEq($wh->verify($payload, 'sha256=' . str_repeat('0', 64), $ts, 300, $ts), false);

    $other = new Webhooks('whsec_different');
    assertEq($other->verify($payload, $signed['signature'], $ts, 300, $ts), false);

    // Target validation
    Webhooks::validateTarget('https://hooks.example.com/events');

    $blocked = false;
    try {
        Webhooks::validateTarget('http://169.254.169.254/latest/meta-data/');
    } catch (InvalidArgumentException) {
        $blocked = true;
    }
    assertEq($blocked, true);

    // Explicit private opt-in allowed for local dev, still rejects non-http schemes
    Webhooks::validateTarget('http://127.0.0.1:8080/hook', allowPrivate: true);
    $badScheme = false;
    try {
        Webhooks::validateTarget('file:///etc/passwd', allowPrivate: true);
    } catch (InvalidArgumentException) {
        $badScheme = true;
    }
    assertEq($badScheme, true);
});

test('Reactive signals micro-client served at /__djong/client.js', static function (): void {
    $app = new App();
    $res = $app->handle('GET', '/__djong/client.js');
    assertEq($res->status, 200);
    assertEq($res->resHeaders['content-type'] ?? '', 'application/javascript; charset=utf-8');
    assertEq(str_contains($res->resHeaders['cache-control'] ?? '', 'max-age='), true);
    assertEq(str_contains($res->resBody, 'function signal('), true);
    assertEq(str_contains($res->resBody, 'function computed('), true);
    assertEq(str_contains($res->resBody, 'function effect('), true);
    assertEq(str_contains($res->resBody, 'async function call('), true);
});

test('AiClient SSRF guard, allowPrivateUrls, injectable transport, and error handling', static function (): void {
    $captured = null;
    $transport = static function (string $url, array $headers, string $body, int $timeout) use (&$captured): array {
        $captured = compact('url', 'headers', 'body', 'timeout');
        return [
            'status' => 200,
            'body' => json_encode([
                'model' => 'gpt-4o-mini',
                'choices' => [['message' => ['role' => 'assistant', 'content' => 'Hello from mock AI']]],
                'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 4, 'total_tokens' => 14],
            ]),
        ];
    };

    $ai = new AiClient(apiKey: 'sk-test-123', baseUrl: 'https://api.openai.com/v1', transport: $transport);
    $res = $ai->chat([['role' => 'user', 'content' => 'Hi']], ['temperature' => 0.2, 'maxTokens' => 64]);
    assertEq($res['content'], 'Hello from mock AI');
    assertEq($res['model'], 'gpt-4o-mini');
    assertEq($res['usage']['total_tokens'] ?? 0, 14);
    assertEq($captured['url'], 'https://api.openai.com/v1/chat/completions');
    assertEq($captured['headers']['Authorization'], 'Bearer sk-test-123');
    $sentPayload = json_decode($captured['body'], true);
    assertEq($sentPayload['temperature'], 0.2);
    assertEq($sentPayload['max_tokens'], 64);

    // SSRF guard blocks private URL by default
    $ssrfBlocked = false;
    try {
        $ai->chat([['role' => 'user', 'content' => 'ping']], ['baseUrl' => 'http://127.0.0.1:11434/v1']);
    } catch (InvalidArgumentException) {
        $ssrfBlocked = true;
    }
    assertEq($ssrfBlocked, true);

    // Explicit allowPrivateUrls permits localhost (e.g. Ollama)
    $localRes = $ai->chat(
        [['role' => 'user', 'content' => 'ping']],
        ['baseUrl' => 'http://127.0.0.1:11434/v1', 'allowPrivateUrls' => true]
    );
    assertEq($localRes['content'], 'Hello from mock AI');

    // Non-2xx response throws RuntimeException
    $errThrown = false;
    try {
        $ai->chat([['role' => 'user', 'content' => 'fail']], [
            'transport' => static fn (): array => [
                'status' => 429,
                'body' => json_encode(['error' => ['message' => 'Rate limit exceeded']]),
            ],
        ]);
    } catch (RuntimeException $e) {
        $errThrown = str_contains($e->getMessage(), 'Rate limit exceeded');
    }
    assertEq($errThrown, true);
});

test('LiveHub SSE subscribe, publish, formatEvent, and GET /__djong/live', static function (): void {
    $app = new App();
    $hub = $app->live();

    $formatted = $hub->formatEvent('tick', ['n' => 1], '7', 3000);
    assertEq($formatted, "id: 7\nretry: 3000\nevent: tick\ndata: {\"n\":1}\n\n");

    $received = [];
    $unsub = $hub->subscribe('chat', static function (string $event, mixed $data) use (&$received): void {
        $received[] = [$event, $data];
    });

    assertEq($hub->publish('chat', 'msg', ['text' => 'hello']), 1);
    assertEq($hub->publish('chat', 'msg', ['text' => 'world']), 1);
    assertEq(count($received), 2);

    $unsub();
    assertEq($hub->publish('chat', 'msg', ['text' => 'after']), 0);
    assertEq($hub->subscriberCount('chat'), 0);

    $sse = $app->handle('GET', '/__djong/live?channel=chat');
    assertEq($sse->status, 200);
    assertEq($sse->resHeaders['content-type'] ?? '', 'text/event-stream; charset=utf-8');
    assertEq(str_contains($sse->resBody, ": connected\n\n"), true);
    assertEq(str_contains($sse->resBody, "event: msg\ndata: {\"text\":\"hello\"}\n\n"), true);

    // Replay filter via Last-Event-ID
    $sseSince = $app->handle('GET', '/__djong/live?channel=chat', ['last-event-id' => '2']);
    assertEq(str_contains($sseSince->resBody, '"hello"'), false);
    assertEq(str_contains($sseSince->resBody, '"after"'), true);
});

test('WebSocket RFC 6455 accept key and masked/unmasked frame encode/decode', static function (): void {
    // Official RFC 6455 section 1.3 test vector
    assertEq(WebSocket::computeAcceptKey('dGhlIHNhbXBsZSBub25jZQ=='), 's3pPLMBiTxaQ9kYGzzhZRbK+xOo=');

    $hs = WebSocket::handshakeResponse('dGhlIHNhbXBsZSBub25jZQ==');
    assertEq(str_contains($hs, "HTTP/1.1 101 Switching Protocols\r\n"), true);
    assertEq(str_contains($hs, "Sec-WebSocket-Accept: s3pPLMBiTxaQ9kYGzzhZRbK+xOo=\r\n"), true);

    // Short unmasked text frame
    $unmasked = WebSocket::encodeFrame('Hello DjongPHP', WebSocket::OPCODE_TEXT, fin: true, masked: false);
    $dec1 = WebSocket::decodeFrame($unmasked);
    assertEq($dec1['fin'], true);
    assertEq($dec1['opcode'], WebSocket::OPCODE_TEXT);
    assertEq($dec1['masked'], false);
    assertEq($dec1['payload'], 'Hello DjongPHP');

    // Masked client text frame
    $masked = WebSocket::encodeFrame('Secret client payload', WebSocket::OPCODE_TEXT, fin: true, masked: true, maskKey: "\x37\xfa\x21\x3d");
    $dec2 = WebSocket::decodeFrame($masked);
    assertEq($dec2['masked'], true);
    assertEq($dec2['payload'], 'Secret client payload');

    // 16-bit extended payload (> 125 bytes) with binary opcode
    $big = str_repeat('A', 300);
    $bigFrame = WebSocket::encodeFrame($big, WebSocket::OPCODE_BINARY, fin: true, masked: true);
    $dec3 = WebSocket::decodeFrame($bigFrame);
    assertEq($dec3['opcode'], WebSocket::OPCODE_BINARY);
    assertEq($dec3['length'], 300);
    assertEq($dec3['payload'], $big);
});

test('Telemetry middleware, Prometheus rendering, and App::enableTelemetry()', static function (): void {
    $app = new App();
    $app->enableTelemetry();
    $app->get('/ok', static fn (Context $ctx) => $ctx->json(['ok' => true]));
    $app->get('/boom', static function (Context $ctx): void {
        $ctx->json(['ok' => false], 500);
    });

    assertEq($app->handle('GET', '/ok')->status, 200);
    assertEq($app->handle('GET', '/ok')->status, 200);
    assertEq($app->handle('GET', '/boom')->status, 500);
    $app->telemetry()->increment('djong_custom_jobs_total', 3.0, ['queue' => 'emails']);

    $metrics = $app->handle('GET', '/__djong/metrics');
    assertEq($metrics->status, 200);
    assertEq(str_contains($metrics->resHeaders['content-type'] ?? '', 'text/plain'), true);
    assertEq(str_contains($metrics->resBody, 'djong_http_requests_total{method="GET",path="/ok",status="200"} 2'), true);
    assertEq(str_contains($metrics->resBody, 'djong_http_errors_total 1'), true);
    assertEq(str_contains($metrics->resBody, 'djong_http_request_duration_seconds_count 3'), true);
    assertEq(str_contains($metrics->resBody, 'djong_custom_jobs_total{queue="emails"} 3'), true);
});

test('CircuitBreaker CLOSED / OPEN / HALF_OPEN state machine transitions', static function (): void {
    $now = 1000.0;
    $cb = new CircuitBreaker(
        failureThreshold: 2,
        resetTimeoutSeconds: 10.0,
        successThreshold: 1,
        clock: static function () use (&$now): float {
            return $now;
        },
    );

    assertEq($cb->state(), CircuitBreaker::STATE_CLOSED);
    assertEq($cb->execute(static fn (): string => 'ok'), 'ok');

    // Two consecutive failures trip the circuit to OPEN
    for ($i = 0; $i < 2; $i++) {
        try {
            $cb->execute(static function (): never {
                throw new RuntimeException('downstream error');
            });
        } catch (RuntimeException) {
        }
    }
    assertEq($cb->state(), CircuitBreaker::STATE_OPEN);

    // Requests fail fast while OPEN
    $fastFailed = false;
    try {
        $cb->execute(static fn (): string => 'should not run');
    } catch (RuntimeException $e) {
        $fastFailed = str_contains($e->getMessage(), 'OPEN');
    }
    assertEq($fastFailed, true);

    // Advance clock past resetTimeoutSeconds -> HALF_OPEN
    $now += 10.5;
    assertEq($cb->state(), CircuitBreaker::STATE_HALF_OPEN);

    // Success in HALF_OPEN closes the circuit
    assertEq($cb->execute(static fn (): string => 'recovered'), 'recovered');
    assertEq($cb->state(), CircuitBreaker::STATE_CLOSED);
    assertEq($cb->failureCount(), 0);
});

test('Visual Studio UI at GET /__djong/studio and 404 guard in production', static function (): void {
    $app = new App(name: 'Studio Demo');
    $app->get('/items', static fn (Context $ctx) => $ctx->json([]));
    $app->action('math.sum', Schema::object(['a' => Schema::number()])->describe('Sum numbers'), static fn (array $in) => $in);
    $app->plugin(['name' => 'demo:plugin', 'version' => '1.2.3', 'setup' => static fn () => null]);

    $prevEnv = getenv('DJONG_ENV');
    try {
        putenv('DJONG_ENV=development');
        $_ENV['DJONG_ENV'] = 'development';
        $res = $app->handle('GET', '/__djong/studio');
        assertEq($res->status, 200);
        assertEq(str_contains($res->resHeaders['content-type'] ?? '', 'text/html'), true);
        assertEq(str_contains($res->resBody, 'Studio Demo'), true);
        assertEq(str_contains($res->resBody, '/items'), true);
        assertEq(str_contains($res->resBody, 'math.sum'), true);
        assertEq(str_contains($res->resBody, 'demo:plugin'), true);

        putenv('DJONG_ENV=production');
        $_ENV['DJONG_ENV'] = 'production';
        $prod = $app->handle('GET', '/__djong/studio');
        assertEq($prod->status, 404);
    } finally {
        if ($prevEnv === false) {
            putenv('DJONG_ENV');
            unset($_ENV['DJONG_ENV']);
        } else {
            putenv("DJONG_ENV={$prevEnv}");
            $_ENV['DJONG_ENV'] = $prevEnv;
        }
    }
});

test('Live Playground HTML generated by build-pages.php with sidebar/topbar links', static function (): void {
    $root = dirname(__DIR__);
    $pgPath = $root . '/dist-site/playground.html';
    if (!is_file($pgPath)) {
        ob_start();
        require $root . '/scripts/build-pages.php';
        ob_end_clean();
    }
    assertEq(is_file($pgPath), true);
    $pg = (string) file_get_contents($pgPath);
    assertEq(str_contains($pg, 'DjongPHP Live Playground'), true);
    assertEq(str_contains($pg, 'function signal('), true);
    assertEq(str_contains($pg, 'function computed('), true);
    assertEq(str_contains($pg, 'function effect('), true);
    assertEq(str_contains($pg, 'async function call('), true);

    $enIndex = (string) file_get_contents($root . '/dist-site/index.html');
    $idIndex = (string) file_get_contents($root . '/dist-site/id/index.html');
    assertEq(str_contains($enIndex, './playground.html'), true);
    assertEq(str_contains($idIndex, '../playground.html'), true);
});

test('Security hardening: generic 500, CRLF guard, SSRF shorthand/octal IPs, SSR state escaping, SQLi ident', static function (): void {
    // 1. Generic 500 error without leaking internal exception message
    $app = new App();
    $app->get('/crash', static function (): never {
        throw new RuntimeException('sensitive internal stack detail');
    });
    $errRes = $app->handle('GET', '/crash');
    assertEq($errRes->status, 500);
    assertEq(json_decode($errRes->resBody, true), ['ok' => false, 'error' => 'Internal server error']);
    assertEq(str_contains($errRes->resBody, 'sensitive internal'), false);

    // 2. CRLF header injection stripped in App::handle() and rejected in Context::setCookie()
    $app->get('/crlf', static function (Context $ctx): void {
        $ctx->resHeaders['x-injected'] = "val\r\nSet-Cookie: evil=1";
        $ctx->resHeaders['x-clean'] = 'ok';
        $ctx->text('done');
    });
    $crlfRes = $app->handle('GET', '/crlf');
    assertEq(isset($crlfRes->resHeaders['x-injected']), false);
    assertEq($crlfRes->resHeaders['x-clean'] ?? '', 'ok');

    $cookieRejected = false;
    try {
        $ctx = new Context($app, 'GET', '/');
        $ctx->setCookie("sid=abc\r\nX-Evil: 1");
    } catch (InvalidArgumentException) {
        $cookieRejected = true;
    }
    assertEq($cookieRejected, true);

    // 3. SSRF blocks shorthand and octal IPv4 notations
    assertEq(Security::isSafeExternalUrl('http://127.1/admin'), false);
    assertEq(Security::isSafeExternalUrl('http://0177.0.0.1/admin'), false);
    assertEq(Security::isSafeExternalUrl('http://0x7f.0.0.1/admin'), false);

    // 4. SSR page() escapes < and > in embedded JSON state
    $app->get('/xss', static function (Context $ctx): void {
        $ctx->page('Demo', '', ['payload' => '</script><script>alert(1)</script>']);
    });
    $xssRes = $app->handle('GET', '/xss');
    assertEq(str_contains($xssRes->resBody, '</script><script>'), false);

    // 5. SQLite identifier check rejects trailing newline
    if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
        $sql = new SQLite(':memory:');
        $identBlocked = false;
        try {
            $sql->insert("items\n", ['name' => 'x']);
        } catch (InvalidArgumentException) {
            $identBlocked = true;
        }
        assertEq($identBlocked, true);
    }
});

echo "\n[DjongPHP] Passed: {$passed}, Failed: {$failed}\n";
exit($failed > 0 ? 1 : 0);
