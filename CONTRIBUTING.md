# Contributing

Issues and pull requests are welcome. For a larger change, open an issue first so we can agree on the API.

[`AGENTS.md`](./AGENTS.md) holds the project rules: library invariants and toolchain gotchas. They apply to people as much as to coding agents.

## Development

Requires PHP 8.5 with pcov or Xdebug (for the coverage gate).

```sh
composer install
composer fmt        # format with Mago
composer check      # validate → mago format --check → mago lint → mago analyze + PHPStan max → PHPUnit (100% coverage gate)
composer mutation   # Infection, 100% MSI
composer bench      # PHPBench benchmarks in bench/ (local only); results in docs/reference/performance.md
```

The docs site and the slide deck are separate pnpm projects:

```sh
cd docs && pnpm install && pnpm dev      # VitePress site
cd slides && pnpm install && pnpm dev    # Slidev deck
```

| Tool | Role |
| --- | --- |
| [Mago](https://mago.carthage.software) | formatter, linter (with the PHPUnit integration) and analyzer |
| [PHPStan](https://phpstan.org) | level max with the strict options, including the compile-time tests in `tests/Types/` |
| [PHPUnit](https://phpunit.de) 13 | runtime tests, examples, functor and monad laws (seeded; `RESULT_LAWS_SEED` replays a run) |
| [Infection](https://infection.github.io) | mutation testing |

## Docs site

```sh
cd docs && pnpm install && pnpm dev   # VitePress; code blocks are imported from examples/
```

## Releases

- `ci.yml`: `composer check` on Ubuntu and Windows, plus mutation testing, for every push to `main` and every pull request.
- `release.yml`: runs when a `v*` tag is pushed. It runs `composer check` again and creates the GitHub release with generated notes.
- Packagist reads tags directly from GitHub (via the Packagist GitHub app or webhook), so there's no publish step and no token in CI.

```sh
git tag -s v1.0.0 -m v1.0.0   # on an up-to-date main
git push origin v1.0.0
```

## Pull requests

- `composer check` and `composer mutation` pass.
- Conventional commit messages (`feat:`, `fix:`, `docs:` …). Release notes are generated from them.
- API changes update `docs/reference/api.md`, the guide pages, the agent skill (`skills/result-php`) and, where it applies, an example in `examples/`.
