<?php

declare(strict_types=1);

// The few Joomla and YOOtheme names the Joomla adapter touches, for unit tests, under the names Joomla's own code gives
// them: the adapter asks "is this a web application, a database driver" before it calls. Joomla's own filter lets
// everything through here, so what a test sees cleaned is this plugin's work.

namespace Joomla\Filter {
    class InputFilter
    {
        public const ONLY_ALLOW_DEFINED_TAGS = 0;
        public const ONLY_ALLOW_DEFINED_ATTRIBUTES = 0;

        public function __construct(array $tags = [], array $attributes = [], int $tagsMethod = 0, int $attributesMethod = 0) {}

        public function clean(string $source, string $type): string
        {
            return $source;
        }
    }
}

namespace Joomla\DI {
    class Container {}

    interface ServiceProviderInterface {}
}

namespace Joomla\Application {
    /** The names Joomla's own code gives to what an application can do. The plugin asks for them before it calls. */
    interface WebApplicationInterface {}

    interface SessionAwareWebApplicationInterface {}
}

namespace Joomla\CMS\Application {
    interface CMSApplicationInterface {}
}

namespace Joomla\Database {
    interface QueryInterface {}

    /** As Joomla 5.4 declares it: no createQuery(). */
    interface DatabaseInterface
    {
        public function getQuery(bool $new = false): QueryInterface;

        /** @return array<mixed>|string */
        public function quoteName(mixed $name, mixed $as = null): array|string;
    }

    abstract class DatabaseDriver implements DatabaseInterface
    {
        abstract public function createQuery(): QueryInterface;
    }

    final class ParameterType
    {
        public const INTEGER = 'int';
    }
}

namespace Joomla\CMS\Language {
    class Text
    {
        public static function _(string $key): string
        {
            return \Joomla\CMS\Factory::getApplication()->getLanguage()->_($key);
        }
    }
}

namespace Joomla\CMS\Table {
    /** An article on its way into the database. Joomla declares none of its values. */
    #[\AllowDynamicProperties]
    class Content
    {
        public function __construct(public mixed $id = 0, public mixed $introtext = '', public mixed $fulltext = '') {}
    }
}

namespace Joomla\Registry {
    /** Settings stored as JSON text. */
    class Registry
    {
        /** @var array<string, mixed> */
        private array $values;

        public function __construct(mixed $data = null)
        {
            $values = is_string($data) ? json_decode($data, true) : $data;
            $this->values = is_array($values) ? $values : [];
        }

        public function get(string $name, mixed $default = null): mixed
        {
            return $this->values[$name] ?? $default;
        }
    }
}

namespace Joomla\CMS\Uri {
    class Uri
    {
        public static function isInternal(string $url): bool
        {
            return str_starts_with($url, 'https://site.test/');
        }
    }
}

namespace Joomla\CMS\User {
    /** Member of group 10, the client group; no right on the templates. */
    class User
    {
        public int $block = 0;

        /** @var array<mixed> as Joomla declares them: a plain array */
        public array $groups = [1, 10];

        public function __construct(public int $id) {}

        /** @return array<mixed> */
        public function getAuthorisedGroups(): array
        {
            return $this->groups;
        }

        public function authorise(string $action, ?string $asset = null): bool
        {
            return false;
        }
    }

    interface UserFactoryInterface
    {
        public function loadUserById(int $id): User;
    }
}

namespace Joomla\CMS {
    class Factory
    {
        public static object $application;

        /** @var array<string, mixed> what Joomla's container gives for a name; a test puts anything here */
        public static array $services = [];

        public static function getApplication(): object
        {
            return self::$application;
        }

        public static function getContainer(): object
        {
            return new class {
                public function get(string $id): mixed
                {
                    return array_key_exists($id, Factory::$services) ? Factory::$services[$id] : match ($id) {
                        User\UserFactoryInterface::class => new \ClientMode\Tests\FakeUsers(),
                        default => null,
                    };
                }
            };
        }
    }
}

namespace YOOtheme\Theme\Joomla {
    /** Accepts the token of user 5, the client. */
    class CustomizerSession
    {
        public function verify(mixed $token): ?int
        {
            return $token === 'client' ? 5 : null;
        }
    }
}

namespace ClientMode\Tests {
    use Joomla\Application\SessionAwareWebApplicationInterface;
    use Joomla\Application\WebApplicationInterface;
    use Joomla\CMS\Application\CMSApplicationInterface;
    use Joomla\CMS\User\User;
    use Joomla\CMS\User\UserFactoryInterface;
    use Joomla\Database\DatabaseDriver;
    use Joomla\Database\QueryInterface;

    final class FakeUsers implements UserFactoryInterface
    {
        public function loadUserById(int $id): User
        {
            return new User($id);
        }
    }

    /** Request values with Joomla's filters. */
    final class FakeInput
    {
        /** @param array<string, mixed> $data */
        public function __construct(public array $data = []) {}

        public function get(string $name, mixed $default = null): mixed
        {
            return $this->data[$name] ?? $default;
        }

        public function getBase64(string $name, string $default = ''): string
        {
            return (string) preg_replace('/[^A-Z0-9\/+=]/i', '', (string) ($this->data[$name] ?? $default));
        }

        /** What getArray() answers instead of the values, when a test sets it: Joomla declares "mixed". */
        public mixed $whole = null;

        public function getArray(): mixed
        {
            return $this->whole ?? $this->data;
        }

        public function set(string $name, mixed $value): void
        {
            $this->data[$name] = $value;
        }
    }

    /** The language of the person who asks, with the plugin's own .ini files. */
    final class FakeLanguage
    {
        /** @var array<string, string> */
        private array $strings = [];

        public function __construct(private readonly string $tag = 'en-GB') {}

        public function getTag(): string
        {
            return $this->tag;
        }

        public function load(string $extension, string $folder): bool
        {
            $file = "{$folder}/language/{$this->tag}/{$extension}.ini";
            $this->strings = is_file($file) ? (array) parse_ini_file($file, false, INI_SCANNER_RAW) : [];

            return $this->strings !== [];
        }

        /** Joomla gives the key back when no file has it. */
        public function _(string $key): string
        {
            return $this->strings[$key] ?? $key;
        }
    }

    /**
     * What Joomla hands the plugin as "the application": its request and its user, and nothing a browser needs. The
     * command line and the scheduler are like this.
     */
    class FakeApplication implements CMSApplicationInterface
    {
        public FakeInput $cookie;

        public FakeInput $server;

        public FakeInput $json;

        public ?User $identity = null;

        public string $client = 'site';

        public ?FakeLanguage $language;

        /** @var list<string> */
        public array $messages = [];

        public function __construct(public FakeInput $post = new FakeInput())
        {
            $this->cookie = new FakeInput();
            $this->server = new FakeInput();
            $this->json = new FakeInput();
            $this->language = new FakeLanguage();
        }

        public function isClient(string $name): bool
        {
            return $name === $this->client;
        }

        public function getInput(): self
        {
            return $this;
        }

        /** The request value of that name, as `$app->getInput()->get()` gives it. */
        public function get(string $name, mixed $default = null): mixed
        {
            return $this->post->get($name, $default);
        }

        public function getLanguage(): ?FakeLanguage
        {
            return $this->language;
        }

        public function getIdentity(): ?User
        {
            return $this->identity;
        }

        public function enqueueMessage(string $message, string $type = 'message'): void
        {
            $this->messages[] = "{$type}: {$message}";
        }
    }

    /** A request from a browser: with a session, and it can be sent elsewhere. */
    final class FakeSite extends FakeApplication implements SessionAwareWebApplicationInterface, WebApplicationInterface
    {
        /** @var array<string, mixed> */
        public array $session = [];

        /** @var list<string> where the browser was sent; Joomla ends the request there, the double goes on */
        public array $redirects = [];

        public function getSession(): self
        {
            return $this;
        }

        public function set(string $name, mixed $value): void
        {
            $this->session[$name] = $value;
        }

        public function redirect(string $url): void
        {
            $this->redirects[] = $url;
        }
    }

    /** A query that keeps what it was given. */
    final class FakeQuery implements QueryInterface
    {
        /** @var list<array{string, mixed}> */
        public array $parts = [];

        public function select(mixed $columns): static
        {
            return $this->with('select', $columns);
        }

        public function from(string $table): static
        {
            return $this->with('from', $table);
        }

        public function where(string $condition): static
        {
            return $this->with('where', $condition);
        }

        public function order(string $columns): static
        {
            return $this->with('order', $columns);
        }

        /** By reference, as in Joomla. */
        public function bind(string $key, mixed &$value, string $type = 'string'): static
        {
            return $this->with('bind', [$key, $value, $type]);
        }

        private function with(string $part, mixed $value): static
        {
            $this->parts[] = [$part, $value];

            return $this;
        }
    }

    /** A database driver that answers what the test gave it, whatever is asked, and keeps the questions. */
    final class FakeDatabase extends DatabaseDriver
    {
        /** @var list<string> which way a query was asked for */
        public array $asked = [];

        /** @var list<FakeQuery> */
        public array $queries = [];

        /** @param array<mixed>|string|null $quoted what quoteName() answers; null = the name in backticks */
        public function __construct(public mixed $answer = null, private readonly array|string|null $quoted = null) {}

        public function createQuery(): QueryInterface
        {
            $this->asked[] = 'createQuery';

            return new FakeQuery();
        }

        public function getQuery(bool $new = false): QueryInterface
        {
            $this->asked[] = 'getQuery';

            return new FakeQuery();
        }

        public function quoteName(mixed $name, mixed $as = null): array|string
        {
            return $this->quoted ?? (is_array($name) ? array_map(static fn(mixed $one): string => "`{$one}`", $name) : "`{$name}`");
        }

        public function setQuery(FakeQuery $query): static
        {
            $this->queries[] = $query;

            return $this;
        }

        public function loadObject(): mixed
        {
            return $this->answer;
        }

        public function loadResult(): mixed
        {
            return $this->answer;
        }

        public function loadObjectList(): mixed
        {
            return $this->answer;
        }
    }
}
