<?php
declare(strict_types=1);

namespace SwaggerBake\Lib;

use stdClass;
use SwaggerBake\Lib\Schema\SchemaFromYamlFactory;

class OpenApiFromYaml
{
    /**
     * Build the initial OpenAPI array from YAML.
     *
     * @param array $array OpenAPI array
     * @param \stdClass|null $document The same document parsed with `Yaml::PARSE_OBJECT_FOR_MAP`. Schemas then render
     *  exactly as written, including keywords SwaggerBake doesn't model and empty maps.
     * @return array
     */
    public function build(array $array, ?stdClass $document = null): array
    {
        if (!isset($array['paths'])) {
            $array['paths'] = [];
        }

        if (!isset($array['components']['schemas'])) {
            $array['components']['schemas'] = [];
        }

        $factory = new SchemaFromYamlFactory();
        $definitions = $document?->components?->schemas ?? null;

        foreach ($array['components']['schemas'] as $name => $var) {
            $name = (string)$name;
            $definition = null;
            if ($definitions instanceof stdClass && isset($definitions->{$name})) {
                $definition = $definitions->{$name};
            }
            if (is_bool($var)) {
                $schema = $factory->createFromBoolean($name, $var);
            } else {
                $schema = $factory->create($name, $var, $definition instanceof stdClass ? $definition : null);
            }
            $array['components']['schemas'][$name] = $schema->setRefPath("#/components/schemas/$name");
        }

        return $array;
    }
}
