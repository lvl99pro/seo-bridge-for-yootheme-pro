<?php

// PHPStan stubs: only the YOOtheme Pro symbols SEO Bridge uses. Signatures copied from
// YOOtheme Pro 5.0.56 (packages/builder, configuration, utils, application, builder-wordpress).
// Never loaded at runtime.
// Licence: these declarations follow YOOtheme Pro's licence (GPL-2.0-or-later), not the project's MIT
// licence; they are dev-only and not part of the plugin packages.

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
        public static function to(string $path, array $parameters = [], ?bool $secure = null): string
        {
            return $path;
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
