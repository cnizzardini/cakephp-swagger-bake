<?php
declare(strict_types=1);

namespace SwaggerBake\Lib\Route;

use Cake\Routing\Route\Route;
use Cake\Routing\Router;
use InvalidArgumentException;
use SwaggerBake\Lib\Configuration;

/**
 * Finds all RESTful routes that can be included in OpenAPI output based on userland configurations
 */
class RouteScanner
{
    /** @var array<string> */
    private const EXCLUDED_PLUGINS = [
        'DebugKit',
    ];

    private string $prefix;

    /**
     * Array of RouteDecorator instances
     *
     * @var array<\SwaggerBake\Lib\Route\RouteDecorator>
     */
    private array $routes;

    /**
     * @param \Cake\Routing\Router $router CakePHP Router
     * @param \SwaggerBake\Lib\Configuration $config Swagger Configuration
     */
    public function __construct(private Router $router, Configuration $config)
    {
        $this->prefix = $config->getPrefix();
        $this->loadRoutes();
    }

    /**
     * @return array<\SwaggerBake\Lib\Route\RouteDecorator>
     */
    public function getRoutes(): array
    {
        return $this->routes;
    }

    /**
     * Reads RESTful routes from the CakePHP Router. Routes must the prefix config option in the `swagger_bake` config.
     *
     * @return void
     */
    private function loadRoutes(): void
    {
        if (empty($this->prefix) || !filter_var('http://example.com' . $this->prefix, FILTER_VALIDATE_URL)) {
            throw new InvalidArgumentException('route prefix is invalid');
        }

        $routesByName = [];

        foreach ($this->router::routes() as $route) {
            if (!$this->isRouteAllowed($route)) {
                continue;
            }

            $routesByName[$route->getName()][] = new RouteDecorator($route);
        }

        // process names in a fixed order, so generated names don't depend on the order routes were connected in
        ksort($routesByName, SORT_STRING);
        // every original name is reserved, a generated name must not take another route's name
        $taken = array_fill_keys(array_map('strval', array_keys($routesByName)), true);

        $routes = [];
        foreach ($routesByName as $name => $decorators) {
            foreach ($this->uniqueNames((string)$name, $decorators, $taken) as $decorator) {
                $routes[(string)$decorator->getName()] = $decorator;
            }
        }

        ksort($routes);

        $this->routes = $routes;
    }

    /**
     * Route names are built from prefix, plugin, controller and action, so several routes to the same action share
     * a name. The route with the shortest template keeps the name, the others get a suffix derived from their
     * template (and a counter when that is taken too, e.g. one route per method on the same template). The name is
     * also used for the operationId, which must be unique.
     *
     * @param string $name The shared route name
     * @param array<\SwaggerBake\Lib\Route\RouteDecorator> $decorators Routes with this name
     * @param array<string, bool> $taken Names already in use, generated names are added
     * @return array<\SwaggerBake\Lib\Route\RouteDecorator>
     */
    private function uniqueNames(string $name, array $decorators, array &$taken): array
    {
        $key = function (RouteDecorator $decorator): array {
            $template = (string)$decorator->getTemplate();
            $methods = $decorator->getMethods();
            sort($methods);

            return [strlen($template), $template, implode(',', $methods)];
        };
        usort($decorators, fn(RouteDecorator $a, RouteDecorator $b): int => $key($a) <=> $key($b));

        foreach (array_slice($decorators, 1) as $decorator) {
            $suffix = trim((string)preg_replace('/[^a-z0-9_]+/i', '-', (string)$decorator->getTemplate()), '-');
            $base = $name . ':' . strtolower($suffix);
            $uniqueName = $base;
            for ($counter = 2; isset($taken[$uniqueName]); $counter++) {
                $uniqueName = $base . ':' . $counter;
            }
            $taken[$uniqueName] = true;
            $decorator->setName($uniqueName);
        }

        return $decorators;
    }

    /**
     * @param \Cake\Routing\Route\Route $route Route
     * @return bool
     */
    private function isRouteAllowed(Route $route): bool
    {
        if (!str_starts_with($route->template, $this->prefix) || empty($route->template)) {
            return false;
        }

        $defaults = $route->defaults;
        if (empty($defaults['_method'])) {
            return false;
        }
        if (isset($defaults['plugin']) && in_array($defaults['plugin'], self::EXCLUDED_PLUGINS)) {
            return false;
        }

        return true;
    }
}
