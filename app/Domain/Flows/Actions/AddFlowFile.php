<?php

namespace App\Domain\Flows\Actions;

use App\Models\Flow;
use App\Models\FlowFile;
use App\Models\FlowStep;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Adds a file to a flow. Uploading under the name of an existing document
 * adds its next version; earlier versions stay, each with who added it and
 * in which step. Files live on the private disk and are served only to
 * people who can see the flow.
 */
class AddFlowFile
{
    public function handle(User $actor, Flow $flow, UploadedFile $file, string $document, ?FlowStep $step = null, ?string $note = null): FlowFile
    {
        if (Gate::forUser($actor)->denies('upload', $flow)) {
            throw new AuthorizationException(__('Nie możesz dodawać plików do tego obiegu.'));
        }
        if ($step && $step->flow_id !== $flow->id) {
            $step = null;
        }

        $document = trim($document) !== '' ? trim($document) : (pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME) ?: __('Dokument'));
        $document = mb_substr($document, 0, 150);
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'bin');
        $path = $file->storeAs('flows/'.$flow->id, Str::uuid().'.'.$ext, FlowFile::DISK);

        try {
            // Versions are numbered under a lock on the flow (and unique in the database).
            return DB::transaction(function () use ($actor, $flow, $file, $document, $step, $note, $path) {
                Flow::query()->whereKey($flow->id)->lockForUpdate()->first();
                $version = (int) $flow->files()->where('document', $document)->max('version') + 1;
                $flow->touch();

                return $this->insert($flow, $actor, $file, $document, $version, $step, $note, $path);
            });
        } catch (\Throwable $e) {
            Storage::disk(FlowFile::DISK)->delete($path);

            throw $e;
        }
    }

    private function insert(Flow $flow, User $actor, UploadedFile $file, string $document, int $version, ?FlowStep $step, ?string $note, string $path): FlowFile
    {
        return $flow->files()->create([
            'step_id' => $step?->id,
            'document' => $document,
            'version' => $version,
            'path' => $path,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 200),
            'mime' => $file->getClientMimeType(),
            'size' => (int) $file->getSize(),
            'note' => ($note = trim((string) $note)) !== '' ? mb_substr($note, 0, 500) : null,
            'uploaded_by' => $actor->id,
        ]);
    }
}
