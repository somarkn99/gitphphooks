<?php

namespace App\Http\Controllers;

use App\Services\SecureFileUploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class UploadController extends Controller
{
    public function store(Request $request, SecureFileUploadService $uploadService): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file'],
            'folder' => ['required', 'string', 'max:100'],
        ]);

        try {
            $uploaded = $uploadService->store(
                $request->file('file'),
                $request->string('folder')->toString()
            );

            return response()->json([
                'message' => 'File uploaded successfully.',
                'data' => $uploaded,
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'message' => 'File upload failed.',
                'error' => $e->getMessage(),
            ], 422);
        }
    }
}
