# Utils internals

`nette/utils` is mostly self-explanatory static helpers — their behavior is clear
from signatures and does not belong here. This file is the thin "conventions &
traps" layer: the few facts that are expensive to rediscover, plus two genuine
engines (`Finder` and `Process`) that warrant their own sections.

## Conventions & traps (per subsystem)

### Arrays vs Iterables: eager array vs lazy Generator

Two parallel APIs with the **same method names** but a hard dividing line that is
itself the invariant:

- `Arrays::*` operate on native arrays, are **eager**, and return arrays.
- `Iterables::*` operate on any `iterable`, are **lazy**, and often return a
  **`Generator`**.

The trap: `Arrays::map` gives you a re-usable array; `Iterables::map` gives you a
**single-use, non-rewindable** Generator — iterate it twice and the second pass
throws an exception. Some `Arrays` methods still accept `iterable` inputs, which
blurs the line (a standing cleanup, `arrays-deprecace-iterable`). When an agent
needs a value it can traverse more than once, it must not hand back an
`Iterables` result.

### Strings: UTF-8 assumed, extensions required

`Strings` assumes **valid UTF-8** input and leans on PHP extensions, but crucially
**not uniformly** — some methods hard-fail without their extension, others degrade:

- **Hard requirements (no guard, fatal if missing):** `lower`/`upper` (and
  therefore `compare`, which lower-cases) need `mbstring`; `toAscii` (and thus
  `webalize`, which calls it) throws `NotSupportedException` without `intl`;
  `chr`/`ord`/`reverse` throw without `iconv`.
- **Graceful degradation:** `normalize`/`compare` skip NFC when `intl`'s
  `Normalizer` is absent; `length`/`substring` fall back `mbstring`→`iconv`.
- Inside `toAscii`, `iconv` is used only **opportunistically** (per `ICONV_IMPL`),
  never as the primary transliteration path — a common misconception.

There is also a latent `mb_*` vs `preg_*` (PCRE `u` mode) inconsistency to watch.
These are the "works on my machine, breaks in that container" facts.

**Regex failures are escalated, never signalled by return value.** Every regex
API (`match`, `matchAll`, `replace`, `split`) funnels through `Strings::pcre()`,
which converts both compile-time and run-time PCRE failures into
`RegexpException` — deliberately, because `preg_last_error()` and the `false`
return are unreliable ("liars"). Consequence of the `u` modifier: an invalid
UTF-8 *subject* throws `RegexpException` at runtime; this is how the "assumes
valid UTF-8" contract actually manifests.

**Time must stay linear even without PCRE JIT.** The methods get text from
visitors (nette/forms passes every single-line field through `trim()`), so no
pattern may try a run of characters again from each of its positions, as
`[...]+$` does: 40 000 spaces took 10 s. That is the purpose of `(*SKIP)` in
`trim()`, `normalize()` and the relative-time pattern of `DateTime` and
`DateTimeImmutable`. JIT hides the problem, therefore the `*.longInput.phpt` tests
run without it. For the same reason `toAscii()` gives ICU a string over
500 characters in pieces that never start with a combining mark; a shorter one
goes whole, because the transliteration of some scripts depends on the context.
The exception is `normalize()` and `compare()` on a long run of different combining
marks: Unicode normalization has to sort them and `Normalizer` does it in quadratic
time. That is accepted and documented, not a defect to be worked around.

### Json: silently different defaults than native json_*

- `decode()` always adds **`JSON_BIGINT_AS_STRING`** — an integer exceeding
  `PHP_INT_MAX` quietly decodes as a *string*, not a float. The classic
  "works here, breaks there" fact of this class.
- `decode()` returns `stdClass` by default (`forceArrays: true` for arrays);
  `encode()` defaults to `JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES`
  (unlike bare `json_encode`), plus `JSON_PRESERVE_ZERO_FRACTION`.
- Both throw `JsonException` instead of returning `false`/`null`.

### Html: attribute magic that collides with real methods

`Html` sets attributes through **magic** (`__set`, `__call`) with `set`/`get`/`add`
prefixes and a prefix-less form, so `$el->href('x')`, `$el->href = 'x'`, and
`$el->setHref('x')` all set the `href` attribute. The trap: a few names are
**real methods, not attribute setters** — `setText`, `setHtml`, `setName`, etc. —
so `$el->setTitle(...)` sets an attribute but `$el->setText(...)` calls the method.
`Html::el(null)` builds a **nameless element** that renders only its children (no
surrounding tag); `Html::fragment(...$children)` creates one pre-filled — it
**escapes plain strings** (the opposite default to `addHtml()`; `HtmlStringable`
children pass through raw, nulls are skipped). The instance counterpart
`$el->add(...$children)` appends children with the same semantics.

`Html::text()` and `Html::html()` are static factories (escaped text / raw HTML,
successors of deprecated `fromText()`/`fromHtml()`) implemented via `__callStatic`,
**deliberately not as real static methods**: a real static would also be found for
instance calls (`$el->text('x')`) and silently shadow `__call`. With no real method,
PHP routes static calls to `__callStatic` (factory) and instance calls to `__call`,
which triggers a deprecation warning for `text`/`html` (exception in the next major).
Beware the PHP context leak: `Html::text()` written *inside* an instance method of
`Html` or a subclass runs in object context and lands in `__call` too — the guard
catches that as well.

### Image: two color representations on opposite scales

A color is either an `ImageColor` object or a legacy GD array, and the two use
**inverted transparency scales** — the classic trap here: the GD array's `alpha`
runs 0–127 while `ImageColor`'s `opacity` runs 0–1 (opposite direction). `Image`
requires `ext-gd`.

### FileSystem: destructive by default

The defaults are the opposite of cautious POSIX habits:

- `copy()` and `rename()` **overwrite by default** (`$overwrite = true`); pass
  `false` to get the guard.
- Copying a directory over an existing one **first deletes the target's current
  contents**, then copies — it is a replace, not a merge.
- `delete()` is **recursive** on directories and silently succeeds when the path
  does not exist.
- `write()`, `copy()` and `rename()` auto-create missing parent directories.

All failures throw `IOException` (via `@` escalated to exception), never return
`false`.

### DateTime: mutable, against modern expectations

`Nette\Utils\DateTime` extends **mutable `\DateTime`**, not `DateTimeImmutable`
— `modify()` and setters change the instance in place. Do not pass it around
assuming value semantics. `from()` accepts a timestamp (int), a string, or any
`DateTimeInterface`.

### SmartObject / event magic

`SmartObject` provides strict property access; it **still** dispatches
`$obj->onEvent(...)` by iterating an `$onEvent` array of callbacks via `__call`
(when the property is recognized as an `event`) — magic invisible to IDEs and
static analysis. `Arrays::invoke($obj->onEvent, ...)` is the explicit, analyzable
equivalent that has not replaced it.

### CachingIterator does not cache generators

Counterintuitively, `Iterators\CachingIterator` does **not** make a `Generator`
re-iterable (it is constructed with SPL flags that omit full caching). To iterate
an arbitrary `iterable` more than once, use `Iterables::memoize()`, which wraps it
so repeated traversal replays recorded items.

### Type: immutable value object over the PHP type system

`Type` is an **immutable** value object modelling PHP's union / intersection / DNF
types; it replaced the removed `Reflection::get*Type()` helpers and is the pattern
to follow for similar value objects. Nothing mutates it after construction.

## Finder: the one real engine

`Finder` is the only non-thin subsystem. Its search is an **emergent two-stage
model** you only see by tracing `buildPlan` → `splitRecursivePart` →
`buildPattern` → `traverseDir`:

- **glob does the fixed prefix, manual traversal does the `**`.** Because native
  `glob()` has no `**` wildcard, `splitRecursivePart` cuts each mask at the first
  `**` segment: the part before becomes a `glob()` base (which resolves `*`, `?`,
  `[...]`), the part after becomes a regex applied while walking directories
  (`traverseDir`). This split is the core of the engine.
- **The mask drives recursion.** A `**` segment anywhere in the mask makes the
  search recursive, with `in()` as well. A segment-initial `**` not followed by
  a slash is expanded zsh-style (`GLOB_STAR_SHORT`) in `addMask`: `test/**` ≡
  `test/**/*`, `**.c` ≡ `**/*.c`. `from()` remains a shortcut: it merely appends
  `/**` to the location, so `from('dir')` ≡ `in('dir/**')`.
- **A trailing slash means directories only** — `find('test/**/')` yields only
  directories; in `findFiles()` a trailing slash is an error.
- **Mask grammar → regex** (`buildPattern`): `**/`→`(.+/)?`, `*`→`[^/]*` (never
  crosses `/`), `?`→`[^/]`, `[...]`/`[!...]` character classes. Anchoring is the
  subtle bit: a `./` prefix anchors to the **search root** (`^`), otherwise the
  pattern may match at **any segment boundary** (`(?:^|/)`). **Case sensitivity is
  platform-dependent** — the `i` flag is added only on Windows (`Helpers::IsWindows`),
  so identical code is case-sensitive on Linux and insensitive on Windows.
- **`exclude()` speaks the same grammar** — the mask body goes through the same
  globstar expansion and `buildPattern` (so `./` anchoring, `[...]` classes and
  inner `**` work), and a **trailing marker** decides the scope: none = exclude
  the entry anywhere, `/` = directories only (with contents), `/*` and `/**` =
  contents while keeping the directory itself (implemented as a descent filter,
  so excluded subtrees are never traversed). Absolute paths, a leading `/` and
  `../` are **deprecated**: today they are stripped or never match; a future
  version will interpret them as real absolute/outside paths.
- **Paths stay native.** User-supplied paths (masks, `in()`, `from()`,
  `append()`) are kept verbatim and traversal appends the platform separator, so
  output may mix separators on Windows; the only conversion is a one-way
  `unixSlashes()` when a relative path is matched against a pattern. Do not
  reintroduce normalize-in/convert-out — it corrupts `\` in POSIX file names and
  `protocol://` paths.
- **Filter results are memoized per file.** `proveFilters` caches each filter's
  outcome by `spl_object_id` within a single file's evaluation, so a closure used
  as both a `descentFilter` and a `filter` (as `exclude` does) is not evaluated
  twice.
- **Descent vs result filters are different gates.** `descentFilters` decide
  whether traversal enters a subdirectory; `filters` decide whether an entry is
  yielded. `childFirst` flips pre-order to post-order. On Windows, symlink entries
  are classified by their **target**.

## Process: the second engine

`Process` is a stateful wrapper over `proc_open` (the only other non-thin
subsystem). Its traps are behavioral, not structural:

- **Two entry points differ by shell involvement.** `runExecutable()` takes an
  argv array — the shell is never involved, no escaping, no injection.
  `runCommand()` hands the string to `/bin/sh` / `cmd.exe` — never pass unescaped
  user input to it.
- **The default `$timeout` is 60 s, not unlimited.** It is enforced only while
  waiting for or reading the process (`wait`, `consume*`); on expiry the process
  is terminated and `ProcessTimeoutException` thrown.
- **All result getters block.** `wait()`, `getExitCode()`, `isSuccess()`,
  `ensureSuccess()`, `getStdOutput()`/`getStdError()` wait for completion. The
  incremental API is `consumeStdOutput()`/`consumeStdError()`: poll them
  `while ($p->isRunning())`, then call **once more after the loop** for the tail
  produced just before exit.
- **Output capture is decided at construction.** `null` target → captured into a
  memory buffer; string → file; caller resource → redirect (must be backed by a
  real OS file descriptor, not `php://memory`); `false` → discard. The `get*` /
  `consume*` readers throw `InvalidStateException` when that stream was not
  captured.
- **`__destruct` kills a still-running process** — dropping the last reference
  terminates the child. `terminate()` is untrappable by design: SIGKILL on POSIX
  (so the following `proc_close()` cannot hang), `taskkill /F /T` on Windows.
- **Piping transfers pipe ownership and is POSIX-only.** Passing a `Process` as
  `$stdin` hands over the source's STDOUT pipe — the source can no longer read
  its own output — and throws `NotSupportedException` on Windows.
- **`$stdin` never waits for the child, `writeStdInput()` does.** A string up to
  4 KB fits into the pipe, a file or a pipe is handed over and the child reads it
  itself. It moves the position of the descriptor but not the one PHP keeps, so
  `ftell()` does not change and handing the same file over again starts from the
  beginning. Only a longer string and a stream that cannot
  be handed over (memory, HTTP, a partly read file, a stream with a filter) are
  copied to a `tmpfile()` first; the child starts after the whole stream is read.
  Writing them to the pipe would deadlock with a child that fills its own output
  meanwhile, and the timeout is not checked during a write. A large chunk passed
  to `writeStdInput()` can still block this way. PHP does not tell whether a stream
  has a filter: `proc_open()` refuses it, and the refused call moves the position of
  a partly read file, which is why such a file is copied without trying.
- **Every read drains both outputs, for a limited time.** A process that fills
  the pipe nobody reads stops, so `isRunning()` reads them as well, otherwise a
  loop asking only that would never end, and `consumeStdOutput()` reads STDERR
  too. After data arrive, `drainPipes` watches the pipes for a moment instead of
  sleeping: a pipe on Windows holds about 4 KB, a writing process refills it in
  microseconds, but a sleep takes about 15 ms there. `MaxDrainTime` interrupts
  it, otherwise endless output would postpone the timeout.
- **Only what is waiting in a pipe is read, on Windows by `fstat()`.** PHP cannot
  make a pipe non-blocking there. `fstat()` returns the waiting bytes as the file
  size (`getWaitingBytes`), in all supported PHP versions, but Microsoft does not
  guarantee it for pipes. If it failed, the read would block and the timeout
  would not be enforced; if it returned 0 although data are waiting, the output
  would be lost. Only the tests on Windows detect that.
- **`fstat()` does not count what PHP has already taken from the pipe** into the
  buffer of the stream, hence the added `unread_bytes`. Without them the end of
  the output gets lost.
- **The output ends with the process, not with the pipe.** A descendant that
  inherited STDOUT may keep the pipe open; it is not waited for and what it writes
  later is not captured.
- **Captured output must stay a pipe.** In a temporary file it gets overwritten
  when the process passes its STDOUT to `proc_open()`, which moves the shared
  position back; a `['socket']` descriptor can lose the whole output when the
  process ends (seen on Windows with PHP 8.2 to 8.6). `stream_select()` reports
  every pipe on Windows as ready before PHP 8.5, and since then it sleeps about
  15 ms when none is (php/php-src#25763).

## Navigation map

| Concern | Where |
|---|---|
| Eager/lazy divide | `Arrays` vs `Iterables` |
| UTF-8 + extension needs | `Strings` |
| Regex failure escalation | `Strings::pcre` |
| Big-int decode, encode defaults | `Json` |
| Destructive-by-default file ops | `FileSystem::copy`, `rename`, `delete` |
| Mutable date-time | `DateTime` |
| Attribute magic vs real methods | `Html::__call`, `__set` |
| Color scale trap | `Image`, `ImageColor` |
| Re-iteration | `Iterables::memoize` (not `CachingIterator`) |
| Search plan, `**` split | `Finder::buildPlan`, `splitRecursivePart`, `buildPattern` |
| Exclude markers, deprecations | `Finder::exclude` |
| Traversal, descent vs result filters | `Finder::traverseDir`, `proveFilters` |
| Shell vs no-shell process start | `Process::runCommand` vs `runExecutable` |
| Blocking vs incremental output reads | `Process::getStdOutput` vs `consumeStdOutput` |
| Capture targets | `Process::createOutputDescriptor` |
| Reading of captured output, platform divergence | `Process::drainPipes`, `readFromPipe`, `getWaitingBytes` |
