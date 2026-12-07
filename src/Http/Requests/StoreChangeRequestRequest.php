<?php

namespace Said\ChangeRequests\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Said\ChangeRequests\Contracts\ModuleCatalogInterface;
use Said\ChangeRequests\Contracts\OrganizationDirectoryInterface;
use Said\ChangeRequests\Enums\ChangeRequestCategory;
use Said\ChangeRequests\Enums\ChangeRequestPriority;
use Said\ChangeRequests\Support\AccessMode;
use Said\ChangeRequests\Support\ImageStorage;

class StoreChangeRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * `organizationId` solo se elige en modo SAID, y tiene que existir en el directorio; en modo
     * propio la organización es la del contexto y mandarla es un error.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $modules = array_column(app(ModuleCatalogInterface::class)->modules(), 'value');

        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'priority' => ['nullable', Rule::in(ChangeRequestPriority::values())],
            'category' => ['nullable', Rule::in(ChangeRequestCategory::values())],
            'acceptanceCriteria' => ['required', 'string'],
            'reproSteps' => ['nullable', 'string'],
            'affectedArea' => ['nullable', 'string', 'max:255'],
            // Si la app no tiene catálogo de módulos, el campo queda libre.
            'affectedModule' => $modules === []
                ? ['nullable', 'string', 'max:100']
                : ['nullable', Rule::in($modules)],
            'constraints' => ['nullable', 'string'],
            'images' => ImageStorage::enabled()
                ? ['nullable', 'array', 'max:' . ImageStorage::maxFiles()]
                : ['prohibited'],
            // Imágenes o PDF: `mimes` mira el contenido, no la extensión del nombre.
            'images.*' => ['file', 'mimes:' . implode(',', ImageStorage::MIMES), 'max:' . ImageStorage::MAX_KILOBYTES],
            'organizationId' => AccessMode::fromRequest($this) === AccessMode::Said
                ? ['nullable', 'string', 'max:64', $this->knownOrganization()]
                : ['prohibited'],
        ];
    }

    private function knownOrganization(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (app(OrganizationDirectoryInterface::class)->find((string) $value) === null) {
                $fail(__('change-requests::messages.organizationUnknown'));
            }
        };
    }
}
