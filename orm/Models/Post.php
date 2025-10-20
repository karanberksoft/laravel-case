<?php

namespace ORM\Models;

use ORM\Model;

class Post extends Model
{
    protected string $table = 'posts';
    protected array $fillable = ['user_id', 'title', 'content', 'created_at'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}


