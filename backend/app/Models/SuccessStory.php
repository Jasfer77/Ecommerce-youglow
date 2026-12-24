<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SuccessStory extends Model
{
    protected $fillable = ['title', 'alt_text', 'image_path', 'display_order', 'is_published', 'created_by',
        'permission_reference', 'advertising_reviewed_at', 'reviewed_by'];

    protected $casts = ['is_published' => 'boolean', 'advertising_reviewed_at' => 'datetime'];
}
