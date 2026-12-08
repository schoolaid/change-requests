<?php

use Said\ChangeRequests\DataTransferObjects\Message;
use Said\ChangeRequests\Enums\MessageRole;
use Said\ChangeRequests\Enums\MessageType;

it('serializa con keys camelCase y fecha Y-m-d H:i:s en la zona canónica', function () {
    $this->travelTo('2026-07-27 14:30:00 UTC');

    $message = Message::make(MessageRole::Admin, MessageType::Answer, "línea 1\nlínea 2", 'Edwin');

    expect($message->toArray())->toBe([
        'role' => 'admin',
        'type' => 'answer',
        'body' => "línea 1\nlínea 2",
        'authorName' => 'Edwin',
        'at' => '2026-07-27 08:30:00',
    ]);
});

it('fecha el mensaje en la zona configurada en change-requests.timezone', function () {
    config(['change-requests.timezone' => 'UTC']);
    $this->travelTo('2026-07-27 14:30:00 UTC');

    $message = Message::make(MessageRole::Admin, MessageType::Answer, 'x', 'Edwin');

    expect($message->at)->toBe('2026-07-27 14:30:00');
});

it('reconstruye desde un array del hilo', function () {
    $message = Message::fromArray([
        'role' => 'agent',
        'type' => 'result',
        'body' => 'listo',
        'authorName' => 'Orchestrator',
        'at' => '2026-07-19 08:00:00',
    ]);

    expect($message->role)->toBe(MessageRole::Agent)
        ->and($message->type)->toBe(MessageType::Result)
        ->and($message->at)->toBe('2026-07-19 08:00:00');
});

it('tolera entradas sin authorName ni at', function () {
    $message = Message::fromArray(['role' => 'admin', 'type' => 'answer', 'body' => 'x']);

    expect($message->authorName)->toBe('')
        ->and($message->at)->toBe('');
});

it('excluye status_change y result de los tipos elegibles al responder', function () {
    expect(MessageType::replyableValues())
        ->toBe(['request', 'question', 'answer', 'feedback']);
});

it('lleva los paths de los adjuntos y los serializa al final', function () {
    $this->travelTo('2026-12-08 16:12:00 UTC');

    $message = Message::make(MessageRole::Admin, MessageType::Answer, '', 'Ana', [
        'uploads/change-requests/a.pdf',
        'uploads/change-requests/b.png',
    ]);

    expect($message->toArray())->toBe([
        'role' => 'admin',
        'type' => 'answer',
        'body' => '',
        'authorName' => 'Ana',
        'at' => '2026-12-08 10:12:00',
        'attachments' => ['uploads/change-requests/a.pdf', 'uploads/change-requests/b.png'],
    ]);
});

it('no emite attachments si no hay adjuntos', function () {
    expect(Message::make(MessageRole::Admin, MessageType::Answer, 'x', 'Ana')->toArray())
        ->not->toHaveKey('attachments');
});

it('lee attachments del hilo y descarta lo que no es un path', function () {
    $message = Message::fromArray([
        'role' => 'admin',
        'type' => 'answer',
        'body' => 'x',
        'attachments' => ['uploads/change-requests/a.pdf', 3, null, '', 'uploads/change-requests/b.png'],
    ]);

    expect($message->attachments)->toBe(['uploads/change-requests/a.pdf', 'uploads/change-requests/b.png'])
        ->and(Message::fromArray($message->toArray())->attachments)->toBe($message->attachments);
});

it('un mensaje sin attachments (viejo o de la app-agente) se lee con la lista vacía', function (mixed $attachments) {
    $data = ['role' => 'agent', 'type' => 'answer', 'body' => 'x', 'authorName' => 'A', 'at' => '2026-12-08 10:00:00'];

    if ($attachments !== 'ausente') {
        $data['attachments'] = $attachments;
    }

    $message = Message::fromArray($data);

    expect($message->attachments)->toBe([])
        ->and($message->toArray())->toBe(['role' => 'agent', 'type' => 'answer', 'body' => 'x', 'authorName' => 'A', 'at' => '2026-12-08 10:00:00']);
})->with(['ausente' => 'ausente', 'nulo' => null, 'vacío' => [[]], 'no lista' => 'texto']);
