<?php

use Said\ChangeRequests\Contracts\ChangeRequestServiceInterface;
use Said\ChangeRequests\Contracts\OrganizationDirectoryInterface;
use Said\ChangeRequests\DataTransferObjects\Organization;
use Said\ChangeRequests\Exceptions\MissingOrganizationException;
use Said\ChangeRequests\Exceptions\UnknownOrganizationException;
use Said\ChangeRequests\Models\ChangeRequest;
use Said\ChangeRequests\Support\AccessMode;
use Said\ChangeRequests\Tests\Concerns\EnablesSaidRoutes;

use function Pest\Laravel\postJson;

uses(EnablesSaidRoutes::class);

beforeEach(function () {
    useChangeRequestsSqlite();
    actingAsAdmin();
    useOrganization(null);

    app()->instance(OrganizationDirectoryInterface::class, new class implements OrganizationDirectoryInterface {
        public function search(?string $term = null, int $limit = 200): array
        {
            return [new Organization('42', 'Colegio 42')];
        }

        public function find(string $id): ?Organization
        {
            return $id === '42' ? new Organization('42', 'Colegio 42') : null;
        }
    });
});

function createSaidTicket(mixed $organizationId): ChangeRequest
{
    return app(ChangeRequestServiceInterface::class)->create(
        array_merge(validTicketPayload(), ['organizationId' => $organizationId]),
        AccessMode::Said,
    );
}

it('un id entero que existe crea el ticket con esa organización', function () {
    $ticket = createSaidTicket(42);

    expect($ticket->school_id)->toBe('42')->and($ticket->school_name)->toBe('Colegio 42');
});

it('un id desconocido lanza UnknownOrganizationException y no deja fila', function (mixed $id) {
    expect(fn () => createSaidTicket($id))->toThrow(UnknownOrganizationException::class);
    expect(ChangeRequest::query()->count())->toBe(0);
})->with(['string' => 'nope', 'int' => 99]);

it('un tipo inválido lanza y no deja fila', function (mixed $id) {
    expect(fn () => createSaidTicket($id))->toThrow(UnknownOrganizationException::class);
    expect(ChangeRequest::query()->count())->toBe(0);
})->with(['array' => [['42']], 'bool' => true, 'float' => 4.2]);

it('null y cadena vacía crean un ticket global', function (mixed $id) {
    $ticket = createSaidTicket($id);

    expect($ticket->school_id)->toBeNull()->and($ticket->school_name)->toBeNull();
})->with(['null' => null, 'empty' => '']);

it('la organización desconocida responde 422 con su mensaje en message y en errors', function () {
    postJson(route('change-requests.said.store'), validTicketPayload() + ['organizationId' => 'nope'])
        ->assertStatus(422)
        ->assertJsonPath('message', __('change-requests::messages.organizationUnknown'))
        ->assertJsonPath('errors.organizationId.0', __('change-requests::messages.organizationUnknown'));
});

it('la excepción desconocida desde código también renderiza 422 y no se reporta', function () {
    $exception = new UnknownOrganizationException();

    expect($exception->report())->toBeFalse()
        ->and($exception->render(request())->getStatusCode())->toBe(422)
        ->and((new MissingOrganizationException())->report())->toBeFalse();
});
