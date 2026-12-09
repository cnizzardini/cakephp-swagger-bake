<?php

namespace SwaggerBakeTest\App\Dto;

use SwaggerBake\Lib\Attribute\OpenApiSchemaProperty;

class CustomResponseSchemaComposition
{
    #[OpenApiSchemaProperty(name: 'employee', ref: '#/components/schemas/Employee')]
    public mixed $employee;

    #[OpenApiSchemaProperty(
        name: 'manager',
        oneOf: [['$ref' => '#/components/schemas/Employee'], ['type' => 'string']],
    )]
    public mixed $manager;

    #[OpenApiSchemaProperty(name: 'labels', type: 'object', additionalProperties: ['type' => 'string'])]
    public array $labels;
}
