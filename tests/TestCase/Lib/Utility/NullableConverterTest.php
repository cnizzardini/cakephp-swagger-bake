<?php

namespace SwaggerBake\Test\TestCase\Lib\Utility;

use Cake\TestSuite\TestCase;
use SwaggerBake\Lib\Utility\NullableConverter;

class NullableConverterTest extends TestCase
{
    public function test_is_required_from_openapi_31(): void
    {
        $this->assertTrue(NullableConverter::isRequiredFor('3.1.0'));
        $this->assertTrue(NullableConverter::isRequiredFor('3.1.1'));
        $this->assertTrue(NullableConverter::isRequiredFor('3.2.0'));
        $this->assertFalse(NullableConverter::isRequiredFor('3.0.0'));
        $this->assertFalse(NullableConverter::isRequiredFor('3.0.3'));
        $this->assertFalse(NullableConverter::isRequiredFor(null));
    }

    public function test_type_becomes_type_array(): void
    {
        $this->assertConverted(
            '{"type": "string", "format": "date", "nullable": true}',
            '{"type": ["string", "null"], "format": "date"}',
        );
    }

    public function test_existing_type_array_gets_null_once(): void
    {
        $this->assertConverted('{"type": ["string", "integer"], "nullable": true}', '{"type": ["string", "integer", "null"]}');
        $this->assertConverted('{"type": ["string", "null"], "nullable": true}', '{"type": ["string", "null"]}');
    }

    public function test_enum_accepts_null(): void
    {
        $this->assertConverted(
            '{"type": "string", "enum": ["PG", "R"], "nullable": true}',
            '{"type": ["string", "null"], "enum": ["PG", "R", null]}',
        );
    }

    public function test_ref_gets_null_alternative_and_keeps_annotations(): void
    {
        $this->assertConverted(
            '{"$ref": "#/components/schemas/Actor", "description": "Lead actor", "nullable": true}',
            '{"description": "Lead actor", "oneOf": [{"$ref": "#/components/schemas/Actor"}, {"type": "null"}]}',
        );
    }

    public function test_all_of_is_wrapped(): void
    {
        $this->assertConverted(
            '{"type": "object", "allOf": [{"$ref": "#/components/schemas/Actor"}], "nullable": true}',
            '{"oneOf": [{"type": "object", "allOf": [{"$ref": "#/components/schemas/Actor"}]}, {"type": "null"}]}',
        );
    }

    public function test_one_of_and_any_of_get_null_alternative(): void
    {
        $this->assertConverted(
            '{"oneOf": [{"type": "string"}, {"type": "integer"}], "nullable": true}',
            '{"oneOf": [{"type": "string"}, {"type": "integer"}, {"type": "null"}]}',
        );
        $this->assertConverted(
            '{"anyOf": [{"type": "string"}, {"type": "null"}], "nullable": true}',
            '{"anyOf": [{"type": "string"}, {"type": "null"}]}',
        );
    }

    public function test_nullable_false_is_dropped(): void
    {
        $this->assertConverted('{"type": "string", "nullable": false}', '{"type": "string"}');
    }

    public function test_nested_schemas_are_converted(): void
    {
        $this->assertConverted(
            '{"type": "object", "properties": {"note": {"type": "string", "nullable": true}, '
                . '"tags": {"type": "array", "items": {"type": "string", "nullable": true}}}}',
            '{"type": "object", "properties": {"note": {"type": ["string", "null"]}, '
                . '"tags": {"type": "array", "items": {"type": ["string", "null"]}}}}',
        );
    }

    public function test_data_and_vendor_extensions_are_untouched(): void
    {
        $json = '{"type": "object", "example": {"nullable": true}, "default": {"nullable": true}, '
            . '"x-vendor": {"type": "string", "nullable": true}, "properties": {"nullable": {"type": "boolean"}}}';

        $this->assertConverted($json, $json);
    }

    public function test_map_members_named_like_data_keys_are_converted(): void
    {
        $this->assertConverted(
            '{"responses": {"default": {"content": {"application/json": {"schema": {"type": "string", "nullable": true}}}}}}',
            '{"responses": {"default": {"content": {"application/json": {"schema": {"type": ["string", "null"]}}}}}}',
        );
        $this->assertConverted(
            '{"type": "object", "properties": {"default": {"type": "boolean", "nullable": true}, "x-id": {"type": "integer", "nullable": true}}}',
            '{"type": "object", "properties": {"default": {"type": ["boolean", "null"]}, "x-id": {"type": ["integer", "null"]}}}',
        );
    }

    public function test_empty_objects_stay_objects(): void
    {
        $this->assertConverted(
            '{"type": "object", "properties": {}, "required": [], "nullable": true}',
            '{"type": ["object", "null"], "properties": {}, "required": []}',
        );
    }

    private function assertConverted(string $input, string $expected): void
    {
        $converted = (new NullableConverter())->convert(json_decode($input, false));

        $this->assertSame(
            json_encode(json_decode($expected, false)),
            json_encode($converted),
        );
    }
}
