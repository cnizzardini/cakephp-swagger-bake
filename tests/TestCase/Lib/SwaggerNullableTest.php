<?php

namespace SwaggerBake\Test\TestCase\Lib;

use Cake\Routing\Router;
use Cake\TestSuite\TestCase;
use SwaggerBake\Lib\Configuration;
use SwaggerBake\Lib\Model\ModelScanner;
use SwaggerBake\Lib\OpenApi\Schema;
use SwaggerBake\Lib\OpenApi\SchemaProperty;
use SwaggerBake\Lib\Route\RouteScanner;
use SwaggerBake\Lib\Swagger;

class SwaggerNullableTest extends TestCase
{
    public function test_openapi_30_keeps_nullable_keyword(): void
    {
        $note = $this->render('/config/swagger-bare-bones.yml')['components']['schemas']['Film']['properties']['note'];

        $this->assertEquals(['type' => 'string', 'nullable' => true], $note);
    }

    public function test_openapi_31_renders_type_array(): void
    {
        $openApi = $this->render('/config/swagger-openapi-31.yml');

        $this->assertSame('3.1.0', $openApi['openapi']);
        $this->assertSame(
            ['type' => ['string', 'null']],
            $openApi['components']['schemas']['Film']['properties']['note'],
        );
        $this->assertSame(
            ['type' => 'integer'],
            $openApi['components']['schemas']['Film']['properties']['id'],
        );
        $this->assertSame(
            [
                'description' => 'Lead actor',
                'anyOf' => [['$ref' => '#/components/schemas/Actor'], ['type' => 'null']],
            ],
            $openApi['components']['schemas']['Film']['properties']['actor'],
        );
    }

    /**
     * Builds the document from the base YAML with a `Film` schema that has a nullable `note` and a nullable `actor` reference.
     *
     * @param string $yml Base YAML, relative to the test app
     * @return array
     */
    private function render(string $yml): array
    {
        $config = new Configuration([
            'prefix' => '/',
            'yml' => $yml,
            'json' => '/webroot/swagger.json',
            'webPath' => '/swagger.json',
            'hotReload' => false,
            'namespaces' => [
                'controllers' => ['\SwaggerBakeTest\App\\'],
                'entities' => ['\SwaggerBakeTest\App\\'],
                'tables' => ['\SwaggerBakeTest\App\\'],
            ],
        ], SWAGGER_BAKE_TEST_APP);
        $swagger = (new Swagger(new ModelScanner(new RouteScanner(new Router(), $config), $config), $config))->build();

        $openApi = $swagger->getArray();
        $openApi['components']['schemas']['Film'] = (new Schema())
            ->setName('Film')
            ->setType('object')
            ->setProperties([
                (new SchemaProperty())->setName('id')->setType('integer'),
                (new SchemaProperty())->setName('note')->setType('string')->setNullable(true),
                (new SchemaProperty())->setName('actor')->setDescription('Lead actor')
                    ->setRefEntity('#/components/schemas/Actor')->setNullable(true),
            ]);
        $swagger->setArray($openApi);

        return json_decode($swagger->toString(), true);
    }
}
