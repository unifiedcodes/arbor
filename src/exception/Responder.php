<?php

namespace Arbor\exception;

use Arbor\exception\template\HTML;
use Arbor\execution\ExecutionContext;
use Arbor\http\Response;
use Arbor\http\Respond;
use Arbor\router\Route;
use Arbor\http\RequestContext;
use Arbor\scope\Scope;
use RuntimeException;
use Throwable;

/**
 * Renderer class responsible for rendering exceptions into HTTP responses.
 * 
 * This class handles the transformation of exceptions into appropriate HTTP responses,
 * supporting both debug mode with detailed error trails and production mode with
 * custom error pages or fallback responses. It prevents infinite error recursion
 * by tracking error handling state in the request context.
 */
class Responder
{
    public function __construct(protected bool $isDebug) {}


    public function respond(ExceptionContext $exceptionContext): string|Response
    {
        $exeType = 'cli';

        $executionContext = Scope::get(ExecutionContext::class);

        if ($executionContext) {
            $exeType = $executionContext->type()->value;
        }

        if ($exeType === 'http') {
            return $this->responseHTTP($exceptionContext);
        }

        return $this->responseRaw($exceptionContext);
    }


    protected function responseRaw(ExceptionContext $errCtx): string
    {
        return "{$errCtx->code()} - {$errCtx->message()}, at {$errCtx->file()} on line {$errCtx->line()}, ";
    }


    public function responseHTTP(ExceptionContext $exceptionContext)
    {
        if ($this->isDebug) {
            return Respond::html(HTML::page($exceptionContext), 500);
        }

        $requestContext = Scope::get(RequestContext::class);

        if ($requestContext) {
            return $this->httpResponse($exceptionContext, $requestContext);
        }

        return $this->httpResponseLine($exceptionContext);
    }


    public function httpResponse(ExceptionContext $exceptionContext, RequestContext $requestContext): Response
    {
        // Prevent infinite error recursion
        if ($requestContext->isErrorRequest()) {
            return $this->httpResponseLine($exceptionContext);
        }

        // Create an error request context
        $errorRequestContext = $requestContext->withError();
        Scope::set(RequestContext::class, $errorRequestContext);

        try {

            return $this->httpDispatch($exceptionContext, $requestContext);
            // dispatch error page.

        } catch (Throwable $th) {
            // Error page itself failed → never recurse
            return $this->httpResponseLine($exceptionContext);
        }
    }


    public function httpDispatch(ExceptionContext $exceptionContext, RequestContext $requestContext): Response
    {
        // Resolve a dedicated error page
        $errorRoute = Route::resolveErrorPage(
            $exceptionContext->code(),
            $requestContext->getMethod()
        );

        // No dedicated error page → default response
        if ($errorRoute === null) {
            return $this->httpResponseLine($exceptionContext);
        }

        // Dispatch the error route
        return Route::dispatch($errorRoute);
    }


    protected function httpResponseLine(ExceptionContext $errCtx): Response
    {
        $code = $errCtx->code();
        $message = "{$errCtx->message()}, at {$errCtx->file()} on line {$errCtx->line()}";

        return Respond::error(
            $code,
            $message
        );
    }
}
