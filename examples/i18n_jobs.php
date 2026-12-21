<?php
/**
 * Example: Multi-locale I18n, wildcard Event bus, TTL Cache, and Priority Jobs with DLQ.
 */
declare(strict_types=1);

require_once __DIR__ . '/../src/Autoload.php';

use DjongPHP\Core\{App, Context, Schema};

$app = new App(name: 'DjongPHP I18n + Jobs');

$i18n = $app->i18n();
$i18n->add('en', ['order.queued' => 'Order #{id} queued for {customer}.']);
$i18n->add('id', ['order.queued' => 'Pesanan #{id} masuk antrean untuk {customer}.']);

$events = $app->events();
$queue = $app->queue();
$cache = $app->cache();

$queue->register('receipt.send', static function (array $payload) use ($events): string {
    $events->emit('receipt.sent', $payload);
    return 'sent:' . $payload['orderId'];
});

$events->on('receipt.*', static function (mixed $payload, string $name) use ($cache): void {
    $cache->set('last_event', ['event' => $name, 'payload' => $payload], ttl: 300.0);
});

$app->action('orders.create', Schema::object([
    'id' => Schema::number()->int()->min(1),
    'customer' => Schema::string()->min(1),
])->describe('Enqueue an order receipt job and return a localized message'), static function (array $in, Context $ctx) use ($i18n, $queue): array {
    $jobId = $queue->enqueue('receipt.send', ['orderId' => $in['id'], 'customer' => $in['customer']], priority: 5);
    $summary = $queue->processAll();
    $locale = $i18n->resolveLocale($ctx->query['lang'] ?? null, $ctx->headers['accept-language'] ?? null);
    return [
        'jobId' => $jobId,
        'summary' => $summary,
        'message' => $i18n->t('order.queued', $locale, ['id' => $in['id'], 'customer' => $in['customer']]),
    ];
});

$app->get('/status', static fn (Context $ctx) => $ctx->json([
    'lastEvent' => $cache->get('last_event'),
    'completed' => count($queue->completed),
    'dlq' => count($queue->dlq),
]));

$app->run();
