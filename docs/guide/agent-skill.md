# AI agent skill

The repository ships an [agent skill](https://agentskills.io) that teaches coding agents (Claude Code, Cursor, Codex, OpenCode, GitHub Copilot) to apply result-php the way this guide does: expected failures vs. defects, enum and class errors, `gen()` with cleanup, boundaries, migration from `try` / `catch`, and a review checklist.

## Install

::: code-group

```sh [skills CLI]
# from GitHub, for the agents you use (see `npx skills add --help`)
npx skills add plumberphp/result-php
```

```sh [Composer]
# the skill is included in the package
composer require plumberphp/result-php
mkdir -p .claude/skills
ln -s ../../vendor/plumberphp/result-php/skills/result-php .claude/skills/result-php
```

:::

The Composer route keeps the skill in sync with the installed library version.

## What it contains

| File | Loaded | Contents |
| --- | --- | --- |
| `SKILL.md` | whenever the agent works with Results | expected failure vs. defect; writing and handling Results; boundaries; review checklist; gotchas |
| `references/api.md` | before using an unfamiliar function or method | every function and method with its behavior, narrowed types, exceptions, analyzer support |
| `references/migration.md` | when converting `try` / `catch` code | edge-first migration steps, before → after, common mistakes |
| `references/recipes.md` | for a matching task | HTTP client with retry, PDO transactions, files, forms and controllers, queues and JSON, state machines |

## Using it

Ask your agent as usual. The skill triggers on Result-related work, for example:

- "Make `find_user` return a Result with typed errors instead of throwing."
- "Migrate the checkout service from try/catch to result-php."
- "Review this PR's error handling."

The skill's code samples are checked with PHPStan and Mago by hand when they change; the runnable code in `examples/` is checked on every build.
