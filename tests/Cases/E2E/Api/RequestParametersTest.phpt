<?php declare(strict_types = 1);

use Apitte\Core\Exception\Api\ClientErrorException;
use Apitte\Core\Http\ApiRequest;
use Apitte\Core\Router\IRouter;
use App\Bootstrap;
use App\Domain\Api\Facade\UsersFacade;
use App\Domain\User\User;
use App\Domain\User\UserRepository;
use App\Model\Database\EntityManagerDecorator;
use App\Module\V1\UsersController;
use App\Module\V1\UsersOneController;
use Contributte\Psr7\Psr7ServerRequestFactory;
use Contributte\Tester\Toolkit;
use Tester\Assert;

require_once __DIR__ . '/../../../bootstrap.php';

/**
 * @param array<string, string|string[]> $query
 */
function matchRequest(string $path, array $query = []): ApiRequest
{
	$router = Bootstrap::boot()->createContainer()->getByType(IRouter::class);
	$request = Psr7ServerRequestFactory::fromSuperGlobal()
		->withNewUri('http://localhost' . $path)
		->withQueryParams($query);

	$matched = $router->match(new ApiRequest($request));
	Assert::notNull($matched);

	return $matched;
}

// Query parameters are passed to endpoints
Toolkit::test(function (): void {
	$request = matchRequest('/api/v1/users', ['limit' => '2', 'offset' => '5']);
	Assert::same('2', $request->getParameter('limit'));
	Assert::same('5', $request->getParameter('offset'));

	$request = matchRequest('/api/v1/users/email', ['email' => 'felix@nette.org']);
	Assert::same('felix@nette.org', $request->getParameter('email'));

	$request = matchRequest('/api/v1/users/12');
	Assert::same('12', $request->getParameter('id'));
});

// Invalid pagination is rejected
Toolkit::test(function (): void {
	$controller = Bootstrap::boot()->createContainer()->getByType(UsersController::class);

	foreach ([['limit' => '0'], ['limit' => '101'], ['limit' => 'abc'], ['limit' => '1.5'], ['limit' => ['1']], ['offset' => '-5'], ['offset' => '1.5']] as $query) {
		$request = matchRequest('/api/v1/users', $query);

		Assert::exception(
			static fn () => $controller->index($request),
			ClientErrorException::class,
			null,
			400
		);
	}
});

// Valid pagination is passed to repository, limits of the range are allowed
Toolkit::test(function (): void {
	$cases = [
		[[], 10, 0],
		[['limit' => '1', 'offset' => '0'], 1, 0],
		[['limit' => '100', 'offset' => '5'], 100, 5],
	];

	foreach ($cases as [$query, $limit, $offset]) {
		$repository = Mockery::mock(UserRepository::class);
		$repository->shouldReceive('findBy')->once()->with([], ['id' => 'ASC'], $limit, $offset)->andReturn([]);

		$em = Mockery::mock(EntityManagerDecorator::class);
		$em->shouldReceive('getRepository')->with(User::class)->andReturn($repository);

		$controller = new UsersController(new UsersFacade($em));
		Assert::same([], $controller->index(matchRequest('/api/v1/users', $query)));
	}

	Mockery::close();
});

// User is found by e-mail
Toolkit::test(function (): void {
	$user = new User('Felix', 'Felicis', 'felix@nette.org', 'felix', 'hash');
	(function (): void {
		$this->id = 1; // @phpstan-ignore-line
	})->call($user);

	$repository = Mockery::mock(UserRepository::class);
	$repository->shouldReceive('findOneBy')->once()->with(['email' => 'felix@nette.org'], Mockery::any())->andReturn($user);

	$em = Mockery::mock(EntityManagerDecorator::class);
	$em->shouldReceive('getRepository')->with(User::class)->andReturn($repository);

	$controller = new UsersOneController(new UsersFacade($em));
	Assert::same('felix@nette.org', $controller->byEmail(matchRequest('/api/v1/users/email', ['email' => 'felix@nette.org']))->email);

	Mockery::close();
});

// Missing e-mail or several e-mails are rejected
Toolkit::test(function (): void {
	$controller = Bootstrap::boot()->createContainer()->getByType(UsersOneController::class);

	foreach ([[], ['email' => ['felix@nette.org', 'admin@admin.cz']]] as $query) {
		$request = matchRequest('/api/v1/users/email', $query);

		Assert::exception(
			static fn () => $controller->byEmail($request),
			ClientErrorException::class,
			'Parameter "email" must be a string',
			400
		);
	}
});

// User is found by ID, limits of the range are allowed
Toolkit::test(function (): void {
	foreach (['1' => 1, '2147483647' => 2147483647] as $parameter => $id) {
		$user = new User('Felix', 'Felicis', 'felix@nette.org', 'felix', 'hash');
		(function () use ($id): void {
			$this->id = $id; // @phpstan-ignore-line
		})->call($user);

		$repository = Mockery::mock(UserRepository::class);
		$repository->shouldReceive('findOneBy')->once()->with(['id' => $id], Mockery::any())->andReturn($user);

		$em = Mockery::mock(EntityManagerDecorator::class);
		$em->shouldReceive('getRepository')->with(User::class)->andReturn($repository);

		$controller = new UsersOneController(new UsersFacade($em));
		Assert::same($id, $controller->byId(matchRequest('/api/v1/users/' . $parameter))->id);
	}

	Mockery::close();
});

// Invalid ID is rejected, ID out of range is not found, database is not queried
Toolkit::test(function (): void {
	$em = Mockery::mock(EntityManagerDecorator::class);
	$em->shouldNotReceive('getRepository');
	$controller = new UsersOneController(new UsersFacade($em));

	$cases = ['1abc' => 400, 'abc' => 400, '1.5' => 400, '0' => 404, '-1' => 404, '2147483648' => 404, '99999999999999999999' => 404];

	foreach ($cases as $id => $code) {
		$request = matchRequest('/api/v1/users/' . $id);

		Assert::exception(static fn () => $controller->byId($request), ClientErrorException::class, null, $code);
	}

	Mockery::close();
});
