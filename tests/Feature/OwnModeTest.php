<?php

use Illuminate\Support\Facades\Route;
use Said\ChangeRequests\Models\ChangeRequest;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

beforeEach(function () {
    useChangeRequestsSqlite();
});

it('el modo propio no crea sin organización', function () {
    actingAsAdmin();
    useOrganization(null);

    postJson(route('change-requests.store'), validTicketPayload())->assertStatus(422)
        ->assertJsonPath('message', __('change-requests::messages.organizationRequired'));
    expect(ChangeRequest::query()->count())->toBe(0);
});

it('el modo propio no expone las rutas SAID cuando están apagadas', function () {
    expect(Route::has('change-requests.said.index'))->toBeFalse();
});

it('el modo propio crea con la organización del contexto', function () {
    actingAsAdmin();
    useOrganization('org-1', 'Org uno');

    postJson(route('change-requests.store'), validTicketPayload())->assertCreated()
        ->assertJsonPath('data.organizationId', 'org-1')
        ->assertJsonPath('data.organizationName', 'Org uno');
});

it('el modo propio prohíbe elegir la organización', function () {
    actingAsAdmin();
    useOrganization('org-1', 'Org uno');

    postJson(route('change-requests.store'), validTicketPayload() + ['organizationId' => 'org-2'])
        ->assertStatus(422)->assertJsonValidationErrors('organizationId');
    expect(ChangeRequest::query()->count())->toBe(0);
});

it('el modo propio solo lista su organización e ignora el filtro organizationId', function () {
    actingAsAdmin();
    useOrganization('org-1', 'Org uno');
    seedTicket();
    seedTicket(['school_id' => 'org-2', 'school_name' => 'Org dos']);

    getJson(route('change-requests.index', ['organizationId' => 'org-2']))->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.organizationId', 'org-1');
});

it('el modo propio sin organización no lista nada', function () {
    actingAsAdmin();
    useOrganization(null);
    seedTicket();

    getJson(route('change-requests.index'))->assertOk()->assertJsonCount(0, 'data');
});
