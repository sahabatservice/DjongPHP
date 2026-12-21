<?php
/**
 * DjongPHP Enterprise Security Example (zero external dependencies).
 *
 * Demonstrates:
 *  - Security::secureHeaders(['csp' => true, 'hsts' => true]) with per-request CSP nonce
 *  - Security::isSafeExternalUrl() SSRF guard for outbound URL validation
 *  - Auth brute-force login lockout (recordFailedLogin / isLockedOut / resetLoginAttempts)
 *  - Auth token signing, verification, and revocation (signToken / verifyToken / revokeToken)
 *  - Logger middleware and structured logging with automatic Security::redactSecrets()
 *
 * Run locally:
 *   php -S 127.0.0.1:8080 examples/enterprise_security.php
 * Inspect routes:
 *   php bin/djongphp routes examples/enterprise_security.php
 */
declare(strict_types=1);

require_once __DIR__ . '/../src/Autoload.php';

use DjongPHP\Batteries\Auth;
use DjongPHP\Batteries\Env;
use DjongPHP\Batteries\Logger;
use DjongPHP\Batteries\Security;
use DjongPHP\Core\App;
use DjongPHP\Core\Context;
use DjongPHP\Core\Schema;

$secret = Env::get('APP_SECRET', 'demo-enterprise-secret-change-in-production');

// Disable default autoSecurity so we can install secureHeaders with CSP nonce and HSTS enabled.
$app = new App(
    name: 'DjongPHP Enterprise Security Demo',
    secret: $secret,
    autoSecurity: false,
);

// 1. Enterprise security headers: per-request CSP nonce + HSTS + framing/MIME protections.
$app->use(Security::secureHeaders(['csp' => true, 'hsts' => true]));

// 2. Structured JSON request logger with automatic secret redaction in query strings and headers.
$auditBuffer = [];
$auditSink = static function (string $line) use (&$auditBuffer): void {
    $auditBuffer[] = $line;
    if (count($auditBuffer) > 50) {
        array_shift($auditBuffer);
    }
};
$app->use(Logger::middleware($auditSink, json: true, includeHeaders: true));

// 3. Authentication with brute-force lockout (3 failed attempts -> 60s lockout) and token revocation.
$auth = new Auth($secret, maxAttempts: 3, lockoutSeconds: 60);
$app->use($auth->middleware());

// Demo in-memory user store with password_hash().
$users = [
    'alice' => [
        'passwordHash' => $auth->hashPassword('CorrectHorseBatteryStaple!'),
        'role' => 'admin',
    ],
];

// Landing route showcasing the active per-request CSP nonce and available endpoints.
$app->get('/', static function (Context $ctx): void {
    $nonce = Security::escapeHtml($ctx->cspNonce ?? '');
    $ctx->html(
        '<!doctype html><html lang="en"><head><meta charset="utf-8" />'
        . '<title>DjongPHP Enterprise Security Demo</title></head><body>'
        . '<h1>DjongPHP Enterprise Security Demo</h1>'
        . '<p>CSP Nonce for this response: <code>' . $nonce . '</code></p>'
        . '<ul>'
        . '<li>POST /auth/login - Login with brute-force lockout (user: alice)</li>'
        . '<li>GET /auth/me - Inspect verified Bearer token claims</li>'
        . '<li>POST /auth/logout - Revoke current Bearer token via Auth::revokeToken()</li>'
        . '<li>POST /security/check-url - Validate outbound URLs via Security::isSafeExternalUrl()</li>'
        . '<li>POST /security/redact - Preview Security::redactSecrets() and Logger::log()</li>'
        . '<li>GET /security/audit-logs - View recent redacted JSON audit log entries</li>'
        . '</ul>'
        . '<script nonce="' . $nonce . '">window.__DEMO_READY__ = true;</script>'
        . '</body></html>'
    );
});

// Login endpoint demonstrating brute-force lockout and HMAC-SHA256 signed token issuance.
$app->post('/auth/login', static function (Context $ctx) use ($auth, $users, $auditSink): void {
    $body = is_array($ctx->body) ? $ctx->body : [];
    $username = trim((string) ($body['username'] ?? ''));
    $password = (string) ($body['password'] ?? '');
    $lockKey = ($username !== '' ? $username : 'anonymous') . '@' . $ctx->clientIp;

    if ($auth->isLockedOut($lockKey)) {
        Logger::log([
            'event' => 'auth.login.blocked',
            'username' => $username,
            'ip' => $ctx->clientIp,
            'password' => $password, // Automatically redacted by Logger::log().
        ], $auditSink);
        $ctx->json(['ok' => false, 'error' => 'Account temporarily locked due to repeated failed logins.'], 429);
        return;
    }

    $record = $users[$username] ?? null;
    if ($record === null || !$auth->verifyPassword($password, $record['passwordHash'])) {
        $attempts = $auth->recordFailedLogin($lockKey);
        $locked = $auth->isLockedOut($lockKey);
        Logger::log([
            'event' => 'auth.login.failed',
            'username' => $username,
            'attempts' => $attempts,
            'locked' => $locked,
            'password' => $password, // Automatically redacted.
        ], $auditSink);
        $ctx->json([
            'ok' => false,
            'error' => $locked ? 'Too many failed attempts; account locked.' : 'Invalid credentials.',
            'attempts' => $attempts,
            'locked' => $locked,
        ], $locked ? 429 : 401);
        return;
    }

    $auth->resetLoginAttempts($lockKey);
    $token = $auth->signToken(['sub' => $username, 'role' => $record['role']], ttlSeconds: 3600);
    Logger::log([
        'event' => 'auth.login.success',
        'username' => $username,
        'token' => $token, // Automatically redacted.
    ], $auditSink);

    $ctx->json([
        'ok' => true,
        'token' => $token,
        'role' => $record['role'],
        'csp_nonce' => $ctx->cspNonce,
    ]);
});

// Protected profile route using $ctx->user populated by $auth->middleware().
$app->get('/auth/me', static function (Context $ctx): void {
    if ($ctx->user === null) {
        $ctx->json(['ok' => false, 'error' => 'Unauthorized or token revoked.'], 401);
        return;
    }
    $ctx->json(['ok' => true, 'user' => $ctx->user]);
});

// Logout endpoint demonstrating immediate token revocation via Auth::revokeToken().
$app->post('/auth/logout', static function (Context $ctx) use ($auth, $auditSink): void {
    $header = $ctx->headers['authorization'] ?? '';
    if (stripos($header, 'bearer ') !== 0) {
        $ctx->json(['ok' => false, 'error' => 'Missing Bearer token.'], 400);
        return;
    }
    $token = trim(substr($header, 7));
    $claims = $auth->verifyToken($token);
    if ($claims === null) {
        $ctx->json(['ok' => false, 'error' => 'Token is already invalid or revoked.'], 401);
        return;
    }

    $auth->revokeToken($token);
    Logger::log([
        'event' => 'auth.token.revoked',
        'sub' => $claims['sub'] ?? 'unknown',
        'jti' => $claims['jti'] ?? '',
        'authorization' => $header, // Automatically redacted.
    ], $auditSink);

    $ctx->json([
        'ok' => true,
        'revoked_jti' => $claims['jti'] ?? null,
        'is_revoked' => isset($claims['jti']) ? $auth->isRevoked((string) $claims['jti']) : false,
    ]);
});

// SSRF protection endpoint using Security::isSafeExternalUrl().
$app->post('/security/check-url', static function (Context $ctx): void {
    $body = is_array($ctx->body) ? $ctx->body : [];
    $url = (string) ($body['url'] ?? '');
    $safe = Security::isSafeExternalUrl($url);

    $ctx->json([
        'ok' => $safe,
        'url' => $url,
        'safe_external_url' => $safe,
        'reason' => $safe ? 'Allowed public http/https destination.' : 'Blocked by SSRF guard (private, loopback, metadata, or invalid scheme).',
    ], $safe ? 200 : 400);
});

// Secret redaction preview endpoint using Security::redactSecrets() and Logger::log().
$app->post('/security/redact', static function (Context $ctx) use ($auditSink): void {
    $payload = is_array($ctx->body) ? $ctx->body : [
        'user' => 'alice',
        'password' => 'super-secret',
        'nested' => ['api_key' => 'sk-demo-12345', 'region' => 'ap-southeast-1'],
    ];

    $redacted = Security::redactSecrets($payload);
    Logger::log(['event' => 'security.redact.preview', 'payload' => $payload], $auditSink);

    $ctx->json([
        'ok' => true,
        'redacted' => $redacted,
    ]);
});

// Inspect recent redacted audit logs captured by Logger.
$app->get('/security/audit-logs', static function (Context $ctx) use (&$auditBuffer): void {
    $ctx->json([
        'ok' => true,
        'count' => count($auditBuffer),
        'entries' => array_map(static fn (string $line) => json_decode($line, true) ?? $line, $auditBuffer),
    ]);
});

// Zero-API RPC action for SSRF URL checks (callable via POST /__djong/rpc/security.checkUrl).
$app->action(
    'security.checkUrl',
    Schema::object([
        'url' => Schema::string()->min(1),
    ])->describe('Validate whether a URL is safe for outbound server-side requests'),
    static function (array $input): array {
        $url = (string) $input['url'];
        return [
            'url' => $url,
            'safe' => Security::isSafeExternalUrl($url),
        ];
    }
);

$app->run();
