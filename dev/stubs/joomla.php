<?php

// SPDX-License-Identifier: MIT
// PHPStan stubs for the Joomla symbols the SEO Bridge plugin class calls.
// Hand-written PHPStan declarations (names and parameter lists only); contains no Joomla code;
// never loaded at runtime.

namespace {
    /** Joomla's site root, defined by its entry points (includes/defines.php). */
    const JPATH_ROOT = '';
}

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

    interface DispatcherInterface
    {
        /** @return callable[] listeners of $event, sorted by priority */
        public function getListeners(?string $event = null);

        public function removeListener(string $eventName, callable $listener): void;
    }
}

namespace Joomla\CMS\WebAsset {
    interface WebAssetManagerInterface {}

    class WebAssetManager implements WebAssetManagerInterface
    {
        /**
         * @param array<string, mixed> $options
         * @param array<string, mixed> $attributes
         * @param list<string>         $dependencies
         */
        public function addInline(string $type, string $content, array $options = [], array $attributes = [], array $dependencies = []): self
        {
            return $this;
        }

        public function disableAsset(string $type, string $name): WebAssetManagerInterface
        {
            return $this;
        }
    }
}

namespace Joomla\CMS\Document {
    use Joomla\CMS\WebAsset\WebAssetManager;

    class Document
    {
        public function getWebAssetManager(): WebAssetManager
        {
            return new WebAssetManager();
        }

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

    class HtmlDocument extends Document {}
}

namespace Joomla\CMS\Application {
    use Joomla\CMS\Document\Document;

    interface CMSApplicationInterface
    {
        public function isClient(string $identifier): bool;

        public function get(string $key, mixed $default = null): mixed;

        public function getDocument(): ?Document;

        public function enqueueMessage(string $msg, string $type = 'message'): void;

        public function getIdentity(): ?\Joomla\CMS\User\User;
    }
}

namespace Joomla\CMS\User {
    class User
    {
        public function authorise(string $action, ?string $assetname = null): bool
        {
            return false;
        }
    }
}

namespace Joomla\CMS\Plugin {
    use Joomla\CMS\Application\CMSApplicationInterface;
    use Joomla\Event\DispatcherInterface;

    abstract class CMSPlugin
    {
        /** @param array<string, mixed> $config */
        public function __construct(array $config = []) {}

        public function setDispatcher(DispatcherInterface $dispatcher): static
        {
            return $this;
        }

        public function loadLanguage(string $extension = '', string $basePath = ''): bool
        {
            return true;
        }

        protected function getApplication(): ?CMSApplicationInterface
        {
            return null;
        }

        /** Real one (DispatcherAwareTrait) throws when unset; plugins always get one. */
        public function getDispatcher(): DispatcherInterface
        {
            throw new \UnexpectedValueException('stub');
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

        public static function _(string $string): string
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

        public function getPath(): string
        {
            return '';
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

        public function set(string $path, mixed $value): mixed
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
