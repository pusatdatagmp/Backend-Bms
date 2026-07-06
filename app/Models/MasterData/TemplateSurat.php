<?php

namespace App\Models\MasterData;

use Illuminate\Database\Eloquent\Model;

class TemplateSurat extends Model
{
    protected $table = 'template_surat';

    protected $fillable = [
        'nama_template',
        'jenis_dokumen',
        'is_default',
        'file_name',
        'file_path',
    ];
}
