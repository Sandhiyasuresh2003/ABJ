<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Service extends Model
{
    protected $fillable = [
        'title', 'description', 'image_path', 'position', 'brochure_path',
        'land_details', 'land_layout_path', 'location', 'price_details',
    ];

    public function getImageUrlAttribute(): string
    {
        return str_starts_with($this->image_path, 'templates/')
            ? asset($this->image_path)
            : asset('storage/'.$this->image_path);
    }

    public function getBrochureUrlAttribute(): ?string
    {
        return $this->brochure_path ? asset('storage/'.$this->brochure_path) : null;
    }

    public function getLandLayoutUrlAttribute(): ?string
    {
        return $this->land_layout_path ? asset('storage/'.$this->land_layout_path) : null;
    }

    public function getLocationMapUrlAttribute(): ?string
    {
        return $this->location
            ? 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($this->location)
            : null;
    }

    public function siteVisitBookings(): HasMany
    {
        return $this->hasMany(SiteVisitBooking::class);
    }
}
