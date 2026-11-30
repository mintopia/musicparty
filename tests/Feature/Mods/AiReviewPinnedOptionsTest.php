<?php

use App\Mods\AiRequestReview\PinnedOpenAiCompatibleProvider;
use App\Mods\AiRequestReview\RequestReviewAgent;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Ai;
use Laravel\Octane\ApplicationFactory;
use Laravel\Octane\Contracts\Client;
use Laravel\Octane\OctaneResponse;
use Laravel\Octane\RequestContext;
use Laravel\Octane\Worker;

class PinnedOptionsOctaneClient implements Client
{
    /** @var list<string> */
    public array $bodies = [];

    public function marshalRequest(RequestContext $context): array
    {
        return [];
    }

    public function respond(RequestContext $context, OctaneResponse $response): void
    {
        $this->bodies[] = (string) $response->response->getContent();
    }

    public function error(Throwable $e, Application $app, Request $request, RequestContext $context): void
    {
        $this->bodies[] = 'ERROR '.$e->getMessage();
    }
}

function pinnedOptionsProbe(): array
{
    $options = ['allow_redirects' => false, 'curl' => [CURLOPT_RESOLVE => ['llm.example.test:443:93.184.216.99']]];
    $provider = Ai::build(['driver' => PinnedOpenAiCompatibleProvider::DRIVER, 'key' => 'k', 'url' => 'https://llm.example.test/v1', 'http_options' => $options])->name();

    $seen = [];
    Http::fake(function ($request, $sent) use (&$seen) {
        $seen[] = $sent;

        return Http::response('', 307, ['Location' => 'http://169.254.169.254/latest']);
    });
    try {
        (new RequestReviewAgent(null))->prompt('{}', provider: $provider, model: 'review-1', timeout: 5);
    } catch (Throwable) {
    }

    return [
        'sent' => count($seen),
        'allow_redirects' => $seen[0]['allow_redirects'] ?? null,
        'resolve' => $seen[0]['curl'][CURLOPT_RESOLVE] ?? null,
    ];
}

function expectPinned(array $result): void
{
    expect($result['sent'])->toBe(1)
        ->and($result['allow_redirects'])->toBeFalse()
        ->and($result['resolve'])->toBe(['llm.example.test:443:93.184.216.99']);
}

it('carries the pinned options on the ai client on the plain kernel', function () {
    expectPinned(pinnedOptionsProbe());
});

it('carries the pinned options on the ai client under the Octane worker', function () {
    $client = new PinnedOptionsOctaneClient;
    $worker = new Worker(new ApplicationFactory(base_path()), $client);
    $worker->boot();
    $worker->application()->make('router')->get('/__pinned-options-probe', fn () => response()->json(pinnedOptionsProbe()));

    $worker->handle(Request::create('/__pinned-options-probe', 'GET'), new RequestContext);

    expect($client->bodies)->toHaveCount(1);
    expectPinned(json_decode($client->bodies[0], true, flags: JSON_THROW_ON_ERROR));
});
