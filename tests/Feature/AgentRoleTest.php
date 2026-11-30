<?php

use Said\ChangeRequests\Contracts\ChangeRequestServiceInterface;
use Said\ChangeRequests\Enums\ChangeRequestStatus;
use Said\ChangeRequests\Enums\MessageRole;
use Said\ChangeRequests\Enums\MessageType;
use Said\ChangeRequests\Support\AccessMode;

beforeEach(function () {
    useChangeRequestsSqlite();
    useOrganization('org-1', 'Org uno');
});

it('replies as agent when asked', function () {
    $ticket = seedTicket();

    $result = app(ChangeRequestServiceInterface::class)
        ->withRole(MessageRole::Agent)
        ->reply($ticket->uuid, 'hola', MessageType::Answer, AccessMode::Said);

    $message = collect($result->fresh()->messages)->last();

    expect($message['role'])->toBe('agent')
        ->and($message['authorName'])->toBe('Edwin')
        ->and($result->fresh()->last_actor)->toBe(MessageRole::Agent);
});

it('records the actor role on a status change', function () {
    $service = app(ChangeRequestServiceInterface::class);

    $asAgent = seedTicket();
    $service->withRole(MessageRole::Agent)->changeStatus($asAgent->uuid, ChangeRequestStatus::InProgress, AccessMode::Said);
    $message = collect($asAgent->fresh()->messages)->last();

    expect($message['type'])->toBe('status_change')
        ->and($message['role'])->toBe('agent')
        ->and($asAgent->fresh()->last_actor)->toBe(MessageRole::Agent);

    $asAdmin = seedTicket();
    $service->changeStatus($asAdmin->uuid, ChangeRequestStatus::InProgress, AccessMode::Said);

    expect(collect($asAdmin->fresh()->messages)->last()['role'])->toBe('admin');
});

it('keeps the original service as admin', function () {
    $ticket = seedTicket();
    $service = app(ChangeRequestServiceInterface::class);

    $service->withRole(MessageRole::Agent);
    $service->reply($ticket->uuid, 'hola', MessageType::Answer, AccessMode::Said);

    expect(collect($ticket->fresh()->messages)->last()['role'])->toBe('admin');
});
