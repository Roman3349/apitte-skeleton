<?php declare(strict_types = 1);

use Apitte\Core\Exception\Api\ClientErrorException;
use Apitte\Core\Exception\Api\ServerErrorException;
use Apitte\Core\Http\ApiRequest;
use Apitte\Core\Http\ApiResponse;
use App\Domain\Api\Facade\UsersFacade;
use App\Domain\Api\Request\CreateUserReqDto;
use App\Domain\User\User;
use App\Model\Database\EntityManagerDecorator;
use App\Module\V1\UserCreateController;
use Contributte\Psr7\Psr7ResponseFactory;
use Contributte\Psr7\Psr7ServerRequestFactory;
use Contributte\Tester\Toolkit;
use Doctrine\DBAL\Driver\AbstractException;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Tester\Assert;

require_once __DIR__ . '/../../../bootstrap.php';

function createUser(?Throwable $error = null): ApiResponse
{
	$em = Mockery::mock(EntityManagerDecorator::class);
	$em->shouldReceive('persist')->once()->with(Mockery::type(User::class));
	$flush = $em->shouldReceive('flush')->once();

	if ($error !== null) {
		$flush->andThrow($error);
	}

	$dto = new CreateUserReqDto();
	$dto->email = 'felix@nette.org';
	$dto->name = 'Felix';
	$dto->surname = 'Felicis';
	$dto->username = 'felix';

	return (new UserCreateController(new UsersFacade($em)))->create(
		new ApiRequest(Psr7ServerRequestFactory::fromSuperGlobal()->withParsedBody($dto)),
		new ApiResponse(Psr7ResponseFactory::fromGlobal())
	);
}

// User is created
Toolkit::test(function (): void {
	Assert::same(201, createUser()->getStatusCode());

	Mockery::close();
});

// Duplicate user is client error, other database errors are server errors
Toolkit::test(function (): void {
	$driverException = new class ('Database error') extends AbstractException {

	};

	$duplicate = new UniqueConstraintViolationException($driverException, null);
	$exception = Assert::exception(static fn () => createUser($duplicate), ClientErrorException::class, 'User already exists', 409);
	Assert::same($duplicate, $exception->getPrevious());

	Assert::exception(static fn () => createUser(new DriverException($driverException, null)), ServerErrorException::class, 'Cannot create user', 500);

	Mockery::close();
});
