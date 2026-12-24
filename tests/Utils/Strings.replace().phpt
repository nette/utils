<?php declare(strict_types=1);

/**
 * Test: Nette\Utils\Strings::replace()
 */

use Nette\Utils\Strings;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


class Test
{
	public static function cb()
	{
		return '@';
	}
}

Assert::same('hello world!', Strings::replace('hello world!', '#([E-L])+#', '#'));
Assert::same('#o wor#d!', Strings::replace('hello world!', ['#([e-l])+#'], '#'));
Assert::same('#o wor#d!', Strings::replace('hello world!', '#([e-l])+#', '#'));
Assert::same('@o wor@d!', Strings::replace('hello world!', '#[e-l]+#', fn() => '@'));
Assert::same('@o wor@d!', Strings::replace('hello world!', '#[e-l]+#', Test::cb(...)));
Assert::same('@o wor@d!', Strings::replace('hello world!', ['#[e-l]+#'], Test::cb(...)));
Assert::same('@o wor@d!', Strings::replace('hello world!', '#[e-l]+#', ['Test', 'cb']));
Assert::same('#@ @@@#d!', Strings::replace('hello world!', [
	'#([e-l])+#' => '#',
	'#[o-w]#' => '@',
]));
Assert::same(' !', Strings::replace('hello world!', '#\w#'));
Assert::same(' !', Strings::replace('hello world!', ['#\w#']));

// flags & callback
Assert::same('hell0o worl9d!', Strings::replace('hello world!', '#[e-l]+#', fn($m) => implode('', $m[0]), captureOffset: true));
Assert::same(
	'žl1uťoučk7ý k10ůň!',
	Strings::replace('žluťoučký kůň!', '#[e-l]+#u', fn($m) => implode('', $m[0]), captureOffset: true, utf8: true),
);
Assert::same(
	'žb2',
	Strings::replace('abň', ['#a#', '#ň#'], fn($m) => $m[0][0] === 'a' ? 'ž' : (string) $m[0][1], captureOffset: true, utf8: true),
); // offset in the result of the previous pattern
Assert::same(
	'ž0až3b',
	Strings::replace('aabb', ['#a#', '#b#'], fn($m) => 'ž' . $m[0][1], limit: 1, captureOffset: true, utf8: true),
); // the limit is applied to each pattern
Assert::same(
	'ž1',
	Strings::replace('žb', '#b#', fn(array &$m) => (string) $m[0][1], captureOffset: true, utf8: true),
); // callback may take the match by reference
Strings::replace('hello world!', '#e(x)*#', fn($m) => Assert::null($m[1]), unmatchedAsNull: true);

// utf-8 without modifier
Assert::same('* *', Strings::replace('Россия агрессор', '#\w+#', fn() => '*', utf8: true));
Assert::same('* *', Strings::replace('Россия агрессор', '#\w+#', '*', utf8: true));
Assert::same('* *', Strings::replace('Россия агрессор', ['#\w+#'], '*', utf8: true));
