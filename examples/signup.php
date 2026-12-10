<?php

declare(strict_types=1);

// Layered signup: validation → service → HTTP controller. Each layer adds its own failure modes,
// and the controller maps every one of them to a status code with a single match.
// Run: php examples/signup.php

namespace Plumber\Result\Examples\Signup;

use DomainException;
use Exception;
use NoDiscard;
use Plumber\Result\Result;
use RuntimeException;

use function Plumber\Result\err;
use function Plumber\Result\ok;
use function Plumber\Result\partition;
use function Plumber\Result\try_catch;

require_once __DIR__ . '/../vendor/autoload.php';

// #region validation
final readonly class InvalidField
{
    public function __construct(
        public string $field,
        public string $reason,
    ) {}
}

/**
 * Every invalid field at once, the way a form wants them.
 */
final readonly class InvalidFields
{
    /**
     * @param list<InvalidField> $fields
     */
    public function __construct(
        public array $fields,
    ) {}
}

final readonly class Signup
{
    public function __construct(
        public string $email,
        #[\SensitiveParameter]
        public string $password,
        public int $age,
    ) {}
}

/**
 * @return Result<string, InvalidField>
 */
#[NoDiscard]
function email(mixed $value): Result
{
    $email = is_string($value) ? filter_var(trim($value), FILTER_VALIDATE_EMAIL) : false;

    return $email === false ? err(new InvalidField('email', 'must be an email address')) : ok(strtolower($email));
}

/**
 * @return Result<string, InvalidField>
 */
#[NoDiscard]
function password(#[\SensitiveParameter] mixed $value): Result
{
    return is_string($value) && strlen($value) >= 12
        ? ok($value)
        : err(new InvalidField('password', 'must be at least 12 characters'));
}

/**
 * @return Result<int, InvalidField>
 */
#[NoDiscard]
function age(mixed $value): Result
{
    return is_int($value) && $value >= 18 ? ok($value) : err(new InvalidField('age', 'must be an integer ≥ 18'));
}

/**
 * @param array<string, mixed> $input
 *
 * @return Result<Signup, InvalidFields>
 */
#[NoDiscard]
function validate_signup(array $input): Result
{
    $email = email($input['email'] ?? null);
    $password = password($input['password'] ?? null);
    $age = age($input['age'] ?? null);

    if ($email->isOk() && $password->isOk() && $age->isOk()) {
        return ok(new Signup($email->value, $password->value, $age->value));
    }

    [, $errors] = partition([$email, $password, $age]);

    return err(new InvalidFields(array_values($errors)));
}

// #endregion validation

// #region service
final readonly class EmailTaken
{
    public function __construct(
        public string $email,
    ) {}
}

/**
 * Thrown by the repository when the unique index on email rejects the insert.
 */
final class DuplicateEmail extends DomainException {}

final readonly class Unavailable
{
    public function __construct(
        public string $reason,
    ) {}
}

interface UserRepository
{
    /**
     * @throws RuntimeException when the database can't be reached.
     */
    public function emailExists(string $email): bool;

    /**
     * @throws DuplicateEmail when the email is already registered.
     * @throws RuntimeException when the database can't be reached.
     */
    public function insert(Signup $signup): int;
}

function unavailable(Exception $e): Unavailable
{
    return $e instanceof RuntimeException ? new Unavailable($e->getMessage()) : throw $e;
}

/**
 * @param array<string, mixed> $input
 *
 * @return Result<int, InvalidFields|EmailTaken|Unavailable>
 */
#[NoDiscard]
function signup(UserRepository $users, array $input): Result
{
    $signup = validate_signup($input);
    if ($signup->isErr()) {
        return $signup;
    }

    $email = $signup->value->email;
    $taken = try_catch(static fn(): bool => $users->emailExists($email), unavailable(...));
    if ($taken->isErr()) {
        return $taken;
    }

    if ($taken->value) {
        return err(new EmailTaken($email));
    }

    // The unique index is the real guard: another request may register the email after the check.
    return try_catch(
        static fn(): int => $users->insert($signup->value),
        static fn(Exception $e): EmailTaken|Unavailable => $e instanceof DuplicateEmail
            ? new EmailTaken($email)
            : unavailable($e),
    );
}

// #endregion service

// #region controller
final readonly class HttpResponse
{
    /**
     * @param array<string, mixed> $body
     */
    public function __construct(
        public int $status,
        public array $body,
    ) {}
}

/**
 * @param array<string, mixed> $body
 */
function signup_handler(UserRepository $users, array $body): HttpResponse
{
    return signup($users, $body)->match(
        ok: static fn(int $id): HttpResponse => new HttpResponse(201, ['id' => $id]),
        err: static fn(InvalidFields|EmailTaken|Unavailable $e): HttpResponse => match (true) {
            $e instanceof InvalidFields => new HttpResponse(422, ['errors' => $e->fields]),
            $e instanceof EmailTaken => new HttpResponse(409, ['error' => 'email already registered']),
            $e instanceof Unavailable => new HttpResponse(503, ['error' => 'try again later']),
        },
    );
}

// #endregion controller

final class InMemoryUsers implements UserRepository
{
    /** @var list<string> */
    private array $emails = [];

    public bool $down = false;

    /** Simulates a concurrent signup: emailExists() answers before the other insert lands. */
    public bool $racing = false;

    #[\Override]
    public function emailExists(string $email): bool
    {
        if ($this->down) {
            throw new RuntimeException('connection refused');
        }

        return !$this->racing && in_array($email, $this->emails, strict: true);
    }

    #[\Override]
    public function insert(Signup $signup): int
    {
        if (in_array($signup->email, $this->emails, strict: true)) {
            throw new DuplicateEmail($signup->email);
        }

        $this->emails[] = $signup->email;

        return count($this->emails);
    }
}

$users = new InMemoryUsers();
$secret = str_repeat('correct horse ', times: 2);
$ada = ['email' => ' Ada@Example.com ', 'password' => $secret, 'age' => 36];

foreach ([
    $ada,
    $ada,
    ['email' => 'ada', 'password' => substr($secret, offset: 0, length: 5), 'age' => 12],
] as $body) {
    $response = signup_handler($users, $body);
    echo $response->status, ' ', json_encode($response->body, JSON_UNESCAPED_UNICODE), PHP_EOL;
}

$users->racing = true;
$response = signup_handler($users, $ada);
echo $response->status, ' ', json_encode($response->body, JSON_UNESCAPED_UNICODE), PHP_EOL;

$users->racing = false;
$users->down = true;
$response = signup_handler($users, ['email' => 'bob@example.com', 'password' => $secret, 'age' => 40]);
echo $response->status, ' ', json_encode($response->body, JSON_UNESCAPED_UNICODE), PHP_EOL;
