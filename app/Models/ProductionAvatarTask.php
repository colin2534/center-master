<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ProductionAvatarTask extends Model {
    protected $guarded = [];
    protected $hidden = ['image_path', 'audio_path', 'video_path'];
    protected $appends = ['has_audio'];
    public function getHasAudioAttribute(): bool { return (bool) $this->audio_path; }
}
