<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AppProtocol extends Model
{
    protected $table = 'app_protocols';
    protected $primaryKey = 'prot_id';
    public $timestamps = false;
    protected $with = [
        'demand.course',
        'demand.profession',
        'demand.teacher',
        'demand.audience',
        'demand.curator',
        'parentProtocol',
    ];


    protected $fillable = [
        'prot_id',
        'prot_num',
        'prot_status',
        'prot_date',
        'id_user_create',
        'date_edit',
        'id_user_edit',
        'date_start',
        'date_end',
        'row_version', 
        'order_num',
        'order_date',
        'group_num', 
        'dem_id',
        'Cost',
        'costvat',
        'typedoc_id',
        'hoursbyprogram',
        'theoryhours',
        'practicehours',
        'is_eisot',            
        'is_main',             
        'parent_protocol_id',
    ];

    protected $casts = [
        'prot_date'  => 'date',
        'date_start' => 'date',
        'date_end'   => 'date',
        'date_edit'  => 'datetime',
        'is_eisot'   => 'boolean',
        'is_main'    => 'boolean',
    ];

    protected static function booted()
    {
        static::creating(function ($protocol) {
            $maxId = static::max('prot_id');
            $protocol->prot_id = $maxId ? $maxId + 1 : 1;
        });
    }

    public function demand(): BelongsTo
    {
        return $this->belongsTo(Request::class, 'prot_num', 'req_id');
    }

    public function parentProtocol(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_protocol_id', 'prot_id');
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user_create');
    }

    // берем данные из родительского протокола
    public function getEffectiveDemandAttribute()
    {
        if ($this->demand) {
            return $this->demand;
        }

        if ($this->parentProtocol && $this->parentProtocol->demand) {
            return $this->parentProtocol->demand;
        }

        if ($this->prot_num && str_contains($this->prot_num, '/')) {
            $baseReqId = preg_replace('/\/\d+/', '', (string) $this->prot_num, 1);
            return Request::where('req_id', $baseReqId)->first();
        }

        return null;
    }

}
