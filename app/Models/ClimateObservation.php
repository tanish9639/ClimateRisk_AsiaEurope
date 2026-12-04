<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class ClimateObservation extends Model {
    protected $fillable = ['region_id','dataset_id','observed_on','period_type','mean_temperature_c','maximum_temperature_c','minimum_temperature_c','hot_day','quality_flag'];
    protected function casts(): array { return ['observed_on'=>'date', 'hot_day'=>'boolean']; }
    public function region(): BelongsTo { return $this->belongsTo(Region::class); }
    public function dataset(): BelongsTo { return $this->belongsTo(Dataset::class); }
}
