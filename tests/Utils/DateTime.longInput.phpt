<?php declare(strict_types=1);

/**
 * Test: Nette\Utils\DateTime, DateTimeImmutable and time linear to the length of input, even without JIT.
 * @phpIni pcre.jit=0
 */

use Nette\Utils\{DateTime, DateTimeImmutable};
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


$start = hrtime(true);
foreach ([DateTime::class, DateTimeImmutable::class] as $class) {
	foreach ([' ', '0'] as $char) {
		Assert::exception(
			fn() => new $class('x' . str_repeat($char, 100_000) . 'x'),
			Exception::class,
		);
	}
}

Assert::true((hrtime(true) - $start) / 1e9 < 2);
