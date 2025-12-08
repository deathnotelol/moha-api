<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PostEN extends Model
{
    use HasFactory;

    protected $connection = 'mysql_en';   // EN DB
    protected $table = 'posts';           // Same table name

    protected $fillable = [
        'uuid',
        'mm_post_uuid',
        'title',
        'alias',
        'introtext',
        'fulltext',
        'images',
        'catid',
        'published',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'images' => 'array',
    ];

     public function category()
    {
        return $this->belongsTo(CategoryEN::class, 'catid');
    }

}
