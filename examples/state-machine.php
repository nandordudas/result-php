<?php

declare(strict_types=1);

// A state machine (nandordudas/state-machine) behind a Result. A refused event (unknown, not
// allowed from the current state, vetoed by a guard) is expected: the user clicked a button they
// shouldn't have, so it's an Err with the reasons to show. A failing hook or a concurrent write
// still throws, like any defect or infrastructure failure.
// Run: php examples/state-machine.php

namespace Plumber\Result\Examples\StateMachine;

use BackedEnum;
use Dudas\StateMachine\Blocker;
use Dudas\StateMachine\Contracts\StateMachine;
use Dudas\StateMachine\Definition;
use Dudas\StateMachine\Machine;
use Dudas\StateMachine\Store\CallbackStore;
use Dudas\StateMachine\Transition;
use Dudas\StateMachine\TransitionContext;
use NoDiscard;
use Plumber\Result\Result;

use function Dudas\StateMachine\because;
use function Dudas\StateMachine\payloadIs;
use function Plumber\Result\err;
use function Plumber\Result\ok;

require_once __DIR__ . '/../vendor/autoload.php';

// #region bridge
/**
 * The machine refused an event and nothing changed. The blockers say why.
 */
final readonly class Refused
{
    /**
     * @param list<Blocker> $blockers
     */
    public function __construct(
        public string $event,
        public string $state,
        public array $blockers,
    ) {}

    public function reasons(): string
    {
        return implode(' ', array_map(static fn(Blocker $blocker): string => $blocker->message, $this->blockers));
    }
}

/**
 * Sends `$event` and returns the machine's new state as a case of `$states`.
 *
 * @template S of BackedEnum
 *
 * @param class-string<S> $states
 * @param array<string, mixed> $payload
 *
 * @return Result<S, Refused>
 */
#[NoDiscard]
function transition(StateMachine $machine, string $states, BackedEnum $event, array $payload = []): Result
{
    $result = $machine->tryTransition($event, $payload);

    return $result->ok()
        ? ok($machine->stateAs($states))
        : err(new Refused((string) $event->value, $result->state, $result->blockers()));
}

// #endregion bridge

// #region document
enum DocumentState: string
{
    case Draft = 'draft';
    case Review = 'review';
    case Published = 'published';
}

enum DocumentEvent: string
{
    case Submit = 'SUBMIT';
    case Publish = 'PUBLISH';
    case Reject = 'REJECT';
}

/**
 * The status is a plain string, as it comes from a database column.
 */
final class Document
{
    public function __construct(
        public readonly string $title,
        public string $status = 'draft',
    ) {}
}

function document_flow(): Definition
{
    return Definition::builder()
        ->initial(DocumentState::Draft)
        ->states(...DocumentState::cases())
        ->transition(
            Transition::on(DocumentEvent::Submit, DocumentState::Draft, DocumentState::Review)->withGuard(because(
                static fn(TransitionContext $c): bool => ($c->payload['body'] ?? '') !== '',
                message: 'An empty document cannot be submitted.',
                code: 'empty',
            )),
            Transition::on(DocumentEvent::Publish, DocumentState::Review, DocumentState::Published)->withGuard(because(
                payloadIs(key: 'role', expected: 'editor'),
                message: 'Only editors can publish.',
                code: 'not_editor',
            )),
            Transition::on(DocumentEvent::Reject, DocumentState::Review, DocumentState::Draft),
        )
        ->build();
}

/**
 * @param array<string, mixed> $payload
 *
 * @return Result<DocumentState, Refused>
 */
#[NoDiscard]
function send(Document $document, DocumentEvent $event, array $payload = []): Result
{
    $machine = new Machine(document_flow(), new CallbackStore(
        static fn(): string => $document->status,
        static function (string $state) use ($document): void {
            $document->status = $state;
        },
    ));

    return transition($machine, DocumentState::class, $event, $payload);
}

// #endregion document

// #region usage
/**
 * Two transitions in a row. The second one is refused after the first was applied, and the first
 * stays applied: wrap both in a database transaction when they must happen together.
 *
 * @return Result<DocumentState, Refused>
 */
#[NoDiscard]
function submit_and_publish(Document $document, string $body, string $role): Result
{
    return send($document, DocumentEvent::Submit, [
        'body' => $body,
    ])->andThen(static fn(): Result => send($document, DocumentEvent::Publish, ['role' => $role]));
}

// #endregion usage

/**
 * @param Result<DocumentState, Refused> $result
 */
function report(Document $document, Result $result): string
{
    return $result->match(
        ok: static fn(DocumentState $state): string => "{$document->title}: {$state->value}",
        err: static fn(Refused $r): string => "{$document->title}: {$r->event} refused in {$r->state}: {$r->reasons()}",
    );
}

$notes = new Document('Release notes');
echo report($notes, send($notes, DocumentEvent::Publish, ['role' => 'editor'])), PHP_EOL;
echo report($notes, submit_and_publish($notes, body: '', role: 'editor')), PHP_EOL;

$post = new Document('Blog post');
echo report($post, submit_and_publish($post, body: 'Hello', role: 'author')), PHP_EOL;
echo "{$post->title} is now {$post->status}", PHP_EOL;
echo report($post, send($post, DocumentEvent::Publish, ['role' => 'editor'])), PHP_EOL;
