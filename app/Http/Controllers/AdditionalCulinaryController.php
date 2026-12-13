<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\AdditionalCulinary\SaveAdditionalCulinaryRequest;
use App\Http\Requests\AdditionalCulinary\UpdateAdditionalCulinaryRequest;
use App\Http\Resources\AdditionalCulinaryResource;
use App\Models\AdditionalCulinary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

final class AdditionalCulinaryController extends Controller
{
    private const string IMAGE_DIRECTORY = 'additionalculinaries';

    /**
     * Display a listing of the resource.
     */
    public function index(): JsonResponse
    {
        $additonalCulinary = AdditionalCulinary::all();

        return $this->successResponse(
            data: AdditionalCulinaryResource::collection($additonalCulinary),
        );
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(SaveAdditionalCulinaryRequest $request): JsonResponse
    {
        $additionalCulinary = new AdditionalCulinary;
        $this->saveWithPublicImage(
            $additionalCulinary,
            $request->additionalCulinaryAttributes(),
            $request->validated('image'),
            self::IMAGE_DIRECTORY,
        );

        return $this->successResponse(
            data: new AdditionalCulinaryResource($additionalCulinary),
            message : 'Kuliner khas berhasil dibuat',
            status: Response::HTTP_CREATED,
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(AdditionalCulinary $additionalCulinary): JsonResponse
    {
        return $this->successResponse(
            data: new AdditionalCulinaryResource($additionalCulinary),
        );
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateAdditionalCulinaryRequest $request, AdditionalCulinary $additionalCulinary): JsonResponse
    {
        $attributes = $request->additionalCulinaryAttributes();
        $image = $request->validated('image');

        if ($image instanceof UploadedFile) {
            $previousImage = $this->saveWithPublicImage($additionalCulinary, $attributes, $image, self::IMAGE_DIRECTORY);
            $this->deletePublicFile($previousImage, self::IMAGE_DIRECTORY);
        } else {
            $additionalCulinary->update($attributes);
        }

        return $this->successResponse(
            data: new AdditionalCulinaryResource($additionalCulinary->refresh()),
            message : 'Kuliner khas berhasil diperbarui',
            status: Response::HTTP_OK,
        );
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(AdditionalCulinary $additionalCulinary): JsonResponse
    {
        $this->deleteWithPublicImage($additionalCulinary, self::IMAGE_DIRECTORY);

        return $this->successResponse(
            message : 'Kuliner khas berhasil dihapus',
        );
    }
}
