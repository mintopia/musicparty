<?php

use App\Metrics\FakeMetricsRecorder;
use App\Metrics\MetricsRecorder;
use App\Metrics\ReverbGauges;
use App\Metrics\ReverbMetrics;
use App\Providers\PrometheusServiceProvider;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Laravel\Reverb\Application;
use Laravel\Reverb\Contracts\Connection;
use Laravel\Reverb\Contracts\WebSocketConnection;
use Laravel\Reverb\Events\MessageReceived;
use Laravel\Reverb\Events\MessageSent;
use Prometheus\CollectorRegistry;
use Ratchet\RFC6455\Messaging\Frame;
use Spatie\Prometheus\Http\Controllers\PrometheusMetricsController;

function reverbConnection(): Connection
{
    return new class(Mockery::mock(WebSocketConnection::class), new Application('1', 'key', 's3cret', 60, 30, ['*'], 10000), null) extends Connection
    {
        public function identifier(): string
        {
            return '1.1';
        }

        public function id(): string
        {
            return '1.1';
        }

        public function send(string $message): void {}

        public function control(string $type = Frame::OP_PING): void {}

        public function terminate(): void {}
    };
}

function reverbFrame(array $payload): string
{
    return json_encode($payload, JSON_THROW_ON_ERROR);
}

function enableReverbGaugeEndpoint(MockHandler $handler): void
{
    config([
        'prometheus.enabled' => true,
        'broadcasting.connections.reverb.key' => 'test-key',
        'broadcasting.connections.reverb.secret' => 'test-secret',
        'broadcasting.connections.reverb.app_id' => 'test-app',
        'broadcasting.connections.reverb.options' => ['host' => 'reverb.test', 'port' => 8080, 'scheme' => 'http', 'useTLS' => false],
        'broadcasting.connections.reverb.client_options' => ['handler' => $handler],
    ]);
    Broadcast::purge('reverb');
    Cache::flush();
    app()->forgetInstance(CollectorRegistry::class);
    app(PrometheusServiceProvider::class, ['app' => app()])->boot();
    Route::get('/metrics/app', PrometheusMetricsController::class)->name('prometheus.default');
}

beforeEach(function () {
    $this->metrics = new FakeMetricsRecorder;
    app()->instance(MetricsRecorder::class, $this->metrics);
});

it('counts frames by direction and channel prefix', function (string $channel, string $prefix) {
    $connection = reverbConnection();
    $listener = app(ReverbMetrics::class);

    $listener->handleReceived(new MessageReceived($connection, reverbFrame(['event' => 'client-x', 'channel' => $channel, 'data' => '{}'])));
    $listener->handleSent(new MessageSent($connection, reverbFrame(['event' => 'x', 'channel' => $channel, 'data' => '{}'])));

    $listener->flush();

    $this->metrics->assertIncremented('reverb_messages_total', ['direction' => 'received', 'channel' => $prefix], 1);
    $this->metrics->assertIncremented('reverb_messages_total', ['direction' => 'sent', 'channel' => $prefix], 1);
})->with([
    'party' => ['presence-party.ABCD', 'party'],
    'party managers' => ['private-party.ABCD.managers', 'party'],
    'webplayer' => ['private-webplayer.ABCD', 'webplayer'],
    'encore' => ['private-encore.ABCD', 'encore'],
    'user' => ['private-user.7', 'user'],
    'public party' => ['party.ABCD', 'party'],
    'unknown' => ['private-surprise.1', 'other'],
]);

it('reads the channel of a subscribe frame from its data', function (mixed $data) {
    app(ReverbMetrics::class)->handleReceived(new MessageReceived(
        reverbConnection(),
        reverbFrame(['event' => 'pusher:subscribe', 'data' => $data]),
    ));
    app(ReverbMetrics::class)->flush();

    $this->metrics->assertIncremented('reverb_messages_total', ['direction' => 'received', 'channel' => 'webplayer'], 1);
})->with([
    'object data' => [['channel' => 'private-webplayer.ABCD', 'auth' => 'x']],
    'string data' => ['{"channel":"private-webplayer.ABCD","auth":"x"}'],
]);

it('files channel-less and malformed frames as other and never labels with a party code', function (string $message) {
    app(ReverbMetrics::class)->handleReceived(new MessageReceived(reverbConnection(), $message));
    app(ReverbMetrics::class)->flush();

    $this->metrics->assertIncremented('reverb_messages_total', ['direction' => 'received', 'channel' => 'other'], 1);
})->with([
    'ping' => [fn () => reverbFrame(['event' => 'pusher:ping'])],
    'garbage' => ['not json'],
    'non-object json' => ['123'],
]);

it('does no recorder I/O on the hot path and flushes summed counts once the interval elapses', function () {
    $this->freezeTime();
    $listener = app(ReverbMetrics::class);
    $frame = reverbFrame(['event' => 'x', 'channel' => 'presence-party.ABCD', 'data' => '{}']);

    foreach (range(1, 3) as $_) {
        $listener->handleSent(new MessageSent(reverbConnection(), $frame));
    }
    $this->travel(ReverbMetrics::FLUSH_SECONDS - 1)->seconds();
    $listener->handleSent(new MessageSent(reverbConnection(), $frame));

    expect($this->metrics->incrementTotal('reverb_messages_total', ['direction' => 'sent', 'channel' => 'party']))->toBe(0);

    $this->travel(1)->seconds();
    $listener->handleSent(new MessageSent(reverbConnection(), $frame));

    expect($this->metrics->incrementTotal('reverb_messages_total', ['direction' => 'sent', 'channel' => 'party']))->toBe(5);
});

it('does not double count after a flush', function () {
    $listener = app(ReverbMetrics::class);
    $listener->handleSent(new MessageSent(reverbConnection(), reverbFrame(['channel' => 'private-user.1'])));

    $listener->flush();
    $listener->flush();

    expect($this->metrics->incrementTotal('reverb_messages_total', ['direction' => 'sent', 'channel' => 'user']))->toBe(1);
});

it('keeps counts when the recorder fails and delivers them on the next flush', function () {
    $inner = $this->metrics;
    $recorder = new class($inner) implements MetricsRecorder
    {
        public bool $fail = true;

        public function __construct(private FakeMetricsRecorder $inner) {}

        public function increment(string $name, string $help, array $labels = [], int $by = 1): void
        {
            if ($this->fail) {
                throw new RuntimeException('redis down');
            }
            $this->inner->increment($name, $help, $labels, $by);
        }

        public function observe(string $name, string $help, float $value, array $labels = [], array $buckets = []): void {}
    };
    app()->instance(MetricsRecorder::class, $recorder);
    app()->forgetInstance(ReverbMetrics::class);
    $listener = app(ReverbMetrics::class);
    $listener->handleSent(new MessageSent(reverbConnection(), reverbFrame(['channel' => 'private-user.1'])));

    $listener->flush();
    $recorder->fail = false;
    $listener->flush();

    expect($inner->incrementTotal('reverb_messages_total', ['direction' => 'sent', 'channel' => 'user']))->toBe(1);
});

it('listens to Reverb message events', function () {
    Event::fake();
    Event::assertListening(MessageReceived::class, ReverbMetrics::class.'@handleReceived');
    Event::assertListening(MessageSent::class, ReverbMetrics::class.'@handleSent');
});

it('reports connections and up from the Reverb API on the scrape', function () {
    enableReverbGaugeEndpoint(new MockHandler([new Response(200, [], '{"connections":7}')]));

    $body = $this->get('/metrics/app')->assertOk()->getContent();

    expect($body)->toContain('musicparty_reverb_connections 7')
        ->and($body)->toContain('musicparty_reverb_up 1');
});

it('reports reverb_up 0 and still serves the scrape when Reverb does not answer', function (MockHandler $handler) {
    enableReverbGaugeEndpoint($handler);

    $body = $this->get('/metrics/app')->assertOk()->getContent();

    expect($body)->toContain('musicparty_reverb_up 0')
        ->and($body)->toContain('musicparty_reverb_connections 0')
        ->and($body)->toContain('musicparty_build_info');
})->with([
    'connection refused' => [fn () => new MockHandler([new ConnectException('refused', new Request('GET', '/'))])],
    'server error' => [fn () => new MockHandler([new Response(500, [], 'boom')])],
    'unexpected body' => [fn () => new MockHandler([new Response(200, [], '{"nope":1}')])],
]);

it('calls the Reverb API with a connect and total timeout of at most 2 seconds', function () {
    $seen = [];
    enableReverbGaugeEndpoint(new MockHandler([function ($request, array $options) use (&$seen) {
        $seen = $options;

        return new Response(200, [], '{"connections":1}');
    }]));

    $this->get('/metrics/app')->assertOk();

    expect($seen['timeout'])->toBeLessThanOrEqual(2)
        ->and($seen['connect_timeout'])->toBeLessThanOrEqual(2);
});

it('caches the Reverb API answer between scrapes', function () {
    $handler = new MockHandler([new Response(200, [], '{"connections":3}')]);
    enableReverbGaugeEndpoint($handler);

    $this->get('/metrics/app')->assertOk();
    $this->get('/metrics/app')->assertOk()->assertSee('musicparty_reverb_connections 3', false);

    expect(ReverbGauges::samples('up'))->toBe([[1, []]]);
});
