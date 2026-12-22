<?php declare(strict_types = 1);

namespace Tests\Cases\E2E\Database;

use App\Bootstrap;
use App\Domain\User\User;
use App\Model\Database\EntityManagerDecorator;
use Contributte\Tester\Toolkit;
use Tester\Assert;

require_once __DIR__ . '/../../../bootstrap.php';

// Entities are lazy loaded by native lazy objects, symfony/var-exporter 8 has no LazyGhost
Toolkit::test(function (): void {
	$container = Bootstrap::boot()->createContainer();

	/** @var EntityManagerDecorator $em */
	$em = $container->getByType(EntityManagerDecorator::class);

	$user = $em->getReference(User::class, 1);

	Assert::same(User::class, $user::class);
	Assert::true($em->isUninitializedObject($user));
});
