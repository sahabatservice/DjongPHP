<?php
/**
 * Example: SQLite-backed Todo API with idempotent migrations, Zero-API RPC, and SSR page.
 * Run: php bin/djongphp dev 8080 examples (then visit /todo_sqlite.php)
 */
declare(strict_types=1);

require_once __DIR__ . '/../src/Autoload.php';

use DjongPHP\Core\{App, Context, Schema};

$app = new App(name: 'DjongPHP Todo SQLite', sqlitePath: ':memory:');
$app->useDefaults(['security' => true, 'cors' => true]);
$app->enableMcp();

$sql = $app->sql();
$sql->migrate([
    [
        'id' => '001_create_todos',
        'sql' => 'CREATE TABLE todos (id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT NOT NULL, done INTEGER NOT NULL DEFAULT 0);',
    ],
]);

$app->get('/', static function (Context $ctx) use ($sql): void {
    $rows = $sql->query('SELECT * FROM todos ORDER BY id DESC');
    $ctx->page('DjongPHP Todo', '<h1>DjongPHP SQLite Todos</h1><p>Use POST /__djong/rpc/todos.create</p>', ['todos' => $rows]);
});

$app->get('/todos', static fn (Context $ctx) => $ctx->json([
    'ok' => true,
    'items' => $sql->query('SELECT * FROM todos ORDER BY id DESC'),
]));

$app->action('todos.create', Schema::object([
    'title' => Schema::string()->min(1)->max(120),
])->describe('Create a todo item'), static function (array $in) use ($sql): array {
    return $sql->insert('todos', ['title' => $in['title'], 'done' => 0]);
});

$app->action('todos.complete', Schema::object([
    'id' => Schema::number()->int()->min(1),
])->describe('Mark a todo item complete'), static function (array $in) use ($sql): array {
    $updated = $sql->execute('UPDATE todos SET done = 1 WHERE id = ?', [$in['id']]);
    return ['updated' => $updated > 0];
});

$app->run();
