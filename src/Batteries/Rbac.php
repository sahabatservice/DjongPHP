<?php
declare(strict_types=1);

namespace DjongPHP\Batteries;

use DjongPHP\Core\Context;

/**
 * Role-based access control. Roles map to permission strings such as `post:read`.
 * Wildcards: `*` grants everything, `post:*` grants every `post:` permission.
 */
final class Rbac
{
    /** @param array<string, array<int, string>> $roles */
    public function __construct(private array $roles = [])
    {
    }

    /** Defines or replaces a role. @param array<int, string> $permissions */
    public function define(string $role, array $permissions): self
    {
        $this->roles[$role] = $permissions;
        return $this;
    }

    /**
     * Whether a role (or any role in a list) holds `$permission`.
     * @param string|array<int, string>|null $roles
     */
    public function can(string|array|null $roles, string $permission): bool
    {
        foreach ((array) $roles as $role) {
            foreach ($this->roles[$role] ?? [] as $granted) {
                if ($granted === '*' || $granted === $permission) {
                    return true;
                }
                if (str_ends_with($granted, ':*') && str_starts_with($permission, substr($granted, 0, -1))) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Middleware that requires `$permission`. Reads `ctx->user['role']` or `ctx->user['roles']`.
     * Responds 401 when unauthenticated and 403 when the permission is missing.
     */
    public function require(string $permission): callable
    {
        return function (Context $ctx, callable $next) use ($permission): void {
            if ($ctx->user === null) {
                $ctx->json(['ok' => false, 'error' => 'Unauthorized'], 401);
                return;
            }
            $roles = $ctx->user['roles'] ?? $ctx->user['role'] ?? [];
            if (!$this->can(is_array($roles) ? $roles : [(string) $roles], $permission)) {
                $ctx->json(['ok' => false, 'error' => 'Forbidden'], 403);
                return;
            }
            $next();
        };
    }
}
