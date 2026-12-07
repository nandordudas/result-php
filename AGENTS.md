# AGENTS.md

This is the `php-7.2` branch of `nandordudas/result-php`: a port of the PHP 8.5 library on `main` for code bases stuck on PHP 7.2 (first user: LogAn). Same namespace and public API. The library is `src/`: `Result.php` (the interface), `Ok.php`, `Err.php`, `functions.php`, and `Exception/` (everything the library throws, behind the `ResultException` marker interface). `README.md` lists what differs from 8.5.

`docs/` and `slides/` describe the 8.5 version and are built from `main` only; don't edit them here. There are no examples, benchmarks, Mago or Infection on this branch.

## Done means

`composer check` passes, on PHP 7.2:

1. `composer validate --strict`
2. PHPStan 1.12 at level max with bleeding edge
3. PHPUnit 8.5 with **100% line and method coverage** of `src/` (enforced by `scripts/coverage-check.php`; needs pcov or Xdebug)

Every library change needs runtime tests (`tests/*Test.php`), compile-time tests (`tests/Types/ResultTypes.php`: `assertType()` calls that only PHPStan checks) and, for a new combinator, a law in `tests/LawsTest.php`. A fix that also applies to `main` goes to `main` first, then is ported here.

## Library invariants

- **PHP 7.2 syntax only**: no arrow functions, named arguments, enums, `readonly`, `match`, union/`mixed`/`never`/`static` types, constructor promotion, typed properties, trailing commas in calls, `JSON_THROW_ON_ERROR`, attributes. `composer.json` pins `config.platform.php` to 7.2 so dependencies can't drift.
- **Expected failure → `Err`, defect → `throw`.** `try_catch()` catches `\Exception` only. `gen()`, `all()` and the methods catch nothing. Defects the library throws (`UnwrapError`, `GeneratorError`) extend `\Error`. Only untrusted-input failures (`Exception\InvalidArgumentException`) are `\Exception`s. Every new throwable implements `Exception\ResultException`.
- **Native return types are the interface's** (PHP 7.2 has no covariant returns): `Result` or none. The variants narrow them in PHPDoc instead: `@return never` for a method that only throws, `@return static` for one that returns `$this`, `Ok<U>` / `Err<F>` for one that builds the same variant. `tests/Types/ResultTypes.php` checks both the narrowed and the unnarrowed types. Change the interface and both classes together, and don't add an implementation.
- **Immutable**: `final` classes whose public `$value` / `$error` carry `@readonly`. PHPStan's bleeding edge rejects writes outside the class; PHP doesn't, so never assign them. A method that passes a result through returns `$this` (the tests check `assertSame`).
- **Errors are classes**: an interface per error family, a `final class` per case. `catch()` takes a class or interface name (`instanceof`).
- **Helpers are namespaced snake_case functions** (`try_catch`, because `try` is reserved), autoloaded through `autoload.files`.
- **No runtime dependencies.** `require` holds only `php`.

## Toolchain gotchas

- **`@covers` with these names**: functions are case-insensitive, so `@covers \NandorDudas\Result\Ok` resolves to the *function* `ok()` and the class gets no coverage. Use `@covers \NandorDudas\Result\Ok::<public>` for the classes and `@covers \NandorDudas\Result\ok` (no `::`) for the functions.
- **PHPStan 1.x has no sealed interfaces.** `@phpstan-sealed` is unknown, and a union `Ok|Err` left by an `if` without `else` doesn't narrow on a second `isOk()` / `isErr()`. Narrow once and return early.
- **No `#[\NoDiscard]`**: a discarded result is silently lost. `@phpstan-pure` would make PHPStan report "call on a separate line has no effect", but the methods aren't pure (they run callbacks), so it isn't used.
- **PHPUnit 8.5**: `@dataProvider` / `@covers` annotations, `expectExceptionMessage()` (substring match). Use `static::assert*`.
- The local `logan` stack has a PHP 7.2 image: `docker run --rm -v "$PWD":/s -w /s --entrypoint php localstack-logan:latest vendor/bin/phpunit`.
- `vendor/`, `build/`, `composer.lock` and `.phpunit.cache/` are not committed.

## Agent skill (`skills/result-php`)

- The 7.2 version of the skill: same rules as `main`'s, 7.2 syntax and class errors. Keep `SKILL.md` and `references/` in sync with API changes, and lint every changed code sample on PHP 7.2 and run it through PHPStan before committing.

## Commits and releases

- Conventional commits (`feat:`, `fix:`, `docs:`, `build:`, `ci:`, `test:`, `refactor:`).
- Consumers require `dev-php-7.2` from the VCS repository, and their lock file pins the commit. There are no tags on this branch yet: `main` owns the `v1.x` line, so a 7.2 tag line needs its own scheme first.
- Pin every third-party action to a full commit SHA with a version comment. Run `actionlint` and `zizmor .github/workflows` after editing workflows.
