<?php

namespace App\Http\Controllers;

use App\Models\Flow;
use App\Models\FlowFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Downloads one version of a flow document, for the owner and participants only. */
class FlowFileController extends Controller
{
    public function __invoke(Flow $flow, FlowFile $file): StreamedResponse
    {
        abort_unless($file->flow_id === $flow->id, 404);
        Gate::authorize('view', $flow);
        abort_unless(Storage::disk(FlowFile::DISK)->exists($file->path), 404);

        return Storage::disk(FlowFile::DISK)->download($file->path, $file->original_name);
    }
}
