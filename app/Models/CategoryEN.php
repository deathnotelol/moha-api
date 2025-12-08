<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CategoryEN extends Model
{
    use HasFactory;

    protected $connection = 'mysql_en'; // EN DB
    protected $table = 'categories';

    protected $fillable = [
        'title',
        'alias',
        'description',
        'parent_id'
    ];

    public function posts()
    {
        return $this->hasMany(PostEN::class, 'catid'); // EN Post Model
    }
}
