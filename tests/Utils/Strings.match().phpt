<?php declare(strict_types=1);

/**
 * Test: Nette\Utils\Strings::match()
 */

use Nette\Utils\Strings;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


// not matched
Assert::null(Strings::match('hello world!', '#([E-L])+#'));


// capturing
Assert::same(['hell', 'l'], Strings::match('hello world!', '#([e-l])+#'));

Assert::same(['hell'], Strings::match('hello world!', '#[e-l]+#'));


// options
Assert::same([[' ', 12]], Strings::match('россия - враг', '#\s+#u', PREG_OFFSET_CAPTURE));
Assert::same([[' ', 12]], Strings::match('россия - враг', '#\s+#u', captureOffset: true));

Assert::same([[' ', 6]], Strings::match('россия - враг', '#\s+#u', captureOffset: true, utf8: true));
Assert::same([['р', 8], ['', -1], ['р', 8]], Strings::match('Россия враг', '#(x)?(р)#', captureOffset: true, utf8: true)); // unmatched group
Assert::same(
	[['150 Kč', 4], ['150', 4], ['', -1], ['Kč', 8]],
	Strings::match('daň 150 Kč', '#(\d+)(,\d+)? (Kč)#', captureOffset: true, utf8: true),
); // groups behind an unmatched one
Assert::same(
	[['b', 1], ['b', 1], 'MARK' => 'foo'],
	Strings::match('žb', '#(b)(*MARK:foo)#', captureOffset: true, utf8: true),
); // name of a mark is no group
Assert::same(['e', null], Strings::match('hello world!', '#e(x)*#', unmatchedAsNull: true));
Assert::same(['e', null], Strings::match('hello world!', '#e(x)*#', PREG_UNMATCHED_AS_NULL, utf8: true));

Assert::same(['ll'], Strings::match('hello world!', '#[e-l]+#', offset: 2));

Assert::same(['l'], Strings::match('žluťoučký kůň', '#[e-l]+#u', offset: 2));

Assert::same(['k'], Strings::match('žluťoučký kůň', '#[e-l]+#u', utf8: true, offset: 2));

Assert::same(['žluťoučký'], Strings::match('žluťoučký kůň', '#\w+#', utf8: true)); // without modifier

Assert::same([['k', 7]], Strings::match('žluťoučký kůň', '#[e-l]+#u', captureOffset: true, utf8: true, offset: 2));


// right edge
Assert::same([''], Strings::match('he', '#(?<=e)#', offset: 2));
Assert::same(null, Strings::match('he', '#(?<=x)#', offset: 2));
Assert::same(null, Strings::match('he', '##', offset: 3));
