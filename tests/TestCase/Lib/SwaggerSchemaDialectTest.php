<?php

namespace SwaggerBake\Test\TestCase\Lib;

use Cake\Routing\Router;
use Cake\TestSuite\TestCase;
use Cake\Validation\Validator;
use MixerApi\Core\Model\ModelProperty;
use PHPUnit\Framework\Attributes\DataProvider;
use SwaggerBake\Lib\Configuration;
use SwaggerBake\Lib\Model\ModelScanner;
use SwaggerBake\Lib\OpenApi\Schema;
use SwaggerBake\Lib\OpenApi\SchemaProperty;
use SwaggerBake\Lib\Route\RouteScanner;
use SwaggerBake\Lib\Schema\SchemaPropertyValidation;
use SwaggerBake\Lib\Swagger;

class SwaggerSchemaDialectTest extends TestCase
{
    public static function baseYamls(): array
    {
        return [
            '3.0' => ['/config/swagger-bare-bones.yml'],
            '3.1' => ['/config/swagger-openapi-31.yml'],
            '3.2' => ['/config/swagger-openapi-32.yml'],
        ];
    }

    public function test_option_is_off_by_default(): void
    {
        $this->assertFalse($this->swagger('/config/swagger-openapi-31.yml', null)[1]->isConvertSchemaDialect());
    }

    /**
     * With the option off, the output is exactly what SwaggerBake rendered before it existed.
     */
    #[DataProvider('baseYamls')]
    public function test_option_off_renders_openapi_30_syntax_for_every_version(string $yml): void
    {
        foreach ([null, false] as $option) {
            [$swagger, $config] = $this->swagger($yml, $option);
            $json = $swagger->toString();

            $this->assertSame(json_encode($swagger->getArray(), $config->getJsonOptions()), $json);
            $film = json_decode($json, true)['components']['schemas']['Film']['properties'];
            $this->assertEquals(['type' => 'string', 'nullable' => true], $film['note']);
            $this->assertSame(
                ['type' => 'integer', 'minimum' => 1, 'exclusiveMinimum' => true],
                $this->bounds($film['rating']),
            );
        }
    }

    public function test_option_on_leaves_openapi_30_unchanged(): void
    {
        [$swagger, $config] = $this->swagger('/config/swagger-bare-bones.yml', true);

        $this->assertSame(json_encode($swagger->getArray(), $config->getJsonOptions()), $swagger->toString());
    }

    public static function convertedYamls(): array
    {
        return [
            '3.1' => ['/config/swagger-openapi-31.yml', '3.1.0'],
            '3.2' => ['/config/swagger-openapi-32.yml', '3.2.0'],
        ];
    }

    #[DataProvider('convertedYamls')]
    public function test_option_on_renders_openapi_31_syntax(string $yml, string $version): void
    {
        $openApi = json_decode($this->swagger($yml, true)[0]->toString(), true);
        $film = $openApi['components']['schemas']['Film']['properties'];

        $this->assertSame($version, $openApi['openapi']);
        $this->assertSame(['type' => ['string', 'null']], $film['note']);
        $this->assertSame(['type' => 'integer'], $film['id']);
        $this->assertSame(
            ['description' => 'Lead actor', 'anyOf' => [['$ref' => '#/components/schemas/Actor'], ['type' => 'null']]],
            $film['actor'],
        );
        $this->assertSame(['type' => 'integer', 'exclusiveMinimum' => 1], $this->bounds($film['rating']));
        $this->assertSame(['type' => 'number', 'exclusiveMaximum' => 99.5], $this->bounds($film['discount']));
        $this->assertArrayHasKey('x-swagger-bake', $openApi, 'Extensions stay as they are');
    }

    /**
     * Keeps the keywords this test is about, in a stable order.
     *
     * @param array $property Rendered property
     * @return array
     */
    private function bounds(array $property): array
    {
        $keys = ['type', 'minimum', 'exclusiveMinimum', 'maximum', 'exclusiveMaximum'];

        return array_intersect_key(array_replace(array_flip($keys), $property), array_intersect_key($property, array_flip($keys)));
    }

    /**
     * Builds the document from the base YAML with a `Film` schema that has a nullable `note`, a nullable `actor`
     * reference, and exclusive bounds from Cake's `greaterThan` and `lessThan` validation rules.
     *
     * @param string $yml Base YAML, relative to the test app
     * @param bool|null $option `convertSchemaDialect`, or null to leave it out
     * @return array{\SwaggerBake\Lib\Swagger, \SwaggerBake\Lib\Configuration}
     */
    private function swagger(string $yml, ?bool $option): array
    {
        $settings = [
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
        ];
        if ($option !== null) {
            $settings['convertSchemaDialect'] = $option;
        }
        $config = new Configuration($settings, SWAGGER_BAKE_TEST_APP);
        $swagger = (new Swagger(new ModelScanner(new RouteScanner(new Router(), $config), $config), $config))->build();

        $validator = (new Validator())->greaterThan('rating', 1)->lessThan('discount', 99.5);
        $rating = (new SchemaPropertyValidation(
            $validator,
            (new SchemaProperty())->setName('rating')->setType('integer'),
            (new ModelProperty())->setName('rating')->setType('integer'),
        ))->withValidations();
        $discount = (new SchemaPropertyValidation(
            $validator,
            (new SchemaProperty())->setName('discount')->setType('number'),
            (new ModelProperty())->setName('discount')->setType('decimal'),
        ))->withValidations();

        $openApi = $swagger->getArray();
        $openApi['components']['schemas']['Film'] = (new Schema())
            ->setName('Film')
            ->setType('object')
            ->setProperties([
                (new SchemaProperty())->setName('id')->setType('integer'),
                (new SchemaProperty())->setName('note')->setType('string')->setNullable(true),
                (new SchemaProperty())->setName('actor')->setDescription('Lead actor')
                    ->setRefEntity('#/components/schemas/Actor')->setNullable(true),
                $rating,
                $discount,
            ]);
        $swagger->setArray($openApi);

        return [$swagger, $config];
    }
}
