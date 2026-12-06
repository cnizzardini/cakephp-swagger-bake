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

        $routes = [];
        foreach ($routesByName as $name => $decorators) {
            foreach ($this->uniqueNames((string)$name, $decorators) as $uniqueName => $decorator) {
                $routes[$uniqueName] = $decorator;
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
     * @return array<string, \SwaggerBake\Lib\Route\RouteDecorator>
     */
    private function uniqueNames(string $name, array $decorators): array
    {
        usort($decorators, function (RouteDecorator $a, RouteDecorator $b): int {
            return [strlen((string)$a->getTemplate()), $a->getTemplate()]
                <=> [strlen((string)$b->getTemplate()), $b->getTemplate()];
        });

        $unique = [];
        foreach ($decorators as $index => $decorator) {
            if ($index > 0) {
                $suffix = trim((string)preg_replace('/[^a-z0-9_]+/i', '-', (string)$decorator->getTemplate()), '-');
                $uniqueName = $name . ':' . strtolower($suffix);
                for ($counter = 2; isset($unique[$uniqueName]); $counter++) {
                    $uniqueName = $name . ':' . strtolower($suffix) . ':' . $counter;
                }
                $decorator->setName($uniqueName);
            }
            $unique[(string)$decorator->getName()] = $decorator;
        }

        return $unique;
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
