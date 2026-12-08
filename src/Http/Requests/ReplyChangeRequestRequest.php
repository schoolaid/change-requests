<?php

namespace Said\ChangeRequests\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Said\ChangeRequests\Enums\MessageType;
use Said\ChangeRequests\Support\ImageStorage;

class ReplyChangeRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * `status_change` lo emite el servicio y `result` es de la app-agente: si
     * llegan desde el cliente se degradan a `answer` en vez de fallar. Ausencia
     * de `type` también cae a `answer` (es el default).
     *
     * Cualquier otro valor NO se degrada: cae en `Rule::in` y devuelve 422. Si
     * se degradara todo, un typo del cliente se persistiría como `answer` para
     * siempre (el hilo es append-only) y `rules()` sería código muerto.
     */
    protected function prepareForValidation(): void
    {
        $type = $this->input('type');

        $reserved = [
            MessageType::StatusChange->value,
            MessageType::Result->value,
        ];

        if ($type === null || in_array($type, $reserved, true)) {
            $this->merge(['type' => MessageType::Answer->value]);
        }
    }

    /**
     * Se responde con texto, con archivos (`attachments[]`, en multipart) o con los dos.
     * `required_without` ya rechaza un `body` de solo espacios (compara con `trim()`), con su
     * mensaje traducido; no hace falta otra regla para eso. `nullable` porque con archivos el
     * `body` vacío llega como `null` (ConvertEmptyStringsToNull).
     *
     * `attachments.*` lleva las mismas reglas que `images.*` del alta (imágenes o PDF, 5 MB) y el
     * mismo disco: sin disco, cualquier archivo es 422 en `attachments`.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'body' => ['required_without:attachments', 'nullable', 'string'],
            'type' => ['required', Rule::in(MessageType::replyableValues())],
            'attachments' => ImageStorage::enabled()
                ? ['nullable', 'array', 'max:' . ImageStorage::maxFiles()]
                : ['prohibited'],
            'attachments.*' => ['file', 'mimes:' . implode(',', ImageStorage::MIMES), 'max:' . ImageStorage::MAX_KILOBYTES],
        ];
    }

    public function messageType(): MessageType
    {
        return MessageType::from((string) $this->input('type'));
    }

    /**
     * Texto del mensaje. Un `body` vacío o de solo espacios (permitido solo con archivos) se
     * guarda como `""`; con texto, tal cual llegó.
     */
    public function body(): string
    {
        $body = (string) $this->input('body', '');

        return trim($body) === '' ? '' : $body;
    }

    /**
     * Archivos en el orden enviado.
     *
     * @return list<UploadedFile>
     */
    public function attachments(): array
    {
        $files = $this->file('attachments');

        return is_array($files) ? array_values(array_filter($files, fn ($file) => $file instanceof UploadedFile)) : [];
    }
}
