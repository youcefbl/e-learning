<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\MediaResource;
use App\Models\Media;
use App\Services\Media\Uploads;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Direct-to-storage uploads (see App\Services\Media\Uploads).
 *
 * @tags Uploads
 */
class UploadController extends Controller
{
    public function __construct(protected Uploads $uploads) {}

    /** Step 1: get a signed URL. PUT the file there with the returned headers. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(Media::KINDS))],
            'name' => ['required', 'string', 'max:255'],
            'mime' => ['required', 'string', 'max:120'],
            'size' => ['required', 'integer', 'min:1'],
        ]);

        // Teachers upload course material; everyone else only images (avatars) for now.
        abort_unless($request->user()->can('courses.create') || $request->user()->can('courses.manage_all') || $data['kind'] === 'image', 403);

        $result = $this->uploads->start($request->user(), $data['kind'], $data['name'], $data['mime'], $data['size']);

        return response()->json(['media' => new MediaResource($result['media']), 'upload' => $result['upload']], 201);
    }

    /** Step 2: confirm the upload finished. */
    public function complete(Request $request, string $uuid): MediaResource
    {
        $media = Media::query()->where('uuid', $uuid)->where('owner_id', $request->user()->id)->firstOrFail();

        return new MediaResource($this->uploads->complete($media));
    }
}
