<?php

use Illuminate\Support\Facades\Route;
use Said\ChangeRequests\Contracts\AuthorizerInterface;
use Said\ChangeRequests\Support\AllowAuthenticatedAuthorizer;
use Said\ChangeRequests\Tests\Concerns\EnablesSaidRoutes;

use function Pest\Laravel\patchJson;

uses(EnablesSaidRoutes::class);

beforeEach(function () {
    useChangeRequestsSqlite();
    actingAsAdmin();
    useOrganization('org-1', 'Org uno');
});

function seedConversation(array $overrides = []): Said\ChangeRequests\Models\ChangeRequest
{
    return seedTicket($overrides + [
        'status' => 'in_progress',
        'last_actor' => 'agent',
        'category' => 'bug',
        'priority' => 'low',
        'messages' => [[
            'role' => 'agent', 'type' => 'message', 'body' => 'Hola',
            'author' => 'Bot', 'createdAt' => '2026-11-27T10:00:00+00:00',
        ]],
    ]);
}

it('cambia categoría y prioridad sin tocar el hilo, el estado ni el turno', function () {
    $ticket = seedConversation();

    patchJson(route('change-requests.said.update', ['uuid' => $ticket->uuid]), ['category' => 'feature', 'priority' => 'urgent'])
        ->assertOk()
        ->assertJsonPath('data.category', 'feature')
        ->assertJsonPath('data.priority', 'urgent');

    $fresh = $ticket->fresh();
    expect($fresh->status->value)->toBe('in_progress')
        ->and($fresh->last_actor->value)->toBe('agent')
        ->and($fresh->messages)->toHaveCount(1);
});

it('acepta solo uno de los dos', function () {
    $ticket = seedConversation();

    patchJson(route('change-requests.said.update', ['uuid' => $ticket->uuid]), ['priority' => 'high'])
        ->assertOk()
        ->assertJsonPath('data.priority', 'high')
        ->assertJsonPath('data.category', 'bug');

    expect($ticket->fresh()->category)->toBe('bug');
});

it('exige al menos uno', function () {
    $ticket = seedConversation();

    patchJson(route('change-requests.said.update', ['uuid' => $ticket->uuid]), [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['category', 'priority']);
});

it('rechaza valores fuera del enum', function () {
    $ticket = seedConversation();

    patchJson(route('change-requests.said.update', ['uuid' => $ticket->uuid]), ['priority' => 'altísima'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('priority');

    expect($ticket->fresh()->priority->value)->toBe('low');
});

it('no existe en el modo propio', function () {
    expect(Route::has('change-requests.update'))->toBeFalse();
});

it('niega a quien no puede actualizar', function () {
    app()->instance(AuthorizerInterface::class, new class extends AllowAuthenticatedAuthorizer {
        public function canManageAllOrganizations(mixed $user): bool
        {
            return true;
        }

        public function canUpdate(mixed $user, Said\ChangeRequests\Models\ChangeRequest $model): bool
        {
            return false;
        }
    });
    $ticket = seedConversation();

    patchJson(route('change-requests.said.update', ['uuid' => $ticket->uuid]), ['priority' => 'urgent'])
        ->assertForbidden();

    expect($ticket->fresh()->priority->value)->toBe('low');
});
