<?php declare(strict_types = 1);

namespace Tests\Cases\Presenter;

use ArrayObject;
use Contributte\Mcp\DI\McpExtension;
use Contributte\Mcp\McpManager;
use Contributte\Mcp\Presenter\McpPresenter;
use Contributte\Tester\Toolkit;
use Contributte\Tester\Utils\ContainerBuilder;
use Contributte\Tester\Utils\Neonkit;
use Mockery;
use Nette\Application\Request as AppRequest;
use Nette\DI\Compiler;
use Nette\Http\IResponse;
use Nette\Http\Request;
use Nette\Http\UrlScript;
use Tester\Assert;

require_once __DIR__ . '/../../bootstrap.php';

function createManager(): McpManager
{
	return ContainerBuilder::of()
		->withCompiler(static function (Compiler $compiler): void {
			$compiler->addExtension('mcp', new McpExtension());
			$compiler->addConfig(Neonkit::load(<<<'NEON'
				mcp:
					servers:
						default:
							name: Test Server
							discovery:
								basePath: %testsDir%
								scanDirs:
									- Mocks/Mcp
							session:
								type: inmemory
			NEON
			));
			$compiler->addConfig([
				'parameters' => [
					'testsDir' => __DIR__ . '/../../',
				],
			]);
		})->build()->getByType(McpManager::class);
}

/**
 * @param array<string, mixed> $params
 * @param array<string, string> $headers
 * @return array{int, array<string, string>, array<string, mixed>|null} Status code, headers and decoded body
 */
function sendRequest(McpManager $manager, string $method, array $params = [], array $headers = []): array
{
	$httpRequest = new Request(
		new UrlScript('http://localhost/mcp'),
		headers: $headers + [
			'host' => 'localhost',
			'content-type' => 'application/json',
			'accept' => 'application/json, text/event-stream',
		],
		method: 'POST',
		rawBodyCallback: static fn (): string => (string) json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params]),
	);

	/** @var ArrayObject<string, string> $sentHeaders */
	$sentHeaders = new ArrayObject();
	$httpResponse = Mockery::mock(IResponse::class);
	$httpResponse->shouldReceive('setCode')->andReturnUsing(static function (int $code) use ($sentHeaders, $httpResponse): IResponse {
		$sentHeaders['status'] = (string) $code;

		return $httpResponse;
	});
	$httpResponse->shouldReceive('setHeader')->andReturnUsing(static function (string $name, string $value) use ($sentHeaders, $httpResponse): IResponse {
		$sentHeaders[strtolower($name)] = $value;

		return $httpResponse;
	});
	$httpResponse->shouldReceive('addHeader')->andReturnSelf();

	ob_start();

	try {
		(new McpPresenter($httpRequest, $manager))->run(new AppRequest('ContributteMcp:Mcp'))->send($httpRequest, $httpResponse);
	} finally {
		$body = (string) ob_get_clean();
	}

	return [(int) $sentHeaders['status'], $sentHeaders->getArrayCopy(), json_decode($body, true)];
}

/**
 * @param array<string, string> $headers
 * @return array{int, array<string, string>, array<string, mixed>|null}
 */
function initialize(McpManager $manager, array $headers = []): array
{
	return sendRequest($manager, 'initialize', [
		'protocolVersion' => '2025-06-18',
		'capabilities' => (object) [],
		'clientInfo' => ['name' => 'Test Client', 'version' => '1.0.0'],
	], $headers);
}

// Test tool is called in a session opened by the client
Toolkit::test(function (): void {
	$manager = createManager();

	[$code, $headers, $body] = initialize($manager);
	Assert::same(200, $code);
	Assert::same('Test Server', $body['result']['serverInfo']['name']);
	Assert::true(isset($headers['mcp-session-id']));

	$session = ['mcp-session-id' => $headers['mcp-session-id']];

	[$code, , $body] = sendRequest($manager, 'tools/call', ['name' => 'calculator_add', 'arguments' => ['a' => 2, 'b' => 3]], $session);
	Assert::same(200, $code);
	Assert::same('5', $body['result']['content'][0]['text']);

	// Argument does not fit the type of the parameter
	[, , $body] = sendRequest($manager, 'tools/call', ['name' => 'calculator_add', 'arguments' => ['a' => 'two', 'b' => 3]], $session);
	Assert::same(-32602, $body['error']['code']);
});

// Test request with an unknown session is rejected
Toolkit::test(function (): void {
	$manager = createManager();

	[$code] = sendRequest($manager, 'tools/list', [], ['mcp-session-id' => '7c2f6a53-6c0b-4b0e-9a53-0d6f3c1f8f0e']);
	Assert::same(404, $code);
});

// Test cross-origin request is rejected, request from localhost is allowed
Toolkit::test(function (): void {
	$manager = createManager();

	[$code] = initialize($manager, ['origin' => 'https://example.com']);
	Assert::same(403, $code);

	[$code] = initialize($manager, ['origin' => 'http://localhost']);
	Assert::same(200, $code);
});
