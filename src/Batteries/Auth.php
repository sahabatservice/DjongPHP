<?php
declare(strict_types=1);

namespace DjongPHP\Batteries;

/**
 * Zero-dependency authentication helper (`password_hash`, HMAC-SHA256 signed tokens with `jti` revocation,
 * and brute-force login lockout).
 */
final class Auth
{
    private string $secret;
    private int $maxAttempts;
    private int $lockoutSeconds;
    /** @var array<string, bool> */
    private array $revokedJtis = [];
    /** @var array<string, array{attempts: int, lockedUntil: int}> */
    private array $loginAttempts = [];

    /**
     * Initializes the authentication helper with a signing secret and lockout policy.
     */
    public function __construct(?string $secret = null, int $maxAttempts = 5, int $lockoutSeconds = 900)
    {
        $this->secret = $secret ?? bin2hex(random_bytes(32));
        $this->maxAttempts = max(1, $maxAttempts);
        $this->lockoutSeconds = max(1, $lockoutSeconds);
    }

    /**
     * Hashes a plaintext password using PHP's default strong hashing algorithm.
     */
    public function hashPassword(string $password): string
    {
        return password_hash($password, PASSWORD_DEFAULT);
    }

    /**
     * Verifies a plaintext password against a stored password hash.
     */
    public function verifyPassword(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    /** @param array<string, mixed> $payload */
    public function signToken(array $payload, int $ttlSeconds = 86400): string
    {
        $jti = (isset($payload['jti']) && is_string($payload['jti']) && $payload['jti'] !== '')
            ? $payload['jti']
            : bin2hex(random_bytes(16));
        $body = [...$payload, 'jti' => $jti, 'exp' => time() + $ttlSeconds];
        $raw = rtrim(strtr(base64_encode((string) json_encode($body)), '+/', '-_'), '=');
        $sig = rtrim(strtr(base64_encode(hash_hmac('sha256', $raw, $this->secret, true)), '+/', '-_'), '=');
        return "{$raw}.{$sig}";
    }

    /**
     * Revokes either a full signed token (extracting its `jti`) or a raw `jti` string.
     */
    public function revokeToken(string $tokenOrJti): void
    {
        $jti = $tokenOrJti;
        if (str_contains($tokenOrJti, '.')) {
            $parts = explode('.', $tokenOrJti, 2);
            $decoded = json_decode((string) base64_decode(strtr($parts[0], '-_', '+/')), true);
            if (is_array($decoded) && isset($decoded['jti']) && is_string($decoded['jti']) && $decoded['jti'] !== '') {
                $jti = $decoded['jti'];
            }
        }
        if ($jti !== '') {
            $this->revokedJtis[$jti] = true;
        }
    }

    /**
     * Returns true if the given token ID (`jti`) has been revoked.
     */
    public function isRevoked(string $jti): bool
    {
        return isset($this->revokedJtis[$jti]);
    }

    /**
     * Records a failed login attempt for the given key (e.g. username or IP) and returns the current count.
     * Locks out the key once `maxAttempts` is reached.
     */
    public function recordFailedLogin(string $key, ?int $now = null): int
    {
        $ts = $now ?? time();
        $entry = $this->loginAttempts[$key] ?? ['attempts' => 0, 'lockedUntil' => 0];
        if ($entry['lockedUntil'] > 0 && $ts >= $entry['lockedUntil']) {
            $entry = ['attempts' => 0, 'lockedUntil' => 0];
        }
        $entry['attempts']++;
        if ($entry['attempts'] >= $this->maxAttempts) {
            $entry['lockedUntil'] = $ts + $this->lockoutSeconds;
        }
        $this->loginAttempts[$key] = $entry;
        return $entry['attempts'];
    }

    /**
     * Returns true if the key is currently locked out due to repeated failed logins.
     */
    public function isLockedOut(string $key, ?int $now = null): bool
    {
        if (!isset($this->loginAttempts[$key])) {
            return false;
        }
        $ts = $now ?? time();
        $entry = $this->loginAttempts[$key];
        if ($entry['lockedUntil'] > 0) {
            if ($ts < $entry['lockedUntil']) {
                return true;
            }
            unset($this->loginAttempts[$key]);
        }
        return false;
    }

    /**
     * Clears recorded failed login attempts and any active lockout for the given key.
     */
    public function resetLoginAttempts(string $key): void
    {
        unset($this->loginAttempts[$key]);
    }

    /**
     * Middleware that reads `Authorization: Bearer <token>` and sets `ctx->user` when the token is valid.
     * It never rejects by itself; combine with `Rbac::require()` to enforce access.
     */
    public function middleware(): callable
    {
        return function (\DjongPHP\Core\Context $ctx, callable $next): void {
            $header = $ctx->headers['authorization'] ?? '';
            if (stripos($header, 'bearer ') === 0) {
                $ctx->user = $this->verifyToken(trim(substr($header, 7)));
            }
            $next();
        };
    }

    /** @return array<string, mixed>|null */
    public function verifyToken(string $token): ?array
    {
        $parts = explode('.', $token, 2);
        if (count($parts) !== 2) {
            return null;
        }
        [$raw, $sig] = $parts;
        $expected = rtrim(strtr(base64_encode(hash_hmac('sha256', $raw, $this->secret, true)), '+/', '-_'), '=');
        if (!hash_equals($expected, $sig)) {
            return null;
        }
        $decoded = json_decode((string) base64_decode(strtr($raw, '-_', '+/')), true);
        if (!is_array($decoded) || ($decoded['exp'] ?? 0) < time()) {
            return null;
        }
        if (isset($decoded['jti']) && is_string($decoded['jti']) && $this->isRevoked($decoded['jti'])) {
            return null;
        }
        return $decoded;
    }
}
