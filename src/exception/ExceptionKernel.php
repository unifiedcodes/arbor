<?php

namespace Arbor\exception;

use Throwable;
use ErrorException;
use Arbor\config\ConfigValue;
use Arbor\http\Response;
use Arbor\exception\Responder;
use Arbor\exception\Normalizer;
use Arbor\http\RequestContext;
use Arbor\exception\events\ExceptionOccurred;
use Arbor\events\Event;
use Arbor\scope\Scope;


class ExceptionKernel
{
    protected Responder $responder;
    protected Normalizer $normalizer;

    public function __construct(
        #[ConfigValue('root.is_debug')]
        protected bool $isDebug
    ) {
        $this->responder = new Responder($isDebug);
        $this->normalizer = new Normalizer();
    }

    public function bind(): void
    {
        set_exception_handler([$this, 'handleException']);
        set_error_handler([$this, 'handleError']);
        register_shutdown_function([$this, 'handleShutdown']);
    }

    public function handleException(Throwable $exception)
    {
        $this->send(
            $this->handle($exception)
        );
    }

    public function handleError(
        int $severity,
        string $message,
        string $file,
        int $line
    ): bool {
        if (!(error_reporting() & $severity)) {
            return false;
        }

        $exception = new ErrorException(
            $message,
            0,
            $severity,
            $file,
            $line
        );

        $this->send(
            $this->handle($exception)
        );
    }

    public function handleShutdown()
    {
        $error = error_get_last();

        if (!$error) {
            return null;
        }

        $allowedErrorTypes = [
            E_ERROR,
            E_PARSE,
            E_CORE_ERROR,
            E_COMPILE_ERROR
        ];

        if (!in_array($error['type'], $allowedErrorTypes, true)) {
            return null;
        }

        $exception = new ErrorException(
            $error['message'],
            0,
            $error['type'],
            $error['file'],
            $error['line']
        );

        $this->send(
            $this->handle($exception)
        );
    }

    public function handle(Throwable $exception)
    {
        $requestContext = Scope::get(RequestContext::class);

        $exceptionContext = $this->normalizer->normalize($exception, $requestContext);

        // event
        $this->emitEvent($exceptionContext);

        // render the response
        return $this->responder->respond($exceptionContext);
    }

    protected function emitEvent(ExceptionContext $context): void
    {
        // try to dispatch and event, and log if it fails.
        try {
            Event::dispatch(new ExceptionOccurred($context));
        } catch (Throwable $e) {
            error_log(sprintf(
                'Exception event dispatch failed: %s in %s:%d',
                $e->getMessage(),
                $e->getFile(),
                $e->getLine()
            ));
        }
    }

    protected function send(string|Response $message): void
    {
        if ($message instanceof Response) {
            $message->send();
        }

        echo $message;
    }
}
