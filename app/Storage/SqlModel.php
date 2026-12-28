<?php

namespace App\Storage;

use Illuminate\Database\Eloquent\Model;

abstract class SqlModel extends Model
{
    protected $keyType = 'string';

    public $timestamps = false;
}
