<?php declare(strict_types=1);

use Nette\Utils\{Process, ProcessTimeoutException};
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


test('output is complete whatever its size', function () {
	$code = '$s = substr(str_repeat("0123456789abcdef\n", 60_000), 0, (int) $argv[1]); fwrite(STDOUT, $s); fwrite(STDERR, strrev($s));';
	$sizes = [0, 1, 4095, 4096, 4097, 8191, 8192, 8193, 65_535, 65_536, 65_537, 1_000_000];
	$processes = array_map(
		fn($size) => Process::runExecutable(getPhpCliBinary(), ['-r', $code, '--', (string) $size], timeout: 20),
		$sizes,
	);

	foreach ($processes as $i => $process) {
		$expected = substr(str_repeat("0123456789abcdef\n", 60_000), 0, $sizes[$i]);
		Assert::same(md5($expected), md5($process->getStdOutput()), "STDOUT of $sizes[$i] bytes");
		Assert::same(md5(strrev($expected)), md5($process->getStdError()), "STDERR of $sizes[$i] bytes");
	}
});

test('large outputs written by turns are read without delays', function () {
	$code = 'for ($i = 0; $i < 20_000; $i++) { fwrite(STDOUT, str_repeat("o", 400)); fwrite(STDERR, str_repeat("e", 400)); }';
	$process = Process::runExecutable(getPhpCliBinary(), ['-r', $code], timeout: 10);
	Assert::same(8_000_000, strlen($process->getStdOutput()));
	Assert::same(8_000_000, strlen($process->getStdError()));
});

test('process passes its STDOUT to another one', function () {
	$code = <<<'XX'
		echo "before\n";
		proc_close(proc_open([PHP_BINARY, '-n', '-r', 'echo "nested\n";'], [['null'], STDOUT, STDERR], $pipes));
		echo "after\n";
		XX;
	$process = Process::runExecutable(getPhpCliBinary(), ['-r', $code], timeout: 20);
	Assert::same("before\nnested\nafter\n", $process->getStdOutput());
});

test('descendant that keeps STDOUT open is not waited for', function () {
	$lock = tempnam(sys_get_temp_dir(), 'process_test_');
	$code = <<<'XX'
		echo 'done';
		$wait = 'for ($i = 0; $i < 100 && is_file($argv[1]); $i++) { usleep(100_000); clearstatcache(); }';
		proc_open([PHP_BINARY, '-n', '-r', $wait, '--', $argv[1]], [['null'], STDOUT, STDERR], $pipes);
		XX;
	$start = microtime(as_float: true);
	$process = Process::runExecutable(getPhpCliBinary(), ['-r', $code, '--', $lock]);
	Assert::same('done', $process->getStdOutput());
	Assert::true(microtime(as_float: true) - $start < 5);
	unlink($lock);
});

test('time limit applies to a process that never stops writing', function () {
	$code = '$end = microtime(true) + 10; while (microtime(true) < $end) { echo "x"; }';
	$start = microtime(as_float: true);
	$process = Process::runExecutable(getPhpCliBinary(), ['-r', $code], timeout: 0.5);
	Assert::exception(fn() => $process->wait(), ProcessTimeoutException::class);
	Assert::true(microtime(as_float: true) - $start < 5);
});
