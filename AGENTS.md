# AGENTS.md

`nandordudas/result-php` is a typed `Result<T, E>` library for PHP 8.5, the counterpart of [result-ts](https://github.com/nandordudas/result-ts). The library is `src/`: `Result.php` (the interface), `Ok.php`, `Err.php`, `functions.php`, and `Exception/` (everything the library throws, behind the `ResultException` marker interface). Everything else is tests, examples, benchmarks (`bench/`), tooling or docs. The public API is listed in `docs/reference/api.md` and the design rules are in `docs/guide/`.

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

- **Expected failure → `Err`, defect → `throw`.** `try_catch()` catches `\Exception` only. `gen()`, `all()` and the methods catch nothing. Defects the library throws (`UnwrapError`, `GeneratorError`) extend `\Error` so `try_catch()` never swallows them. Only untrusted-input failures (`Exception\InvalidArgumentException`) are `\Exception`s. Keep it that way, and make every new throwable implement `Exception\ResultException`.
- **`Ok` and `Err` implement every `Result` method and narrow its return type** where the variant knows more: `never` for a method that can only throw, `static` (with `#[NoDiscard]` kept) for one that returns itself, and `Ok<U>` / `Err<F>` for one that builds the same variant. That's what lets a method be called on an unnarrowed `Result` while a narrowed one keeps its precise type (`tests/Types/ResultTypes.php` checks both). Change the interface and both classes together. The interface is sealed (`@phpstan-sealed Ok|Err`, `@psalm-inheritors Ok|Err`). Don't add an implementation.
- **Immutable**: `final readonly` classes. A method that passes a result through returns `$this`, not a copy (the tests check `assertSame`).
- **`#[\NoDiscard]`** on every method or function whose only effect is its return value. Discarding one on purpose needs `(void)`.
- **Helpers are namespaced snake_case functions** (Mago's naming rule; `try` is reserved, hence `try_catch`). They're autoloaded through `autoload.files`.
- **Callbacks whose return value is ignored** (`inspect`, `inspectErr`) are typed `callable(T): mixed`, not `void`: PHPStan rejects a value-returning arrow function where `callable(): void` is declared.
- **Template defaults** (`@template E = never`) keep inference total where an argument can't show a parameter (`from_array()` with an Ok-only shape). Both analyzers support them.
- **No runtime dependencies.** `require` holds only `php`. An example may use a `require-dev` package (`examples/state-machine.php` uses `nandordudas/state-machine`), the library never.

## Toolchain gotchas

- **Mago doesn't infer a closure's generator types.** A `gen()` closure needs `/** @return Generator<int, Err<E>, mixed, Result<T, F>> */`. PHPStan infers them from the body.
- **PHPStan's discarded-`#[\NoDiscard]` error cannot be ignored.** `tests/NoDiscardTest.php` calls the method through a dynamic name to reach PHP's runtime warning, which is `E_USER_WARNING`, not `E_WARNING`.
- **Inline suppressions**: `// @mago-expect analysis:<code>` / `lint:<code>`, and `@phpstan-ignore <identifier> (reason)`. Every suppression states why. `reportUnmatchedIgnoredErrors` is on.
- **PHPUnit 13**: `expectExceptionMessageIs()` (exact) instead of the deprecated `expectExceptionMessage()`. `TestCase::result()` is final. Use `static::assert*`.
- **Coverage attribution**: tests use `#[CoversClass]` / `#[CoversFunction]`. A test that exercises `Ok` or `Err` must list it, or its lines don't count.
- `vendor/`, `build/`, `composer.lock` (a library doesn't commit it), `.phpunit.cache/` and `infection.log` are not committed.

## Docs site (`docs/`, VitePress → GitHub Pages)

- A separate Node project: `docs/package.json` and `docs/pnpm-lock.yaml` (`cd docs && pnpm install && pnpm dev`). Nothing Node-related lives at the repository root, and `docs/` is `export-ignore`d from the Composer archive.
- Code on the site is imported from `examples/*.php` with `<<< @/../examples/file.php#region` (`// #region name` … `// #endregion name` markers). `tests/ExamplesTest.php` runs every example and compares its output, so the docs can't drift. After editing an example, check its regions and the README, which quotes the examples literally.
- In frontmatter (home page hero and features), write generics as `&lt;T, E&gt;`, or VitePress drops them as HTML.
- Examples each have their own sub-namespace (`NandorDudas\Result\Examples\Http`, …): the analyzers see all of `examples/` at once, so class names would collide. A new example needs an entry in `tests/ExamplesTest.php` and, when it's a recipe, a page in `docs/recipes/` and the sidebar.
- In examples and docs, narrow with `$r->isErr()` / `$r->isOk()`, not `instanceof`: PHPStan narrows `instanceof Ok` to `Ok<mixed>`, and Mago types an `Err`'s error as `T`. Use `gen()` only where it pays off (several dependent steps, cleanup on every exit); early returns and `andThen` read better in PHP for the rest.
- Diagrams are made with archify: the JSON sources are in `docs/diagrams/`, the HTML is in `docs/public/diagrams/` (embedded with `<ArchifyDiagram name="…">`), and `docs/result-flow-{light,dark}.svg` is the README export. Source references are pinned to `meta.repository.revision`; after moving code they point to, update the lines and the revision, and run `finalize` again.
- The home page's magic-move steps are `docs/.vitepress/theme/magic-move/*.php` (first line: `// caption`). They're tokenized at build time by `magic-move.data.ts` and aren't executed, so keep them consistent with `examples/parse-config.php`.
- `.github/workflows/docs.yml` builds on pushes to `main` that touch `docs/`, `examples/` or `slides/` and deploys to https://nandordudas.github.io/result-php/. `pnpm build` fails on dead links.

## Agent skill (`skills/result-php`)

- Ships in the Composer archive (not `export-ignore`d) and is linked into `.claude/skills/` for this repo. Keep `SKILL.md` and `references/` in sync with API changes, and run any changed code sample through PHPStan and Mago against the library before committing.

## Slides (`slides/`, Slidev)

- Another separate Node project (`cd slides && pnpm install && pnpm dev`). `pnpm build` writes into `docs/.vitepress/dist/slides/`, so it runs after the docs build, and the deck is published at https://nandordudas.github.io/result-php/slides/.
- Hash routing (`routerMode: hash`) because GitHub Pages has no SPA fallback. Fonts are self-hosted (`fonts.provider: none`, imported in `styles/index.ts`).
- Code steps use Slidev's ```` ```md magic-move ```` blocks. Diagram slides embed the deployed archify HTML by absolute URL, so they're empty until the docs are deployed.
- Keep the numbers on the performance slide in sync with `docs/reference/performance.md`.

## Benchmarks (`bench/`)

- PHPBench, run with `composer bench` (config in `phpbench.json`: OPcache on, JIT off). Local only, never in CI. Mago and PHPStan check `bench/` like the rest.
- Compare styles fairly: every subject in a class does the same work (same checks, same objects built), and the throwing style never touches `Result`. Loop with `for`, not `range()`, inside timed code.
- Exception cost grows with the call stack, so failure benchmarks run under `CallStack::depths()` (0, 25 and 50 extra frames).
- `docs/reference/performance.md` quotes the numbers. Re-run and update it when a benchmark or a hot path in `src/` changes.

## Commits and releases

- Conventional commits (`feat:`, `fix:`, `docs:`, `build:`, `ci:`, `test:`, `refactor:`). The GitHub release notes are generated from them.
- Release: tag `vX.Y.Z` on `main` and push the tag. `.github/workflows/release.yml` runs `composer check` and creates the GitHub release. Packagist updates through its GitHub webhook. There is no version field in `composer.json`, because the tag is the version.
- Pin every third-party action to a full commit SHA with a version comment (Dependabot updates both). Run `actionlint` and `zizmor .github/workflows` after editing workflows.
