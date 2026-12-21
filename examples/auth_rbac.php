<?php
/**
 * Example: Authentication (password_hash + HMAC bearer token), RBAC middleware, and TOTP 2FA.
 */
declare(strict_types=1);

require_once __DIR__ . '/../src/Autoload.php';

use DjongPHP\Batteries\Totp;
use DjongPHP\Core\{App, Context, Schema};

$app = new App(name: 'DjongPHP Auth + RBAC', secret: 'example-secret-change-me');
$app->useDefaults(['security' => true, 'rateLimit' => ['windowSeconds' => 60, 'maxRequests' => 60]]);

$auth = $app->auth();
$rbac = $app->rbac([
    'admin' => ['*'],
    'editor' => ['post:*', 'comment:read'],
    'viewer' => ['post:read'],
]);

$demoUser = [
    'id' => 'u_1',
    'email' => 'editor@example.com',
    'role' => 'editor',
    'passwordHash' => $auth->hashPassword('secret123'),
    'totpSecret' => Totp::generateSecret(),
];

$app->use($auth->middleware());

$app->action('auth.login', Schema::object([
    'email' => Schema::string()->email(),
    'password' => Schema::string()->min(6),
    'totp' => Schema::string()->optional(),
])->describe('Sign in and receive an HMAC bearer token'), static function (array $in) use ($auth, $demoUser): array {
    if ($in['email'] !== $demoUser['email'] || !$auth->verifyPassword($in['password'], $demoUser['passwordHash'])) {
        throw new RuntimeException('Invalid credentials');
    }
    if (isset($in['totp']) && !Totp::verify($demoUser['totpSecret'], $in['totp'])) {
        throw new RuntimeException('Invalid TOTP code');
    }
    return [
        'token' => $auth->signToken(['sub' => $demoUser['id'], 'role' => $demoUser['role']], 3600),
        'totpUri' => Totp::uri($demoUser['totpSecret'], $demoUser['email'], 'DjongPHP'),
    ];
});

$app->get('/posts', static function (Context $ctx) use ($rbac): void {
    $guard = $rbac->require('post:read');
    $guard($ctx, static fn () => $ctx->json(['ok' => true, 'user' => $ctx->user, 'posts' => []]));
});

$app->delete('/posts/:id', static function (Context $ctx) use ($rbac): void {
    $guard = $rbac->require('admin:delete');
    $guard($ctx, static fn () => $ctx->json(['ok' => true, 'deleted' => $ctx->params['id']]));
});

$app->run();
