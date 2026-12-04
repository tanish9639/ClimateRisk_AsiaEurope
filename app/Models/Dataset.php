<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Dataset extends Model {
    protected $fillable = ['name','source','license','version','variables','units','spatial_resolution','temporal_resolution','retrieved_at','coverage_start','coverage_end','file_reference','preprocessing_notes','status','missing_value_policy'];
    protected function casts(): array { return ['variables'=>'array','retrieved_at'=>'datetime','coverage_start'=>'date','coverage_end'=>'date']; }
}
