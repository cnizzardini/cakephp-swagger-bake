<?php

namespace SwaggerBake\Test\TestCase\Lib\Utility;

use Cake\TestSuite\TestCase;
use SwaggerBake\Lib\Utility\SchemaDialectConverter;

class SchemaDialectConverterTest extends TestCase
{
    public function test_is_required_from_openapi_31(): void
    {
        $this->assertTrue(SchemaDialectConverter::isRequiredFor('3.1.0'));
        $this->assertTrue(SchemaDialectConverter::isRequiredFor('3.1.1'));
        $this->assertTrue(SchemaDialectConverter::isRequiredFor('3.2.0'));
        $this->assertTrue(SchemaDialectConverter::isRequiredFor('3.1'));
        $this->assertTrue(SchemaDialectConverter::isRequiredFor('4.0.0'));
        $this->assertFalse(SchemaDialectConverter::isRequiredFor('3.0.0'));
        $this->assertFalse(SchemaDialectConverter::isRequiredFor('3.0.3'));
        $this->assertFalse(SchemaDialectConverter::isRequiredFor('2.0'));
        $this->assertFalse(SchemaDialectConverter::isRequiredFor('latest'));
        $this->assertFalse(SchemaDialectConverter::isRequiredFor(null));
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
        $this->assertConverted('{"enum": ["PG", null], "nullable": true}', '{"enum": ["PG", null]}');
    }

    public function test_ref_gets_null_alternative_and_keeps_annotations(): void
    {
        $this->assertConverted(
            '{"$ref": "#/components/schemas/Actor", "description": "Lead actor", "nullable": true}',
            '{"description": "Lead actor", "anyOf": [{"$ref": "#/components/schemas/Actor"}, {"type": "null"}]}',
        );
    }

    public function test_all_of_is_wrapped(): void
    {
        $this->assertConverted(
            '{"type": "object", "allOf": [{"$ref": "#/components/schemas/Actor"}], "nullable": true}',
            '{"anyOf": [{"type": "object", "allOf": [{"$ref": "#/components/schemas/Actor"}]}, {"type": "null"}]}',
        );
    }

    public function test_one_of_is_wrapped_instead_of_extended(): void
    {
        // A null branch next to a nullable alternative would make null match twice and fail oneOf
        $this->assertConverted(
            '{"oneOf": [{"type": "string", "nullable": true}, {"type": "integer"}], "nullable": true}',
            '{"anyOf": [{"oneOf": [{"type": ["string", "null"]}, {"type": "integer"}]}, {"type": "null"}]}',
        );
        $this->assertConverted(
            '{"type": "object", "oneOf": [{"required": ["a"]}, {"required": ["b"]}], "nullable": true}',
            '{"anyOf": [{"type": "object", "oneOf": [{"required": ["a"]}, {"required": ["b"]}]}, {"type": "null"}]}',
        );
    }

    public function test_any_of_gets_null_alternative_once(): void
    {
        $this->assertConverted(
            '{"anyOf": [{"type": "string"}, {"type": "integer"}], "nullable": true}',
            '{"anyOf": [{"type": "string"}, {"type": "integer"}, {"type": "null"}]}',
        );
        $this->assertConverted(
            '{"anyOf": [{"type": "string"}, {"type": "null"}], "nullable": true}',
            '{"anyOf": [{"type": "string"}, {"type": "null"}]}',
        );
        $this->assertConverted(
            '{"type": "string", "anyOf": [{"format": "date"}, {"format": "email"}], "nullable": true}',
            '{"type": ["string", "null"], "anyOf": [{"format": "date"}, {"format": "email"}, {"type": "null"}]}',
        );
    }

    public function test_const_is_wrapped(): void
    {
        $this->assertConverted(
            '{"type": "string", "const": "on", "nullable": true}',
            '{"anyOf": [{"type": "string", "const": "on"}, {"type": "null"}]}',
        );
    }

    public function test_wrapper_keeps_identifiers_and_definitions(): void
    {
        $this->assertConverted(
            '{"$id": "film", "$defs": {"Id": {"type": "integer", "nullable": true}}, "title": "Film", '
                . '"$ref": "#/$defs/Id", "x-order": 1, "nullable": true}',
            '{"$id": "film", "$defs": {"Id": {"type": ["integer", "null"]}}, "title": "Film", "x-order": 1, '
                . '"anyOf": [{"$ref": "#/$defs/Id"}, {"type": "null"}]}',
        );
    }

    public function test_schema_without_type_is_unchanged(): void
    {
        $this->assertConverted('{"description": "Anything", "nullable": true}', '{"description": "Anything"}');
    }

    public function test_non_boolean_nullable_is_untouched(): void
    {
        $json = '{"type": "string", "nullable": "yes"}';

        $this->assertConverted($json, $json);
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

    public function test_schemas_in_every_subschema_keyword_are_converted(): void
    {
        $this->assertConverted(
            '{"type": "object", "additionalProperties": {"type": "string", "nullable": true}, '
                . '"patternProperties": {"^x-": {"type": "integer", "nullable": true}}, '
                . '"not": {"type": "boolean", "nullable": true}, '
                . '"prefixItems": [{"type": "number", "nullable": true}], "unevaluatedProperties": false}',
            '{"type": "object", "additionalProperties": {"type": ["string", "null"]}, '
                . '"patternProperties": {"^x-": {"type": ["integer", "null"]}}, '
                . '"not": {"type": ["boolean", "null"]}, '
                . '"prefixItems": [{"type": ["number", "null"]}], "unevaluatedProperties": false}',
        );
    }

    public function test_conversion_is_idempotent(): void
    {
        $input = '{"type": "object", "properties": {"a": {"$ref": "#/components/schemas/A", "nullable": true}, '
            . '"b": {"oneOf": [{"type": "string"}], "nullable": true}, "c": {"type": "string", "nullable": true}}}';
        $converter = new SchemaDialectConverter();
        $once = $converter->convert(json_decode($input, false));
        $onceJson = json_encode($once);

        $this->assertSame($onceJson, json_encode($converter->convert($once)));
    }

    public function test_links_are_untouched(): void
    {
        $json = '{"responses": {"200": {"description": "OK", "links": {"self": {"operationId": "view", '
            . '"parameters": {"filter": {"type": "string", "nullable": true}}, '
            . '"requestBody": {"type": "string", "nullable": true}}}}}}';

        $this->assertConverted($json, $json);
    }

    public function test_extension_members_of_paths_and_responses_are_untouched(): void
    {
        $json = '{"paths": {"x-internal": {"type": "string", "nullable": true}}, '
            . '"responses": {"x-cache": {"type": "string", "nullable": true}}}';

        $this->assertConverted($json, $json);
    }

    public function test_components_are_converted_by_name(): void
    {
        $this->assertConverted(
            '{"components": {"schemas": {"x-Legacy": {"type": "string", "nullable": true}}, '
                . '"responses": {"x-Error": {"content": {"application/json": {"schema": {"type": "string", "nullable": true}}}}}, '
                . '"examples": {"Film": {"value": {"type": "string", "nullable": true}}}, '
                . '"links": {"Self": {"requestBody": {"type": "string", "nullable": true}}}, '
                . '"x-vendor": {"Film": {"type": "string", "nullable": true}}}}',
            '{"components": {"schemas": {"x-Legacy": {"type": ["string", "null"]}}, '
                . '"responses": {"x-Error": {"content": {"application/json": {"schema": {"type": ["string", "null"]}}}}}, '
                . '"examples": {"Film": {"value": {"type": "string", "nullable": true}}}, '
                . '"links": {"Self": {"requestBody": {"type": "string", "nullable": true}}}, '
                . '"x-vendor": {"Film": {"type": "string", "nullable": true}}}}',
        );
    }

    public function test_data_and_vendor_extensions_are_untouched(): void
    {
        $json = '{"type": "object", "example": {"nullable": true}, "default": {"nullable": true}, '
            . '"const": {"type": "string", "nullable": true}, "enum": [{"type": "string", "nullable": true}], '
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

    public function test_exclusive_bounds_become_numbers(): void
    {
        $this->assertConverted(
            '{"type": "integer", "minimum": 0, "exclusiveMinimum": true, "maximum": 10, "exclusiveMaximum": true}',
            '{"type": "integer", "exclusiveMinimum": 0, "exclusiveMaximum": 10}',
        );
        $this->assertConverted(
            '{"type": "number", "minimum": 0.5, "exclusiveMinimum": true, "maximum": 10}',
            '{"type": "number", "maximum": 10, "exclusiveMinimum": 0.5}',
        );
    }

    public function test_false_exclusive_bounds_are_dropped(): void
    {
        $this->assertConverted(
            '{"type": "integer", "minimum": 1, "exclusiveMinimum": false, "maximum": 9, "exclusiveMaximum": false}',
            '{"type": "integer", "minimum": 1, "maximum": 9}',
        );
    }

    public function test_exclusive_bound_without_its_inclusive_bound_is_dropped(): void
    {
        $this->assertConverted('{"type": "integer", "exclusiveMinimum": true}', '{"type": "integer"}');
    }

    public function test_numeric_exclusive_bounds_are_untouched(): void
    {
        $this->assertConverted(
            '{"type": "integer", "minimum": 1, "exclusiveMinimum": 0, "exclusiveMaximum": 10}',
            '{"type": "integer", "minimum": 1, "exclusiveMinimum": 0, "exclusiveMaximum": 10}',
        );
    }

    public function test_exclusive_bounds_and_nullable_together(): void
    {
        $this->assertConverted(
            '{"type": "integer", "minimum": 0, "exclusiveMinimum": true, "nullable": true}',
            '{"type": ["integer", "null"], "exclusiveMinimum": 0}',
        );
        $this->assertConverted(
            '{"allOf": [{"$ref": "#/components/schemas/Price"}], "minimum": 0, "exclusiveMinimum": true, "nullable": true}',
            '{"anyOf": [{"allOf": [{"$ref": "#/components/schemas/Price"}], "exclusiveMinimum": 0}, {"type": "null"}]}',
        );
    }

    public function test_exclusive_bounds_in_literals_are_untouched(): void
    {
        $this->assertConverted(
            '{"type": "object", "example": {"minimum": 1, "exclusiveMinimum": true}, "default": {"exclusiveMaximum": false}}',
            '{"type": "object", "example": {"minimum": 1, "exclusiveMinimum": true}, "default": {"exclusiveMaximum": false}}',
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
        $converted = (new SchemaDialectConverter())->convert(json_decode($input, false));

        $this->assertSame(
            json_encode(json_decode($expected, false)),
            json_encode($converted),
        );
    }
}
