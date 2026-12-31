<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VinculoSesion extends Model
{
    protected $table = 'vinculos_sesion';

    public $timestamps = false;

    protected $guarded = ['*'];

    protected $hidden = ['huella_sesion'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $casts = [
        'expira_en' => 'immutable_datetime',
    ];
}
