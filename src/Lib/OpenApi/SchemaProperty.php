<?php
declare(strict_types=1);

namespace SwaggerBake\Lib\OpenApi;

use InvalidArgumentException;
use JsonSerializable;
use SwaggerBake\Lib\Utility\ArrayUtility;

/**
 * Class SchemaProperty
 *
 * @package SwaggerBake\Lib\OpenApi
 * @see https://swagger.io/docs/specification/data-models/
 */
class SchemaProperty implements JsonSerializable, SchemaInterface
{
    use JsonSchemaTrait;
    use SchemaTrait;

    /**
     * Rename keys on the left to the name on the right to match OpenApi spec
     *
     * @var array
     */
    private const PROPERTIES_TO_OPENAPI_SPEC = [
        'isReadOnly' => 'readOnly',
        'isWriteOnly' => 'writeOnly',
        'isNullable' => 'nullable',
        'isDeprecated' => 'deprecated',
    ];

    private mixed $example;
    private bool $isReadOnly = false;
    private bool $isWriteOnly = false;
    private bool $isRequired = false;
    private bool $isHidden = false;
    private bool $requirePresenceOnCreate = false;
    private bool $requirePresenceOnUpdate = false;
    private array $items = [];
    private ?string $refEntity = null;
    private array $oneOf = [];
    private array $anyOf = [];
    private array $allOf = [];
    private array|bool|null $additionalProperties = null;

    /**
     * @param string|null $name Name of the property, this is used for internal storage and must be unique. If not set
     *      in the constructor then this must be defined with the setter `setName`.
     * @param string|null $type The OpenAPI data type (e.g. string, integer, boolean etc.). Defaults to string.
     * @param string|null $format An optional OpenAPI data format (i.e. int32, date-time, uuid etc.). Defaults to null.
     * @param string|null $description An optional description. Defaults to null.
     * @param mixed $example An optional example. Defaults to null.
     */
    public function __construct(
        ?string $name = null,
        ?string $type = null,
        ?string $format = null,
        ?string $description = null,
        mixed $example = null,
    ) {
        $this->name = $name;
        if ($type !== null) {
            $this->setType($type);
        }
        $this->format = $format;
        $this->description = $description;
        $this->example = $example;
    }

    /**
     * @return array
     */
    public function toArray(): array
    {
        $vars = get_object_vars($this);

        /*
         * rename class properties to match openapi schema
         */
        foreach (self::PROPERTIES_TO_OPENAPI_SPEC as $classProperty => $openApiProperty) {
            if (isset($vars[$classProperty])) {
                $vars[$openApiProperty] = $vars[$classProperty];
                unset($vars[$classProperty]);
            }
        }

        /*
         * remove internal properties
         */
        $vars = ArrayUtility::removeKeysMatching(
            $vars,
            ['name','isRequired','requirePresenceOnCreate','requirePresenceOnUpdate','refEntity', 'isHidden'],
        );

        if (!empty($this->refEntity)) {
            $vars['$ref'] = $this->refEntity;
        }

        /*
         * remove empty and null items from OpenAPI
         */
        $vars = ArrayUtility::removeEmptyVars(
            $vars,
            [
                'format','title','description','multipleOf','minimum','maximum','minLength','maxLength','pattern',
                'minItems','maxItems','minProperties','maxProperties','items','enum','default','exclusiveMinimum',
                'exclusiveMaximum','uniqueItems','nullable','type','oneOf','anyOf','allOf',
            ],
        );

        /*
         * remove null values (additionalProperties: false is meaningful and kept)
         */
        $vars = ArrayUtility::removeNullValues($vars, ['example', 'additionalProperties']);

        /*
         * remove items matching their defaults from OpenAPI
         */
        $vars = ArrayUtility::removeValuesMatching(
            $vars,
            ['readOnly' => false, 'writeOnly' => false, 'deprecated' => false, 'nullable' => false],
        );

        if (isset($vars['enum']) && is_array($vars['enum'])) {
            $vars['enum'] = array_values($vars['enum']);
        }

        return $this->normalizeSubschemas($vars);
    }

    /**
     * @param array $vars OpenAPI keywords
     * @return array
     */
    private function normalizeSubschemas(array $vars): array
    {
        // An empty schema allows any value, the same as omitting the keyword
        if (($vars['additionalProperties'] ?? null) === []) {
            unset($vars['additionalProperties']);
        }

        if (!empty($vars['items']) && ($vars['type'] ?? null) === 'array' && count($vars['items']) === 1) {
            $item = reset($vars['items']);
            if (is_array($item) && ($item['type'] ?? null) === 'object') {
                $vars['items'] = (object)$item;
            }
        }

        return $vars;
    }

    /**
     * @inheritDoc
     */
    public function jsonSerialize(): mixed
    {
        return $this->toArray();
    }

    /**
     * @return bool
     */
    public function isReadOnly(): bool
    {
        return $this->isReadOnly;
    }

    /**
     * @param bool $readOnly Read Only
     * @return $this
     */
    public function setReadOnly(bool $readOnly)
    {
        $this->isReadOnly = $readOnly;

        return $this;
    }

    /**
     * @return bool
     */
    public function isWriteOnly(): bool
    {
        return $this->isWriteOnly;
    }

    /**
     * @param bool $writeOnly Write Only
     * @return $this
     */
    public function setWriteOnly(bool $writeOnly)
    {
        $this->isWriteOnly = $writeOnly;

        return $this;
    }

    /**
     * @return bool
     */
    public function isRequired(): bool
    {
        return $this->isRequired;
    }

    /**
     * @param bool $required Required
     * @return $this
     */
    public function setRequired(bool $required)
    {
        $this->isRequired = $required;

        return $this;
    }

    /**
     * @return mixed
     */
    public function getExample(): mixed
    {
        return $this->example;
    }

    /**
     * @param mixed $example An example value
     * @return $this
     */
    public function setExample(mixed $example)
    {
        $this->example = $example;

        return $this;
    }

    /**
     * @return bool
     */
    public function isRequirePresenceOnCreate(): bool
    {
        return $this->requirePresenceOnCreate;
    }

    /**
     * @param bool $requirePresenceOnCreate Require presence on create
     * @return $this
     */
    public function setRequirePresenceOnCreate(bool $requirePresenceOnCreate)
    {
        $this->requirePresenceOnCreate = $requirePresenceOnCreate;

        return $this;
    }

    /**
     * @return bool
     */
    public function isRequirePresenceOnUpdate(): bool
    {
        return $this->requirePresenceOnUpdate;
    }

    /**
     * @param bool $requirePresenceOnUpdate Require presence on update
     * @return $this
     */
    public function setRequirePresenceOnUpdate(bool $requirePresenceOnUpdate)
    {
        $this->requirePresenceOnUpdate = $requirePresenceOnUpdate;

        return $this;
    }

    /**
     * @return bool
     */
    public function isTypeScalar(): bool
    {
        return in_array($this->type, ['integer','string','float','boolean','bool','int']);
    }

    /**
     * @return array
     */
    public function getItems(): array
    {
        return $this->items;
    }

    /**
     * @param array $items array of items
     * @return $this
     */
    public function setItems(array $items)
    {
        $this->items = $items;

        return $this;
    }

    /**
     * @return string|null
     */
    public function getRefEntity(): ?string
    {
        return $this->refEntity;
    }

    /**
     * @param string|null $refEntity Reference YAML schema such as #/components/schema/MyEntity
     * @return $this
     */
    public function setRefEntity(?string $refEntity)
    {
        $this->refEntity = $refEntity;

        return $this;
    }

    /**
     * @return bool
     */
    public function isHidden(): bool
    {
        return $this->isHidden;
    }

    /**
     * @param bool $isHidden Is this property in Entity::_hidden?
     * @return $this
     */
    public function setIsHidden(bool $isHidden)
    {
        $this->isHidden = $isHidden;

        return $this;
    }

    /**
     * @return array
     */
    public function getOneOf(): array
    {
        return $this->oneOf;
    }

    /**
     * @param array $oneOf OpenAPI oneOf syntax
     * @return $this
     */
    public function setOneOf(array $oneOf)
    {
        $this->oneOf = $oneOf;

        return $this;
    }

    /**
     * @return array
     */
    public function getAnyOf(): array
    {
        return $this->anyOf;
    }

    /**
     * @param array $anyOf OpenAPI anyOf syntax
     * @return $this
     */
    public function setAnyOf(array $anyOf)
    {
        $this->anyOf = $anyOf;

        return $this;
    }

    /**
     * @return array
     */
    public function getAllOf(): array
    {
        return $this->allOf;
    }

    /**
     * @param array $allOf OpenAPI allOf syntax
     * @return $this
     */
    public function setAllOf(array $allOf)
    {
        $this->allOf = $allOf;

        return $this;
    }

    /**
     * @return array|bool|null
     */
    public function getAdditionalProperties(): array|bool|null
    {
        return $this->additionalProperties;
    }

    /**
     * @param array|bool|null $additionalProperties OpenAPI additionalProperties: a schema for the values of a map
     *      (e.g. `['type' => 'string']` or `['$ref' => '#/components/schemas/Pet']`), true, false, or null to omit it.
     *      An empty array allows any value and is not rendered.
     * @return $this
     * @throws \InvalidArgumentException When given a list instead of a schema
     */
    public function setAdditionalProperties(array|bool|null $additionalProperties)
    {
        if (is_array($additionalProperties) && $additionalProperties !== [] && array_is_list($additionalProperties)) {
            throw new InvalidArgumentException(
                "additionalProperties must be a schema, e.g. ['type' => 'string'], or a boolean",
            );
        }
        $this->additionalProperties = $additionalProperties;

        return $this;
    }
}
