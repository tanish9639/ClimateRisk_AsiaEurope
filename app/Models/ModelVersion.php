<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
class ModelVersion extends Model {
    protected $fillable = ['name','algorithm','version','target_definition','prediction_horizon_days','metrics','artifact_reference','training_dataset_reference','trained_at','status','limitations'];
    protected function casts(): array { return ['metrics'=>'array','trained_at'=>'datetime']; }
    public function predictions(): HasMany { return $this->hasMany(Prediction::class); }
}
