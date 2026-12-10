<?php

namespace Arbor\execution;

use Arbor\execution\ExecutionType;
use Arbor\config\Config;
use Arbor\container\Container;
use Arbor\scope\Scope;
use Arbor\http\RequestFactory;
use Arbor\http\RequestContext;
use Arbor\http\HttpKernel;
use Arbor\http\Response;
use Arbor\console\ConsoleContext;
use Arbor\console\ConsoleKernel;
use Arbor\exception\ExceptionKernel;
use Throwable;


class ExecutionKernel
{
    public function http(): Response
    {
        $request = RequestFactory::fromGlobals();

        return $this->run(
            ExecutionType::HTTP,

            static function () use ($request) {
                $requestContext = RequestContext::from(
                    $request,
                    Config::get('root.url_prefix')
                );

                Scope::set(
                    RequestContext::class,
                    $requestContext
                );

                $httpKernel = Container::get(HttpKernel::class);

                return $httpKernel->handle($requestContext);
            }
        );
    }

    public function cli(): string
    {
        $argv = $_SERVER['argv'] ?? [];

        return $this->run(
            ExecutionType::CLI,

            static function () use ($argv) {

                $consoleContext = ConsoleContext::from($argv);

                Scope::set(
                    ConsoleContext::class,
                    $consoleContext
                );

                $consoleKernel = Container::get(ConsoleKernel::class);

                return $consoleKernel->handle($consoleContext);
            }
        );
    }

    public function run(
        ExecutionType $type,
        callable $callback
    ): mixed {
        $initialOBLevel = ob_get_level();

        Scope::enter();

        try {
            Scope::set(
                ExecutionContext::class,
                new ExecutionContext($type)
            );

            return $callback();
            // normal execution.

        } catch (Throwable $exception) {

            return $this->handleException($exception);
            // handling exceptions.

        } finally {

            $this->cleanOutputBuffer($initialOBLevel);
            Scope::leave();
            // cleaning output buffer and leaving current scope.
        }
    }

    protected function cleanOutputBuffer(int $initialOBLevel): void
    {
        while (ob_get_level() > $initialOBLevel) {
            ob_end_clean();
        }
    }

    protected function handleException(Throwable $exception): mixed
    {
        return Container::get(ExceptionKernel::class)
            ->handle($exception);
    }
}
