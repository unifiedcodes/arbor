<?php

namespace Arbor\router;


use Arbor\router\Registry;
use Arbor\router\Group;
use Arbor\router\URLBuilder;
use Arbor\router\ErrorRouter;
use Arbor\router\RouteMethods;
use Arbor\http\Response;
use Arbor\config\ConfigValue;
use Arbor\pipeline\Pipeline;
use Arbor\scope\Scope;
use Arbor\http\RequestContext;
use Exception;

/**
 * Class Router (Router Orchestrator)
 *
 * Manages route registration, grouping, resolution, and dispatching.
 * This class handles grouping of routes, adding individual routes,
 * and resolving incoming HTTP requests to the corresponding route handlers.
 *
 * @package Arbor\router
 */
class Router
{
    /**
     * Trait providing route registration methods such as get(), put(), post(), etc.
     */
    use RouteMethods;

    /**
     * The registry that holds the route tree.
     *
     * @var Registry
     */
    protected Registry $registry;

    /**
     * The group manager for handling route groups.
     *
     * @var Group
     */
    protected Group $group;


    /**
     * Error router instance.
     *
     * @var ErrorRouter
     */
    protected ErrorRouter $errorRouter;

    protected URLBuilder $URLBuilder;

    /**
     * Pending group options to be applied for route grouping.
     *
     * @var array
     */
    protected array $groupOptions = [];


    /**
     * Keeps last added path, node, meta.
     *
     * @var RouteContext
     */
    protected array $lastEntry;


    /**
     * Router constructor.
     *
     * Initializes the registry and group manager.
     */
    public function __construct(
        protected Pipeline $pipeline,

        #[ConfigValue('root.url')]
        string $baseURI
    ) {
        $this->registry = new Registry();
        $this->group = new Group();
        $this->errorRouter = new ErrorRouter();
        $this->URLBuilder = new URLBuilder($baseURI);
    }

    /**
     * Sets options for the next group of routes.
     *
     * @param array $options The group options (e.g., prefix, namespace, middlewares).
     *
     * @return self
     */
    public function groupOptions(array $options): self
    {
        $this->groupOptions = $options;
        return $this;
    }

    /**
     * Groups routes together using the provided callback.
     *
     * Applies any pending group options, executes the callback to define
     * the routes within the group, and then removes the group from the stack.
     *
     * @param callable $callback The callback that defines the grouped routes.
     *
     * @return void
     */
    public function group(callable $callback): void
    {
        $this->group->push($this->groupOptions);

        // Clear pending options after applying.
        $this->groupOptions = [];

        $callback($this);

        $this->group->pop();
    }

    /**
     * Loads and groups routes from a file.
     *
     * The file should return or define routes using the provided router instance.
     *
     * @param string $filePath The file path containing route definitions.
     *
     * @return void
     */
    public function groupByFile(string $filePath): void
    {
        $this->group(function () use ($filePath): void {
            // Explicitly set $router for use within the required file.
            $router = $this;
            require_once $filePath;
        });
    }

    /**
     * Loads and groups routes from all PHP files in a directory.
     *
     * Routes from all files will be grouped together under the current groupOptions.
     *
     * @param string $directoryPath The path to the directory containing route definition files.
     *
     * @throws Exception If the directory does not exist or is not readable.
     *
     * @return void
     */
    public function groupByDir(string $directoryPath): void
    {
        if (!is_dir($directoryPath) || !is_readable($directoryPath)) {
            throw new Exception("Directory '{$directoryPath}' does not exist or is not readable.");
        }

        $files = glob(rtrim($directoryPath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . '*.php');

        $this->group(function () use ($files): void {
            $router = $this;
            foreach ($files as $file) {
                require_once $file;
            }
        });
    }

    /**
     * Adds a new route to the registry.
     *
     * If a group is active, the route path is prefixed with the group's prefix,
     * and the group ID is applied.
     *
     * @param string               $path    The route path.
     * @param mixed                $handler The route handler (callable, string, or array).
     * @param string               $verb    The HTTP verb for the route.
     *
     * @return self
     */
    public function addRoute(string $path, mixed $handler, string $verb): self
    {
        // Check if a group is active and apply group options.
        if ($this->group->isGroupActive()) {
            $path = $this->group->getGroupedPath($path);
            $groupId = $this->group->getCurrentGroupId();
        }


        // Push groupID to registry.
        $node = $this->registry->add(
            $path,
            $handler,
            $verb,
            [],
            isset($groupId) ? $groupId : null
        );


        // keeping context of just added route.
        $this->lastEntry = [
            'handler' => $handler,
            'path' => !empty($path) ? $path : '/',
            'node' => $node,
            'meta' => $node->getMeta($verb),
            'verb' => $verb
        ];

        return $this;
    }


    public function resolve(string $path, string $verb, ?string $fallback = null): RouteContext
    {
        // Find a route match.
        $routeContext = $this->registry->matchPath($path, $verb, $fallback)
            ->withRouteName(
                $this->getRouteName($path, $verb)
            );

        $groupId = $routeContext->groupId();

        if ($groupId) {
            // get group middlewares and combine with route middlewares.
            $routeContext = $routeContext->withMergedMiddlewares(
                $this->group->getMiddlewares($groupId)
            );

            // get group attributes and combine with route attributes.
            $routeContext = $routeContext->withMergedAttributes(
                $this->group->getAttributes($groupId)
            );
        }

        return $routeContext;
    }


    public function resolveErrorPage(int $errorCode, string $verb): RouteContext
    {
        $basePath = '/__error__/';

        $path = $basePath . $errorCode;

        $fallbackPath = $basePath . 'default';

        return $this->resolve($path, $verb, $fallbackPath);
    }


    /**
     * Loads error page handlers from a file and registers them with the Registry.
     *
     * The file at the specified path must return an associative array where the keys 
     * are error codes and the values are valid route handler definitions. This 
     * allows for centralized, file-based configuration of global error handling.
     *
     * @param string $filePath The path to the file containing error page definitions.
     *
     * @throws Exception If the file does not return an array.
     *
     * @return void
     */
    public function errorPagesByFile(string $filePath): void
    {
        // Explicitly set $router for use within the required file.
        $router = $this;
        $errorPages = require_once $filePath;

        if (!is_array($errorPages)) {
            throw new Exception("The file '{$filePath}' must return an array.");
        }

        $this->registry->setErrorPages($errorPages);
    }


    /**
     * Dispatches the request using the provided pipeline factory.
     *
     * Delegates the request handling to the Dispatcher, which processes the route
     * and returns a response.
     *
     * @param RouteContext           $route           The resolved route context.
     *
     * @return mixed The response returned by the route.
     * 
     */
    public function dispatch(RouteContext $routeContext, ?string $via = null): mixed
    {
        // set routecontext into scope.
        Scope::set(RouteContext::class, $routeContext);

        $requestContext = Scope::get(RequestContext::class);

        $pipeline = $this->pipeline
            ->send($requestContext)
            ->through(
                $routeContext->middlewares()
            );

        return $pipeline->then(
            $routeContext->handler(),
            $routeContext->parameters()
        );
    }

    /**
     * Adds named registry to URLBuilder.
     * 
     * @param string $name
     * 
     * @return void
     */
    public function name(string $name): self
    {
        if (!empty($this->lastEntry['path'])) {
            $this->URLBuilder->add($name, $this->lastEntry['path'], $this->lastEntry['verb']);
        }

        return $this;
    }

    /**
     * Adds named registry to URLBuilder.
     * 
     * @param string $name
     * 
     * @return void
     */
    public function attributes(array $attributes): self
    {
        if (!empty($this->lastEntry['meta'])) {
            $this->lastEntry['meta']->setAttributes($attributes);
        }

        return $this;
    }


    public function middlewares(array $middlewares): self
    {
        if (!empty($this->lastEntry['meta'])) {
            $this->lastEntry['meta']->addMiddlewares($middlewares);
        }

        return $this;
    }

    /**
     * Generates an absolute URL for a named route.
     *
     * @param string $name The name of the route.
     * @param array $parameters Optional parameters for the route.
     * @return string|null The absolute URL if found, otherwise null.
     */
    public function url(string $name, array $parameters = []): ?string
    {
        $routeURL = $this->URLBuilder->getAbsoluteURL($name, $parameters);
        return $routeURL;
    }


    public function getRouteName(string $path, string $verb): string
    {
        return $this->URLBuilder->getRouteName($path, $verb);
    }

    /**
     * Generates a relative URL for a named route.
     *
     * @param string $name The name of the route.
     * @param array $parameters Optional parameters for the route.
     * @return string|null The relative URL if found, otherwise null.
     */
    public function relativeURL(string $name, array $parameters = []): ?string
    {
        $routeURL = $this->URLBuilder->getRelativeURL($name, $parameters);
        return $routeURL;
    }

    public function getRouteTree()
    {
        return $this->registry->getRouteTree();
    }

    public function getGroupById($id)
    {
        return $this->group->getGroupById($id);
    }

    public function error(): ErrorRouter
    {
        return $this->errorRouter;
    }


    public function resolveCommand(string $command): RouteContext
    {
        $basePath = '/__console__/';

        $path = $basePath . $command;
        $fallbackPath = $basePath . 'default';

        return $this->resolve($path, 'CLI', $fallbackPath);
    }


    public function command(string $name, mixed $handler): self
    {
        return $this->addRoute(
            '/__console__/' . $name,
            $handler,
            'CLI'
        );
    }

    public function commandGroup(string $name, callable $callback): self
    {
        $name = trim($name, ':');

        $commandRouter = new CommandGroup($this, $name);

        $callback($commandRouter);

        return $this;
    }
}
