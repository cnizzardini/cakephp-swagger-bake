<?php
declare(strict_types=1);

namespace SwaggerBake\Lib\Schema;

use SwaggerBake\Lib\OpenApi\SchemaProperty;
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
            ->setDescription($yaml['description'] ?? null)
            ->setReadOnly($yaml['readOnly'] ?? false)
            ->setWriteOnly($yaml['writeOnly'] ?? false)
            // a list of required properties belongs to a nested object, not to this property
            ->setRequired(is_bool($yaml['required'] ?? null) && $yaml['required'])
            ->setEnum($yaml['enum'] ?? [])
            ->setExample($yaml['example'] ?? null)
            ->setItems($yaml['items'] ?? [])
            ->setRefEntity($yaml['$ref'] ?? null)
            ->setFormat($yaml['format'] ?? null);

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
        if (!is_array($type)) {
            return [is_string($type) ? $type : null, false];
        }

        $types = array_values(array_filter($type, fn($value) => $value !== 'null'));

        return [isset($types[0]) && is_string($types[0]) ? $types[0] : null, in_array('null', $type, true)];
    }
}
