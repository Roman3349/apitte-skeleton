<?php declare(strict_types = 1);

namespace App\Module\V1;

use Apitte\Core\Annotation\Controller as Apitte;
use Apitte\Core\Exception\Api\ClientErrorException;
use Apitte\Core\Http\ApiRequest;
use App\Domain\Api\Facade\UsersFacade;
use App\Domain\Api\Response\UserResDto;
use App\Model\Exception\Runtime\Database\EntityNotFoundException;
use App\Model\Utils\Caster;
use Nette\Http\IResponse;
use Nette\Utils\Validators;

#[Apitte\Path('/users')]
#[Apitte\Tag('Users')]
class UsersOneController extends BaseV1Controller
{

	// Range of the integer column in PostgreSQL and MariaDB
	private const int MAX_ID = 2147483647;

	private UsersFacade $usersFacade;

	public function __construct(UsersFacade $usersFacade)
	{
		$this->usersFacade = $usersFacade;
	}

	#[Apitte\OpenApi('summary: Get user by email.')]
	#[Apitte\Path('/email')]
	#[Apitte\Method('GET')]
	#[Apitte\RequestParameter(name: 'email', type: 'string', in: 'query', description: 'User e-mail')]
	public function byEmail(ApiRequest $request): UserResDto
	{
		$email = $request->getParameter('email');

		if (!is_string($email)) {
			throw ClientErrorException::create()
				->withMessage('Parameter "email" must be a string')
				->withCode(IResponse::S400_BadRequest);
		}

		try {
			return $this->usersFacade->findOneBy(['email' => $email]);
		} catch (EntityNotFoundException $e) {
			throw ClientErrorException::create()
				->withMessage('User not found')
				->withCode(IResponse::S404_NotFound);
		}
	}

	#[Apitte\OpenApi('summary: Get user by id.')]
	#[Apitte\Path('/{id}')]
	#[Apitte\Method('GET')]
	#[Apitte\RequestParameter(name: 'id', type: 'int', in: 'path', description: 'User ID')]
	public function byId(ApiRequest $request): UserResDto
	{
		$id = $request->getParameter('id');

		if (!Validators::isNumericInt($id)) {
			throw ClientErrorException::create()
				->withMessage('Parameter "id" must be an integer')
				->withCode(IResponse::S400_BadRequest);
		}

		// Such user cannot exist and the database would reject the value
		if ($id < 1 || $id > self::MAX_ID) {
			throw ClientErrorException::create()
				->withMessage('User not found')
				->withCode(IResponse::S404_NotFound);
		}

		try {
			return $this->usersFacade->findOne(Caster::toInt($id));
		} catch (EntityNotFoundException $e) {
			throw ClientErrorException::create()
				->withMessage('User not found')
				->withCode(IResponse::S404_NotFound);
		}
	}

}
