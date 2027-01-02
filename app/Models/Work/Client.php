<?php

namespace App\Models\Work;

use App\Foundation\Model;
use App\Models\Call;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Client extends Model
{
    protected $table = 'work_clients';

    protected $fillable = ['name', 'contact_name', 'phone', 'email', 'note', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class);
    }

    public function meetings(): HasMany
    {
        return $this->hasMany(Call::class)->where('kind', 'meeting');
    }
}
