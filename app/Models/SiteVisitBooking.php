<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SiteVisitBooking extends Model
{
    protected $fillable = [
        'service_id', 'service_title', 'name', 'phone', 'email',
        'visit_date', 'visit_time', 'message',
    ];

    protected function casts(): array
    {
        return ['visit_date' => 'date'];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }
}
