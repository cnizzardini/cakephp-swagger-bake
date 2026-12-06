<?php
declare(strict_types=1);

namespace SwaggerBake\Test\TestCase\Lib\Operation;

use Cake\Routing\RouteBuilder;
use Cake\Routing\Router;
use Cake\TestSuite\TestCase;
use SwaggerBake\Lib\Configuration;
use SwaggerBake\Lib\Model\ModelScanner;
use SwaggerBake\Lib\Route\RouteScanner;
use SwaggerBake\Lib\Swagger;

/**
 * Path parameters and route names when several routes lead to the same action.
 */
class OperationPathParameterRoutesTest extends TestCase
{
    private array $openApi;

    private RouteScanner $routeScanner;

    private Configuration $config;

    public function setUp(): void
    {
        parent::setUp();
        Router::reload();
        Router::createRouteBuilder('/')->scope('/', function (RouteBuilder $builder) {
            $controller = ['controller' => 'OperationPath'];
            $builder->connect('/operation-path/start', $controller + ['action' => 'start'])
                ->setMethods(['POST']);
            $builder->connect('/operation-path/start/{mode}', $controller + ['action' => 'start'], ['pass' => ['mode']])
                ->setMethods(['POST']);
            $builder->connect(
                '/operation-path/camel/{isHomeOffice}',
                $controller + ['action' => 'camelCase'],
                ['pass' => ['isHomeOffice']],
            )->setMethods(['GET']);
            $builder->connect('/operation-path/with-ref/{id}', $controller + ['action' => 'withRef'], ['pass' => ['id']])
                ->setMethods(['GET']);
        });

        $this->config = $config = new Configuration([
            'prefix' => '/',
            'yml' => '/config/swagger-bare-bones.yml',
            'json' => '/webroot/swagger.json',
            'webPath' => '/swagger.json',
            'hotReload' => false,
            'exceptionSchema' => 'Exception',
            'requestAccepts' => ['application/json'],
            'responseContentTypes' => ['application/json'],
            'namespaces' => [
                'controllers' => ['\SwaggerBakeTest\App\\'],
                'entities' => ['\SwaggerBakeTest\App\\'],
                'tables' => ['\SwaggerBakeTest\App\\'],
            ],
        ], SWAGGER_BAKE_TEST_APP);

        $this->routeScanner = new RouteScanner(new Router(), $config);
        $swagger = (new Swagger(new ModelScanner($this->routeScanner, $config), $config))->build();
        $this->openApi = json_decode($swagger->toString(), true);
    }

    public function tearDown(): void
    {
        Router::reload();
        parent::tearDown();
    }

    public function test_routes_with_the_same_name_are_all_documented(): void
    {
        $this->assertArrayHasKey('/operation-path/start', $this->openApi['paths']);
        $this->assertArrayHasKey('/operation-path/start/{mode}', $this->openApi['paths']);

        $this->assertSame(
            ['operationpath:start', 'operationpath:start:operation-path-start-mode'],
            array_values(array_filter(
                array_keys($this->routeScanner->getRoutes()),
                fn(string $name) => str_starts_with($name, 'operationpath:start'),
            )),
        );
    }

    public function test_routes_sharing_name_and_template_are_all_kept(): void
    {
        Router::reload();
        Router::createRouteBuilder('/')->scope('/', function (RouteBuilder $builder) {
            $route = ['controller' => 'OperationPath', 'action' => 'start'];
            $builder->connect('/operation-path/start', $route)->setMethods(['POST']);
            $builder->connect('/operation-path/start/{mode}', $route, ['pass' => ['mode']])->setMethods(['POST']);
            $builder->connect('/operation-path/start/{mode}', $route, ['pass' => ['mode']])->setMethods(['PUT']);
        });

        $routes = (new RouteScanner(new Router(), $this->config))->getRoutes();

        $this->assertSame(
            [
                'operationpath:start',
                'operationpath:start:operation-path-start-mode',
                'operationpath:start:operation-path-start-mode:2',
            ],
            array_keys($routes),
        );
    }

    public function test_operation_ids_stay_unique(): void
    {
        $this->assertSame(
            'operationpath:start:post',
            $this->openApi['paths']['/operation-path/start']['post']['operationId'],
            'The route with the shortest template keeps its operationId',
        );
        $this->assertSame(
            'operationpath:start:operation-path-start-mode:post',
            $this->openApi['paths']['/operation-path/start/{mode}']['post']['operationId'],
        );
    }

    public function test_path_param_attribute_skips_routes_without_the_variable(): void
    {
        $this->assertEmpty($this->openApi['paths']['/operation-path/start']['post']['parameters'] ?? []);

        $params = $this->openApi['paths']['/operation-path/start/{mode}']['post']['parameters'];
        $this->assertCount(1, $params);
        $this->assertSame('mode', $params[0]['name']);
        $this->assertSame('Work mode', $params[0]['description']);
        $this->assertTrue($params[0]['required']);
        $this->assertSame(['office', 'home'], $params[0]['schema']['enum']);
    }

    public function test_path_param_names_keep_their_case(): void
    {
        $params = $this->openApi['paths']['/operation-path/camel/{isHomeOffice}']['get']['parameters'];

        $this->assertCount(1, $params);
        $this->assertSame('isHomeOffice', $params[0]['name']);
        $this->assertSame('integer', $params[0]['schema']['type']);
        $this->assertSame('Home office flag', $params[0]['description']);
    }

    public function test_path_param_ref_replaces_the_route_parameter(): void
    {
        $params = $this->openApi['paths']['/operation-path/with-ref/{id}']['get']['parameters'];

        $this->assertSame([['$ref' => '#/components/parameters/RecordId']], $params);
    }
}
