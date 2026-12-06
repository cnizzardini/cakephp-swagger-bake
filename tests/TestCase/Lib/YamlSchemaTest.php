<?php

namespace SwaggerBake\Test\TestCase\Lib;

use Cake\Routing\RouteBuilder;
use Cake\Routing\Router;
use Cake\TestSuite\TestCase;
use stdClass;
use SwaggerBake\Lib\Configuration;
use SwaggerBake\Lib\Model\ModelScanner;
use SwaggerBake\Lib\OpenApi\Schema;
use SwaggerBake\Lib\OpenApi\SchemaProperty;
use SwaggerBake\Lib\Route\RouteScanner;
use SwaggerBake\Lib\Schema\SchemaFromYamlFactory;
use SwaggerBake\Lib\Schema\SchemaPropertyFromYamlFactory;
use SwaggerBake\Lib\Swagger;
use Symfony\Component\Yaml\Yaml;

/**
 * Schemas from the base YAML render as written, including keywords SwaggerBake doesn't model.
 */
class YamlSchemaTest extends TestCase
{
    private const YAML = '/config/swagger-yaml-schemas.yml';

    /**
     * @var string[]
     */
    public array $fixtures = [
        'plugin.SwaggerBake.Employees',
    ];

    private Swagger $swagger;

    public function setUp(): void
    {
        parent::setUp();
        Router::createRouteBuilder('/')->scope('/', function (RouteBuilder $builder) {
            $builder->setExtensions(['json']);
            $builder->resources('Employees', ['only' => ['create']]);
        });

        $config = new Configuration([
            'prefix' => '/',
            'yml' => self::YAML,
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

        $this->swagger = (new Swagger(new ModelScanner(new RouteScanner(new Router(), $config), $config), $config))
            ->build();
    }

    public function test_schemas_render_as_written(): void
    {
        $expected = Yaml::parseFile(SWAGGER_BAKE_TEST_APP . self::YAML, Yaml::PARSE_OBJECT_FOR_MAP)
            ->components
            ->schemas;
        $schemas = json_decode($this->swagger->toString())->components->schemas;

        foreach (get_object_vars($expected) as $name => $schema) {
            $this->assertEquals($schema, $schemas->{$name}, "Schema $name");
        }
    }

    public function test_empty_maps_render_as_objects(): void
    {
        $json = $this->swagger->toString();
        $schemas = json_decode($json)->components->schemas;

        $this->assertInstanceOf(stdClass::class, $schemas->Anything->properties);
        $this->assertInstanceOf(stdClass::class, $schemas->Empty);
        $this->assertStringNotContainsString('"properties": []', $json);
    }

    public function test_parsed_schema_resolves_type_arrays(): void
    {
        $schema = $this->swagger->getSchemaByName('HolidayList');
        $this->assertInstanceOf(Schema::class, $schema);
        $this->assertEquals('object', $schema->getType());

        $properties = $schema->getProperties();
        $this->assertEquals('string', $properties['note']->getType());
        $this->assertTrue($properties['note']->toArray()['nullable']);

        /** @var \SwaggerBake\Lib\OpenApi\Schema $staffMember */
        $staffMember = $properties['staff_member'];
        $this->assertInstanceOf(Schema::class, $staffMember);
        $this->assertEquals('integer', $staffMember->getProperties()['id']->getType());

        $this->assertEquals('string', $this->swagger->getSchemaByName('NullableName')->getType());
    }

    public function test_modified_schema_keeps_unmodelled_keywords(): void
    {
        $this->swagger->getSchemaByName('Holiday')->pushProperty(new SchemaProperty('name', 'string'));

        $holiday = json_decode($this->swagger->toString(), true)['components']['schemas']['Holiday'];

        $this->assertArrayHasKey('name', $holiday['properties']);
        $this->assertArrayHasKey('date', $holiday['properties']);
        $this->assertFalse($holiday['additionalProperties']);
    }

    public function test_factory_does_not_copy_one_of_into_not(): void
    {
        $schema = (new SchemaFromYamlFactory())->create('Union', [
            'oneOf' => [['type' => 'string'], ['type' => 'integer']],
        ]);

        $this->assertEmpty($schema->getNot());
        $this->assertCount(2, $schema->getOneOf());
    }

    public function test_property_factory_accepts_open_api_31_values(): void
    {
        $property = (new SchemaPropertyFromYamlFactory())->create('id', [
            'type' => ['integer', 'null'],
            'exclusiveMinimum' => 0,
            'required' => ['id'],
        ]);

        $this->assertEquals('integer', $property->getType());
        $this->assertFalse($property->isRequired());
        $this->assertTrue($property->toArray()['nullable']);
    }
}
