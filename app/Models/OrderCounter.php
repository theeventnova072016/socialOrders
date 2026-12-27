<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

class OrderCounter extends Model
{
    use BelongsToBusiness;

    protected $fillable = [
        'business_id',
        'year',
        'last_number',
    ];
}
