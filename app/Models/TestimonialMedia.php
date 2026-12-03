<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TestimonialMedia extends Model
{
    protected $table = 'testimonial_media';

    protected $fillable = [
        'testimonial_id',
        'path',
        'type',
    ];

    public function testimonial(): BelongsTo
    {
        return $this->belongsTo(Testimonial::class);
    }
}
