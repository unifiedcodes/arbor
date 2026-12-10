<?php

namespace Arbor\console;

use Arbor\router\Route;
use Arbor\console\ConsoleContext;
use Arbor\router\RouteContext;
use Exception;
use RuntimeException;


class ConsoleKernel
{
    public function handle(ConsoleContext $context): string
    {
        $command = $context->route();

        if (!$command) {
            // Handle missing command / show help.
            return 'cli route handle/command missing';
        }

        $routeContext = $this->getRoute($command);

        if ($routeContext) {
            Route::dispatch($routeContext);
        }

        return 0;
    }

    protected function getRoute(string $command): ?RouteContext
    {
        try {

            return Route::resolveConsole($command);
            // finding registered route.

        } catch (Exception $exception) {

            if ($exception->getCode() === 404) {
                throw new RuntimeException("Command '{$command}' does not exist or is not registered.", 0, $exception);
            }

            throw $exception;
        }
    }
}
