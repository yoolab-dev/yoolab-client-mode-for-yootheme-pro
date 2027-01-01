<?php

declare(strict_types=1);

// YOOtheme's container and config, for unit tests.

namespace YOOtheme;

if (!class_exists(Config::class)) {
    /** Dotted keys, as far as the tests need them. */
    class Config
    {
        /** @var array<string, mixed> */
        public array $values = [];

        public function get(string $key, mixed $default = null): mixed
        {
            return $this->values[$key] ?? $default;
        }

        public function set(string $key, mixed $value): static
        {
            $this->values[$key] = $value;

            return $this;
        }

        public function del(string $key): static
        {
            unset($this->values[$key]);

            return $this;
        }
    }

    /** The builder as far as the layout guard uses it: it reads a stored layout and knows the fields of each element. */
    class Builder
    {
        /** @param array<string, array<string, mixed>> $types element name => its definition, as YOOtheme sends it to the editor */
        public function __construct(public array $types = []) {}

        /** @param array<string, mixed> $params */
        public function load(string $data, array $params = []): ?\stdClass
        {
            $node = json_decode($data);

            return $node instanceof \stdClass ? $node : null;
        }

        public function getType(string $name): ?\JsonSerializable
        {
            $type = $this->types[$name] ?? null;

            return $type === null ? null : new class ($type) implements \JsonSerializable {
                /** @param array<string, mixed> $type */
                public function __construct(private readonly array $type) {}

                /** @return array<string, mixed> */
                public function jsonSerialize(): array
                {
                    return $this->type;
                }
            };
        }
    }

    /** What the page will load: the last value set under each name. */
    class Metadata
    {
        /** @var array<string, mixed> */
        public array $values = [];

        public function set(string $name, mixed $value): mixed
        {
            return $this->values[$name] = $value;
        }
    }

    class Translator
    {
        /** @var list<string> */
        public array $resources = [];

        public function __construct(private readonly string $locale = 'en_US') {}

        public function getLocale(): string
        {
            return $this->locale;
        }

        public function addResource(string $resource, ?string $locale = null): self
        {
            $this->resources[] = $resource;

            return $this;
        }
    }

    class Path
    {
        public static function get(string $path, ?string $base = null): string
        {
            return (string) realpath("{$base}/{$path}");
        }
    }

    function app(string $id): object
    {
        static $services = [];

        return $services[$id] ??= new $id();
    }
}
