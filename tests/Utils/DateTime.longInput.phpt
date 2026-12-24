<?php declare(strict_types=1);

/**
 * Test: Nette\Utils\DateTime and time linear to the length of input, even without JIT.
 * @phpIni pcre.jit=0
 */

use Nette\Utils\DateTime;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


$start = hrtime(true);
foreach (PHP_VERSION_ID < 80200 ? ['0'] : [' ', '0'] as $char) { // older PHP itself takes quadratic time for spaces
	try {
		@new DateTime('x' . str_repeat($char, 100_000) . 'x'); // @ invalid time triggers a warning or throws an exception
	} catch (Throwable) {
	}
}

Assert::true((hrtime(true) - $start) / 1e9 < 2);
