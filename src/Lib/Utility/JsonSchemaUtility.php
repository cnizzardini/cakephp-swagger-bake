<?php
declare(strict_types=1);

namespace SwaggerBake\Lib\Utility;

use stdClass;

class JsonSchemaUtility
{
    /**
     * Schema keywords whose value is a schema or a map of schemas.
     *
     * @var array<string>
     */
    private const OBJECT_KEYWORDS = [
        'properties', 'patternProperties', 'dependentSchemas', '$defs', 'definitions', 'items', 'additionalProperties',
        'not', 'contains', 'propertyNames', 'if', 'then', 'else', 'unevaluatedItems', 'unevaluatedProperties',
    ];

    /**
     * Schema keywords whose value is a map or list of schemas.
     *
     * @var array<string>
     */
    private const SCHEMA_COLLECTION_KEYWORDS = [
        'properties', 'patternProperties', 'dependentSchemas', '$defs', 'definitions', 'allOf', 'anyOf', 'oneOf',
        'prefixItems',
    ];

    /**
     * YAML parses an empty map (`{}`) into an empty PHP array, which would render as an empty JSON list. Turns empty
     * arrays that stand for a schema or a map of schemas back into empty objects, recursively.
     *
     * @param array $schema A schema as parsed from YAML
     * @return array
     */
    public static function emptyMapsToObjects(array $schema): array
    {
        foreach ($schema as $key => $value) {
            if (!is_array($value)) {
                continue;
            }
            if ($value === [] && in_array($key, self::OBJECT_KEYWORDS, true)) {
                $schema[$key] = new stdClass();
                continue;
            }
            if (in_array($key, self::SCHEMA_COLLECTION_KEYWORDS, true)) {
                // each empty member is an empty schema
                $value = array_map(fn($subSchema) => $subSchema === [] ? new stdClass() : $subSchema, $value);
            }
            $schema[$key] = self::emptyMapsToObjects($value);
        }

        return $schema;
    }
}
