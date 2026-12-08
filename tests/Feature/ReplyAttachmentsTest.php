<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Storage;
use Said\ChangeRequests\Contracts\ChangeRequestServiceInterface;
use Said\ChangeRequests\Enums\MessageRole;
use Said\ChangeRequests\Enums\MessageType;
use Said\ChangeRequests\Models\ChangeRequest;
use Said\ChangeRequests\Repositories\ChangeRequestRepositoryInterface;
use Said\ChangeRequests\Support\AccessMode;
use Said\ChangeRequests\Tests\Concerns\EnablesSaidRoutes;

use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

/**
 * Respuesta en `multipart/form-data`, como la manda el panel cuando hay archivos.
 *
 * @param array<string, mixed> $data
 */
function replyMultipart(string $uuid, array $data): \Illuminate\Testing\TestResponse
{
    return post(route('change-requests.messages.store', ['uuid' => $uuid]), $data, ['Accept' => 'application/json']);
}

function lastMessage(string $uuid): array
{
    return collect(ChangeRequest::query()->where('uuid', $uuid)->first()->messages)->last();
}

beforeEach(function () {
    useChangeRequestsSqlite();
    useOrganization('org-1', 'Org uno');
    actingAsAdmin();
    Storage::fake('s3');
    Storage::disk('s3')->buildTemporaryUrlsUsing(
        fn ($path, $expires) => "https://firmada/{$path}?e={$expires->timestamp}"
    );
});

it('responde con un PDF y una imagen: guarda paths y sirve URLs en orden y con extensión', function () {
    $ticket = seedTicket();

    $response = replyMultipart($ticket->uuid, [
        'body' => 'Adjunto la factura y la captura del error.',
        'type' => 'answer',
        'attachments' => [
            UploadedFile::fake()->create('factura-diciembre.pdf', 182, 'application/pdf'),
            UploadedFile::fake()->image('captura-1765200000000-1.png'),
        ],
    ])->assertOk();

    $message = lastMessage($ticket->uuid);

    expect($message['body'])->toBe('Adjunto la factura y la captura del error.')
        ->and($message['type'])->toBe('answer')
        ->and($message['attachments'])->toHaveCount(2)
        ->and($message['attachments'][0])->toMatch('#^uploads/change-requests/[A-Za-z0-9]+\.pdf$#')
        ->and($message['attachments'][1])->toMatch('#^uploads/change-requests/[A-Za-z0-9]+\.png$#');
    Storage::disk('s3')->assertExists($message['attachments']);

    $urls = $response->json('data.messages.0.attachments');

    expect($urls)->toHaveCount(2)
        ->and($urls[0])->toStartWith("https://firmada/{$message['attachments'][0]}?")
        ->and($urls[1])->toStartWith("https://firmada/{$message['attachments'][1]}?")
        ->and(parse_url($urls[0], PHP_URL_PATH))->toEndWith('.pdf')
        ->and(parse_url($urls[1], PHP_URL_PATH))->toEndWith('.png');
});

it('guarda un PDF real con extensión .pdf', function () {
    $ticket = seedTicket();

    replyMultipart($ticket->uuid, ['type' => 'answer', 'attachments' => [realPdf('factura.pdf')]])->assertOk()
        ->assertJsonPath('data.messages.0.attachments.0', fn ($url) => str_contains($url, '.pdf?'));

    expect(lastMessage($ticket->uuid)['attachments'][0])->toMatch('#^uploads/change-requests/[A-Za-z0-9]+\.pdf$#');
});

it('responde solo con un archivo: el mensaje queda con body vacío', function () {
    $ticket = seedTicket();

    replyMultipart($ticket->uuid, [
        'type' => 'answer',
        'attachments' => [UploadedFile::fake()->image('captura.png')],
    ])->assertOk()
        ->assertJsonPath('data.messages.0.body', '')
        ->assertJsonCount(1, 'data.messages.0.attachments');

    expect(lastMessage($ticket->uuid)['body'])->toBe('');
});

it('con archivos, un body vacío o de solo espacios se guarda como ""', function (string $body) {
    $ticket = seedTicket();

    replyMultipart($ticket->uuid, [
        'body' => $body,
        'type' => 'answer',
        'attachments' => [UploadedFile::fake()->image('captura.png')],
    ])->assertOk();

    expect(lastMessage($ticket->uuid)['body'])->toBe('');
})->with(['vacío' => '', 'espacios' => '   ']);

it('responder solo con texto sigue igual: sin la clave attachments', function () {
    $this->travelTo('2026-12-08 16:12:00 UTC');
    $ticket = seedTicket();

    $response = postJson(route('change-requests.messages.store', ['uuid' => $ticket->uuid]), [
        'body' => 'Gracias, ya lo reviso.',
        'type' => 'answer',
    ])->assertOk();

    $expected = [
        'role' => 'admin',
        'type' => 'answer',
        'body' => 'Gracias, ya lo reviso.',
        'authorName' => 'Edwin',
        'at' => '2026-12-08 10:12:00',
    ];

    expect(lastMessage($ticket->uuid))->toBe($expected)
        ->and($response->json('data.messages.0'))->toBe($expected);
    expect(Storage::disk('s3')->allFiles())->toBe([]);
});

it('sin disco, responder con archivos da 422 en attachments', function () {
    config(['change-requests.images.disk' => null]);
    $ticket = seedTicket();

    replyMultipart($ticket->uuid, [
        'body' => 'Adjunto la factura.',
        'type' => 'answer',
        'attachments' => [UploadedFile::fake()->create('factura.pdf', 10, 'application/pdf')],
    ])->assertStatus(422)->assertJsonValidationErrors('attachments')->assertJsonMissingValidationErrors('body');

    expect($ticket->fresh()->messages)->toBe([]);
});

it('sin disco, responder solo con texto sigue funcionando', function () {
    config(['change-requests.images.disk' => null]);
    $ticket = seedTicket();

    postJson(route('change-requests.messages.store', ['uuid' => $ticket->uuid]), ['body' => 'hola'])->assertOk();
});

it('rechaza un .docx en attachments.N y no agrega el mensaje', function () {
    $ticket = seedTicket();

    replyMultipart($ticket->uuid, [
        'body' => 'x',
        'type' => 'answer',
        'attachments' => [
            UploadedFile::fake()->image('captura.png'),
            UploadedFile::fake()->create('notas.docx', 10, DOCX_MIME),
        ],
    ])->assertStatus(422)->assertJsonValidationErrors('attachments.1')->assertJsonMissingValidationErrors('attachments.0');

    expect($ticket->fresh()->messages)->toBe([])
        ->and(Storage::disk('s3')->allFiles())->toBe([]);
});

it('rechaza un archivo de más de 5 MB en attachments.N', function () {
    $ticket = seedTicket();

    replyMultipart($ticket->uuid, [
        'type' => 'answer',
        'attachments' => [UploadedFile::fake()->create('grande.pdf', 6144, 'application/pdf')],
    ])->assertStatus(422)->assertJsonValidationErrors('attachments.0');

    replyMultipart($ticket->uuid, [
        'type' => 'answer',
        'attachments' => [UploadedFile::fake()->create('justo.pdf', 5120, 'application/pdf')],
    ])->assertOk();
});

it('rechaza más de cinco archivos en attachments', function () {
    $ticket = seedTicket();
    $files = array_map(fn ($i) => UploadedFile::fake()->image("{$i}.png"), range(1, 6));

    replyMultipart($ticket->uuid, ['body' => 'x', 'type' => 'answer', 'attachments' => $files])
        ->assertStatus(422)->assertJsonValidationErrors('attachments');

    replyMultipart($ticket->uuid, ['body' => 'x', 'type' => 'answer', 'attachments' => array_slice($files, 0, 5)])
        ->assertOk()->assertJsonCount(5, 'data.messages.0.attachments');
});

it('sin texto ni archivos da 422 en body', function (array $payload) {
    $ticket = seedTicket();

    postJson(route('change-requests.messages.store', ['uuid' => $ticket->uuid]), $payload)
        ->assertStatus(422)->assertJsonValidationErrors('body');

    expect($ticket->fresh()->messages)->toBe([]);
})->with([
    'vacío' => [[]],
    'solo espacios' => [['body' => '   ']],
    'attachments vacío' => [['body' => '', 'attachments' => []]],
]);

it('borra los archivos si la transacción falla', function () {
    $this->app->instance(ChangeRequestRepositoryInterface::class, new class implements ChangeRequestRepositoryInterface {
        public function paginate(array $filters, int $perPage, AccessMode $mode = AccessMode::Own): \Illuminate\Contracts\Pagination\LengthAwarePaginator { throw new RuntimeException('x'); }
        public function findByUuid(string $uuid, AccessMode $mode = AccessMode::Own): ?ChangeRequest { throw new RuntimeException('x'); }
        public function lockByUuid(string $uuid, AccessMode $mode = AccessMode::Own): ?ChangeRequest { throw new RuntimeException('lock falló'); }
        public function create(array $attributes): ChangeRequest { throw new RuntimeException('x'); }
    });

    expect(fn () => app(ChangeRequestServiceInterface::class)->reply(
        '5b1e0c3a-7d2f-4e8b-9a61-2f4c8d0e1a77',
        'hola',
        MessageType::Answer,
        AccessMode::Own,
        [UploadedFile::fake()->image('a.png'), UploadedFile::fake()->create('b.pdf', 10, 'application/pdf')],
    ))->toThrow(RuntimeException::class, 'lock falló');

    expect(Storage::disk('s3')->allFiles())->toBe([]);
});

it('borra los archivos si el ticket no existe', function () {
    expect(fn () => app(ChangeRequestServiceInterface::class)->reply(
        '5b1e0c3a-7d2f-4e8b-9a61-2f4c8d0e1a77',
        'hola',
        MessageType::Answer,
        AccessMode::Own,
        [UploadedFile::fake()->image('a.png')],
    ))->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);

    expect(Storage::disk('s3')->allFiles())->toBe([]);
});

it('el servicio adjunta con el rol pedido en el modo SAID', function () {
    $ticket = seedTicket();

    app(ChangeRequestServiceInterface::class)
        ->withRole(MessageRole::Agent)
        ->reply($ticket->uuid, 'listo', MessageType::Answer, AccessMode::Said, [realPdf('informe.pdf')]);

    $message = lastMessage($ticket->uuid);

    expect($message['role'])->toBe('agent')
        ->and($message['attachments'])->toHaveCount(1)
        ->and($message['attachments'][0])->toEndWith('.pdf');
    Storage::disk('s3')->assertExists($message['attachments']);
});

it('la URL de un adjunto vence a los 30 minutos', function () {
    Carbon::setTestNow('2026-12-08 10:00:00');
    $ticket = seedTicket();

    $response = replyMultipart($ticket->uuid, ['type' => 'answer', 'attachments' => [UploadedFile::fake()->image('a.png')]])->assertOk();

    expect($response->json('data.messages.0.attachments.0'))->toEndWith('?e=' . now()->addMinutes(30)->timestamp);

    Carbon::setTestNow();
});

describe('mensajes ya guardados', function () {
    it('los mensajes viejos sin attachments se leen y sirven igual', function () {
        $messages = [
            ['role' => 'admin', 'type' => 'request', 'body' => 'En el detalle del pedido el total aparece vacío.', 'authorName' => 'Ana López', 'at' => '2026-12-08 10:00:00'],
            ['role' => 'agent', 'type' => 'question', 'body' => '¿Me pasas la factura del pedido?', 'authorName' => null, 'at' => '2026-12-08 10:05:00'],
            // La app-agente puede dejar claves o valores que el paquete no conoce: viajan crudos.
            ['role' => 'agent', 'type' => 'otro', 'body' => 'x', 'extra' => 1],
        ];
        $ticket = seedTicket(['messages' => $messages]);

        getJson(route('change-requests.show', $ticket->uuid))->assertOk()
            ->assertJsonPath('data.messages', $messages);

        postJson(route('change-requests.messages.store', ['uuid' => $ticket->uuid]), ['body' => 'ok'])->assertOk()
            ->assertJsonPath('data.messages.0', $messages[0])
            ->assertJsonPath('data.messages.1', $messages[1])
            ->assertJsonPath('data.messages.2', $messages[2]);

        $stored = $ticket->fresh()->messages;

        expect(array_slice($stored, 0, 3))->toBe($messages)
            ->and($stored[3])->not->toHaveKey('attachments');
    });

    it('GET, POST y PATCH sirven las URLs de los adjuntos de cada mensaje', function () {
        $ticket = seedTicket(['messages' => [
            ['role' => 'admin', 'type' => 'request', 'body' => 'hola', 'authorName' => 'Ana', 'at' => '2026-12-08 10:00:00'],
            ['role' => 'admin', 'type' => 'answer', 'body' => 'adjunto', 'authorName' => 'Ana', 'at' => '2026-12-08 10:12:00',
                'attachments' => ['uploads/change-requests/Xk2pQ9aZ.pdf', 'uploads/change-requests/Lm7Rt3bY.png']],
        ]]);

        $urls = fn ($response) => array_map(
            fn ($url) => strtok($url, '?'),
            $response->json('data.messages.1.attachments'),
        );
        $expected = ['https://firmada/uploads/change-requests/Xk2pQ9aZ.pdf', 'https://firmada/uploads/change-requests/Lm7Rt3bY.png'];

        $show = getJson(route('change-requests.show', $ticket->uuid))->assertOk();
        expect($urls($show))->toBe($expected)
            ->and($show->json('data.messages.0'))->not->toHaveKey('attachments');

        $reply = postJson(route('change-requests.messages.store', ['uuid' => $ticket->uuid]), ['body' => 'otro'])->assertOk();
        expect($urls($reply))->toBe($expected)
            ->and($reply->json('data.messages.2'))->not->toHaveKey('attachments');

        $status = patchJson(route('change-requests.status.update', ['uuid' => $ticket->uuid]), ['status' => 'cancelled'])->assertOk();
        expect($urls($status))->toBe($expected);

        // En la BD siguen los paths, nunca URLs.
        expect($ticket->fresh()->messages[1]['attachments'])
            ->toBe(['uploads/change-requests/Xk2pQ9aZ.pdf', 'uploads/change-requests/Lm7Rt3bY.png']);
    });

    it('un attachments vacío, nulo o sin disco sale sin la clave', function () {
        $ticket = seedTicket(['messages' => [
            ['role' => 'agent', 'type' => 'answer', 'body' => 'a', 'attachments' => []],
            ['role' => 'agent', 'type' => 'answer', 'body' => 'b', 'attachments' => null],
            ['role' => 'agent', 'type' => 'answer', 'body' => 'c', 'attachments' => ['uploads/change-requests/x.png']],
        ]]);

        $response = getJson(route('change-requests.show', $ticket->uuid))->assertOk();
        expect($response->json('data.messages.0'))->toBe(['role' => 'agent', 'type' => 'answer', 'body' => 'a'])
            ->and($response->json('data.messages.1'))->toBe(['role' => 'agent', 'type' => 'answer', 'body' => 'b'])
            ->and($response->json('data.messages.2.attachments'))->toHaveCount(1);

        config(['change-requests.images.disk' => null]);

        getJson(route('change-requests.show', $ticket->uuid))->assertOk()
            ->assertJsonPath('data.messages.2', ['role' => 'agent', 'type' => 'answer', 'body' => 'c']);
    });
});

describe('modo SAID', function () {
    uses(EnablesSaidRoutes::class);

    it('central-api acepta adjuntos con el mismo request', function () {
        $ticket = seedTicket();

        post(route('change-requests.said.messages.store', ['uuid' => $ticket->uuid]), [
            'type' => 'answer',
            'attachments' => [UploadedFile::fake()->create('factura.pdf', 10, 'application/pdf')],
        ], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonCount(1, 'data.messages.0.attachments');
    });
});

/**
 * Los errores del ejemplo del contrato (`marketaid/contrato-tickets-adjuntos-respuestas.md`), con
 * las líneas de validación en español que tiene el host.
 */
describe('contrato tickets-adjuntos-respuestas', function () {
    beforeEach(function () {
        app()->setLocale('es');
        Lang::addLines([
            'validation.mimes' => 'El campo :attribute debe ser un archivo de tipo: :values.',
            'validation.prohibited' => 'El campo :attribute está prohibido.',
            'validation.required_without' => 'El campo :attribute es obligatorio cuando :values no está presente.',
        ], 'es');
    });

    it('un .docx da el 422 del ejemplo', function () {
        $ticket = seedTicket();

        replyMultipart($ticket->uuid, ['body' => 'x', 'type' => 'answer', 'attachments' => [UploadedFile::fake()->create('notas.docx', 10, DOCX_MIME)]])
            ->assertStatus(422)
            ->assertExactJson([
                'message' => 'El campo attachments.0 debe ser un archivo de tipo: jpg, jpeg, png, webp, pdf.',
                'errors' => [
                    'attachments.0' => ['El campo attachments.0 debe ser un archivo de tipo: jpg, jpeg, png, webp, pdf.'],
                ],
            ]);
    });

    it('sin disco da el 422 del ejemplo', function () {
        config(['change-requests.images.disk' => null]);
        $ticket = seedTicket();

        replyMultipart($ticket->uuid, [
            'body' => 'Adjunto la factura y la captura del error.',
            'type' => 'answer',
            'attachments' => [UploadedFile::fake()->image('captura-1765200000000-1.png')],
        ])
            ->assertStatus(422)
            ->assertExactJson([
                'message' => 'El campo attachments está prohibido.',
                'errors' => [
                    'attachments' => ['El campo attachments está prohibido.'],
                ],
            ]);
    });

    it('sin texto ni archivos da el 422 del ejemplo', function () {
        $ticket = seedTicket();

        postJson(route('change-requests.messages.store', ['uuid' => $ticket->uuid]), ['body' => '   '])
            ->assertStatus(422)
            ->assertExactJson([
                'message' => 'El campo body es obligatorio cuando attachments no está presente.',
                'errors' => [
                    'body' => ['El campo body es obligatorio cuando attachments no está presente.'],
                ],
            ]);
    });
});
