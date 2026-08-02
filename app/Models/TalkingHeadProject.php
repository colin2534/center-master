<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TalkingHeadProject extends Model
{
    protected $fillable = [
        'user_id',
        'title',
        'status',
        'current_step',
        'payload',
        'script_confirmed_at',
        'audio_confirmed_at',
    ];

    protected $casts = [
        'payload' => 'array',
        'script_confirmed_at' => 'datetime',
        'audio_confirmed_at' => 'datetime',
    ];

    public function toWorkbenchArray(bool $detail = false): array
    {
        $data = [
            'id' => $this->id,
            'title' => $this->title,
            'status' => $this->status,
            'current_step' => $this->current_step,
            'script_confirmed_at' => $this->script_confirmed_at?->toDateTimeString(),
            'audio_confirmed_at' => $this->audio_confirmed_at?->toDateTimeString(),
            'created_at' => $this->created_at?->toDateTimeString(),
            'updated_at' => $this->updated_at?->toDateTimeString(),
        ];

        if ($detail) {
            $data['payload'] = $this->payload ?: [];
        }

        return $data;
    }
}
