<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Said\ChangeRequests\Contracts\ChangeRequestServiceInterface;
use Said\ChangeRequests\Models\ChangeRequest;
use Said\ChangeRequests\Repositories\ChangeRequestRepositoryInterface;
use Said\ChangeRequests\Support\AccessMode;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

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

it('rechaza un archivo que no es imagen o pesa más de 5 MB', function () {
    postJson(route('change-requests.store'), validTicketPayload() + ['images' => [UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')]])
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
