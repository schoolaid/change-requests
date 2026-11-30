<?php

use Said\ChangeRequests\Contracts\AuthorizerInterface;
use Said\ChangeRequests\Support\AllowAuthenticatedAuthorizer;
use Said\ChangeRequests\Tests\Concerns\EnablesSaidRoutes;

use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

uses(EnablesSaidRoutes::class);

beforeEach(function () {
    useChangeRequestsSqlite();
    actingAsAdmin();
    // El contexto trae org-1: el modo SAID no debe usarla ni para filtrar ni para crear.
    useOrganization('org-1', 'Org uno');
});

it('lista los tickets de todas las organizaciones de su app', function () {
    seedTicket();
    seedTicket(['school_id' => 'org-2', 'school_name' => 'Org dos']);
    seedTicket(['source_app' => 'schoolaid']);

    getJson(route('change-requests.said.index'))->assertOk()->assertJsonCount(2, 'data');
});

it('filtra por organización', function () {
    seedTicket();
    seedTicket(['school_id' => 'org-2', 'school_name' => 'Org dos']);

    getJson(route('change-requests.said.index', ['organizationId' => 'org-2']))
        ->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.organizationId', 'org-2')
        ->assertJsonPath('data.0.organizationName', 'Org dos');
});

it('crea con la organización que elige quien crea', function () {
    postJson(route('change-requests.said.store'), validTicketPayload() + ['organizationId' => 'org-2'])
        ->assertCreated()
        ->assertJsonPath('data.organizationId', 'org-2')
        ->assertJsonPath('data.organizationName', 'Org dos');
});

it('crea un ticket global sin organización', function () {
    postJson(route('change-requests.said.store'), validTicketPayload())
        ->assertCreated()
        ->assertJsonPath('data.organizationId', null)
        ->assertJsonPath('data.organizationName', null);
});

it('rechaza una organización que el directorio no conoce', function () {
    postJson(route('change-requests.said.store'), validTicketPayload() + ['organizationId' => 'nope'])
        ->assertStatus(422)->assertJsonValidationErrors('organizationId');
});

it('responde y cambia el estado de un ticket de cualquier organización', function () {
    $ticket = seedTicket(['school_id' => 'org-2', 'school_name' => 'Org dos']);

    // messages.store responde 200 como la ruta propia (el modelo no es nuevo).
    postJson(route('change-requests.said.messages.store', ['uuid' => $ticket->uuid]), ['body' => 'Lo revisamos'])
        ->assertOk()
        ->assertJsonPath('data.messages.0.body', 'Lo revisamos');

    patchJson(route('change-requests.said.status.update', ['uuid' => $ticket->uuid]), ['status' => 'in_progress'])
        ->assertOk()
        ->assertJsonPath('data.status', 'in_progress');
});

it('no ve tickets de otra app ni por uuid', function () {
    $other = seedTicket(['source_app' => 'schoolaid']);

    getJson(route('change-requests.said.show', ['uuid' => $other->uuid]))->assertNotFound();
    postJson(route('change-requests.said.messages.store', ['uuid' => $other->uuid]), ['body' => 'x'])
        ->assertNotFound();
    patchJson(route('change-requests.said.status.update', ['uuid' => $other->uuid]), ['status' => 'in_progress'])
        ->assertNotFound();
});

it('el catálogo suma las organizaciones', function () {
    getJson(route('change-requests.said.catalogs'))->assertOk()
        ->assertJsonPath('organizations.1', ['value' => 'org-2', 'label' => 'Org dos']);
    getJson(route('change-requests.catalogs'))->assertOk()->assertJsonMissingPath('organizations');
});

it('niega el modo SAID a quien no gestiona todas las organizaciones', function () {
    app()->instance(AuthorizerInterface::class, new AllowAuthenticatedAuthorizer());

    getJson(route('change-requests.said.index'))->assertForbidden();
});

it('la ruta propia sigue en modo propio con las rutas SAID encendidas', function () {
    seedTicket();
    seedTicket(['school_id' => 'org-2', 'school_name' => 'Org dos']);

    getJson(route('change-requests.index'))->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.organizationId', 'org-1');
});

it('filters by originType and updatedSince', function () {
    $recent = seedTicket(['origin_type' => 'said', 'title' => 'said reciente']);
    seedTicket(['origin_type' => 'manual', 'title' => 'manual reciente']);
    $old = seedTicket(['origin_type' => 'said', 'title' => 'said viejo']);
    $old->timestamps = false;
    $old->forceFill(['updated_at' => '2026-01-01 08:00:00'])->save();

    getJson(route('change-requests.said.index', ['originType' => 'said', 'updatedSince' => '2026-06-01 00:00:00']))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.uuid', $recent->uuid);
});

it('rejects an unknown originType with 422', function () {
    getJson(route('change-requests.said.index', ['originType' => 'nope']))
        ->assertStatus(422)->assertJsonValidationErrors('originType');
});
