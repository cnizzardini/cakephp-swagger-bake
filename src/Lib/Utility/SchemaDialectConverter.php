<?php
declare(strict_types=1);

namespace SwaggerBake\Lib\Utility;

use stdClass;

/**
 * Converts the OpenAPI 3.0 schema syntax SwaggerBake renders into OpenAPI 3.1 (JSON Schema 2020-12) syntax.
 *
 * Two 3.0 keywords changed meaning in 3.1, and OpenAPI 3.2 keeps the 3.1 syntax:
 *
 * - `nullable` was removed. A nullable schema is expressed with a type array (`type: [string, 'null']`) or, when
 *   other keywords would still reject null, an `anyOf` with a `{type: 'null'}` alternative.
 * - `exclusiveMinimum` and `exclusiveMaximum` changed from booleans modifying `minimum`/`maximum` to numbers:
 *   `{minimum: 5, exclusiveMinimum: true}` becomes `{exclusiveMinimum: 5}`.
 *
 * Only applied when enabled with the `convertSchemaDialect` configuration.
 *
 * @internal
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 */
class SchemaDialectConverter
{
    /**
     * Keys whose values are literal data or contain no schemas, and must not be converted. Link Objects carry
     * literal `parameters` and `requestBody` values.
     *
     * @var array<string>
     */
    private const SKIPPED_KEYS = ['example', 'examples', 'default', 'enum', 'const', 'links'];

    /**
     * Keys whose value maps names to schemas or OpenAPI objects. The names are not keywords: a property named
     * `default` or `x-id` must still be converted.
     *
     * @var array<string>
     */
    private const NAME_MAPS = [
        'properties', 'patternProperties', 'dependentSchemas', '$defs', 'definitions', 'content', 'headers',
        'encoding', 'callbacks', 'webhooks',
    ];

    /**
     * OpenAPI objects whose members are names, except `x-` members, which are extensions with literal values.
     *
     * @var array<string>
     */
    private const EXTENSIBLE_MAPS = ['paths', 'responses'];

    /**
     * Members of the Components Object that hold no schemas.
     *
     * @var array<string>
     */
    private const SKIPPED_COMPONENTS = ['examples', 'links', 'securitySchemes'];

    /**
     * Keywords that reject null even when `type` allows it. A nullable schema with one of them is wrapped in
     * `anyOf: [{...}, {type: 'null'}]`.
     *
     * @var array<string>
     */
    private const WRAPPED_KEYWORDS = ['$ref', 'allOf', 'oneOf', 'const'];

    /**
     * Keys that stay on the wrapper: annotations, and identifiers or definitions other schemas may point to.
     *
     * @var array<string>
     */
    private const OUTER_KEYS = [
        'title', 'description', 'example', 'examples', 'default', 'deprecated', 'readOnly', 'writeOnly',
        'externalDocs', 'xml', '$id', '$anchor', '$dynamicAnchor', '$schema', '$comment', '$defs', 'definitions',
    ];

    /**
     * Boolean exclusive bounds and the inclusive bound they modify.
     *
     * @var array<string, string>
     */
    private const EXCLUSIVE_BOUNDS = ['exclusiveMinimum' => 'minimum', 'exclusiveMaximum' => 'maximum'];

    /**
     * Whether a document of this OpenAPI version (3.1 or later) uses the JSON Schema syntax.
     *
     * @param mixed $openApiVersion The `openapi` field of the document
     * @return bool
     */
    public static function isRequiredFor(mixed $openApiVersion): bool
    {
        if (!is_string($openApiVersion) || !preg_match('/^(\d+)\.(\d+)/', $openApiVersion, $matches)) {
            return false;
        }

        return version_compare($matches[1] . '.' . $matches[2], '3.1', '>=');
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
            if (in_array($key, self::SKIPPED_KEYS, true) || str_starts_with($key, 'x-')) {
                continue;
            }
            if (!$item instanceof stdClass) {
                $value->{$key} = $this->convert($item);
            } elseif ($key === 'components') {
                $value->{$key} = $this->convertComponents($item);
            } elseif (in_array($key, self::NAME_MAPS, true)) {
                $value->{$key} = $this->convertMap($item, false);
            } elseif (in_array($key, self::EXTENSIBLE_MAPS, true)) {
                $value->{$key} = $this->convertMap($item, true);
            } else {
                $value->{$key} = $this->convert($item);
            }
        }

        return $this->convertSchema($value);
    }

    /**
     * Each member of the Components Object maps component names to objects.
     *
     * @param \stdClass $components Components Object
     * @return \stdClass
     */
    private function convertComponents(stdClass $components): stdClass
    {
        foreach (get_object_vars($components) as $key => $map) {
            $key = (string)$key;
            if (!$map instanceof stdClass || in_array($key, self::SKIPPED_COMPONENTS, true)) {
                continue;
            }
            if (str_starts_with($key, 'x-')) {
                continue;
            }
            $components->{$key} = $this->convertMap($map, false);
        }

        return $components;
    }

    /**
     * Converts the members of a name-keyed map, whatever their names.
     *
     * @param \stdClass $map Map of names to objects
     * @param bool $hasExtensions Whether `x-` members are extensions to leave untouched
     * @return \stdClass
     */
    private function convertMap(stdClass $map, bool $hasExtensions): stdClass
    {
        foreach (get_object_vars($map) as $name => $item) {
            if ($hasExtensions && str_starts_with((string)$name, 'x-')) {
                continue;
            }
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
        $this->convertExclusiveBounds($schema);

        if (!property_exists($schema, 'nullable') || !is_bool($schema->nullable)) {
            return $schema;
        }
        $isNullable = $schema->nullable;
        unset($schema->nullable);
        if (!$isNullable) {
            return $schema;
        }

        foreach (self::WRAPPED_KEYWORDS as $keyword) {
            if (property_exists($schema, $keyword)) {
                return $this->wrapWithNullAlternative($schema);
            }
        }
        $this->addNullAlternatives($schema);

        return $schema;
    }

    /**
     * `{minimum: 5, exclusiveMinimum: true}` becomes `{exclusiveMinimum: 5}`; `exclusiveMinimum: false` is dropped.
     * Numeric bounds are already 3.1 syntax and stay as they are.
     *
     * @param \stdClass $schema Schema object
     * @return void
     */
    private function convertExclusiveBounds(stdClass $schema): void
    {
        foreach (self::EXCLUSIVE_BOUNDS as $exclusive => $inclusive) {
            if (!property_exists($schema, $exclusive) || !is_bool($schema->{$exclusive})) {
                continue;
            }
            $isExclusive = $schema->{$exclusive};
            unset($schema->{$exclusive});
            if ($isExclusive && isset($schema->{$inclusive}) && is_numeric($schema->{$inclusive})) {
                $schema->{$exclusive} = $schema->{$inclusive};
                unset($schema->{$inclusive});
            }
        }
    }

    /**
     * `type: string` becomes `type: [string, 'null']`, an enum accepts null, and anyOf gets a null alternative.
     *
     * @param \stdClass $schema Nullable schema without keywords that need wrapping
     * @return void
     */
    private function addNullAlternatives(stdClass $schema): void
    {
        if (isset($schema->anyOf) && is_array($schema->anyOf) && !$this->hasNullAlternative($schema->anyOf)) {
            // anyOf is not exclusive: an extra alternative never rejects a value the others accept
            $schema->anyOf[] = (object)['type' => 'null'];
        }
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
     * `{$ref, description}` becomes `{description, anyOf: [{$ref}, {type: 'null'}]}`, since `$ref`, `allOf`,
     * `oneOf` and `const` would still reject null next to a type array. `anyOf` keeps null valid even when the
     * original schema already accepts it.
     *
     * @param \stdClass $schema Nullable schema
     * @return \stdClass
     */
    private function wrapWithNullAlternative(stdClass $schema): stdClass
    {
        $wrapper = new stdClass();
        $constraints = new stdClass();
        foreach (get_object_vars($schema) as $key => $item) {
            $key = (string)$key;
            if (in_array($key, self::OUTER_KEYS, true) || str_starts_with($key, 'x-')) {
                $wrapper->{$key} = $item;
            } else {
                $constraints->{$key} = $item;
            }
        }
        $wrapper->anyOf = [$constraints, (object)['type' => 'null']];

        return $wrapper;
    }

    /**
     * @param array<mixed> $alternatives anyOf list
     * @return bool
     */
    private function hasNullAlternative(array $alternatives): bool
    {
        foreach ($alternatives as $alternative) {
            if ($alternative instanceof stdClass && ($alternative->type ?? null) === 'null') {
                return true;
            }
        }

        return false;
    }
}
