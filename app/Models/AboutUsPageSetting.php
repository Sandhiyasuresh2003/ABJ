<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AboutUsPageSetting extends Model
{
    protected $fillable = ['label', 'heading', 'description', 'map_location', 'landing_image_one', 'landing_image_two'];

    public static function current(): self
    {
        // The singleton ID is fixed even if the database has already allocated later IDs.
        return static::unguarded(fn () => static::query()->firstOrCreate(['id' => 1], [
            'label' => 'About Us',
            'heading' => 'AGRICULTURE MARKET',
            'description' => 'fact that a reader will be distracted by the readable content of a page when looking at its layout. The point of using Lorem Ipsum is that itfact that a reader will be distracted by the readable content of a page when looking at its layout. The point of using Lorem Ipsum is that itfact th',
            'map_location' => '9.9229602,78.1490976',
        ]));
    }

    public function getMapEmbedUrlAttribute(): string
    {
        $location = trim((string) $this->map_location);

        if (preg_match('/@(-?\d+(?:\.\d+)?),\s*(-?\d+(?:\.\d+)?)/', $location, $coordinates)) {
            $location = $coordinates[1].','.$coordinates[2];
        } elseif (filter_var($location, FILTER_VALIDATE_URL)) {
            parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
            $queryLocation = $query['q'] ?? $query['query'] ?? null;
            if (is_string($queryLocation) && $queryLocation !== '') {
                $location = $queryLocation;
            }
        }

        return 'https://www.google.com/maps?q='.rawurlencode($location).'&z=17&output=embed';
    }
}
