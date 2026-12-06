# AGENTS.md

`nandordudas/result-php` is a typed `Result<T, E>` library for PHP 8.5, the counterpart of [result-ts](https://github.com/nandordudas/result-ts). The library is `src/`: `Result.php` (the interface), `Ok.php`, `Err.php`, `UnwrapError.php` and `functions.php`. Everything else is tests, examples, tooling or docs. The public API is listed in `docs/reference/api.md` and the design rules are in `docs/guide/`.

## Done means

`composer check` passes. In order:

1. `composer validate --strict`
2. `mago format --check`
3. `mago lint`
4. `mago analyze`
5. PHPStan at level max
6. PHPUnit with **100% line and method coverage** of `src/` (enforced by `scripts/coverage-check.php`; needs pcov or Xdebug)

`composer mutation` (Infection) must keep a **100% MSI**. Every library change needs:

- runtime tests (`tests/*Test.php`)
- compile-time tests (`tests/Types/ResultTypes.php`: `assertType()` calls that only PHPStan checks)
- a law in `tests/LawsTest.php` for a new combinator

Run `composer fmt` before checking.

## Library invariants

- **Expected failure → `Err`, defect → `throw`.** `try_catch()` catches `\Exception` only. `gen()`, `all()` and the methods catch nothing. `UnwrapError` extends `\Error` so `try_catch()` never swallows it. Keep it that way.
- **`Ok` and `Err` implement `Result` with identical signatures.** That's what lets a method be called on an unnarrowed `Result`. Change the interface and both classes together, with the same generic docblocks. The interface is sealed (`@phpstan-sealed Ok|Err`, `@psalm-inheritors Ok|Err`). Don't add an implementation.
- **Immutable**: `final readonly` classes. A method that passes a result through returns `$this`, not a copy (the tests check `assertSame`).
- **`#[\NoDiscard]`** on every method or function whose only effect is its return value. Discarding one on purpose needs `(void)`.
- **Helpers are namespaced snake_case functions** (Mago's naming rule; `try` is reserved, hence `try_catch`). They're autoloaded through `autoload.files`.
- **No runtime dependencies.** `require` holds only `php`.

## Toolchain gotchas

- **Mago doesn't infer a closure's generator types.** A `gen()` closure needs `/** @return Generator<int, Err<E>, mixed, Result<T, F>> */`. PHPStan infers them from the body.
- **PHPStan's discarded-`#[\NoDiscard]` error cannot be ignored.** `tests/NoDiscardTest.php` calls the method through a dynamic name to reach PHP's runtime warning, which is `E_USER_WARNING`, not `E_WARNING`.
- **Inline suppressions**: `// @mago-expect analysis:<code>` / `lint:<code>`, and `@phpstan-ignore <identifier> (reason)`. Every suppression states why. `reportUnmatchedIgnoredErrors` is on.
- **PHPUnit 13**: `expectExceptionMessageIs()` (exact) instead of the deprecated `expectExceptionMessage()`. `TestCase::result()` is final. Use `static::assert*`.
- **Coverage attribution**: tests use `#[CoversClass]` / `#[CoversFunction]`. A test that exercises `Ok` or `Err` must list it, or its lines don't count.
- `vendor/`, `build/`, `composer.lock` (a library doesn't commit it), `.phpunit.cache/` and `infection.log` are not committed.

## Docs (`docs/`)

Plain Markdown, rendered on GitHub. Code in the docs mirrors the runnable files in `examples/`, which `tests/ExamplesTest.php` executes and compares with the expected output. When you change an example, update the README and the guide pages that quote it.

## Commits and releases

- Conventional commits (`feat:`, `fix:`, `docs:`, `build:`, `ci:`, `test:`, `refactor:`). The GitHub release notes are generated from them.
- Release: tag `vX.Y.Z` on `main` and push the tag. `.github/workflows/release.yml` runs `composer check` and creates the GitHub release. Packagist updates through its GitHub webhook. There is no version field in `composer.json`, because the tag is the version.
- Pin every third-party action to a full commit SHA with a version comment (Dependabot updates both). Run `actionlint` and `zizmor .github/workflows` after editing workflows.
