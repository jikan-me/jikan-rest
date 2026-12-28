<?php

namespace App\Storage;

use MongoDB\Laravel\Eloquent\Model;

/** The standard dependency profile includes the MongoDB Eloquent adapter. */
abstract class ProviderModel extends Model {}
