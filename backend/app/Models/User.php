<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = ['salle_id', 'name', 'role', 'telephone', 'email', 'password', 'actif'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'actif' => 'boolean'];
    }

    public function salle() { return $this->belongsTo(Salle::class); }

    public function aRole(string ...$roles): bool
    {
        // le gérant peut tout faire dans sa salle
        return in_array($this->role, $roles, true) || $this->role === 'gerant' && ! in_array('super_admin', $roles, true);
    }
}
