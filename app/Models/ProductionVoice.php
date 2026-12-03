<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductionVoice extends Model
{
    protected $guarded = [];
    protected $hidden = ['preview_path', 'workspace_host'];
    protected $casts = ['active' => 'boolean'];
    protected $appends = ['has_preview'];

    public function getHasPreviewAttribute(): bool { return (bool) $this->preview_path; }
}
