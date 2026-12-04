<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class Prediction extends Model {
    protected $fillable = ['region_id','model_version_id','target','prediction_start','prediction_end','probability','risk_category','uncertainty','input_summary','service_response','status'];
    protected function casts(): array { return ['prediction_start'=>'date','prediction_end'=>'date','probability'=>'float','input_summary'=>'array','service_response'=>'array']; }
    public function region(): BelongsTo { return $this->belongsTo(Region::class); }
    public function modelVersion(): BelongsTo { return $this->belongsTo(ModelVersion::class); }
}
