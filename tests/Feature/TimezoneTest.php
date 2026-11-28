<?php

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Said\ChangeRequests\Models\ChangeRequest;

use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

beforeEach(function () {
    $this->previousAppTimezone = config('app.timezone');
    $this->previousPhpTimezone = date_default_timezone_get();

    config(['app.timezone' => 'UTC']);
    date_default_timezone_set('UTC');
    Carbon::setTestNow('2026-11-27 16:00:00 UTC');

    useChangeRequestsSqlite();
});

afterEach(function () {
    Carbon::setTestNow();
    config(['app.timezone' => $this->previousAppTimezone]);
    date_default_timezone_set($this->previousPhpTimezone);
});

function rawTicket(): object
{
    return DB::connection(config('change-requests.connection'))->table('change_requests')->first();
}

it('escribe created_at y updated_at en la zona canónica', function () {
    actingAsAdmin();
    useOrganization('org-1', 'Org uno');

    postJson(route('change-requests.store'), validTicketPayload())->assertCreated();

    $raw = rawTicket();
    expect($raw->created_at)->toBe('2026-11-27 10:00:00')
        ->and($raw->updated_at)->toBe('2026-11-27 10:00:00');
});

it('escribe updated_at y el mensaje del cambio de estado en la zona canónica', function () {
    actingAsAdmin();
    useOrganization('org-1', 'Org uno');
    $ticket = seedTicket();

    patchJson(route('change-requests.status.update', ['uuid' => $ticket->uuid]), ['status' => 'in_progress'])
        ->assertOk();

    $raw = rawTicket();
    expect($raw->updated_at)->toBe('2026-11-27 10:00:00')
        ->and(json_decode($raw->messages, true)[0]['at'])->toBe('2026-11-27 10:00:00');
});

it('escribe closed_at en la zona canónica', function () {
    actingAsAdmin();
    useOrganization('org-1', 'Org uno');
    $ticket = seedTicket(['status' => 'testing']);

    patchJson(route('change-requests.status.update', ['uuid' => $ticket->uuid]), ['status' => 'done'])
        ->assertOk()
        ->assertJsonPath('data.closedAt', '2026-11-27T16:00:00.000000Z');

    expect(rawTicket()->closed_at)->toBe('2026-11-27 10:00:00');
});

it('lee los timestamps en la zona canónica', function () {
    actingAsAdmin();
    useOrganization('org-1', 'Org uno');
    $ticket = seedTicket();
    DB::connection(config('change-requests.connection'))->table('change_requests')->update([
        'created_at' => '2026-11-27 10:00:00',
        'updated_at' => '2026-11-27 10:30:00',
        'closed_at' => '2026-11-27 11:00:00',
    ]);

    getJson(route('change-requests.show', ['uuid' => $ticket->uuid]))->assertOk()
        ->assertJsonPath('data.createdAt', '2026-11-27T16:00:00.000000Z')
        ->assertJsonPath('data.updatedAt', '2026-11-27T16:30:00.000000Z')
        ->assertJsonPath('data.closedAt', '2026-11-27T17:00:00.000000Z');
});

it('un Carbon con zona se guarda como el mismo instante, no se reinterpreta', function () {
    $ticket = seedTicket();

    $ticket->closed_at = Carbon::parse('2026-11-27 18:00:00', 'UTC');
    $ticket->save();

    expect(rawTicket()->closed_at)->toBe('2026-11-27 12:00:00')
        ->and($ticket->fresh()->closed_at->toISOString())->toBe('2026-11-27T18:00:00.000000Z');
});

it('con la app ya en la zona canónica escribe y lee igual', function () {
    config(['app.timezone' => 'America/Guatemala']);
    date_default_timezone_set('America/Guatemala');
    actingAsAdmin();
    useOrganization('org-1', 'Org uno');

    postJson(route('change-requests.store'), validTicketPayload())->assertCreated()
        ->assertJsonPath('data.createdAt', '2026-11-27T16:00:00.000000Z');
    $uuid = ChangeRequest::query()->value('uuid');
    patchJson(route('change-requests.status.update', ['uuid' => $uuid]), ['status' => 'in_progress'])->assertOk();

    $raw = rawTicket();
    expect($raw->created_at)->toBe('2026-11-27 10:00:00')
        ->and(json_decode($raw->messages, true)[0]['at'])->toBe('2026-11-27 10:00:00')
        ->and(ChangeRequest::query()->first()->created_at->toISOString())->toBe('2026-11-27T16:00:00.000000Z');
});
