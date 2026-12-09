<?php

namespace Arbor\exception\events;

use Arbor\exception\ExceptionContext;
use Arbor\events\EventInterface;

final class ExceptionOccurred implements EventInterface
{
    public function __construct(
        public readonly ExceptionContext $exception,
    ) {}
}
