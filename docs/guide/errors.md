# Errors: enums and classes

result-ts uses tagged objects (`{ type: 'NotFound' }`). In PHP the tag is the type itself.

## Enum cases: errors without data

```php
enum ConfigError
{
    case InvalidJson;
    case MissingPort;
    case PortOutOfRange;
}

/** @return Result<Config, ConfigError> */
function parse_config(string $text): Result { … }
```

## Classes: errors with data

```php
final readonly class InsufficientFunds
{
    public function __construct(
        public int $balance,
        public int $amount,
    ) {}
}
```

An error class doesn't have to extend `Exception`. Nothing throws it, so a plain readonly class is enough and doesn't build a stack trace. Extend `Exception` only when the error may also be thrown, for example after `unwrap()` reports it as the `$cause`.

Combine them with a union: `Result<Receipt, AccountNotFound|InsufficientFunds>`.

## Handling one kind: `catch`

`catch` works like a `catch` clause. It takes a class name or an enum case, and any other error passes through unchanged:

```php
$config = parse_config($text)
    ->catch(ConfigError::MissingPort, static fn(): Result => ok(new Config(3000)));

$user = find_user($id)
    ->catch(NotFound::class, static fn(NotFound $e): Result => ok(User::guest()));
```

Enum cases are compared with `===`, and classes with `instanceof`, so a subclass matches as well.

Unlike result-ts, the static type does **not** drop the handled case. PHPStan cannot subtract one type from a union generically, so `E` stays `E|F`. Use `match` when exhaustiveness matters.

## Handling all of them: native `match`

From [`examples/transfer.php`](https://github.com/nandordudas/result-php/blob/main/examples/transfer.php):

<<< @/../examples/transfer.php#handle

The same pattern in general form:

```php
$message = $result->match(
    ok: static fn(Receipt $r): string => "sent {$r->amount}",
    err: static fn(AccountNotFound|InsufficientFunds $e): string => match (true) {
        $e instanceof AccountNotFound => "no account {$e->id}",
        $e instanceof InsufficientFunds => "balance {$e->balance} < {$e->amount}",
    },
);

// Enums: match on the case; PHPStan reports a missing arm.
$status = $result->match(
    ok: static fn(): int => 200,
    err: static fn(ConfigError $e): int => match ($e) {
        ConfigError::InvalidJson, ConfigError::MissingPort => 400,
        ConfigError::PortOutOfRange => 422,
    },
);
```

An unhandled value in `match` throws `\UnhandledMatchError`. That's a defect, as it should be.
