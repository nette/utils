<?php declare(strict_types=1);

/**
 * Test: Nette\Utils\Strings and time linear to the length of input, even without JIT.
 * @phpIni pcre.jit=0
 */

use Nette\Utils\Strings;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


function assertFast(Closure $function): void
{
	$start = hrtime(true);
	$function();
	Assert::true((hrtime(true) - $start) / 1e9 < 2);
}


test('run of spaces inside the string', function () {
	$s = 'a' . str_repeat(' ', 50_000) . 'a';
	assertFast(fn() => Assert::same($s, Strings::trim(" $s ")));
	assertFast(fn() => Assert::same($s, Strings::normalize("$s ")));
});
