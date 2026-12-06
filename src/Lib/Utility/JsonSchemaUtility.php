<?php
declare(strict_types=1);

namespace SwaggerBake\Lib\Utility;

use JsonSerializable;
use stdClass;

/**
 * Helpers for JSON values parsed with `Yaml::PARSE_OBJECT_FOR_MAP`, where maps are `stdClass` and lists are arrays.
 * Unlike plain PHP arrays, this keeps an empty map (`{}`) apart from an empty list (`[]`).
 */
class JsonSchemaUtility
{
    /**
     * Turns maps into associative arrays, recursively. This is how `Yaml::parse()` returns them without flags.
     *
     * @param mixed $value A JSON value with maps as objects
     * @return mixed
     */
    public static function toArrays(mixed $value): mixed
    {
        if ($value instanceof stdClass) {
            $value = get_object_vars($value);
        }
        if (!is_array($value)) {
            return $value;
        }

        return array_map(self::toArrays(...), $value);
    }

    /**
     * Copies a JSON value, so changes to the copy don't affect the original. Objects other than maps are shared.
     *
     * @param mixed $value A JSON value with maps as objects
     * @return mixed
     */
    public static function copy(mixed $value): mixed
    {
        if ($value instanceof stdClass) {
            return (object)array_map(self::copy(...), get_object_vars($value));
        }
        if (is_array($value)) {
            return array_map(self::copy(...), $value);
        }

        return $value;
    }

    /**
     * Renders a value as plain arrays and scalars, the way it would be serialized to JSON, so two values can be
     * compared. Maps and lists both become arrays.
     *
     * @param mixed $value Value, possibly containing JsonSerializable objects
     * @return mixed
     */
    public static function normalize(mixed $value): mixed
    {
        $json = json_encode($value, JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);

        return $json === false ? null : json_decode($json, true);
    }

    /**
     * @param mixed $value Value
     * @return array|null The value as an array of its members if it is a map, a JsonSerializable map or an array
     */
    public static function members(mixed $value): ?array
    {
        if ($value instanceof JsonSerializable) {
            $value = $value->jsonSerialize();
        }
        if ($value instanceof stdClass) {
            return get_object_vars($value);
        }

        return is_array($value) ? $value : null;
    }
}
