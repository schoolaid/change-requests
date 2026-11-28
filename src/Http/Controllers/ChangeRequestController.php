<?php

namespace Said\ChangeRequests\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Routing\Controller;
use Said\ChangeRequests\Contracts\AuthorizerInterface;
use Said\ChangeRequests\Contracts\ChangeRequestServiceInterface;
use Said\ChangeRequests\Http\Controllers\Concerns\FindsChangeRequestByUuid;
use Said\ChangeRequests\Http\Requests\IndexChangeRequestRequest;
use Said\ChangeRequests\Http\Requests\StoreChangeRequestRequest;
use Said\ChangeRequests\Http\Requests\UpdateChangeRequestRequest;
use Said\ChangeRequests\Http\Resources\ChangeRequestListResource;
use Said\ChangeRequests\Http\Resources\ChangeRequestResource;
use Said\ChangeRequests\Repositories\ChangeRequestRepositoryInterface;
use Said\ChangeRequests\Support\AccessMode;

class ChangeRequestController extends Controller
{
    use FindsChangeRequestByUuid;

    public function __construct(
        private readonly ChangeRequestRepositoryInterface $repository,
        private readonly ChangeRequestServiceInterface $service,
        private readonly AuthorizerInterface $authorizer,
    ) {
    }

    public function index(IndexChangeRequestRequest $request): AnonymousResourceCollection
    {
        abort_unless($this->authorizer->canViewAny($request->user()), 403);

        return ChangeRequestListResource::collection(
            $this->repository->paginate($request->filters(), $request->perPage(), AccessMode::fromRequest($request)),
        );
    }

    public function store(StoreChangeRequestRequest $request): JsonResponse
    {
        abort_unless($this->authorizer->canCreate($request->user()), 403);

        $model = $this->service->create($request->validated(), AccessMode::fromRequest($request));

        return (new ChangeRequestResource($model))->response()->setStatusCode(201);
    }

    public function show(Request $request, string $uuid): ChangeRequestResource
    {
        $model = $this->findChangeRequestOrFail($uuid, AccessMode::fromRequest($request));

        abort_unless($this->authorizer->canView($request->user(), $model), 403);

        return new ChangeRequestResource($model);
    }

    /**
     * Solo existe en el modo SAID: el cliente no reclasifica sus propios tickets.
     */
    public function update(UpdateChangeRequestRequest $request, string $uuid): ChangeRequestResource
    {
        $mode = AccessMode::fromRequest($request);
        $model = $this->findChangeRequestOrFail($uuid, $mode);

        abort_unless($this->authorizer->canUpdate($request->user(), $model), 403);

        return new ChangeRequestResource(
            $this->service->updateClassification($uuid, $request->category(), $request->priority(), $mode),
        );
    }
}
