<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Transportation\ListTransportationRequest;
use App\Http\Requests\Transportation\SaveTransportationRequest;
use App\Http\Requests\Transportation\UpdateTransportationRequest;
use App\Http\Resources\TransportationResource;
use App\Models\Transportation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Symfony\Component\HttpFoundation\Response;

final class TransportationController extends Controller
{
    private const string IMAGE_DIRECTORY = 'transportations';

    /**
     * Display a listing of the resource.
     */
    public function index(ListTransportationRequest $request): JsonResponse
    {
        $transportations = $this->paginatedTransportation($request, searchDescription: true);

        return $this->successResponse(
            data: TransportationResource::collection($transportations->getCollection()),
            meta: $this->indexMeta($transportations),
        );
    }

    /**
     * Show the form for creating a new resource.
     */
    public function store(SaveTransportationRequest $request): JsonResponse
    {
        $transportation = new Transportation;
        $this->saveWithPublicImage(
            $transportation,
            $request->transportationAttributes(),
            $request->validated('image'),
            self::IMAGE_DIRECTORY,
        );

        return $this->successResponse(
            data: new TransportationResource($transportation),
            message: 'Transportasi berhasil dibuat',
            status: Response::HTTP_CREATED
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(Transportation $transportation): JsonResponse
    {
        return $this->successResponse(
            data: new TransportationResource($transportation)
        );
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateTransportationRequest $request, Transportation $transportation): JsonResponse
    {
        $attributes = $request->transportationAttributes();
        $image = $request->validated('image');

        if ($image instanceof UploadedFile) {
            $previousImage = $this->saveWithPublicImage($transportation, $attributes, $image, self::IMAGE_DIRECTORY);
            $this->deletePublicFile($previousImage, self::IMAGE_DIRECTORY);
        } else {
            $transportation->update($attributes);
        }

        return $this->successResponse(
            data: new TransportationResource($transportation->refresh()),
            message: 'Transportasi berhasil diperbarui'
        );
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Transportation $transportation): JsonResponse
    {
        $this->deleteWithPublicImage($transportation, self::IMAGE_DIRECTORY);

        return $this->successResponse(
            message: 'Transportasi berhasil dihapus!'
        );
    }

    private function paginatedTransportation(ListTransportationRequest $request, bool $searchDescription): LengthAwarePaginator
    {
        $query = Transportation::query();
        $search = $request->search();
        $difficulty = $request->difficulty();

        if ($search !== null) {
            $query->where(function (Builder $query) use ($search, $searchDescription): void {
                $query->where('title', 'like', $this->likeContainsPattern($search));

                if ($searchDescription) {
                    $query->orWhere('description', 'like', $this->likeContainsPattern($search));
                }
            });
        }

        if ($difficulty !== null) {
            $query->where('difficulty', $difficulty);
        }

        return $query
            ->orderBy('id', 'desc')
            ->with('steps:id,description,cost,duration,vehicle,order,transportation_id', 'tips:id,tip,order,transportation_id')
            ->paginate($request->perPage())
            ->withQueryString();
    }

    private function indexMeta(LengthAwarePaginator $transportation): array
    {
        return [
            'pagination' => [
                'current_page' => $transportation->currentPage(),
                'per_page' => $transportation->perPage(),
                'last_page' => $transportation->lastPage(),
                'total' => $transportation->total(),
                'from' => $transportation->firstItem(),
                'to' => $transportation->lastItem(),
            ],
            'filters' => [
                'difficulties' => Transportation::query()
                    ->select('difficulty')
                    ->distinct()
                    ->orderBy('difficulty')
                    ->pluck('difficulty')
                    ->values()
                    ->all(),
            ],
        ];
    }
}
