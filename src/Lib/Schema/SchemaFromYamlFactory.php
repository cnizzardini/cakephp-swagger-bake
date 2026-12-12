<?php
declare(strict_types=1);

namespace SwaggerBake\Lib\Schema;

use stdClass;
use SwaggerBake\Lib\OpenApi\Schema;
use SwaggerBake\Lib\OpenApi\SchemaProperty;
use SwaggerBake\Lib\OpenApi\Xml;

/**
 * Class SchemaFromYamlFactory
 *
 * @package SwaggerBake\Lib\Schema
 */
class SchemaFromYamlFactory
{
    /**
     * Create an instance of Schema from YAML
     *
     * Pass the definition parsed with `Yaml::PARSE_OBJECT_FOR_MAP` to render the schema exactly as written, including
     * keywords SwaggerBake doesn't model. Without it, the schema renders from the modelled keywords only.
     *
     * @param string $name Name of the Schema (i.e. cake entity name)
     * @param array $yml The OpenApi Schema object as an array
     * @param \stdClass|null $definition The same schema with maps as objects
     * @return \SwaggerBake\Lib\OpenApi\Schema
     */
    public function create(string $name, array $yml, ?stdClass $definition = null): Schema
    {
        [$type] = SchemaPropertyFromYamlFactory::resolveType($yml['type'] ?? null);

        $schema = (new Schema())
            ->setName($name)
            ->setTitle(self::stringOrNull($yml['title'] ?? null))
            ->setType($type ?? '')
            ->setDescription(self::stringOrNull($yml['description'] ?? null))
            // boolean subschemas (OpenAPI 3.1) aren't modelled, they render from the definition
            ->setItems(self::arrayOrEmpty($yml['items'] ?? null))
            ->setAllOf(self::arrayOrEmpty($yml['allOf'] ?? null))
            ->setAnyOf(self::arrayOrEmpty($yml['anyOf'] ?? null))
            ->setOneOf(self::arrayOrEmpty($yml['oneOf'] ?? null))
            ->setNot(self::arrayOrEmpty($yml['not'] ?? null))
            ->setExample($yml['example'] ?? null);

        $this->setXml($schema, $yml);
        $this->pushProperties($schema, $yml, $definition);
        self::pushRequired($schema, $yml);

        if ($definition !== null) {
            $schema->setYamlDefinition($definition);
        }

        return $schema;
    }

    /**
     * @param \SwaggerBake\Lib\OpenApi\Schema $schema Schema
     * @param array $yml The OpenApi Schema object as an array
     * @return void
     */
    private function setXml(Schema $schema, array $yml): void
    {
        if (isset($yml['xml']['name']) && is_string($yml['xml']['name'])) {
            $schema->setXml(
                (new Xml())
                    ->setName($yml['xml']['name'])
                    ->setAttribute($yml['xml']['attribute'] ?? null)
                    ->setNamespace($yml['xml']['namespace'] ?? null)
                    ->setPrefix($yml['xml']['prefix'] ?? null)
                    ->setWrapped($yml['xml']['wrapped'] ?? null),
            );
        }
    }

    /**
     * @param \SwaggerBake\Lib\OpenApi\Schema $schema Schema
     * @param array $yml The OpenApi Schema object as an array
     * @param \stdClass|null $definition The same schema with maps as objects
     * @return void
     */
    private function pushProperties(Schema $schema, array $yml, ?stdClass $definition): void
    {
        $factory = new SchemaPropertyFromYamlFactory();
        $properties = is_array($yml['properties'] ?? null) ? $yml['properties'] : [];
        $propertyDefinitions = $definition?->properties ?? null;

        foreach ($properties as $propertyName => $propertyVar) {
            $propertyName = (string)$propertyName;
            if (!is_array($propertyVar)) {
                // a boolean subschema renders from the definition
                continue;
            }
            /*
             * Property is a Schema
             */
            if (SchemaPropertyFromYamlFactory::resolveType($propertyVar['type'] ?? null)[0] === 'object') {
                $propertyDefinition = null;
                if ($propertyDefinitions instanceof stdClass && isset($propertyDefinitions->{$propertyName})) {
                    $propertyDefinition = $propertyDefinitions->{$propertyName};
                }
                $schema->pushProperty(
                    $this->create(
                        $propertyName,
                        $propertyVar,
                        $propertyDefinition instanceof stdClass ? $propertyDefinition : null,
                    ),
                );
            /*
             * Property is a property
             */
            } else {
                $schema->pushProperty(
                    $factory->create($propertyName, $propertyVar),
                );
            }
        }
    }

    /**
     * @param \SwaggerBake\Lib\OpenApi\Schema $schema Schema
     * @param array $yml The OpenApi Schema object as an array
     * @return void
     */
    private static function pushRequired(Schema $schema, array $yml): void
    {
        // after the properties: pushing a property that isn't marked required removes it from the list
        $properties = $schema->getProperties();
        foreach (self::arrayOrEmpty($yml['required'] ?? null) as $requiredProperty) {
            if (!is_string($requiredProperty)) {
                continue;
            }
            $schema->pushRequired($requiredProperty);
            // so pushing the property again (e.g. via setProperties()) keeps it required
            if (($properties[$requiredProperty] ?? null) instanceof SchemaProperty) {
                $properties[$requiredProperty]->setRequired(true);
            }
        }
    }

    /**
     * Create a Schema from a boolean schema (OpenAPI 3.1): `true` accepts any value, `false` none.
     *
     * @param string $name Name of the Schema
     * @param bool $definition The boolean schema
     * @return \SwaggerBake\Lib\OpenApi\Schema
     */
    public function createFromBoolean(string $name, bool $definition): Schema
    {
        return (new Schema())->setName($name)->setYamlDefinition($definition);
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
