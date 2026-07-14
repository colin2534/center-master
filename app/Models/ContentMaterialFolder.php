<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ContentMaterialFolder extends Model
{
    protected $fillable = ['user_id', 'name', 'color'];

    public function materials(): HasMany
    {
        return $this->hasMany(ContentMaterial::class, 'folder_id');
    }

    public function sources(): HasMany
    {
        return $this->hasMany(ContentSource::class, 'folder_id');
    }
}
