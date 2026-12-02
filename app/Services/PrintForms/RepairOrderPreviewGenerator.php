<?php

namespace App\Services\PrintForms;

class RepairOrderPreviewGenerator
{
    public function __construct(
        private DocxFormPreviewGenerator $generator
    ) {
    }

    public function generate(
        array $context,
        ?int $legalEntityId = null,
        bool $withFacsimile = false
    ): string {
        return $this->generator->generate(
            context: $context,
            formCode: 'zn',
            legalEntityId: $legalEntityId,
            withFacsimile: $withFacsimile
        );
    }
}