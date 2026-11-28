<?php

use Illuminate\Auth\GenericUser;
use Said\ChangeRequests\Contracts\ContextResolverInterface;
use Said\ChangeRequests\DataTransferObjects\ChangeRequestContext;
use Said\ChangeRequests\Models\ChangeRequest;

/**
 * Autentica al admin de prueba en el guard por defecto.
 */
function actingAsAdmin(): GenericUser
{
    $user = new GenericUser(['id' => 7, 'name' => 'Edwin', 'email' => 'edwin@example.com']);

    test()->actingAs($user);

    return $user;
}

/**
 * Bindea un contexto de MarketAid con la organización dada (o sin organización con `null`).
 */
function useOrganization(?string $id, ?string $name = null): void
{
    app()->instance(ContextResolverInterface::class, new class ($id, $name) implements ContextResolverInterface {
        public function __construct(
            private readonly ?string $id,
            private readonly ?string $name,
        ) {
        }

        public function resolve(): ChangeRequestContext
        {
            return new ChangeRequestContext('marketaid', '7', 'Edwin', 'edwin@example.com', $this->id, $this->name);
        }
    });
}

/**
 * @param array<string, mixed> $overrides
 */
function seedTicket(array $overrides = []): ChangeRequest
{
    return ChangeRequest::query()->create([
        'title' => 'Ticket sembrado',
        'description' => 'Descripción sembrada',
        'source_app' => 'marketaid',
        'school_id' => 'org-1',
        'school_name' => 'Org uno',
        'status' => 'open',
        'last_actor' => 'admin',
        'messages' => [],
        'created_by_id' => '7',
        'created_by_name' => 'Edwin',
        'created_by_email' => 'edwin@example.com',
        ...$overrides,
    ]);
}

/**
 * @return array<string, string>
 */
function validTicketPayload(): array
{
    return [
        'title' => 'El reporte de ventas no carga',
        'description' => 'Al abrir el reporte la pantalla queda en blanco.',
        'acceptanceCriteria' => 'El reporte carga en menos de 5 segundos.',
        'priority' => 'high',
        'category' => 'bug',
    ];
}
