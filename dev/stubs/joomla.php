<?php

// PHPStan stubs: only the Joomla symbols the SEO Bridge plugin class uses. Signatures follow
// Joomla 5 (libraries/src, libraries/vendor/joomla). Never loaded at runtime.

namespace Joomla\Event {
    final class Priority
    {
        public const MIN = -3;
        public const LOW = -2;
        public const BELOW_NORMAL = -1;
        public const NORMAL = 0;
        public const ABOVE_NORMAL = 1;
        public const HIGH = 2;
        public const MAX = 3;
    }

    interface SubscriberInterface
    {
        /** @return array<string, string|array{0: string, 1?: int}> */
        public static function getSubscribedEvents(): array;
    }
}

namespace Joomla\CMS\Document {
    class Document
    {
        public function setMetaData(string $name, mixed $content, string $attribute = 'name'): static
        {
            return $this;
        }

        public function setTitle(string $title): static
        {
            return $this;
        }

        public function setDescription(string $description): static
        {
            return $this;
        }
    }

    class HtmlDocument extends Document
    {
    }
}

namespace Joomla\CMS\Application {
    use Joomla\CMS\Document\Document;

    interface CMSApplicationInterface
    {
        public function isClient(string $identifier): bool;

        public function get(string $key, mixed $default = null): mixed;

        public function getDocument(): ?Document;
    }
}

namespace Joomla\CMS\Plugin {
    use Joomla\CMS\Application\CMSApplicationInterface;

    abstract class CMSPlugin
    {
        protected function getApplication(): ?CMSApplicationInterface
        {
            return null;
        }
    }
}

namespace Joomla\CMS\Language {
    class Text
    {
        public static function sprintf(string $string, mixed ...$args): string
        {
            return $string;
        }
    }
}

namespace Joomla\CMS\Uri {
    class Uri
    {
        public static function root(bool $pathonly = false, ?string $path = null): string
        {
            return '/';
        }

        public static function getInstance(string $uri = 'SERVER'): self
        {
            return new self();
        }

        /** @param list<string> $parts */
        public function toString(array $parts = ['scheme', 'user', 'pass', 'host', 'port', 'path', 'query', 'fragment']): string
        {
            return '';
        }
    }
}

namespace Joomla\Registry {
    class Registry
    {
        /** @return array<mixed> */
        public function toArray(): array
        {
            return [];
        }

        public function set(string $path, mixed $value, ?string $separator = null): mixed
        {
            return $value;
        }
    }
}

namespace Joomla\CMS\Event\Plugin\System\Schemaorg {
    use Joomla\Registry\Registry;

    class BeforeCompileHeadEvent
    {
        public function getSchema(): Registry
        {
            return new Registry();
        }

        public function getContext(): string
        {
            return '';
        }
    }
}
