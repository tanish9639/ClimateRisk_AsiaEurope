<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
class Country extends Model {
    protected $fillable = ['name','iso_code','continent','latitude','longitude','data_status'];
    public function regions(): HasMany { return $this->hasMany(Region::class); }
}
