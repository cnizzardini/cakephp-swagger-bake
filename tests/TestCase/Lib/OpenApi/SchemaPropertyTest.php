<?php
declare(strict_types=1);

namespace SwaggerBake\Test\TestCase\Lib\OpenApi;

use Cake\TestSuite\TestCase;
use InvalidArgumentException;
use SwaggerBake\Lib\OpenApi\SchemaProperty;

class SchemaPropertyTest extends TestCase
{
    public function test_example_is_not_json_encoded_when_null(): void
    {
        $this->assertArrayNotHasKey('example', (new SchemaProperty())->setTitle('title')->toArray());
    }

    public function test_example_is_json_encoded_when_blank(): void
    {
        $property = (new SchemaProperty())->setTitle('title')->setExample('');
        $this->assertArrayHasKey('example', $property->toArray());
    }

    public function test_invalid_type_throws_exception(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new SchemaProperty('test', 'invalid');
    }

    public function test_composition_and_additional_properties_are_omitted_when_empty(): void
    {
        $vars = (new SchemaProperty('test', 'object'))->toArray();

        foreach (['oneOf', 'anyOf', 'allOf', 'additionalProperties', '$ref'] as $key) {
            $this->assertArrayNotHasKey($key, $vars);
        }
    }

    public function test_composition_and_additional_properties_are_rendered(): void
    {
        $vars = (new SchemaProperty('test', 'object'))
            ->setAnyOf([['type' => 'object']])
            ->setAllOf([['$ref' => '#/components/schemas/Pet']])
            ->setAdditionalProperties(true)
            ->toArray();

        $this->assertEquals([['type' => 'object']], $vars['anyOf']);
        $this->assertEquals([['$ref' => '#/components/schemas/Pet']], $vars['allOf']);
        $this->assertTrue($vars['additionalProperties']);
    }

    public function test_items_without_type_do_not_raise(): void
    {
        $vars = (new SchemaProperty())->setItems(['type' => 'object'])->setOneOf([['type' => 'array']])->toArray();

        $this->assertEquals(['type' => 'object'], $vars['items']);
        $this->assertArrayNotHasKey('type', $vars);
    }

    public function test_additional_properties_false_is_kept(): void
    {
        $vars = (new SchemaProperty('test', 'object'))->setAdditionalProperties(false)->toArray();

        $this->assertFalse($vars['additionalProperties']);
    }

    public function test_enum_properties_is_indexed_numerically(): void
    {
        $vars = (new SchemaProperty())->setEnum(['test' => 'test'])->toArray();
        $this->assertArrayHasKey(0, $vars['enum']);
    }
}
