<?php
declare(strict_types=1);

namespace SwaggerBakeTest\App\Controller;

use SwaggerBake\Lib\Attribute\OpenApiPathParam;

class OperationPathController extends AppController
{
    #[OpenApiPathParam(name: 'id', type: 'integer', format: 'int64', description: 'ID')]
    public function pathParameter(?string $id): void
    {

    }

    /**
     * Reachable through /operation-path/start and /operation-path/start/{mode}
     */
    #[OpenApiPathParam(name: 'mode', description: 'Work mode', isRequired: true, enum: ['office', 'home'])]
    public function start(?string $mode = null): void
    {
    }

    #[OpenApiPathParam(name: 'isHomeOffice', type: 'integer', description: 'Home office flag', isRequired: true)]
    public function camelCase(?string $isHomeOffice): void
    {
    }

    #[OpenApiPathParam(name: 'id', ref: '#/components/parameters/RecordId')]
    public function withRef(?string $id): void
    {
    }

    /**
     * Has a template variable, but no attribute
     */
    public function plain(?string $slug): void
    {
    }

    /**
     * The attribute's name differs from the template variable {recordId} only in case
     */
    #[OpenApiPathParam(name: 'recordid', description: 'Must not be applied')]
    public function caseMismatch(?string $recordId): void
    {
    }
}
