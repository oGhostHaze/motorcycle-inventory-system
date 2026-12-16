<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DatabaseBackup extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['started_at' => 'datetime', 'completed_at' => 'datetime', 'size' => 'integer'];

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
