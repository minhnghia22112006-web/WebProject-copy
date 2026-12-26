<?php

namespace Modules\Knowledge\Models;

use Illuminate\Database\Eloquent\Model;

class Topic extends Model
{
    protected $table = 'knowledge_topics';

    protected $fillable = [
        'scope_key', 'parent_id', 'name', 'created_by',
        'status', 'idempotency_key', 'creation_hash',
    ];
}
