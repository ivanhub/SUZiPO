<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RequestsAudience extends Model
{
    use HasFactory;

protected $fillable = [
    'number',
    'location',
    'responsible_person',
    'seats',
    'is_blocked',  
    'note',
    'computers',
    'po1',
    'pc_po1',
    'po2',
    'pc_po2',
    'access_to_is',
];

protected $casts = [
    'is_blocked' => 'boolean',  
];

}