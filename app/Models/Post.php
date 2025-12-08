<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Post extends Model
{
    protected $fillable = [
        'uuid',
        'title',
        'alias',
        'introtext',
        'fulltext',
        'state',
        'catid',
        'images',
        'created_by',
        'published_at',
    ];

    protected $casts = [
        'images' => 'array',
    ];


    public function category()
    {
        return $this->belongsTo(Category::class, 'catid');
    }
}

