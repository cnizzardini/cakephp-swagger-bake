<?php
declare(strict_types=1);

namespace SwaggerBake\Lib\Schema;

use stdClass;
use SwaggerBake\Lib\OpenApi\Schema;
use SwaggerBake\Lib\Utility\JsonSchemaUtility;

/**
 * Writes changes made to a Schema after it was parsed from YAML (e.g. in a `SwaggerBake.beforeRender` listener) back
 * into its original YAML definition. Only keywords that were added, changed or removed are touched, so keywords the
 * Schema class has no property for (e.g. `additionalProperties` or `const`) are kept as written.
 */
class SchemaDefinitionMerger
{
    /**
     * Applies the differences between two renderings of the model to a definition.
     *
     * @param \stdClass $definition Schema definition to change
     * @param array $before Normalized rendering when the definition was set
     * @param array $after Normalized current rendering
     * @param array $values Current rendering, written for added or changed keywords
     * @return void
     */
    public static function apply(stdClass $definition, array $before, array $after, array $values): void
    {
        $keys = array_unique(array_merge(array_keys($before), array_keys($after)));
        if (is_array($definition->type ?? null)) {
            // an OpenAPI 3.1 type array is modelled as `type` and `nullable`
            self::applyTypeArray($definition, $before, $after);
            $keys = array_diff($keys, ['type', 'nullable']);
        }

        foreach ($keys as $key) {
            if (!array_key_exists($key, $after)) {
                unset($definition->{$key});
                continue;
            }
            if (array_key_exists($key, $before) && $before[$key] === $after[$key]) {
                continue;
            }
            $properties = $definition->{$key} ?? null;
            if (
                $key === 'properties'
                && $properties instanceof stdClass
                && is_array($before[$key] ?? null)
                && is_array($after[$key])
            ) {
                self::applyPropertyChanges($properties, $before[$key], $after[$key], (array)$values[$key]);
                continue;
            }
            $definition->{$key} = $values[$key];
        }
    }

    /**
     * @param \stdClass $properties Property definitions to change
     * @param array $before Normalized properties when the definition was set
     * @param array $after Normalized current properties
     * @param array $values Current properties
     * @return void
     */
    private static function applyPropertyChanges(
        stdClass $properties,
        array $before,
        array $after,
        array $values,
    ): void {
        $names = array_unique(array_merge(array_keys($before), array_keys($after)));
        foreach ($names as $name) {
            if (!array_key_exists($name, $after)) {
                unset($properties->{$name});
                continue;
            }
            if (array_key_exists($name, $before) && $before[$name] === $after[$name]) {
                continue;
            }
            $value = $values[$name];
            $property = $properties->{$name} ?? null;
            $members = JsonSchemaUtility::members($value);
            if (
                // a nested schema from YAML renders itself, including its own changes
                !($value instanceof Schema && $value->getYamlDefinition() !== null)
                && $property instanceof stdClass
                && is_array($before[$name] ?? null)
                && is_array($after[$name])
                && $members !== null
            ) {
                self::apply($property, $before[$name], $after[$name], $members);
                continue;
            }
            $properties->{$name} = $value;
        }
    }

    /**
     * @param \stdClass $definition Schema definition with a type array
     * @param array $before Normalized rendering when the definition was set
     * @param array $after Normalized current rendering
     * @return void
     */
    private static function applyTypeArray(stdClass $definition, array $before, array $after): void
    {
        $unchanged = ($before['type'] ?? null) === ($after['type'] ?? null)
            && ($before['nullable'] ?? false) === ($after['nullable'] ?? false);
        if ($unchanged) {
            return;
        }

        // keep the other types of the array, replace the modelled one and toggle `null` if it is modelled
        $isNullable = array_key_exists('nullable', $before) || array_key_exists('nullable', $after)
            ? ($after['nullable'] ?? false) === true
            : in_array('null', $definition->type, true);
        $types = array_values(array_filter(
            $definition->type,
            fn($type) => $type !== 'null' && $type !== ($before['type'] ?? null),
        ));
        if (isset($after['type']) && !in_array($after['type'], $types, true)) {
            array_unshift($types, $after['type']);
        }
        if ($isNullable) {
            $types[] = 'null';
        }
        unset($definition->nullable);
        if ($types === []) {
            unset($definition->type);

            return;
        }
        $definition->type = count($types) === 1 ? $types[0] : $types;
    }
}
