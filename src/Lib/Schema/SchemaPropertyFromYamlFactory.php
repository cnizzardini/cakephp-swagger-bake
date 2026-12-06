<?php
declare(strict_types=1);

namespace SwaggerBake\Lib\Schema;

use SwaggerBake\Lib\OpenApi\SchemaProperty;
use SwaggerBake\Lib\Utility\OpenApiDataType;
use TypeError;

/**
 * Class SchemaPropertyFromYamlFactory
 *
 * @package SwaggerBake\Lib\Schema
 */
class SchemaPropertyFromYamlFactory
{
    /**
     * Creates an instance of SchemaProperty from YAML
     *
     * @param string $name Name of the Property (i.e. the column name from the database table)
     * @param array $yaml OpenApi YAML for the property as an array
     * @return \SwaggerBake\Lib\OpenApi\SchemaProperty
     */
    public function create(string $name, array $yaml): SchemaProperty
    {
        [$type, $isNullable] = self::resolveType($yaml['type'] ?? null);
        unset($yaml['type']);

        $schemaProperty = (new SchemaProperty())
            ->setName($name)
            ->setType($type)
            ->setDescription(self::stringOrNull($yaml['description'] ?? null))
            ->setReadOnly(($yaml['readOnly'] ?? false) === true)
            ->setWriteOnly(($yaml['writeOnly'] ?? false) === true)
            // a list of required properties belongs to a nested object, not to this property
            ->setRequired(is_bool($yaml['required'] ?? null) && $yaml['required'])
            ->setEnum(self::arrayOrEmpty($yaml['enum'] ?? null))
            ->setExample($yaml['example'] ?? null)
            // a boolean subschema (OpenAPI 3.1) isn't modelled, it renders from the YAML definition
            ->setItems(self::arrayOrEmpty($yaml['items'] ?? null))
            ->setRefEntity(self::stringOrNull($yaml['$ref'] ?? null))
            ->setFormat(self::stringOrNull($yaml['format'] ?? null));

        if ($isNullable) {
            $schemaProperty->setNullable(true);
        }

        $properties = [
            'maxLength',
            'minLength',
            'maxLength',
            'pattern',
            'minItems',
            'maxItems',
            'uniqueItems',
            'exclusiveMinimum',
            'exclusiveMaximum',
            'minProperties',
            'maxProperties',
        ];

        foreach ($properties as $property) {
            $setterMethod = 'set' . ucfirst($property);
            if (!isset($yaml[$property]) || !method_exists(SchemaProperty::class, $setterMethod)) {
                continue;
            }
            try {
                $schemaProperty->{$setterMethod}($yaml[$property]);
            } catch (TypeError) {
                // e.g. an OpenAPI 3.1 numeric exclusiveMinimum: not modelled, but rendered from the YAML definition
            }
        }

        return $schemaProperty;
    }

    /**
     * Resolves a schema type, including OpenAPI 3.1 type arrays such as `[string, 'null']`, to the single type
     * SwaggerBake models and whether `null` is allowed.
     *
     * @param mixed $type The type as written in YAML
     * @return array{0: string|null, 1: bool}
     */
    public static function resolveType(mixed $type): array
    {
        $types = is_array($type) ? array_values($type) : [$type];
        $isNullable = in_array('null', $types, true);
        foreach ($types as $value) {
            if (is_string($value) && $value !== 'null' && in_array($value, OpenApiDataType::TYPES, true)) {
                return [$value, $isNullable];
            }
        }

        return [null, $isNullable];
    }

    /**
     * @param mixed $value Value from YAML
     * @return string|null
     */
    private static function stringOrNull(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    /**
     * @param mixed $value Value from YAML
     * @return array
     */
    private static function arrayOrEmpty(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }
}
