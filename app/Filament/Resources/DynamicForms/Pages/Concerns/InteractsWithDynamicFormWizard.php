<?php

declare(strict_types=1);

namespace App\Filament\Resources\DynamicForms\Pages\Concerns;

use Filament\Schemas\Components\Component;

/**
 * Mengelola aktivasi lazy untuk Langkah 3 dan Langkah 4 Wizard Dynamic Form
 * serta memastikan state langkah yang belum dirender tetap terjaga penuh saat disimpan.
 */
trait InteractsWithDynamicFormWizard
{
    public bool $step3Activated = false;

    public bool $step4Activated = false;

    public function isWizardStepActivated(int $step): bool
    {
        return match ($step) {
            3 => $this->step3Activated,
            4 => $this->step4Activated,
            default => true,
        };
    }

    public function activateWizardStep(int $step): void
    {
        if ($step === 3 && ! $this->step3Activated) {
            $this->step3Activated = true;
            $this->clearDeferredStepSchemaCache('form.step_conditional_logic_body');
        }

        if ($step === 4 && ! $this->step4Activated) {
            $this->step4Activated = true;
            $this->clearDeferredStepSchemaCache('form.step_schedule_publication_body');
        }
    }

    public function partiallyRenderSchemaComponent(string $key): void
    {
        if ($key === 'form.step_conditional_logic_body') {
            $this->activateWizardStep(3);
        } elseif (in_array($key, ['form.step_schedule_publication_body', 'form.step_readiness_summary'], true)) {
            $this->activateWizardStep(4);
        }

        parent::partiallyRenderSchemaComponent($key);
    }

    /**
     * Pertahankan field Langkah 3 & Langkah 4 yang tersimpan di raw Livewire state ($this->data)
     * apabila user menyimpan langsung tanpa membuka langkah tersebut.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function preserveDeferredWizardStepData(array $data): array
    {
        $raw = is_array($this->data ?? null) ? $this->data : [];

        if (! $this->step3Activated && array_key_exists('logic_config', $raw) && ! array_key_exists('logic_config', $data)) {
            $data['logic_config'] = is_array($raw['logic_config']) ? $raw['logic_config'] : [];
        }

        if (! $this->step4Activated) {
            $step4Keys = [
                'starts_at',
                'ends_at',
                'max_responses',
                'allow_multiple_submissions',
                'confirmation_message',
                'closed_message',
                'is_public_listed',
                'publish_now',
            ];

            foreach ($step4Keys as $key) {
                if (array_key_exists($key, $raw) && ! array_key_exists($key, $data)) {
                    $data[$key] = $raw[$key];
                }
            }
        }

        return $data;
    }

    private function clearDeferredStepSchemaCache(string $absoluteKey): void
    {
        $schema = $this->getSchema('form');
        if ($schema === null) {
            return;
        }

        /** @var Component|null $component */
        $component = $schema->getComponent($absoluteKey, withHidden: true, isAbsoluteKey: true);
        if ($component === null) {
            return;
        }

        $component->clearCachedChildSchemas();
        foreach ($component->getChildSchemas(withHidden: true) as $childSchema) {
            $childSchema->callAfterStateHydrated();
        }
    }
}
