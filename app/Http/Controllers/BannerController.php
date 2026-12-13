<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Banner\SaveBannerRequest;
use App\Http\Requests\Banner\UpdateBannerRequest;
use App\Http\Resources\BannerResource;
use App\Models\Banner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

final class BannerController extends Controller
{
    private const string IMAGE_DIRECTORY = 'banners';

    public function index(Request $request): JsonResponse
    {
        $query = $request->query('menu');
        if ($query) {
            $banners = Banner::where('menu', $query)->get();
        } else {
            $banners = Banner::all();
        }

        return $this->successResponse(
            data: BannerResource::collection($banners)
        );
    }

    public function store(SaveBannerRequest $request): JsonResponse
    {
        $banner = new Banner;
        $this->saveWithPublicImage($banner, $request->bannerAttributes(), $request->validated('image'), self::IMAGE_DIRECTORY);

        return $this->successResponse(
            data: new BannerResource($banner),
            message: 'Banner berhasil ditambahkan.',
            status: Response::HTTP_CREATED
        );
    }

    public function update(UpdateBannerRequest $request, Banner $banner): JsonResponse
    {
        $attributes = $request->bannerAttributes();
        $image = $request->validated('image');

        if ($image instanceof UploadedFile) {
            $previousImage = $this->saveWithPublicImage($banner, $attributes, $image, self::IMAGE_DIRECTORY);
            $this->deletePublicFile($previousImage, self::IMAGE_DIRECTORY);
        } else {
            $banner->update($attributes);
        }

        return $this->successResponse(
            data: new BannerResource($banner->refresh()),
            message: 'Banner berhasil diperbarui.',
        );
    }

    public function destroy(Banner $banner): JsonResponse
    {
        $this->deleteWithPublicImage($banner, self::IMAGE_DIRECTORY);

        return $this->successResponse(
            message: 'Banner berhasil dihapus.'
        );
    }
}
