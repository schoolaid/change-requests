<?php

namespace Said\ChangeRequests\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Said\ChangeRequests\Contracts\AuthorizerInterface;
use Said\ChangeRequests\Contracts\ModuleCatalogInterface;
use Said\ChangeRequests\Contracts\OrganizationDirectoryInterface;
use Said\ChangeRequests\DataTransferObjects\Organization;
use Said\ChangeRequests\Enums\ChangeRequestCategory;
use Said\ChangeRequests\Enums\ChangeRequestPriority;
use Said\ChangeRequests\Enums\ChangeRequestStatus;
use Said\ChangeRequests\Enums\MessageType;
use Said\ChangeRequests\Support\AccessMode;

class ChangeRequestCatalogController extends Controller
{
    public function __construct(
        private readonly ModuleCatalogInterface $modules,
        private readonly AuthorizerInterface $authorizer,
        private readonly OrganizationDirectoryInterface $organizations,
    ) {
    }

    /**
     * Existe para que el cliente no duplique la máquina de estados: cada estado
     * viaja con sus transiciones permitidas. En modo SAID suma `organizations`, las que se
     * pueden elegir al crear y filtrar.
     */
    public function index(Request $request): JsonResponse
    {
        abort_unless($this->authorizer->canViewAny($request->user()), 403);

        $catalogs = [
            'statuses' => array_map(fn (ChangeRequestStatus $status) => [
                'value' => $status->value,
                'label' => $status->label(),
                'isTerminal' => $status->isTerminal(),
                'allowedTransitions' => array_map(
                    fn (ChangeRequestStatus $target) => $target->value,
                    $status->allowedTransitions(),
                ),
            ], ChangeRequestStatus::cases()),

            'priorities' => array_map(fn (ChangeRequestPriority $priority) => [
                'value' => $priority->value,
                'label' => $priority->label(),
            ], ChangeRequestPriority::cases()),

            'categories' => array_map(fn (ChangeRequestCategory $category) => [
                'value' => $category->value,
                'label' => $category->label(),
            ], ChangeRequestCategory::cases()),

            'messageTypes' => array_map(fn (string $type) => [
                'value' => $type,
                'label' => MessageType::from($type)->label(),
            ], MessageType::replyableValues()),

            'modules' => $this->modules->modules(),
        ];

        if (AccessMode::fromRequest($request) === AccessMode::Said) {
            $catalogs['organizations'] = array_map(fn (Organization $organization) => [
                'value' => $organization->id,
                'label' => $organization->name,
            ], $this->organizations->search(null, 200));
        }

        return response()->json($catalogs);
    }
}
