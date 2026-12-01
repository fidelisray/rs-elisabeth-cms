<?php

declare(strict_types=1);

namespace App\Filament\Resources\DynamicForms\Schemas;

use App\Filament\Resources\DynamicForms\Schemas\Wizard\StepBasicInfoBuilder;
use App\Filament\Resources\DynamicForms\Schemas\Wizard\StepConditionalLogicBuilder;
use App\Filament\Resources\DynamicForms\Schemas\Wizard\StepSchedulePublicationBuilder;
use App\Filament\Resources\DynamicForms\Schemas\Wizard\StepSectionsAndFieldsBuilder;
use Filament\Schemas\Components\Wizard\Step;

/**
 * Facade orkestrator 4 langkah Wizard Dynamic Form untuk CreateDynamicForm dan EditDynamicForm.
 */
class DynamicFormWizardSchema
{
    /**
     * @return list<Step>
     */
    public static function steps(bool $isEdit = false): array
    {
        return [
            StepBasicInfoBuilder::build(),
            StepSectionsAndFieldsBuilder::build(),
            StepConditionalLogicBuilder::build($isEdit),
            StepSchedulePublicationBuilder::build($isEdit),
        ];
    }
}
