# State machine

A document workflow run by [nandordudas/state-machine](https://github.com/nandordudas/statemachine), behind a `Result`. When the machine refuses an event, the caller gets an `Err` with the reasons to show the user.

## Highlights

- **A refusal is an expected failure.** The user clicked something they shouldn't have, or a guard said no. `transition()` calls `tryTransition()`, which reports a refusal instead of throwing, and turns it into `Result<S, Refused>`. `S` is your state enum (`stateAs()`), and `Refused` carries the event, the state and the machine's `Blocker`s.
- **Defects still throw.** A failing hook or a concurrent write isn't a refusal: the state machine throws, and so does `transition()`.
- **Guards explain themselves.** `because()` gives a guard a message and a code, so `Refused::reasons()` reads "Only editors can publish." rather than a generic "guard rejected".
- **The state lives on the entity.** `CallbackStore` reads and writes `Document::$status`, a plain string as it comes from a database column.
- **Steps chain with `andThen()`.** `submit_and_publish()` stops at the first refusal. Events applied before it stay applied (in the output, the post stays in review), so run both steps in a [database transaction](database.md) when they must happen together.

## The bridge

<<< @/../examples/state-machine.php#bridge

## The workflow

<<< @/../examples/state-machine.php#document

<<< @/../examples/state-machine.php#usage

## Output

```text
Release notes: PUBLISH refused in draft: Event "PUBLISH" cannot be handled in state "draft".
Release notes: SUBMIT refused in draft: An empty document cannot be submitted.
Blog post: PUBLISH refused in review: Only editors can publish.
Blog post is now review
Blog post: published
```

## Source

[`examples/state-machine.php`](https://github.com/nandordudas/result-php/blob/main/examples/state-machine.php), run in CI. The example needs `composer require nandordudas/state-machine`; result-php itself has no dependencies.

<<< @/../examples/state-machine.php
