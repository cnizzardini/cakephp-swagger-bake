<?php
declare(strict_types=1);

namespace SwaggerBake\Lib\Utility;

use stdClass;

/**
 * Converts OpenAPI 3.0 `nullable` into OpenAPI 3.1 (JSON Schema) syntax.
 *
 * OpenAPI 3.1 removed the `nullable` keyword. A nullable schema is expressed with a type array
 * (`type: [string, 'null']`) or, for references and compositions, a `{type: 'null'}` alternative.
 *
 * @internal
 */
class NullableConverter
{
    /**
     * Keys whose values are user data, not schemas, and must not be converted.
     *
     * @var array<string>
     */
    private const DATA_KEYS = ['example', 'examples', 'default', 'enum', 'const'];

    /**
     * Keys whose value maps names to objects (schemas, responses, media types, ...). The names are not keywords:
     * a property named `default` or the `default` response must still be converted.
     *
     * @var array<string>
     */
    private const MAP_KEYS = [
        'properties', 'patternProperties', 'dependentSchemas', '$defs', 'definitions', 'paths', 'webhooks',
        'responses', 'schemas', 'parameters', 'headers', 'content', 'callbacks', 'links', 'requestBodies',
        'encoding', 'pathItems',
    ];

    /**
     * Keys that describe a schema without constraining its values. They stay next to the `oneOf` when a
     * nullable `$ref` or `allOf` is wrapped.
     *
     * @var array<string>
     */
    private const ANNOTATION_KEYS = [
        'title', 'description', 'example', 'examples', 'default', 'deprecated', 'readOnly', 'writeOnly',
        'externalDocs', 'xml',
    ];

    /**
     * Whether a document of this OpenAPI version needs the conversion.
     *
     * @param mixed $openApiVersion The `openapi` field of the document
     * @return bool
     */
    public static function isRequiredFor(mixed $openApiVersion): bool
    {
        return is_string($openApiVersion) && version_compare($openApiVersion, '3.1.0', '>=');
    }

    /**
     * Converts every schema in the decoded document (objects as stdClass, so `{}` and `[]` stay apart).
     *
     * @param mixed $value Decoded JSON value
     * @return mixed
     */
    public function convert(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map(fn(mixed $item): mixed => $this->convert($item), $value);
        }
        if (!$value instanceof stdClass) {
            return $value;
        }

        foreach (get_object_vars($value) as $key => $item) {
            $key = (string)$key;
            if (in_array($key, self::DATA_KEYS, true) || str_starts_with($key, 'x-')) {
                continue;
            }
            $value->{$key} = in_array($key, self::MAP_KEYS, true) && $item instanceof stdClass
                ? $this->convertMap($item)
                : $this->convert($item);
        }

        return $this->convertSchema($value);
    }

    /**
     * Converts the members of a name-keyed map, whatever their names.
     *
     * @param \stdClass $map Map of names to objects
     * @return \stdClass
     */
    private function convertMap(stdClass $map): stdClass
    {
        foreach (get_object_vars($map) as $name => $item) {
            $map->{$name} = $this->convert($item);
        }

        return $map;
    }

    /**
     * @param \stdClass $schema Schema object, children already converted
     * @return \stdClass
     */
    private function convertSchema(stdClass $schema): stdClass
    {
        if (!property_exists($schema, 'nullable') || !is_bool($schema->nullable)) {
            return $schema;
        }
        $isNullable = $schema->nullable;
        unset($schema->nullable);
        if (!$isNullable) {
            return $schema;
        }

        if (isset($schema->{'$ref'}) || isset($schema->allOf)) {
            return $this->wrapWithNullAlternative($schema);
        }

        foreach (['oneOf', 'anyOf'] as $keyword) {
            if (isset($schema->{$keyword}) && is_array($schema->{$keyword})) {
                $schema->{$keyword} = $this->withNullAlternative($schema->{$keyword});
            }
        }
        $this->addNullType($schema);

        return $schema;
    }

    /**
     * `type: string` becomes `type: [string, 'null']`, and an enum accepts null.
     *
     * @param \stdClass $schema Nullable schema
     * @return void
     */
    private function addNullType(stdClass $schema): void
    {
        if (isset($schema->type)) {
            $types = is_array($schema->type) ? $schema->type : [$schema->type];
            if (!in_array('null', $types, true)) {
                $types[] = 'null';
            }
            $schema->type = $types;
        }
        if (isset($schema->enum) && is_array($schema->enum) && !in_array(null, $schema->enum, true)) {
            $schema->enum[] = null;
        }
    }

    /**
     * `{$ref, description}` becomes `{description, oneOf: [{$ref}, {type: 'null'}]}`, since a `$ref` or `allOf`
     * would still reject null next to a type array.
     *
     * @param \stdClass $schema Nullable schema with `$ref` or `allOf`
     * @return \stdClass
     */
    private function wrapWithNullAlternative(stdClass $schema): stdClass
    {
        $wrapper = new stdClass();
        $constraints = new stdClass();
        foreach (get_object_vars($schema) as $key => $item) {
            $key = (string)$key;
            if (in_array($key, self::ANNOTATION_KEYS, true) || str_starts_with($key, 'x-')) {
                $wrapper->{$key} = $item;
            } else {
                $constraints->{$key} = $item;
            }
        }
        $wrapper->oneOf = [$constraints, (object)['type' => 'null']];

        return $wrapper;
    }

    /**
     * @param array<mixed> $alternatives oneOf or anyOf list
     * @return array<mixed>
     */
    private function withNullAlternative(array $alternatives): array
    {
        foreach ($alternatives as $alternative) {
            if ($alternative instanceof stdClass && ($alternative->type ?? null) === 'null') {
                return $alternatives;
            }
        }
        $alternatives[] = (object)['type' => 'null'];

        return $alternatives;
    }
}
