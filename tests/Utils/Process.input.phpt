<?php declare(strict_types=1);

use Nette\Utils\Process;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


// Different input types

test('string as input', function () {
	$input = 'Hello Input';
	$process = Process::runExecutable(getPhpCliBinary(), ['-r', 'echo fgets(STDIN);'], stdin: $input);
	Assert::same('Hello Input', $process->getStdOutput());
});

test('stream as input', function () {
	$input = fopen('php://memory', 'r+');
	fwrite($input, 'Hello Input');
	rewind($input);
	$process = Process::runExecutable(getPhpCliBinary(), ['-r', 'echo fgets(STDIN);'], stdin: $input);
	Assert::same('Hello Input', $process->getStdOutput());
});

test('large string input', function () {
	$input = str_repeat('x', 200_000); // larger than a typical OS pipe buffer
	$process = Process::runExecutable(getPhpCliBinary(), ['-r', 'echo strlen(stream_get_contents(STDIN));'], stdin: $input);
	Assert::same('200000', $process->getStdOutput());
});

test('large input of a process that writes output while reading', function () {
	$code = 'while (($s = fread(STDIN, 8192)) !== false && $s !== "") { echo $s; }';
	$input = str_repeat('0123456789', 100_000);
	$process = Process::runExecutable(getPhpCliBinary(), ['-r', $code], stdin: $input);
	Assert::same($input, $process->getStdOutput());

	$stream = fopen('php://memory', 'r+');
	fwrite($stream, 'skipped' . $input);
	fseek($stream, 7);
	$process = Process::runExecutable(getPhpCliBinary(), ['-r', $code], stdin: $stream);
	Assert::same($input, $process->getStdOutput());
});

test('file as input is read from its position and stays open', function () {
	foreach ([0, 10, filesize(__FILE__)] as $position) {
		$file = fopen(__FILE__, 'r');
		Assert::same($position, strlen((string) stream_get_contents($file, $position)));
		$process = Process::runExecutable(getPhpCliBinary(), ['-r', 'echo stream_get_contents(STDIN);'], stdin: $file);
		Assert::same(substr(file_get_contents(__FILE__), $position), $process->getStdOutput());
		Assert::type('resource', $file);
		Assert::exception(
			fn() => $process->writeStdInput('x'),
			Nette\InvalidStateException::class,
			'Cannot write to process: STDIN pipe is closed',
		);
	}
});

test('stream with a filter as input', function () {
	$code = 'echo stream_get_contents(STDIN);';
	$file = tmpfile();
	fwrite($file, base64_encode('Hello Input'));
	foreach (['', 'Hello'] as $read) {
		rewind($file);
		$filter = stream_filter_append($file, 'convert.base64-decode', STREAM_FILTER_READ);
		Assert::same($read, (string) stream_get_contents($file, strlen($read)));
		$process = Process::runExecutable(getPhpCliBinary(), ['-r', $code], stdin: $file);
		Assert::same(substr('Hello Input', strlen($read)), $process->getStdOutput());
		stream_filter_remove($filter);
	}

	set_error_handler(fn() => true); // the refusal must be recognized even when the application handles all errors
	try {
		rewind($file);
		stream_filter_append($file, 'convert.base64-decode', STREAM_FILTER_READ);
		Assert::same('Hello Input', Process::runExecutable(getPhpCliBinary(), ['-r', $code], stdin: $file)->getStdOutput());
	} finally {
		restore_error_handler();
	}

	$stream = fopen('php://filter/read=string.toupper/resource=' . __FILE__, 'r');
	$process = Process::runExecutable(getPhpCliBinary(), ['-r', $code], stdin: $stream);
	Assert::same(strtoupper(file_get_contents(__FILE__)), $process->getStdOutput());
});

test('process reads a pipe that has no end yet', function () {
	$source = proc_open(
		[getPhpCliBinary(), '-r', 'while (true) { echo "tick\n"; usleep(10_000); }'],
		[1 => ['pipe', 'w']],
		$pipes,
	);
	$process = Process::runExecutable(getPhpCliBinary(), ['-r', 'echo fgets(STDIN), fgets(STDIN);'], stdin: $pipes[1]);
	Assert::same("tick\ntick\n", $process->getStdOutput());
	proc_terminate($source);
});

test('input that the process does not read does not block', function () {
	foreach ([4096, 1_000_000] as $size) {
		$process = Process::runExecutable(getPhpCliBinary(), ['-r', 'usleep(100_000); echo "done";'], stdin: str_repeat('x', $size));
		Assert::same('done', $process->getStdOutput());
	}
});

test('invalid input type is rejected before the process starts', function () {
	Assert::exception(
		fn() => Process::runExecutable(getPhpCliBinary(), ['-r', 'sleep(10);'], stdin: false),
		Nette\InvalidArgumentException::class,
		'Input must be string, resource, Process or null, bool given.',
	);
});


// Writing input

test('write input', function () {
	$process = Process::runExecutable(getPhpCliBinary(), ['-r', 'echo fgets(STDIN);'], stdin: null);
	$process->writeStdInput('hello' . PHP_EOL);
	$process->writeStdInput('world' . PHP_EOL);
	$process->closeStdInput();
	Assert::same('hello' . PHP_EOL, $process->getStdOutput());
});

test('writeStdInput() after closeStdInput() throws exception', function () {
	$process = Process::runExecutable(getPhpCliBinary(), ['-r', 'echo fgets(STDIN);'], stdin: null);
	$process->writeStdInput('hello' . PHP_EOL);
	$process->closeStdInput();
	Assert::exception(
		fn() => $process->writeStdInput('world' . PHP_EOL),
		Nette\InvalidStateException::class,
		'Cannot write to process: STDIN pipe is closed',
	);
});

test('writeStdInput() throws exception when stdin is not null', function () {
	$process = Process::runExecutable(getPhpCliBinary(), ['-r', 'echo fgets(STDIN);']);
	Assert::exception(
		fn() => $process->writeStdInput('hello' . PHP_EOL),
		Nette\InvalidStateException::class,
		'Cannot write to process: STDIN pipe is closed',
	);
});
