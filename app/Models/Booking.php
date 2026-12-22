<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class Booking extends Model
{
    protected $table = 'bookings';

    protected $fillable = [
        'audience_id',
        'teacher_id',
        'start_date',
        'end_date',
        'status',
        'notes',
        'request_id',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date'   => 'date',
    ];

    public function getKey()
    {
        return $this->attributes['row_key'] ?? $this->getAttribute($this->getKeyName());
    }

    /**
     * Общий запрос: объединяет записи из bookings и активные заявки из requests
     */
    public function scopeWithRequests(Builder $query): Builder
    {
        $bookingsQuery = DB::table('bookings as b')
            ->leftJoin('requests as r_link', 'r_link.id', '=', 'b.request_id')
            ->selectRaw("
                'booking_' || b.id::text AS row_key,
                b.id AS id,
                'booking'::varchar AS source_type,
                b.audience_id,
                b.teacher_id,
                COALESCE(r_link.course_id, NULL::bigint) AS course_id,
                b.request_id,
                b.start_date,
                b.end_date,
                b.status::varchar AS status,
                b.notes::text AS notes,
                b.created_at,
                b.updated_at
            ");

        $requestsQuery = DB::table('requests as r')
            ->whereNotNull('r.audience_id')
            ->whereNotNull('r.start_date')
            ->whereNotExists(function ($sub) {
                $sub->select(DB::raw(1))
                    ->from('bookings as b_check')
                    ->whereColumn('b_check.request_id', 'r.id');
            })
            ->selectRaw("
                'request_' || r.id::text AS row_key,
                r.id AS id,
                'request'::varchar AS source_type,
                r.audience_id,
                r.teacher_id,
                r.course_id,
                r.id AS request_id,
                r.start_date,
                COALESCE(r.end_date, r.start_date) AS end_date,
                CASE 
                    WHEN r.status IN ('rejected', 'Отклонена') THEN 'cancelled'
                    ELSE 'active'
                END::varchar AS status,
                ('Заявка #' || COALESCE(r.req_id, r.id::text))::text AS notes,
                r.created_at,
                r.updated_at
            ");

        $union = $bookingsQuery->unionAll($requestsQuery);

        return $query->fromSub($union, 'bookings');
    }

    public function audience(): BelongsTo
    {
        return $this->belongsTo(RequestsAudience::class, 'audience_id');
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(RequestsTeachers::class, 'teacher_id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(RequestsCourse::class, 'course_id');
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(Request::class, 'request_id');
    }
}
