<?php declare(strict_types = 1);

namespace App\Domain\Api\Request;

use Symfony\Component\Validator\Constraints as Assert;

final class CreateUserReqDto
{

	#[Assert\NotBlank]
	#[Assert\Email]
	#[Assert\Length(max: 255)]
	public string $email;

	#[Assert\NotBlank]
	#[Assert\Length(max: 255)]
	public string $name;

	#[Assert\NotBlank]
	#[Assert\Length(max: 255)]
	public string $surname;

	#[Assert\NotBlank]
	#[Assert\Length(max: 255)]
	public string $username;

	#[Assert\NotBlank(allowNull: true)]
	public ?string $password = null;

}
