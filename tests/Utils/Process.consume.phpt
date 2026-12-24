<?php declare(strict_types=1);

use Nette\Utils\Process;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


/**
 * Reads the output incrementally: polls while the process runs, then reads the final chunk.
 * The fixture flushes one byte every 50 ms and we poll every 20 ms, so the data reliably
 * arrives in several chunks rather than all at once.
 * @return string[]  the non-empty chunks in the order they were received
 */
$drain = function (Process $process, callable $consume): array {
	$chunks = [];
	do {
		usleep(20_000);
		if (($chunk = $consume($process)) !== '') {
			$chunks[] = $chunk;
		}
	} while ($process->isRunning());

	if (($chunk = $consume($process)) !== '') { // the part produced after the process finished
		$chunks[] = $chunk;
	}
	return $chunks;
};


test('incremental output consumption', function () use ($drain) {
	$process = Process::runExecutable(getPhpCliBinary(), ['-f', __DIR__ . '/fixtures.process/incremental.php', 'stdout']);
	$chunks = $drain($process, fn(Process $p) => $p->consumeStdOutput());

	Assert::same('helloworld', implode($chunks));
	Assert::true(count($chunks) > 1, 'output should arrive in several chunks');
	Assert::same('', $process->consumeStdOutput());
	Assert::same('helloworld', $process->getStdOutput());
});

test('incremental error output consumption', function () use ($drain) {
	$process = Process::runExecutable(getPhpCliBinary(), ['-f', __DIR__ . '/fixtures.process/incremental.php', 'stderr']);
	$chunks = $drain($process, fn(Process $p) => $p->consumeStdError());

	Assert::same('hello' . PHP_EOL . 'world' . PHP_EOL, implode($chunks));
	Assert::true(count($chunks) > 1, 'error output should arrive in several chunks');
	Assert::same('', $process->consumeStdError());
	Assert::same('hello' . PHP_EOL . 'world' . PHP_EOL, $process->getStdError());
});

test('large output is consumed whole', function () use ($drain) {
	$process = Process::runExecutable(getPhpCliBinary(), ['-r', 'for ($i = 1; $i <= 100_000; $i++) { echo "$i\n"; }'], timeout: 10);
	$chunks = $drain($process, fn(Process $p) => $p->consumeStdOutput());
	Assert::same(implode("\n", range(1, 100_000)) . "\n", implode($chunks));
});

test('a process filling the output that is not consumed does not block', function () use ($drain) {
	$process = Process::runExecutable(getPhpCliBinary(), ['-r', 'fwrite(STDERR, str_repeat("x", 200_000)); echo "done";'], timeout: 10);
	Assert::same('done', implode($drain($process, fn(Process $p) => $p->consumeStdOutput())));
	Assert::same(200_000, strlen($process->consumeStdError()));

	$process = Process::runExecutable(getPhpCliBinary(), ['-r', 'echo str_repeat("x", 200_000); fwrite(STDERR, "done");'], timeout: 10);
	Assert::same('done', implode($drain($process, fn(Process $p) => $p->consumeStdError())));
	Assert::same(200_000, strlen($process->consumeStdOutput()));
});


// TODO: Process::run() and Process::ensure() convenience methods
