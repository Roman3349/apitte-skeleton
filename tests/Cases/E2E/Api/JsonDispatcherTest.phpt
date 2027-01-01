<?php declare(strict_types = 1);

use Apitte\Core\Handler\IHandler;
use Apitte\Core\Http\ApiRequest;
use Apitte\Core\Http\ApiResponse;
use Apitte\Core\Http\RequestAttributes;
use Apitte\Core\Router\IRouter;
use Apitte\Core\Schema\Endpoint;
use Apitte\Core\Schema\EndpointHandler;
use Apitte\Core\Schema\EndpointRequestBody;
use App\Bootstrap;
use App\Domain\Api\Request\CreateUserReqDto;
use App\Model\Api\Dispatcher\JsonDispatcher;
use Contributte\Psr7\Psr7ResponseFactory;
use Contributte\Psr7\Psr7ServerRequestFactory;
use Contributte\Tester\Toolkit;
use GuzzleHttp\Psr7\Utils;
use Symfony\Component\Serializer\Exception\UnsupportedFormatException;
use Symfony\Component\Serializer\Serializer;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Tester\Assert;

require_once __DIR__ . '/../../../bootstrap.php';

/**
 * @param class-string $entity
 */
function dispatch(string $body, ?SerializerInterface $serializer = null, string $entity = CreateUserReqDto::class): ApiResponse
{
	$container = Bootstrap::boot()->createContainer();

	$requestBody = new EndpointRequestBody();
	$requestBody->setEntity($entity);

	$endpoint = new Endpoint(new EndpointHandler('Handler', 'create'));
	$endpoint->setRequestBody($requestBody);

	$router = new class ($endpoint) implements IRouter {

		public function __construct(private Endpoint $endpoint)
		{
		}

		public function match(ApiRequest $request): ApiRequest
		{
			return $request->withAttribute(RequestAttributes::ATTR_ENDPOINT, $this->endpoint);
		}

	};

	$handler = new class implements IHandler {

		public function handle(ApiRequest $request, ApiResponse $response): mixed
		{
			/** @var CreateUserReqDto $dto */
			$dto = $request->getParsedBody();

			return ['email' => $dto->email];
		}

	};

	$dispatcher = new JsonDispatcher(
		$router,
		$handler,
		$serializer ?? $container->getByType(SerializerInterface::class),
		$container->getByType(ValidatorInterface::class),
	);

	$request = new ApiRequest(Psr7ServerRequestFactory::fromSuperGlobal()->withBody(Utils::streamFor($body)));

	return $dispatcher->dispatch($request, new ApiResponse(Psr7ResponseFactory::fromGlobal()));
}

// Valid request body
Toolkit::test(function (): void {
	$response = dispatch('{"email":"felix@nette.org","name":"Felix","surname":"Felicis","username":"felix"}');

	Assert::same(200, $response->getStatusCode());
	Assert::same('{"email":"felix@nette.org"}', (string) $response->getBody());
});

// Request body is validated
Toolkit::test(function (): void {
	$response = dispatch('{"email":"invalid","name":"","surname":"","username":""}');

	Assert::same(422, $response->getStatusCode());
	Assert::contains('"email":["This value is not a valid email address."]', (string) $response->getBody());
	Assert::contains('"name":["This value should not be blank."]', (string) $response->getBody());
	Assert::contains('"surname":["This value should not be blank."]', (string) $response->getBody());
	Assert::contains('"username":["This value should not be blank."]', (string) $response->getBody());
});

// Values which cannot be stored are rejected
Toolkit::test(function (): void {
	$response = dispatch(sprintf('{"email":"felix@nette.org","name":"%s","surname":"Felicis","username":"felix","password":""}', str_repeat('a', 256)));

	Assert::same(422, $response->getStatusCode());
	Assert::contains('"name":["This value is too long. It should have 255 characters or less."]', (string) $response->getBody());
	Assert::contains('"password":["This value should not be blank."]', (string) $response->getBody());
});

// Null bytes are rejected
Toolkit::test(function (): void {
	$response = dispatch('{"email":"felix@nette.org\u0000","name":"Fe\u0000lix","surname":"\u0000Felicis","username":"felix\u0000","password":"a\u0000"}');

	Assert::same(422, $response->getStatusCode());

	foreach (['email', 'name', 'surname', 'username', 'password'] as $property) {
		Assert::contains(sprintf('"%s":["This value is not', $property), (string) $response->getBody());
	}
});

// Missing property is validated
Toolkit::test(function (): void {
	$response = dispatch('{"name":"Felix","surname":"Felicis","username":"felix"}');

	Assert::same(422, $response->getStatusCode());
	Assert::contains('"email":["This value should not be blank."]', (string) $response->getBody());
});

// Unknown property is rejected
Toolkit::test(function (): void {
	$response = dispatch('{"email":"felix@nette.org","name":"Felix","surname":"Felicis","username":"felix","role":"admin"}');

	Assert::same(422, $response->getStatusCode());
	Assert::contains('Extra attributes are not allowed', (string) $response->getBody());
});

// Missing property required by constructor is client error
Toolkit::test(function (): void {
	$dto = new class ('CZ') {

		public function __construct(public string $country)
		{
		}

	};

	$response = dispatch('{}', entity: $dto::class);

	Assert::same(400, $response->getStatusCode());
	Assert::contains('Invalid request body', (string) $response->getBody());
});

// Malformed request body is client error
Toolkit::test(function (): void {
	foreach (['not json', '', '123', '"x"', 'true', 'null', '[]', '[1]', '{"email":["array"],"name":"Felix","surname":"Felicis","username":"felix"}'] as $body) {
		$response = dispatch($body);

		Assert::same(400, $response->getStatusCode(), $body);
		Assert::contains('Invalid request body', (string) $response->getBody());
	}
});

// Misconfigured serializer is not client error
Toolkit::test(function (): void {
	Assert::exception(static fn () => dispatch('{}', new Serializer()), UnsupportedFormatException::class);
});
