<?php

namespace App\Models;

use App\Support\GuideModuleRoles;
use Illuminate\Database\Eloquent\Model;

class GuideModule extends Model
{
    protected $fillable = ['role', 'file_path', 'original_name', 'version', 'file_size', 'uploaded_by', 'published_at'];

    protected $casts = ['file_size' => 'integer', 'published_at' => 'datetime'];

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function downloadName(): string
    {
        $label = GuideModuleRoles::LABELS[$this->role];

        return 'Modul_Pengguna_'.$label.'_v'.ltrim($this->version, 'vV').'.pdf';
    }
}
