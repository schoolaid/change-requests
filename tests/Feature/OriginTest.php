<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Said\ChangeRequests\Contracts\ChangeRequestServiceInterface;
use Said\ChangeRequests\Enums\ChangeRequestOrigin;
use Said\ChangeRequests\Models\ChangeRequest;
use Said\ChangeRequests\Support\AccessMode;

use function Pest\Laravel\postJson;

beforeEach(function () {
    useChangeRequestsSqlite();
    useOrganization('org-1', 'Org uno');
    actingAsAdmin();
});

it('marca manual un ticket creado por la API', function () {
    postJson(route('change-requests.store'), validTicketPayload())->assertCreated()
        ->assertJsonPath('data.originType', 'manual')
        ->assertJsonPath('data.originId', null);
});

it('guarda el origen que fija el código', function () {
    app(ChangeRequestServiceInterface::class)->create(validTicketPayload() + [
        'originType' => ChangeRequestOrigin::Assistant,
        'originId' => 'conv-9',
    ]);

    $model = ChangeRequest::query()->first();

    expect($model->origin_type)->toBe(ChangeRequestOrigin::Assistant)
        ->and($model->origin_id)->toBe('conv-9');
});

it('ignora originType si llega por HTTP', function () {
    postJson(route('change-requests.store'), validTicketPayload() + ['originType' => 'feedback', 'originId' => 'x'])
        ->assertCreated()
        ->assertJsonPath('data.originType', 'manual')
        ->assertJsonPath('data.originId', null);
});

it('crea sin las columnas de origen', function () {
    $connection = config('change-requests.connection');

    Schema::connection($connection)->table('change_requests', function (Blueprint $table) {
        $table->dropIndex('change_requests_origin_index');
    });
    Schema::connection($connection)->table('change_requests', function (Blueprint $table) {
        $table->dropColumn(['origin_type', 'origin_id']);
    });

    postJson(route('change-requests.store'), validTicketPayload())->assertCreated()
        ->assertJsonPath('data.originType', null);
});

it('marks tickets created in SAID mode as said', function () {
    app(ChangeRequestServiceInterface::class)->create(validTicketPayload(), AccessMode::Said);

    expect(ChangeRequest::query()->first()->origin_type)->toBe(ChangeRequestOrigin::Said);
});

it('keeps manual in own mode', function () {
    app(ChangeRequestServiceInterface::class)->create(validTicketPayload(), AccessMode::Own);

    expect(ChangeRequest::query()->first()->origin_type)->toBe(ChangeRequestOrigin::Manual);
});

it('lets an explicit originType win in SAID mode', function () {
    app(ChangeRequestServiceInterface::class)->create(
        validTicketPayload() + ['originType' => ChangeRequestOrigin::Feedback],
        AccessMode::Said,
    );

    expect(ChangeRequest::query()->first()->origin_type)->toBe(ChangeRequestOrigin::Feedback);
});
