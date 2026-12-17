<?php

namespace App\Http\Controllers;

use App\Enums\ProjectActionCode;
use App\Http\Requests\StoreProjectAttachmentRequest;
use App\Models\User;
use App\Services\Projects\ProjectAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ProjectAttachmentController extends Controller
{
    public function __construct(
        private readonly ProjectAccessService $projectAccess,
    ) {}

    public function store(
        StoreProjectAttachmentRequest $request,
        int $projectId,
    ): RedirectResponse {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $project = $this->projectAccess->projectFor($actor, $projectId);
        $this->projectAccess->authorizeProjectAction($actor, ProjectActionCode::AttachmentsUpload);
        $validated = $request->validated();
        $requirementId = $validated['project_requirement_id'] ?? null;

        if ($requirementId !== null) {
            $project->requirements()->findOrFail((int) $requirementId);
        }

        $file = $request->file('file');
        abort_unless($file !== null, 422);

        $storedPath = $file->store(
            "projects/{$project->company_id}/{$project->getKey()}",
            'local',
        );

        if (! is_string($storedPath)) {
            throw new RuntimeException('No se pudo guardar el archivo del proyecto.');
        }

        $sizeBytes = $file->getSize();

        if (! is_int($sizeBytes) || $sizeBytes < 1) {
            Storage::disk('local')->delete($storedPath);
            throw ValidationException::withMessages([
                'file' => 'El archivo no contiene datos válidos.',
            ]);
        }

        try {
            $project->attachments()->create([
                'project_requirement_id' => $requirementId,
                'uploaded_by_user_id' => $actor->getKey(),
                'file_kind' => $validated['file_kind'],
                'stored_path' => $storedPath,
                'original_name' => $this->safeOriginalName($file->getClientOriginalName()),
                'mime_type' => $file->getMimeType(),
                'size_bytes' => $sizeBytes,
            ]);
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($storedPath);

            throw $exception;
        }

        return back()->with('success', 'Archivo agregado al proyecto.');
    }

    public function download(Request $request, int $projectId, int $attachmentId): StreamedResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $project = $this->projectAccess->projectFor($actor, $projectId);
        $attachment = $project->attachments()->findOrFail($attachmentId);
        abort_unless(Storage::disk('local')->exists($attachment->stored_path), 404);

        return Storage::disk('local')->download(
            $attachment->stored_path,
            $attachment->original_name,
            ['Content-Type' => $attachment->mime_type ?? 'application/octet-stream'],
        );
    }

    private function safeOriginalName(string $originalName): string
    {
        $name = basename(str_replace('\\', '/', $originalName));
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';
        $name = Str::limit(trim($name), 255, '');

        return $name === '' ? 'archivo' : $name;
    }
}
