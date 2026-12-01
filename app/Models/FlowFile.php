<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One version of a document in a flow. Files are never replaced: a new
 * upload of the same document adds the next version, with its author and
 * the step it was added in, so the flow shows how the document changed.
 */
class FlowFile extends Model
{
    public const DISK = 'local';

    public const EXTENSIONS = ['pdf', 'doc', 'docx', 'odt', 'xls', 'xlsx', 'ods', 'jpg', 'jpeg', 'png', 'txt', 'rtf'];

    public const MAX_KB = 20480;

    protected $fillable = ['flow_id', 'step_id', 'document', 'version', 'path', 'original_name', 'mime', 'size', 'note', 'uploaded_by'];

    protected function casts(): array
    {
        return ['version' => 'integer', 'size' => 'integer'];
    }

    public function flow(): BelongsTo
    {
        return $this->belongsTo(Flow::class);
    }

    public function step(): BelongsTo
    {
        return $this->belongsTo(FlowStep::class, 'step_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function sizeLabel(): string
    {
        return $this->size >= 1048576 ? number_format($this->size / 1048576, 1, ',', ' ').' MB' : max(1, (int) round($this->size / 1024)).' kB';
    }
}
