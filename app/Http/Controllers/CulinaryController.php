<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Culinary\ListCulinaryRequest;
use App\Http\Requests\Culinary\SaveCulinaryRequest;
use App\Http\Requests\Culinary\UpdateCulinaryRequest;
use App\Http\Resources\CulinaryResource;
use App\Models\Culinary;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class CulinaryController extends Controller
{
    private const string IMAGE_DIRECTORY = 'culinaries';

    /**
     * Display a listing of the resource.
     */
    public function index(ListCulinaryRequest $request): JsonResponse
    {
        $culinaries = $this->paginatedCulinaries($request, searchDescription: true);

        return $this->successResponse(
            data: CulinaryResource::collection($culinaries->getCollection()),
            meta: $this->indexMeta($culinaries),
        );
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(SaveCulinaryRequest $request): JsonResponse
    {
        $attributes = $request->culinaryAttributes();
        $attributes['slug'] = Str::slug($attributes['title']);

        $culinary = new Culinary;
        $this->saveWithPublicImage($culinary, $attributes, $request->validated('image'), self::IMAGE_DIRECTORY);

        return $this->successResponse(
            data: new CulinaryResource($culinary),
            message: 'Kuliner berhasil dibuat.',
            status: Response::HTTP_CREATED,
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(Culinary $culinary): JsonResponse
    {
        return $this->successResponse(
            data: new CulinaryResource($culinary),
        );
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateCulinaryRequest $request, Culinary $culinary): JsonResponse
    {
        $attributes = $request->culinaryAttributes();
        $attributes['slug'] = Str::slug($attributes['title']);
        $image = $request->validated('image');

        if ($image instanceof UploadedFile) {
            $previousImage = $this->saveWithPublicImage($culinary, $attributes, $image, self::IMAGE_DIRECTORY);
            $this->deletePublicFile($previousImage, self::IMAGE_DIRECTORY);
        } else {
            $culinary->update($attributes);
        }

        return $this->successResponse(
            data: new CulinaryResource($culinary->refresh()),
            message: 'Kuliner berhasil diperbarui.',
        );
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Culinary $culinary): JsonResponse
    {
        $this->deleteWithPublicImage($culinary, self::IMAGE_DIRECTORY);

        return $this->successResponse(
            message: 'Kuliner berhasil dihapus.',
        );
    }

    private function paginatedCulinaries(ListCulinaryRequest $request, bool $searchDescription): LengthAwarePaginator
    {
        $query = Culinary::query();
        $search = $request->search();
        $category = $request->category();

        if ($search !== null) {
            $query->where(function (Builder $query) use ($search, $searchDescription): void {
                $query->where('title', 'like', $this->likeContainsPattern($search));

                if ($searchDescription) {
                    $query->orWhere('description', 'like', $this->likeContainsPattern($search));
                }
            });
        }

        if ($category !== null) {
            $query->where('category', $category);
        }

        return $query
            ->orderBy('id', 'desc')
            ->with('specialties:id,menu,culinary_id', 'culinaryGalleries:id,image,culinary_id')
            ->paginate($request->perPage())
            ->withQueryString();
    }

    private function indexMeta(LengthAwarePaginator $culinary): array
    {
        return [
            'pagination' => [
                'current_page' => $culinary->currentPage(),
                'per_page' => $culinary->perPage(),
                'last_page' => $culinary->lastPage(),
                'total' => $culinary->total(),
                'from' => $culinary->firstItem(),
                'to' => $culinary->lastItem(),
            ],
            'filters' => [
                'categories' => Culinary::query()
                    ->select('category')
                    ->distinct()
                    ->orderBy('category')
                    ->pluck('category')
                    ->values()
                    ->all(),
            ],
        ];
    }
}
