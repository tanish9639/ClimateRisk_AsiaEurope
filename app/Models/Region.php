<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
class Region extends Model {
    protected $fillable = ['country_id','name','admin_code','latitude','longitude','boundary_reference','data_status'];
    public function country(): BelongsTo { return $this->belongsTo(Country::class); }
    public function observations(): HasMany { return $this->hasMany(ClimateObservation::class); }
    public function predictions(): HasMany { return $this->hasMany(Prediction::class); }
    public function latestPrediction(): HasOne
    {
        return $this->hasOne(Prediction::class)->ofMany(
            ['prediction_start' => 'max', 'id' => 'max'],
            fn ($query) => $query->where($query->getModel()->qualifyColumn('target'), '2027_daily_climatology_heat_risk'),
        );
    }
}
