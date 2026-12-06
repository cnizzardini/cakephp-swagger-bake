<?php
declare(strict_types=1);

namespace SwaggerBake\Test\TestCase\Lib\Attribute;

use Cake\TestSuite\TestCase;
use SwaggerBake\Lib\Attribute\OpenApiSchemaProperty;

class OpenApiSchemaPropertyTest extends TestCase
{
    /**
     * Specifying a type of array will always set the OpenAPI items property.
     *
     * @return void
     */
    public function test_type_array(): void
    {
        $property = (new OpenApiSchemaProperty(name: 'test', type: 'array'))->create();
        $this->assertEquals([], $property->getItems());

        $property = (new OpenApiSchemaProperty(name: 'test', type: 'array', items: ['type' => 'object']))->create();
        $this->assertEquals(['type' => 'object'], $property->getItems());
    }

    public function test_is_nullable(): void
    {
        $property = (new OpenApiSchemaProperty(name: 'test', type: 'string', isNullable: true))->create();
        $this->assertTrue($property->isNullable());
    }

    public function test_ref_renders_ref_without_type(): void
    {
        $property = (new OpenApiSchemaProperty(name: 'pet', ref: '#/components/schemas/Pet'))->create();

        $this->assertEquals('#/components/schemas/Pet', $property->getRefEntity());
        $this->assertNull($property->getType());
        $this->assertEquals(['$ref' => '#/components/schemas/Pet'], $property->toArray());
    }

    public function test_composition_renders_without_type(): void
    {
        $oneOf = [['$ref' => '#/components/schemas/Cat'], ['$ref' => '#/components/schemas/Dog']];
        $anyOf = [['type' => 'string'], ['type' => 'integer']];
        $allOf = [['$ref' => '#/components/schemas/Pet'], ['required' => ['name']]];

        $this->assertEquals(
            ['oneOf' => $oneOf],
            (new OpenApiSchemaProperty(name: 'pet', oneOf: $oneOf))->create()->toArray(),
        );
        $this->assertEquals(
            ['anyOf' => $anyOf],
            (new OpenApiSchemaProperty(name: 'id', anyOf: $anyOf))->create()->toArray(),
        );
        $this->assertEquals(
            ['allOf' => $allOf],
            (new OpenApiSchemaProperty(name: 'pet', allOf: $allOf))->create()->toArray(),
        );
    }

    public function test_additional_properties(): void
    {
        $property = (new OpenApiSchemaProperty(
            name: 'labels',
            type: 'object',
            additionalProperties: ['type' => 'string'],
        ))->create();
        $this->assertEquals(
            ['type' => 'object', 'additionalProperties' => ['type' => 'string']],
            $property->toArray(),
        );

        $property = (new OpenApiSchemaProperty(name: 'closed', type: 'object', additionalProperties: false))->create();
        $this->assertEquals(['type' => 'object', 'additionalProperties' => false], $property->toArray());
    }

    public function test_type_is_rendered_without_ref_or_composition(): void
    {
        $property = (new OpenApiSchemaProperty(name: 'name', format: 'email'))->create();

        $this->assertEquals(['type' => 'string', 'format' => 'email'], $property->toArray());
    }
}
