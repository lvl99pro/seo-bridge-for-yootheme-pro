<?php

declare(strict_types=1);

/** @var array<string, mixed> $props resolved element props (dynamic sources already applied) */

\SeoBridge\Core\Collector::collectSchema($props);

// Intentionally no output: the element only feeds the page's structured data.
