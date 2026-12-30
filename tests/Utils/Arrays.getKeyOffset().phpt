<?php declare(strict_types=1);

/**
 * Test: Nette\Utils\Arrays::getKeyOffset()
 */

use Nette\Utils\Arrays;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


$arr = [
	'' => 'first',
	0 => 'second',
	7 => 'third',
	1 => 'fourth',
];

Assert::same(3, Arrays::getKeyOffset($arr, '1'));
Assert::same(3, Arrays::getKeyOffset($arr, 1));
Assert::same(2, Arrays::getKeyOffset($arr, 7));
Assert::same(1, Arrays::getKeyOffset($arr, 0));
Assert::same(0, Arrays::getKeyOffset($arr, ''));
Assert::null(Arrays::getKeyOffset($arr, 'undefined'));
Assert::same(1, Arrays::getKeyOffset(['a' => 1, 7 => null], '7'));
Assert::null(Arrays::getKeyOffset($arr, '07'));
