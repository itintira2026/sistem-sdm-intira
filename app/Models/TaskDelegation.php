<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TaskDelegation extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['period_month' => 'date', 'revoked_at' => 'datetime'];

    public function grantor()
    {
        return $this->belongsTo(User::class, 'granted_by');
    }

    public function korwil()
    {
        return $this->belongsTo(User::class, 'korwil_id');
    }

    public function division()
    {
        return $this->belongsTo(Division::class);
    }
}
