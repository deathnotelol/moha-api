<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MenuEN extends Model
{
    protected $connection = 'mysql_en'; // EN DB
    protected $table = 'menus';

    protected $fillable = [
        'title',
        'url',
        'parent_id',
        'order',
        'active',
        'post_uuid'
    ];

    public function children()
    {
        return $this->hasMany(MenuEN::class, 'parent_id')->orderBy('order');
    }

    public function parent()
    {
        return $this->belongsTo(MenuEN::class, 'parent_id');
    }

    public function post()
    {
        return $this->belongsTo(PostEN::class, 'post_uuid', 'uuid');
    }
}
