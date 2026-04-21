<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Hotel extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'name_th',
        'description',
        'address',
        'province',
        'star_rating',
        'phone',
        'email',
        'website',
        'price_min',
        'price_max',
        'room_types',
        'facilities',
        'photos',
        'cover',
        'logo',
        'contact',
        'custom_fields',
        'category_id',
        'department_id',
        'deleted_by',
    ];

    protected $casts = [
        'room_types' => 'array',
        'facilities' => 'array',
        'photos' => 'array',
        'contact' => 'array',
        'custom_fields' => 'array',
        'price_min' => 'decimal:2',
        'price_max' => 'decimal:2',
    ];

    public function category()
    {
        return $this->belongsTo(HotelCategory::class, 'category_id');
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function deletedBy()
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    protected static function boot()
    {
        parent::boot();

        static::deleting(function ($hotel) {
            if (auth()->check()) {
                try {
                    $hotel->deleted_by = auth()->id();
                    $hotel->saveQuietly();
                } catch (\Exception $e) {
                    \Log::warning("Failed to record deleted_by for hotel: " . $e->getMessage());
                }
            }
        });
    }
}
