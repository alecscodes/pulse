<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

trait ValidatesMonitorRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<int, mixed>|string>
     */
    protected function monitorRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'in:website,ip'],
            'url' => [
                'required',
                'string',
                Rule::when(
                    $this->input('type') === 'ip',
                    'ip',
                    'url:http,https',
                ),
            ],
            'method' => ['required', 'in:GET,POST'],
            'headers' => ['nullable', 'array'],
            'headers.*.key' => ['required', 'string', 'regex:/^[!#$%&\'*+.^_`|~0-9A-Za-z-]+$/'],
            'headers.*.value' => ['nullable', 'string', 'not_regex:/[\r\n]/'],
            'parameters' => ['nullable', 'array'],
            'parameters.*.key' => ['required', 'string'],
            'parameters.*.value' => ['nullable', 'string'],
            'enable_content_validation' => ['boolean'],
            'expected_title' => ['nullable', 'string', 'max:255'],
            'expected_content' => ['nullable', 'string'],
            'is_active' => ['boolean'],
            'check_interval' => ['required', 'integer', 'min:30', 'max:3600'],
            'domain_manual_expires_at' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'headers.*.key' => 'header name',
            'headers.*.value' => 'header value',
            'parameters.*.key' => 'parameter name',
            'parameters.*.value' => 'parameter value',
            'domain_manual_expires_at' => 'domain expiration date',
        ];
    }

    protected function prepareMonitorForValidation(): void
    {
        $this->merge([
            'enable_content_validation' => $this->boolean('enable_content_validation'),
            'is_active' => $this->boolean('is_active', true),
        ]);
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    protected function normalizeMonitorValidated(array $validated): array
    {
        return [
            ...$validated,
            'headers' => $this->normalizeKeyValuePairs($validated['headers'] ?? null),
            'parameters' => $this->normalizeKeyValuePairs($validated['parameters'] ?? null),
            'expected_title' => $validated['expected_title'] ?? null,
            'expected_content' => $validated['expected_content'] ?? null,
            'domain_manual_expires_at' => $validated['domain_manual_expires_at'] ?? null,
        ];
    }

    protected function withMonitorValidator(Validator $validator): void
    {
        $validator->sometimes(
            'expected_title',
            'required_without:expected_content',
            fn ($input) => ! empty($input->enable_content_validation),
        );
        $validator->sometimes(
            'expected_content',
            'required_without:expected_title',
            fn ($input) => ! empty($input->enable_content_validation),
        );
    }

    /**
     * @param  array<int, array{key: string, value?: string|null}>|null  $pairs
     * @return array<string, string>
     */
    protected function normalizeKeyValuePairs(?array $pairs): array
    {
        return collect($pairs)
            ->mapWithKeys(fn (array $pair) => [$pair['key'] => $pair['value'] ?? ''])
            ->all();
    }
}
