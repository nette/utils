<?php declare(strict_types=1);

/**
 * TEST: Output is complete even if Windows does not tell how many bytes are waiting in the pipe.
 */

namespace Nette\Utils;

use Tester\{Assert, Environment};

require __DIR__ . '/../bootstrap.php';


/** Replaces the native function in class Process. */
function fstat(): bool
{
	FstatCounter::$calls++;
	return false;
}


class FstatCounter
{
	public static int $calls = 0;
}


if (!Helpers::IsWindows) {
	Environment::skip('Requires Windows.');
}


$process = Process::runExecutable(
	getPhpCliBinary(),
	['-r', 'for ($i = 1; $i <= 50_000; $i++) { echo "$i\n"; } fwrite(STDERR, "error");'],
	timeout: 10,
);
Assert::same(implode("\n", range(1, 50_000)) . "\n", $process->getStdOutput());
Assert::same('error', $process->getStdError());
Assert::true(FstatCounter::$calls > 0);
