<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class Report extends Model {
    protected $fillable = ['user_id','region_id','filters','file_path','format','status','generated_at'];
    protected function casts(): array { return ['filters'=>'array','generated_at'=>'datetime']; }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function region(): BelongsTo { return $this->belongsTo(Region::class); }
}
