---
layout: home

hero:
  name: result-php
  text: Typed Result&lt;T, E&gt; for PHP 8.5
  tagline: Expected failures as values, checked by PHPStan and Mago. Defects keep throwing.
  image:
    src: /logo.svg
    alt: result-php
  actions:
    - theme: brand
      text: Get started
      link: /guide/getting-started
    - theme: alt
      text: API reference
      link: /reference/api
    - theme: alt
      text: GitHub
      link: https://github.com/nandordudas/result-php

features:
  - title: Sealed interface, two readonly classes
    details: Result is implemented only by final readonly Ok and Err. Methods work on the unnarrowed Result, and narrowed variants keep precise return types (never, static, Ok&lt;U&gt;, Err&lt;F&gt;).
  - title: Generator do-notation
    details: "$x = yield from $result->bind(); unwraps an Ok or stops at the first Err, like Rust's ?. On early exit, finally blocks run before gen() returns."
  - title: Errors are enums and classes
    details: "An enum case or a small readonly class is the error. catch(NotFound::class, …) handles one kind; native match handles the rest."
  - title: "#[\\NoDiscard]"
    details: Every transformation is marked, so a discarded $result->map(…) is a runtime warning and a static error. Cast to (void) when you mean it.
  - title: Defects keep throwing
    details: try_catch() catches \Exception only. UnwrapError and GeneratorError are \Error subclasses, and nothing in the library catches them.
  - title: Checked to the end
    details: PHPStan level max and Mago, compile-time type tests, 100% coverage, 100% mutation score, property-tested functor and monad laws.
---

<div class="home-section">

## From throw to Result

The same function three ways. Step through it: the failure moves from an unchecked `throw` into the return type.

<MagicMove />

## The whole idea in one picture

Throwing code goes through `try_catch()`, your own functions return `ok()` / `err()`, and every value ends up handled, or crosses a JSON / queue boundary as an array.

<ArchifyDiagram name="result-flow" title="How a value becomes a handled Result" :height="760" />

## Thirty seconds of code

<<< @/../examples/parse-config.php#parse

<<< @/../examples/parse-config.php#handle

</div>
