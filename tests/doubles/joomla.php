<?php

declare(strict_types=1);

// The few Joomla and YOOtheme names the Joomla adapter touches, for unit tests. Joomla's own filter lets everything
// through here, so what a test sees cleaned is this plugin's work.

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

namespace Joomla\CMS\User {
    /** Member of group 10, the client group; no right on the templates. */
    class User
    {
        public int $block = 0;

        public function __construct(public int $id) {}

        /** @return list<int> */
        public function getAuthorisedGroups(): array
        {
            return [1, 10];
        }

        public function authorise(string $action, ?string $asset = null): bool
        {
            return false;
        }
    }

    class UserFactoryInterface
    {
        public function loadUserById(int $id): User
        {
            return new User($id);
        }
    }
}

namespace Joomla\CMS {
    class Factory
    {
        public static object $application;

        public static function getApplication(): object
        {
            return self::$application;
        }

        public static function getContainer(): object
        {
            return new class {
                public function get(string $id): object
                {
                    return new $id();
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
    /** Request values with Joomla's filters, and a session. */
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

        public function set(string $name, mixed $value): void
        {
            $this->data[$name] = $value;
        }
    }

    /** The front end: Joomla's application, its request and its session in one. */
    final class FakeSite
    {
        /** @var array<string, mixed> */
        public array $session = [];

        public FakeInput $cookie;

        public function __construct(public FakeInput $post)
        {
            $this->cookie = new FakeInput();
        }

        public function isClient(string $name): bool
        {
            return $name === 'site';
        }

        public function getInput(): self
        {
            return $this;
        }

        public function getSession(): self
        {
            return $this;
        }

        public function set(string $name, mixed $value): void
        {
            $this->session[$name] = $value;
        }
    }
}
