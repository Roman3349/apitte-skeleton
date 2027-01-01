<?php declare(strict_types = 1);

namespace App\Domain\Api\Request;

use Symfony\Component\Validator\Constraints as Assert;

final class CreateUserReqDto
{

	// Null byte cannot be stored in PostgreSQL nor hashed by bcrypt
	private const string NULL_BYTE = '/\x00/';

	#[Assert\NotBlank]
	#[Assert\Email]
	#[Assert\Length(max: 255)]
	public string $email;

	#[Assert\NotBlank]
	#[Assert\Length(max: 255)]
	#[Assert\Regex(pattern: self::NULL_BYTE, match: false)]
	public string $name;

	#[Assert\NotBlank]
	#[Assert\Length(max: 255)]
	#[Assert\Regex(pattern: self::NULL_BYTE, match: false)]
	public string $surname;

	#[Assert\NotBlank]
	#[Assert\Length(max: 255)]
	#[Assert\Regex(pattern: self::NULL_BYTE, match: false)]
	public string $username;

	#[Assert\NotBlank(allowNull: true)]
	#[Assert\Regex(pattern: self::NULL_BYTE, match: false)]
	public ?string $password = null;

}
