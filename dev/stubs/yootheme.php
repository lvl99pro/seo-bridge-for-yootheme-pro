<?php

// SPDX-License-Identifier: MIT
// PHPStan stubs for the YOOtheme Pro symbols SEO Bridge calls.
// Hand-written PHPStan declarations (names and parameter lists only); contains no YOOtheme Pro
// code; never loaded at runtime.

namespace YOOtheme {
    class Application
    {
        public function load(string $files): self
        {
            return $this;
        }
    }

    /**
     * @template T of object
     * @param class-string<T>|null $id
     * @return ($id is null ? Application : T)
     */
    function app(?string $id = null, string ...$ids): object
    {
        return new Application();
    }

    class Builder
    {
        /** @param array<mixed> $params */
        public function render(mixed $node, array $params = []): ?string
        {
            return null;
        }

        public function addType(mixed $name, mixed $type = null): self
        {
            return $this;
        }
    }

    interface Metadata
    {
        public function del(string $name): void;
    }

    class View
    {
        /** @param callable(string, array<mixed>, callable): mixed $loader */
        public function addLoader(callable $loader, ?string $filter = null): self
        {
            return $this;
        }
    }

    interface Config
    {
        public function get(string $index, mixed $default = null): mixed;
    }

    class Url
    {
        /** @param array<string, mixed> $parameters */
        public static function to(string $path, array $parameters = [], ?bool $secure = null): string|false
        {
            return $path;
        }

        /** @param array<string, mixed> $parameters */
        public static function route(string $pattern = '', array $parameters = [], ?bool $secure = null): string
        {
            return $pattern;
        }
    }

    class Event
    {
        public static function emit(string $event, mixed ...$arguments): mixed
        {
            return null;
        }
    }
}

namespace YOOtheme\Builder\Templates {
    class TemplateHelper
    {
        /** @var array<mixed> */
        public $templates = [];

        /**
         * @param array<mixed> $view
         *
         * @return ?array<string, mixed>
         */
        public function match(array $view): ?array
        {
            return null;
        }
    }
}

namespace YOOtheme\Builder\Wordpress {
    class PostHelper
    {
        public static function matchContent(?string $content): ?string
        {
            return null;
        }
    }
}
