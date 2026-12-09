<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ContentMaterial extends Model
{
    protected $fillable = [
        'user_id', 'folder_id', 'content_source_id', 'source_platform', 'source_method', 'external_id', 'source_url',
        'content_type', 'status', 'title', 'original_text', 'transcript', 'transcription_task_id', 'transcription_status', 'transcription_error', 'transcription_progress', 'cleaned_text', 'transcript_segments', 'ai_analysis',
        'author_name', 'author_external_id', 'author_avatar_url', 'author_url', 'cover_url', 'media_url',
        'duration_seconds', 'hashtags', 'tags', 'metrics', 'source_payload', 'published_at',
        'first_collected_at', 'last_synced_at', 'link_extracted_at', 'reviewed_at', 'transcribed_at',
    ];

    protected function casts(): array
    {
        return [
            'ai_analysis' => 'array',
            'hashtags' => 'array',
            'tags' => 'array',
            'metrics' => 'array',
            'source_payload' => 'array',
            'transcript_segments' => 'array',
            'published_at' => 'datetime',
            'first_collected_at' => 'datetime',
            'last_synced_at' => 'datetime',
            'link_extracted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'transcribed_at' => 'datetime',
            'duration_seconds' => 'integer',
        ];
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(ContentSource::class, 'content_source_id');
    }

    public function folder(): BelongsTo
    {
        return $this->belongsTo(ContentMaterialFolder::class, 'folder_id');
    }

    public function metricSnapshots(): HasMany
    {
        return $this->hasMany(ContentMaterialMetricSnapshot::class);
    }

    public function copywritingDocuments(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(CopywritingDocument::class, 'copywriting_document_materials')
            ->withPivot('position');
    }

    private function localDateTime(mixed $value): ?string
    {
        return $value ? $value->timezone(config('app.local_timezone', 'Asia/Shanghai'))->toDateTimeString() : null;
    }

    public function toMaterialArray(bool $detail = false): array
    {
        $metrics = $this->metrics ?: [];

        $data = [
            'id' => (int) $this->id,
            'folder_id' => $this->folder_id,
            'folder' => $this->folder ? ['id' => $this->folder->id, 'name' => $this->folder->name, 'color' => $this->folder->color] : null,
            'content_source_id' => $this->content_source_id,
            'source_platform' => $this->source_platform,
            'source_method' => $this->source_method,
            'external_id' => $this->external_id,
            'source_url' => $this->source_url,
            'content_type' => $this->content_type,
            'status' => $this->status,
            'title' => $this->title,
            'author_name' => $this->author_name,
            'author_avatar_url' => $this->author_avatar_url,
            'author_url' => $this->author_url,
            'cover_url' => $this->cover_url,
            'duration_seconds' => $this->duration_seconds,
            'hashtags' => $this->hashtags ?: [],
            'tags' => $this->tags ?: [],
            'metrics' => $metrics,
            'published_at' => $this->localDateTime($this->published_at),
            'first_collected_at' => $this->localDateTime($this->first_collected_at),
            'last_synced_at' => $this->localDateTime($this->last_synced_at),
            'link_extracted_at' => $this->localDateTime($this->link_extracted_at),
            'reviewed_at' => $this->localDateTime($this->reviewed_at),
            'created_at' => $this->localDateTime($this->created_at),
            'updated_at' => $this->localDateTime($this->updated_at),
            'has_transcript' => filled($this->transcript),
            'has_analysis' => !empty($this->ai_analysis),
            'transcription_status' => $this->transcription_status,
            'transcription_error' => $this->transcription_error,
            'transcription_progress' => $this->transcription_progress,
        ];

        if ($detail) {
            $data += [
                'original_text' => $this->original_text,
                'transcript' => $this->transcript,
                'cleaned_text' => $this->cleaned_text,
                'ai_analysis' => $this->ai_analysis ?: [],
                'media_url' => $this->media_url,
                'author_external_id' => $this->author_external_id,
                'transcript_segments' => $this->transcript_segments ?: [],
                'transcribed_at' => $this->localDateTime($this->transcribed_at),
            ];
        }

        return $data;
    }
}
