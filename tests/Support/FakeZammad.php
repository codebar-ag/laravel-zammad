<?php

namespace CodebarAg\Zammad\Tests\Support;

use CodebarAg\Zammad\Requests\AccessTokens\AllAccessTokensRequest;
use CodebarAg\Zammad\Requests\AccessTokens\CreateAccessTokenRequest;
use CodebarAg\Zammad\Requests\AccessTokens\DestroyAccessTokenRequest;
use CodebarAg\Zammad\Requests\Attachment\GetAttachmentRequest;
use CodebarAg\Zammad\Requests\Comments\CreateCommentRequest;
use CodebarAg\Zammad\Requests\Comments\DestroyCommentRequest;
use CodebarAg\Zammad\Requests\Comments\GetCommentByTicketRequest;
use CodebarAg\Zammad\Requests\Comments\GetCommentRequest;
use CodebarAg\Zammad\Requests\ObjectAttribute\AllObjectAttributesRequest;
use CodebarAg\Zammad\Requests\ObjectAttribute\CreateObjectAttributeRequest;
use CodebarAg\Zammad\Requests\ObjectAttribute\DestroyObjectAttributeRequest;
use CodebarAg\Zammad\Requests\ObjectAttribute\ExecuteMigrationsObjectAttributeRequest;
use CodebarAg\Zammad\Requests\ObjectAttribute\GetObjectAttributeRequest;
use CodebarAg\Zammad\Requests\ObjectAttribute\UpdateObjectAttributeRequest;
use CodebarAg\Zammad\Requests\Tickets\AllTicketsRequest;
use CodebarAg\Zammad\Requests\Tickets\CreateTicketRequest;
use CodebarAg\Zammad\Requests\Tickets\DestroyTicketRequest;
use CodebarAg\Zammad\Requests\Tickets\GetTicketRequest;
use CodebarAg\Zammad\Requests\Tickets\SearchTicketRequest;
use CodebarAg\Zammad\Requests\Users\AllUsersRequest;
use CodebarAg\Zammad\Requests\Users\CreateUserRequest;
use CodebarAg\Zammad\Requests\Users\DestroyUserRequest;
use CodebarAg\Zammad\Requests\Users\GetUserRequest;
use CodebarAg\Zammad\Requests\Users\SearchUserRequest;
use CodebarAg\Zammad\Requests\Users\UpdateUserRequest;
use Illuminate\Support\Str;
use Saloon\Config;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;

/**
 * An in-memory Zammad API for the test suite.
 *
 * It answers every request of the package from the JSON files in tests/Fixtures and keeps
 * what a test creates, updates or deletes for the length of that test. The fixtures are
 * written by hand after the Zammad API documentation, not recorded from an instance.
 *
 * Set ZAMMAD_LIVE_TESTS=true (composer test-live) to run the same tests against a real instance.
 */
class FakeZammad
{
    private const TIMESTAMP = '2026-12-01T12:00:00.000Z';

    /** The agent the token belongs to (GET /users/me). */
    private const CURRENT_USER_ID = 3;

    /** @var array<int, array<string, mixed>> */
    private array $users;

    /** @var array<int, array<string, mixed>> */
    private array $tickets;

    /** @var array<int, array<string, mixed>> */
    private array $comments;

    /** @var array<int, array<string, mixed>> */
    private array $objects;

    /** @var array{tokens: array<int, array<string, mixed>>, permissions: array<int, array<string, mixed>>} */
    private array $accessTokens;

    private int $nextId = 1000;

    public static function live(): bool
    {
        return filter_var(getenv('ZAMMAD_LIVE_TESTS') ?: false, FILTER_VALIDATE_BOOLEAN);
    }

    public static function install(): self
    {
        $fake = new self;

        Config::preventStrayRequests();
        MockClient::global($fake->handlers());

        return $fake;
    }

    public static function uninstall(): void
    {
        MockClient::destroyGlobal();
        Config::allowStrayRequests();
    }

    public function __construct()
    {
        $this->users = self::fixture('users');
        $this->tickets = self::fixture('tickets');
        $this->comments = self::fixture('comments');
        $this->objects = self::fixture('object_attributes');
        $this->accessTokens = self::fixture('access_tokens');
    }

    /**
     * @return array<class-string, callable(PendingRequest): MockResponse>
     */
    public function handlers(): array
    {
        return [
            // Users
            GetUserRequest::class => function (PendingRequest $pending): MockResponse {
                /** @var GetUserRequest $request */
                $request = $pending->getRequest();
                $user = $this->find($this->users, $request->id ?? self::CURRENT_USER_ID);

                if ($user === null) {
                    return $this->notFound('User');
                }

                return MockResponse::make($request->expand ? $this->expandUser($user) : $user);
            },
            AllUsersRequest::class => function (PendingRequest $pending): MockResponse {
                /** @var AllUsersRequest $request */
                $request = $pending->getRequest();

                return MockResponse::make($this->paginate($this->users, $request->page, $request->perPage));
            },
            SearchUserRequest::class => function (PendingRequest $pending): MockResponse {
                /** @var SearchUserRequest $request */
                $request = $pending->getRequest();

                return MockResponse::make($this->searchUsers($request->term, $request->limit));
            },
            CreateUserRequest::class => function (PendingRequest $pending): MockResponse {
                $payload = $this->payload($pending);
                $email = $payload['email'] ?? '';

                $user = array_merge($this->users[0], [
                    'id' => $this->nextId++,
                    'login' => $payload['login'] ?? $email,
                    'firstname' => $payload['firstname'] ?? '',
                    'lastname' => $payload['lastname'] ?? '',
                    'email' => $email,
                    'last_login' => null,
                    'created_at' => self::TIMESTAMP,
                    'updated_at' => self::TIMESTAMP,
                ]);
                $this->users[] = $user;

                return MockResponse::make($user, 201);
            },
            UpdateUserRequest::class => function (PendingRequest $pending): MockResponse {
                /** @var UpdateUserRequest $request */
                $request = $pending->getRequest();
                $index = $this->indexOf($this->users, $request->id);

                if ($index === null) {
                    return $this->notFound('User');
                }

                $this->users[$index] = array_merge($this->users[$index], $this->payload($pending), [
                    'id' => $request->id,
                    'updated_at' => self::TIMESTAMP,
                ]);

                return MockResponse::make($this->users[$index]);
            },
            DestroyUserRequest::class => fn (PendingRequest $pending): MockResponse => $this->destroy($this->users, $pending, 'User'),

            // Tickets
            AllTicketsRequest::class => function (PendingRequest $pending): MockResponse {
                /** @var AllTicketsRequest $request */
                $request = $pending->getRequest();

                return MockResponse::make($this->paginate($this->tickets, $request->page, $request->perPage));
            },
            SearchTicketRequest::class => function (PendingRequest $pending): MockResponse {
                /** @var SearchTicketRequest $request */
                $request = $pending->getRequest();

                $found = array_values(array_filter(
                    $this->tickets,
                    fn (array $ticket): bool => Str::contains($ticket['title'], $request->term, ignoreCase: true),
                ));
                $found = $this->paginate($found, $request->page, $request->perPage ?? $request->limit);

                if ($found === []) {
                    return MockResponse::make(['tickets' => [], 'tickets_count' => 0, 'assets' => (object) []]);
                }

                return MockResponse::make([
                    'tickets' => array_column($found, 'id'),
                    'tickets_count' => count($found),
                    'assets' => ['Ticket' => array_column($found, null, 'id')],
                ]);
            },
            GetTicketRequest::class => function (PendingRequest $pending): MockResponse {
                /** @var GetTicketRequest $request */
                $request = $pending->getRequest();
                $ticket = $this->find($this->tickets, $request->id);

                if ($ticket === null) {
                    return $this->notFound('Ticket');
                }

                return MockResponse::make($request->expand ? $this->expandTicket($ticket) : $ticket);
            },
            CreateTicketRequest::class => function (PendingRequest $pending): MockResponse {
                $payload = $this->payload($pending);
                $id = $this->nextId++;

                $ticket = array_merge($this->tickets[0], [
                    'id' => $id,
                    'number' => (string) (32000 + $id),
                    'title' => $payload['title'] ?? '',
                    'customer_id' => $this->customerId($payload),
                    'state_id' => 1,
                    'article_count' => isset($payload['article']) ? 1 : 0,
                    'created_at' => self::TIMESTAMP,
                    'updated_at' => self::TIMESTAMP,
                ]);
                $this->tickets[] = $ticket;

                return MockResponse::make($ticket, 201);
            },
            DestroyTicketRequest::class => fn (PendingRequest $pending): MockResponse => $this->destroy($this->tickets, $pending, 'Ticket'),

            // Comments (ticket articles) and their attachments
            GetCommentRequest::class => function (PendingRequest $pending): MockResponse {
                $comment = $this->find($this->comments, $this->idFromUrl($pending));

                return $comment === null ? $this->notFound('Ticket::Article') : MockResponse::make($comment);
            },
            GetCommentByTicketRequest::class => function (PendingRequest $pending): MockResponse {
                $ticketId = $this->idFromUrl($pending);

                return MockResponse::make(array_values(array_filter(
                    $this->comments,
                    fn (array $comment): bool => $comment['ticket_id'] === $ticketId,
                )));
            },
            CreateCommentRequest::class => function (PendingRequest $pending): MockResponse {
                $payload = $this->payload($pending);

                $attachments = array_map(fn (array $attachment): array => [
                    'id' => $this->nextId++,
                    'filename' => $attachment['filename'],
                    'size' => (string) strlen((string) base64_decode($attachment['data'], true)),
                    'preferences' => ['Mime-Type' => $attachment['mime-type']],
                ], $payload['attachments'] ?? []);

                $comment = array_merge($this->comments[0], [
                    'id' => $this->nextId++,
                    'ticket_id' => $payload['ticket_id'],
                    'subject' => $payload['subject'] ?? null,
                    'body' => $payload['body'] ?? '',
                    'content_type' => $payload['content_type'] ?? 'text/plain',
                    'attachments' => $attachments,
                    'created_at' => self::TIMESTAMP,
                    'updated_at' => self::TIMESTAMP,
                ]);
                $this->comments[] = $comment;

                return MockResponse::make($comment, 201);
            },
            DestroyCommentRequest::class => fn (PendingRequest $pending): MockResponse => $this->destroy($this->comments, $pending, 'Ticket::Article'),
            GetAttachmentRequest::class => function (PendingRequest $pending): MockResponse {
                [$ticketId, $commentId, $attachmentId] = array_map('intval', array_slice(explode('/', $pending->getUrl()), -3));

                $comment = $this->find($this->comments, $commentId);
                $attachment = $comment !== null && $comment['ticket_id'] === $ticketId
                    ? $this->find($comment['attachments'], $attachmentId)
                    : null;

                if ($attachment === null) {
                    return $this->notFound('Store');
                }

                // The file itself is not part of the fixtures: only its size is known.
                return MockResponse::make(
                    str_repeat('0', (int) $attachment['size']),
                    200,
                    ['Content-Type' => $attachment['preferences']['Content-Type'] ?? $attachment['preferences']['Mime-Type']],
                );
            },

            // Object manager attributes
            AllObjectAttributesRequest::class => fn (): MockResponse => MockResponse::make($this->objects),
            GetObjectAttributeRequest::class => function (PendingRequest $pending): MockResponse {
                $object = $this->find($this->objects, $this->idFromUrl($pending));

                return $object === null ? $this->notFound('ObjectManager::Attribute') : MockResponse::make($object);
            },
            CreateObjectAttributeRequest::class => function (PendingRequest $pending): MockResponse {
                $payload = $this->payload($pending);

                $object = array_merge($this->objects[0], $payload, [
                    'id' => $this->nextId++,
                    'position' => $payload['position'] ?? 1600,
                    'data_option_new' => [],
                    'created_at' => self::TIMESTAMP,
                    'updated_at' => self::TIMESTAMP,
                ]);
                $this->objects[] = $object;

                return MockResponse::make($object, 201);
            },
            UpdateObjectAttributeRequest::class => function (PendingRequest $pending): MockResponse {
                $id = $this->idFromUrl($pending);
                $index = $this->indexOf($this->objects, $id);

                if ($index === null) {
                    return $this->notFound('ObjectManager::Attribute');
                }

                $this->objects[$index] = array_merge($this->objects[$index], $this->payload($pending), [
                    'id' => $id,
                    'updated_at' => self::TIMESTAMP,
                ]);

                return MockResponse::make($this->objects[$index]);
            },
            DestroyObjectAttributeRequest::class => fn (PendingRequest $pending): MockResponse => $this->destroy($this->objects, $pending, 'ObjectManager::Attribute'),
            ExecuteMigrationsObjectAttributeRequest::class => fn (): MockResponse => MockResponse::make('{}'),

            // User access tokens
            AllAccessTokensRequest::class => fn (): MockResponse => MockResponse::make($this->accessTokens),
            CreateAccessTokenRequest::class => function (PendingRequest $pending): MockResponse {
                $payload = $this->payload($pending);

                $this->accessTokens['tokens'][] = [
                    'id' => $this->nextId++,
                    'name' => $payload['name'],
                    'preferences' => ['permission' => $payload['permission'] ?? []],
                    'last_used_at' => null,
                    'expires_at' => $payload['expires_at'] ?? null,
                    'created_at' => self::TIMESTAMP,
                ];

                return MockResponse::make(['token' => 'fake-token-'.Str::random(32)], 201);
            },
            DestroyAccessTokenRequest::class => fn (PendingRequest $pending): MockResponse => $this->destroy($this->accessTokens['tokens'], $pending, 'Token'),
        ];
    }

    /**
     * @return array<int|string, mixed>
     */
    private static function fixture(string $name): array
    {
        return json_decode(
            (string) file_get_contents(__DIR__.'/../Fixtures/'.$name.'.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(PendingRequest $pending): array
    {
        return (array) $pending->body()?->all();
    }

    private function idFromUrl(PendingRequest $pending): int
    {
        return (int) Str::afterLast($pending->getUrl(), '/');
    }

    /**
     * @param  array<int, array<string, mixed>>  $records
     * @return array<string, mixed>|null
     */
    private function find(array $records, int $id): ?array
    {
        $index = $this->indexOf($records, $id);

        return $index === null ? null : $records[$index];
    }

    /**
     * @param  array<int, array<string, mixed>>  $records
     */
    private function indexOf(array $records, int $id): ?int
    {
        foreach ($records as $index => $record) {
            if ($record['id'] === $id) {
                return $index;
            }
        }

        return null;
    }

    /**
     * @param  array<int, array<string, mixed>>  $records
     * @return array<int, array<string, mixed>>
     */
    private function paginate(array $records, ?int $page, ?int $perPage): array
    {
        if ($perPage === null) {
            return $records;
        }

        return array_slice($records, (max($page ?? 1, 1) - 1) * $perPage, $perPage);
    }

    /**
     * @param  array<int, array<string, mixed>>  $records
     */
    private function destroy(array &$records, PendingRequest $pending, string $model): MockResponse
    {
        $index = $this->indexOf($records, $this->idFromUrl($pending));

        if ($index === null) {
            return $this->notFound($model);
        }

        array_splice($records, $index, 1);

        return MockResponse::make('{}');
    }

    private function notFound(string $model): MockResponse
    {
        return MockResponse::make(['error' => "Couldn't find {$model}", 'error_human' => 'Not found'], 404);
    }

    /**
     * Zammad understands field conditions like "email:jane@example.com"; anything else is a full-text term.
     *
     * @return array<int, array<string, mixed>>
     */
    private function searchUsers(string $term, ?int $limit): array
    {
        $found = array_values(array_filter($this->users, function (array $user) use ($term): bool {
            if (Str::startsWith($term, 'email:')) {
                return Str::lower($user['email']) === Str::lower(Str::after($term, 'email:'));
            }

            return Str::contains(
                implode(' ', [$user['login'], $user['firstname'], $user['lastname'], $user['email']]),
                $term,
                ignoreCase: true,
            );
        }));

        return $limit === null ? $found : array_slice($found, 0, $limit);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function customerId(array $payload): int
    {
        if (isset($payload['customer_id'])) {
            return (int) $payload['customer_id'];
        }

        foreach ($this->users as $user) {
            if ($user['email'] === ($payload['customer'] ?? null)) {
                return $user['id'];
            }
        }

        return self::CURRENT_USER_ID;
    }

    /**
     * With ?expand=true Zammad adds the names behind the ids.
     *
     * @param  array<string, mixed>  $user
     * @return array<string, mixed>
     */
    private function expandUser(array $user): array
    {
        return array_merge($user, [
            'roles' => in_array(1, $user['role_ids'], true) ? ['Admin', 'Agent'] : ['Customer'],
            'organizations' => [],
            'authorizations' => [],
            'groups' => ['Users' => ['full']],
            'organization' => 'Zammad Foundation',
            'created_by' => '-',
            'updated_by' => '-',
        ]);
    }

    /**
     * @param  array<string, mixed>  $ticket
     * @return array<string, mixed>
     */
    private function expandTicket(array $ticket): array
    {
        return array_merge($ticket, [
            'group' => 'Users',
            'organization' => 'Zammad Foundation',
            'state' => 'open',
            'priority' => '2 normal',
            'owner' => $this->find($this->users, $ticket['owner_id'])['login'] ?? '-',
            'customer' => $this->find($this->users, $ticket['customer_id'])['login'] ?? '-',
            'created_by' => '-',
            'updated_by' => '-',
            'create_article_type' => 'note',
            'create_article_sender' => 'Agent',
            'article_ids' => array_column(array_filter(
                $this->comments,
                fn (array $comment): bool => $comment['ticket_id'] === $ticket['id'],
            ), 'id'),
        ]);
    }
}
