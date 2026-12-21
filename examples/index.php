<?php
require_once __DIR__ . '/../src/Autoload.php';

use DjongPHP\Core\App;
use DjongPHP\Core\Context;
use DjongPHP\Core\Schema;

$app = new App(name: 'DjongPHP Example');
$app->enableMcp();
$app->get('/', fn (Context $ctx) => $ctx->page('DjongPHP Demo', '<h1>DjongPHP Demo</h1><p>Try GET /__djong/health</p>'));
$app->action('greet', Schema::object(['name' => Schema::string()->min(1)]), fn (array $in) => ['message' => "Halo, {$in['name']}!"]);
$app->run();
