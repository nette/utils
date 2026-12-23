<?php declare(strict_types=1);

use Nette\Utils\{Helpers, Process};
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


// Environment variables

// curl in PHP 8.5+ on Windows does not start without SystemRoot
$required = Helpers::IsWindows ? ['SystemRoot' => getenv('SystemRoot')] : [];

test('environment variables', function () use ($required) {
	$process = Process::runExecutable(getPhpCliBinary(), ['-r', 'echo getenv("TEST_VAR");'], env: ['TEST_VAR' => '123'] + $required);
	Assert::same('123', $process->getStdOutput());
});

test('no environment variables', function () use ($required) {
	$process = Process::runExecutable(getPhpCliBinary(), ['-r', 'echo !getenv("PATH") ? "ok" : "no";'], env: $required);
	Assert::same('ok', $process->getStdOutput());
});

test('parent environment variables', function () {
	$process = Process::runExecutable(getPhpCliBinary(), ['-r', 'echo getenv("PATH") ? "ok" : "no";']);
	Assert::same('ok', $process->getStdOutput());
});
