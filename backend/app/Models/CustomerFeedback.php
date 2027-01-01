<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class CustomerFeedback extends Model
{
    use SoftDeletes;

    protected $table = 'customer_feedback';

    protected $fillable = ['user_id', 'order_id', 'customer_name', 'rating', 'comment', 'photo_paths', 'is_approved', 'submitted_at'];

    protected function casts(): array
    {
        return ['rating'=>'integer', 'photo_paths'=>'array', 'is_approved'=>'boolean', 'submitted_at'=>'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
