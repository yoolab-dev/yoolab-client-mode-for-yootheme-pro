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
    }

    function app(string $id): object
    {
        static $services = [];

        return $services[$id] ??= new $id();
    }
}
