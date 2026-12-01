<?php

namespace App\Domain\Flows\Actions;

use App\Models\Flow;
use App\Models\FlowFile;
use App\Models\FlowStep;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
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

        $document = mb_substr(trim($document), 0, 150) ?: pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $version = (int) $flow->files()->where('document', $document)->max('version') + 1;
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'bin');
        $path = $file->storeAs('flows/'.$flow->id, Str::uuid().'.'.$ext, FlowFile::DISK);

        $flow->touch();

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
