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
        $schemas = json_decode($this->swagger->toString())->components->schemas;

        $this->assertInstanceOf(stdClass::class, $schemas->Anything->properties);
        $this->assertInstanceOf(stdClass::class, $schemas->Empty);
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

    public function test_literal_values_render_as_written(): void
    {
        $literals = json_decode($this->swagger->toString())->components->schemas->Literals->properties;

        $this->assertEquals(new stdClass(), $literals->settings->const);
        $this->assertEquals(new stdClass(), $literals->settings->default);
        $this->assertEquals([new stdClass(), []], $literals->choice->enum);
        $this->assertSame([], $literals->payload->const->items);
        $this->assertSame([], $literals->payload->const->properties);
        $this->assertEquals(new stdClass(), $literals->payload->examples[0]->not);
        $this->assertSame('string', $literals->not->type);
        $this->assertEquals(new stdClass(), $literals->items->items);
    }

    public function test_boolean_schemas_render_as_written(): void
    {
        $schemas = json_decode($this->swagger->toString())->components->schemas;

        $this->assertTrue($schemas->AnyValue);
        $this->assertFalse($schemas->NoValue);
        $this->assertFalse($schemas->BooleanSubschemas->not);
        $this->assertTrue($schemas->BooleanSubschemas->properties->anything);
        $this->assertFalse($schemas->BooleanSubschemas->properties->never);
        $this->assertFalse($schemas->BooleanSubschemas->properties->tuple->items);
        $this->assertTrue($schemas->BooleanSubschemas->properties->tuple->prefixItems[0]);
    }

    public function test_modified_boolean_schema_keeps_its_meaning(): void
    {
        $this->swagger->getSchemaByName('NoValue')->setDescription('Never valid');
        $this->swagger->getSchemaByName('AnyValue')->setDescription('Always valid');

        $schemas = json_decode($this->swagger->toString(), true)['components']['schemas'];

        $this->assertEquals(['not' => [], 'description' => 'Never valid'], $schemas['NoValue']);
        $this->assertEquals(['description' => 'Always valid'], $schemas['AnyValue']);
    }

    public function test_changing_one_keyword_keeps_the_rest_of_the_definition(): void
    {
        $this->swagger->getSchemaByName('HolidayList')->setDescription('Holidays of a year');

        $expected = $this->writtenSchema('HolidayList');
        $expected->description = 'Holidays of a year';

        $this->assertEquals($expected, $this->renderedSchema('HolidayList'));
    }

    public function test_cleared_keywords_are_removed(): void
    {
        $this->swagger->getSchemaByName('Holiday')->setDescription(null);
        $this->swagger->getSchemaByName('Union')->setOneOf([]);

        $this->assertObjectNotHasProperty('description', $this->renderedSchema('Holiday'));
        $this->assertObjectHasProperty('additionalProperties', $this->renderedSchema('Holiday'));
        $this->assertObjectNotHasProperty('oneOf', $this->renderedSchema('Union'));
    }

    public function test_changed_property_keeps_its_unmodelled_keywords(): void
    {
        $properties = $this->swagger->getSchemaByName('HolidayList')->getProperties();
        $properties['count']->setDescription('Number of holidays');
        $properties['note']->setNullable(false);

        $expected = $this->writtenSchema('HolidayList');
        $expected->properties->count->description = 'Number of holidays';
        $expected->properties->note->type = 'string';

        $this->assertEquals($expected, $this->renderedSchema('HolidayList'));
    }

    public function test_changed_type_keeps_the_other_types_of_a_type_array(): void
    {
        $properties = $this->swagger->getSchemaByName('Literals')->getProperties();
        $properties['mixed']->setType('number');
        $this->swagger->getSchemaByName('NullableName')->setType('integer');

        $this->assertSame(['number', 'boolean', 'null'], $this->renderedSchema('Literals')->properties->mixed->type);
        $this->assertSame(['integer', 'null'], $this->renderedSchema('NullableName')->type);
    }

    public function test_removed_and_added_properties(): void
    {
        $schema = $this->swagger->getSchemaByName('HolidayList');
        $properties = $schema->getProperties();
        unset($properties['note']);
        $properties['year'] = new SchemaProperty('year', 'integer');
        $schema->setProperties($properties);

        $expected = $this->writtenSchema('HolidayList');
        unset($expected->properties->note);
        $expected->properties->year = (object)['type' => 'integer'];

        $this->assertEquals($expected, $this->renderedSchema('HolidayList'));
    }

    public function test_changed_nested_schema_keeps_its_definition(): void
    {
        /** @var \SwaggerBake\Lib\OpenApi\Schema $staffMember */
        $staffMember = $this->swagger->getSchemaByName('HolidayList')->getProperties()['staff_member'];
        $staffMember->pushProperty(new SchemaProperty('email', 'string'));

        $expected = $this->writtenSchema('HolidayList');
        $expected->properties->staff_member->properties->email = (object)['type' => 'string'];

        $this->assertEquals($expected, $this->renderedSchema('HolidayList'));
    }

    public function test_required_list_is_modelled_and_extended(): void
    {
        $holiday = $this->swagger->getSchemaByName('Holiday');
        $this->assertSame(['date'], array_values($holiday->getRequired()));

        $holiday->pushProperty((new SchemaProperty('name', 'string'))->setRequired(true));

        $this->assertSame(['date', 'name'], $this->renderedSchema('Holiday')->required);
    }

    public function test_factory_accepts_boolean_subschemas(): void
    {
        $schema = (new SchemaFromYamlFactory())->create('Booleans', [
            'type' => 'object',
            'not' => true,
            'items' => false,
            'properties' => ['anything' => true, 'list' => ['type' => 'array', 'items' => false]],
        ]);

        $this->assertEmpty($schema->getNot());
        $this->assertEmpty($schema->getItems());
        $this->assertSame(['list'], array_keys($schema->getProperties()));
    }

    public function test_factory_without_definition_renders_modelled_keywords(): void
    {
        $schema = (new SchemaFromYamlFactory())->create('Plain', [
            'type' => 'object',
            'properties' => ['id' => ['type' => 'integer', 'minimum' => 1]],
            'required' => ['id'],
        ]);

        $this->assertNull($schema->getYamlDefinition());
        $expected = ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']], 'required' => ['id']];
        $this->assertEquals($expected, json_decode(
            json_encode($schema),
            true,
        ));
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

    public function test_property_factory_accepts_null_type(): void
    {
        $property = (new SchemaPropertyFromYamlFactory())->create('nothing', ['type' => 'null', 'items' => true]);

        $this->assertNull($property->getType());
        $this->assertTrue($property->toArray()['nullable']);
    }

    /**
     * @param string $name Schema name
     * @return \stdClass The schema as written in the YAML file
     */
    private function writtenSchema(string $name): stdClass
    {
        return Yaml::parseFile(SWAGGER_BAKE_TEST_APP . self::YAML, Yaml::PARSE_OBJECT_FOR_MAP)
            ->components
            ->schemas
            ->{$name};
    }

    /**
     * @param string $name Schema name
     * @return \stdClass The schema as rendered
     */
    private function renderedSchema(string $name): stdClass
    {
        return json_decode($this->swagger->toString())->components->schemas->{$name};
    }
}
