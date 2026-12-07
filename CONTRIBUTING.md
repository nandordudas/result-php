# Contributing

This is the `php-7.2` branch, a port of the PHP 8.5 library on `main`. Changes to the API and the docs go to `main` first; this branch follows. [`AGENTS.md`](./AGENTS.md) holds the rules for the port.

## Development

Requires PHP 7.2 with pcov or Xdebug (for the coverage gate).

```sh
composer install
composer check      # validate → PHPStan max (bleeding edge) → PHPUnit (100% coverage gate)
```

| Tool | Role |
| --- | --- |
| [PHPStan](https://phpstan.org) 1.12 | level max with bleeding edge and the strict options, including the compile-time tests in `tests/Types/` |
| [PHPUnit](https://phpunit.de) 8.5 | runtime tests, functor and monad laws (seeded; `RESULT_LAWS_SEED` replays a run) |

## CI

`ci.yml` runs `composer check` on PHP 7.2 and 7.4 for every push to `php-7.2` and every pull request against it.

## Pull requests

- `composer check` passes.
- Conventional commit messages (`feat:`, `fix:`, `docs:` …).
- API changes update `README.md` (differences table) and the agent skill (`skills/result-php`).
