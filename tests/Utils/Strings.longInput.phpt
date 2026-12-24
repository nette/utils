<?php

/**
 * Test: Nette\Utils\Strings and time linear to the length of input, even without JIT.
 * @phpIni pcre.jit=0
 */

declare(strict_types=1);

use Nette\Utils\Strings;
use Tester\Assert;


require __DIR__ . '/../bootstrap.php';


test('run of spaces inside the string', function () {
	$s = 'a' . str_repeat(' ', 50000) . 'a';
	foreach (['trim', 'normalize'] as $method) {
		$start = microtime(true);
		Assert::same($s, Strings::$method("$s "));
		Assert::true(microtime(true) - $start < 2);
	}
});
