<?php

declare(strict_types=1);

use Polyglot\Contracts\Identity\User\V1\FindRequest;
use Polyglot\Bridge\Core\Context\ExecutionContext;
use Polyglot\Bridge\Core\Driver\ConnectDriver;
use Polyglot\Bridge\Core\Driver\Http\HttpTransport;
use Polyglot\Bridge\Core\Error\ErrorCode;
use Polyglot\Bridge\Core\Error\PolyglotException;
use Polyglot\Bridge\Core\Registry\RegistryBuilder;
use Polyglot\Bridge\Tests\TestCase;
use Polyglot\Errors\V1\Error;

function connect(array $response, ?array &$sent = null): ConnectDriver
{
    return new ConnectDriver(new class($response, $sent) implements HttpTransport
    {
        public function __construct(private array $response, private ?array &$sent)
        {
        }

        public function post(string $url, array $headers, string $body, float $timeoutSeconds): array
        {
            $this->sent = compact('url', 'headers', 'body', 'timeoutSeconds');

            return $this->response;
        }
    });
}

function findOp()
{
    return RegistryBuilder::build([TestCase::MANIFEST])->definition('identity.user.find');
}

it('speaks the Connect protocol and propagates context', function () {
    $ctx = ExecutionContext::create('corr-1')->withTenant('t-9')->withActorToken('jwt')->withTimeout(1500);

    $out = connect(['status' => 200, 'body' => '{"user":{"id":"u-1","email":"a@b.c","futureField":1}}'], $sent)
        ->execute(findOp(), new FindRequest(['user_id' => 'u-1']), $ctx, ['url' => 'http://go:8080/']);

    expect($out->getUser()->getEmail())->toBe('a@b.c')
        ->and($sent['url'])->toBe('http://go:8080/identity.user.v1.UserService/Find')
        ->and($sent['body'])->toBe('{"userId":"u-1"}')
        ->and($sent['headers'])->toMatchArray([
            'Content-Type' => 'application/json',
            'Connect-Protocol-Version' => '1',
            'X-Correlation-Id' => 'corr-1',
            'X-Tenant-Id' => 't-9',
            'X-Actor-Token' => 'jwt',
        ])
        ->and((int) $sent['headers']['Connect-Timeout-Ms'])->toBeLessThanOrEqual(1500)->toBeGreaterThan(1000);
});

it('decodes Connect errors with a polyglot error detail', function () {
    $detail = new Error(['reason' => 'user.not_found', 'retryable' => false, 'details' => ['id' => 'x']]);
    $body = json_encode(['code' => 'not_found', 'message' => 'nope', 'details' => [
        ['type' => 'polyglot.errors.v1.Error', 'value' => rtrim(base64_encode($detail->serializeToString()), '=')],
    ]]);

    try {
        connect(['status' => 404, 'body' => $body])->execute(findOp(), new FindRequest(['user_id' => 'x']), ExecutionContext::create(), ['url' => 'http://go']);
    } catch (PolyglotException $e) {
        expect($e->comparable())->toBe(['code' => 'CODE_NOT_FOUND', 'reason' => 'user.not_found', 'retryable' => false, 'details' => ['id' => 'x']]);

        return;
    }

    $this->fail('expected exception');
});

it('maps non-Connect HTTP failures by status', function (int $status, ErrorCode $code) {
    expect(fn () => connect(['status' => $status, 'body' => '<html>bad gateway</html>'])
        ->execute(findOp(), new FindRequest(['user_id' => 'x']), ExecutionContext::create(), ['url' => 'http://go']))
        ->toThrow(fn (PolyglotException $e) => expect($e->errorCode)->toBe($code));
})->with([[503, ErrorCode::Unavailable], [404, ErrorCode::Unimplemented], [500, ErrorCode::Unknown]]);

it('enforces the contract request size limit before sending', function () {
    connect(['status' => 200, 'body' => '{}'])
        ->execute(findOp(), new FindRequest(['user_id' => str_repeat('x', 5000)]), ExecutionContext::create(), ['url' => 'http://go']);
})->throws(PolyglotException::class, 'exceeds 4096 bytes');
