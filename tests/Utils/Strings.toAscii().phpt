<?php declare(strict_types=1);

/**
 * Test: Nette\Utils\Strings::toAscii()
 */

use Nette\Utils\Strings;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


Assert::same('', Strings::toAscii(''));
Assert::same("a\tb\r\n?", Strings::toAscii("\x00a\tb\r\n\x7F?"));
Assert::same('ZLUTOUCKY KUN oeooo--', Strings::toAscii("\u{17D}LU\u{164}OU\u{10C}K\u{DD} K\u{16E}\u{147} \u{F6}\u{151}\u{F4}o\x2d\u{2013}")); // ŽLUŤOUČKÝ KŮŇ öőôo
Assert::same('Zlutoucky kun', Strings::toAscii("Z\u{30C}lut\u{30C}ouc\u{30C}ky\u{301} ku\u{30A}n\u{30C}")); // Žluťoučký kůň with combining characters
Assert::same('Z `\'"^~?', Strings::toAscii("\u{17D} `'\"^~?"));
Assert::same('"""\'\'\'>><<^', Strings::toAscii("\u{201E}\u{201C}\u{201D}\u{201A}\u{2018}\u{2019}\u{BB}\u{AB}\u{B0}")); // „“”‚‘’»«°
Assert::same('', Strings::toAscii("\u{10000}")); // U+10000
Assert::same('', Strings::toAscii("\u{A4}")); // non-ASCII char
Assert::same('a b', Strings::toAscii("a\u{A0}b")); // non-breaking space
Assert::same('Tarikh', Strings::toAscii("Ta\u{2BE}rikh")); // Taʾrikh
Assert::exception(
	fn() => Strings::toAscii("0123456789\xFF"),
	Nette\Utils\RegexpException::class,
	null,
	PREG_BAD_UTF8_ERROR,
);

if (class_exists('Transliterator') && Transliterator::create('Any-Latin; Latin-ASCII')) {
	Assert::same('Athena->Moskva', Strings::toAscii("\u{391}\u{3B8}\u{3AE}\u{3BD}\u{3B1}\u{2192}\u{41C}\u{43E}\u{441}\u{43A}\u{432}\u{430}")); // Αθήνα→Москва

	Assert::same('b a', Strings::toAscii("\u{628} \u{64E}")); // short string is transliterated whole

	// long run without whitespace is transliterated by pieces
	$start = hrtime(true);
	Assert::same(str_repeat('O', 100_000), Strings::toAscii(str_repeat("\u{3A9}", 100_000))); // Ω
	Assert::true((hrtime(true) - $start) / 1e9 < 5); // quadratic time would take over a minute
	Assert::same(str_repeat('Athena', 500), Strings::toAscii(str_repeat("\u{391}\u{3B8}\u{3AE}\u{3BD}\u{3B1}", 500))); // Αθήνα
	Assert::same('x' . str_repeat('ki', 400), Strings::toAscii('x' . str_repeat("\u{915}\u{93F}", 400))); // piece never ends inside a combining sequence, कि
	Assert::same('x' . str_repeat('ris', 500), Strings::toAscii('x' . str_repeat("r\u{30C}i\u{301}s\u{30C}", 500)));
	Assert::same('e', Strings::toAscii('e' . str_repeat("\u{301}", 100_000)));
}


Assert::same('Ya ya Yu yu', Strings::toAscii("\u{42F} \u{44F} \u{42E} \u{44E}")); // Я я Ю ю
Assert::same('Ae Oe Ue Ss ae oe ue ss', Strings::toAscii("\u{c4} \u{d6} \u{dc} \u{1e9e} \u{e4} \u{f6} \u{fc} \u{df}")); // Ä Ö Ü ẞ ä ö ü ß
