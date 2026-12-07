<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Storage;
use Said\ChangeRequests\Contracts\ChangeRequestServiceInterface;
use Said\ChangeRequests\Models\ChangeRequest;
use Said\ChangeRequests\Repositories\ChangeRequestRepositoryInterface;
use Said\ChangeRequests\Support\AccessMode;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

const DOCX_MIME = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

/**
 * Un PDF de verdad (no `fake()`): el MIME sale del contenido, como en producción.
 */
function realPdf(string $name): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'cr-pdf-');
    file_put_contents($path, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");

    return new UploadedFile($path, $name, 'application/pdf', null, true);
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

it('sube hasta cinco imágenes y guarda sus paths', function () {
    postJson(route('change-requests.store'), validTicketPayload() + ['images' => [UploadedFile::fake()->image('a.png'), UploadedFile::fake()->image('b.jpg')]])
        ->assertCreated()->assertJsonCount(2, 'data.images')
        ->assertJsonPath('data.images.0', fn ($url) => str_starts_with($url, 'https://firmada/uploads/change-requests/'));

    $paths = ChangeRequest::query()->first()->images;

    expect($paths)->toHaveCount(2)->and($paths[0])->toStartWith('uploads/change-requests/');
    Storage::disk('s3')->assertExists($paths);
});

it('la URL vence a los 30 minutos', function () {
    Carbon::setTestNow('2026-11-28 10:00:00');

    $response = postJson(route('change-requests.store'), validTicketPayload() + ['images' => [UploadedFile::fake()->image('a.png')]])
        ->assertCreated();

    expect($response->json('data.images.0'))->toEndWith('?e=' . now()->addMinutes(30)->timestamp);

    Carbon::setTestNow();
});

it('rechaza más de cinco', function () {
    $files = array_map(fn ($i) => UploadedFile::fake()->image("{$i}.png"), range(1, 6));

    postJson(route('change-requests.store'), validTicketPayload() + ['images' => $files])
        ->assertStatus(422)->assertJsonValidationErrors('images');
});

it('rechaza un archivo que no es imagen ni PDF o pesa más de 5 MB', function () {
    postJson(route('change-requests.store'), validTicketPayload() + ['images' => [UploadedFile::fake()->create('notas.docx', 10, DOCX_MIME)]])
        ->assertStatus(422)->assertJsonValidationErrors('images.0');

    postJson(route('change-requests.store'), validTicketPayload() + ['images' => [UploadedFile::fake()->image('big.png')->size(6000)]])
        ->assertStatus(422)->assertJsonValidationErrors('images.0');
});

it('prohíbe imágenes si la app no configuró disco', function () {
    config(['change-requests.images.disk' => null]);

    postJson(route('change-requests.store'), validTicketPayload() + ['images' => [UploadedFile::fake()->image('a.png')]])
        ->assertStatus(422)->assertJsonValidationErrors('images');
});

it('sigue aceptando altas sin imágenes', function () {
    postJson(route('change-requests.store'), validTicketPayload())->assertCreated()
        ->assertJsonPath('data.images', []);

    expect(ChangeRequest::query()->first()->images)->toBeNull();
});

it('sin disco, altas y lecturas funcionan y las imágenes salen vacías', function () {
    config(['change-requests.images.disk' => null]);

    $ticket = seedTicket(['images' => ['uploads/change-requests/x.png']]);

    postJson(route('change-requests.store'), validTicketPayload())->assertCreated()->assertJsonPath('data.images', []);
    getJson(route('change-requests.show', $ticket->uuid))->assertOk()->assertJsonPath('data.images', []);
});

it('lee el disco al momento de la llamada', function () {
    Storage::fake('otro');
    Storage::disk('otro')->buildTemporaryUrlsUsing(fn ($path, $expires) => "https://otro/{$path}");
    config(['change-requests.images.disk' => 'otro']);

    postJson(route('change-requests.store'), validTicketPayload() + ['images' => [UploadedFile::fake()->image('a.png')]])
        ->assertCreated()
        ->assertJsonPath('data.images.0', fn ($url) => str_starts_with($url, 'https://otro/'));
});

it('acepta imágenes en el modo SAID', function () {
    $service = app(ChangeRequestServiceInterface::class);

    $model = $service->create(validTicketPayload() + ['images' => [UploadedFile::fake()->image('a.png')]], AccessMode::Said);

    expect($model->images)->toHaveCount(1);
    Storage::disk('s3')->assertExists($model->images);
});

it('borra lo subido si el insert falla', function () {
    $this->app->instance(ChangeRequestRepositoryInterface::class, new class implements ChangeRequestRepositoryInterface {
        public function paginate(array $filters, int $perPage, AccessMode $mode = AccessMode::Own): \Illuminate\Contracts\Pagination\LengthAwarePaginator { throw new RuntimeException('x'); }
        public function findByUuid(string $uuid, AccessMode $mode = AccessMode::Own): ?ChangeRequest { throw new RuntimeException('x'); }
        public function lockByUuid(string $uuid, AccessMode $mode = AccessMode::Own): ?ChangeRequest { throw new RuntimeException('x'); }
        public function create(array $attributes): ChangeRequest { throw new RuntimeException('insert falló'); }
    });

    expect(fn () => app(ChangeRequestServiceInterface::class)->create(
        validTicketPayload() + ['images' => [UploadedFile::fake()->image('a.png')]]
    ))->toThrow(RuntimeException::class, 'insert falló');

    expect(Storage::disk('s3')->allFiles())->toBe([]);
});

describe('PDF', function () {
    it('acepta un PDF junto a una imagen y la URL conserva la extensión .pdf', function () {
        postJson(route('change-requests.store'), validTicketPayload() + ['images' => [
            UploadedFile::fake()->create('factura-diciembre.pdf', 182, 'application/pdf'),
            UploadedFile::fake()->image('captura.png'),
        ]])
            ->assertCreated()->assertJsonCount(2, 'data.images')
            ->assertJsonPath('data.images.0', fn ($url) => (bool) preg_match('#^https://firmada/uploads/change-requests/[A-Za-z0-9]+\.pdf\?#', $url))
            ->assertJsonPath('data.images.1', fn ($url) => (bool) preg_match('#^https://firmada/uploads/change-requests/[A-Za-z0-9]+\.png\?#', $url));

        $paths = ChangeRequest::query()->first()->images;

        expect($paths[0])->toEndWith('.pdf')->and($paths[1])->toEndWith('.png');
        Storage::disk('s3')->assertExists($paths);
    });

    it('guarda un PDF real con extensión .pdf (el nombre sale del contenido)', function () {
        postJson(route('change-requests.store'), validTicketPayload() + ['images' => [realPdf('factura.pdf')]])
            ->assertCreated()
            ->assertJsonPath('data.images.0', fn ($url) => str_contains($url, '.pdf?'));

        expect(ChangeRequest::query()->first()->images[0])->toMatch('#^uploads/change-requests/[A-Za-z0-9]+\.pdf$#');
    });

    it('rechaza un archivo que solo se llama .pdf', function () {
        $path = tempnam(sys_get_temp_dir(), 'cr-txt-');
        file_put_contents($path, "no soy un PDF\n");

        postJson(route('change-requests.store'), validTicketPayload() + ['images' => [new UploadedFile($path, 'falso.pdf', 'application/pdf', null, true)]])
            ->assertStatus(422)->assertJsonValidationErrors('images.0');
    });

    it('acepta PDF en el modo SAID', function () {
        $model = app(ChangeRequestServiceInterface::class)->create(
            validTicketPayload() + ['images' => [realPdf('factura.pdf')]],
            AccessMode::Said,
        );

        expect($model->images[0])->toEndWith('.pdf');
        Storage::disk('s3')->assertExists($model->images);
    });

    it('rechaza un .docx en images.N', function () {
        postJson(route('change-requests.store'), validTicketPayload() + ['images' => [
            UploadedFile::fake()->image('captura.png'),
            UploadedFile::fake()->create('notas.docx', 10, DOCX_MIME),
        ]])
            ->assertStatus(422)->assertJsonValidationErrors('images.1')->assertJsonMissingValidationErrors('images.0');

        expect(ChangeRequest::query()->count())->toBe(0);
    });

    it('rechaza un PDF de más de 5 MB', function () {
        postJson(route('change-requests.store'), validTicketPayload() + ['images' => [UploadedFile::fake()->create('grande.pdf', 6144, 'application/pdf')]])
            ->assertStatus(422)->assertJsonValidationErrors('images.0');

        postJson(route('change-requests.store'), validTicketPayload() + ['images' => [UploadedFile::fake()->create('justo.pdf', 5120, 'application/pdf')]])
            ->assertCreated();
    });

    it('cuenta los PDF en el máximo de cinco', function () {
        $files = array_map(fn ($i) => UploadedFile::fake()->create("{$i}.pdf", 10, 'application/pdf'), range(1, 6));

        postJson(route('change-requests.store'), validTicketPayload() + ['images' => $files])
            ->assertStatus(422)->assertJsonValidationErrors('images');
    });

    it('prohíbe PDF si la app no configuró disco', function () {
        config(['change-requests.images.disk' => null]);

        postJson(route('change-requests.store'), validTicketPayload() + ['images' => [UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')]])
            ->assertStatus(422)->assertJsonValidationErrors('images');
    });
});

/**
 * Los errores del ejemplo del contrato (`marketaid/contrato-tickets-adjuntos-pdf.md`), con las
 * líneas de validación en español que tiene el host.
 */
describe('contrato tickets-adjuntos-pdf', function () {
    beforeEach(function () {
        app()->setLocale('es');
        Lang::addLines([
            'validation.mimes' => 'El campo :attribute debe ser un archivo de tipo: :values.',
            'validation.max.file' => 'El campo :attribute no debe ser mayor que :max kilobytes.',
        ], 'es');
    });

    it('un .docx da el 422 del ejemplo', function () {
        postJson(route('change-requests.store'), validTicketPayload() + ['images' => [UploadedFile::fake()->create('notas.docx', 10, DOCX_MIME)]])
            ->assertStatus(422)
            ->assertExactJson([
                'message' => 'El campo images.0 debe ser un archivo de tipo: jpg, jpeg, png, webp, pdf.',
                'errors' => [
                    'images.0' => ['El campo images.0 debe ser un archivo de tipo: jpg, jpeg, png, webp, pdf.'],
                ],
            ]);
    });

    it('un PDF de 6 MB da el 422 del ejemplo', function () {
        postJson(route('change-requests.store'), validTicketPayload() + ['images' => [UploadedFile::fake()->create('grande.pdf', 6144, 'application/pdf')]])
            ->assertStatus(422)
            ->assertExactJson([
                'message' => 'El campo images.0 no debe ser mayor que 5120 kilobytes.',
                'errors' => [
                    'images.0' => ['El campo images.0 no debe ser mayor que 5120 kilobytes.'],
                ],
            ]);
    });
});
