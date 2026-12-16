<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSalle;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Adherent extends Model
{
    use BelongsToSalle;

    protected $fillable = ['salle_id', 'nom', 'telephone', 'photo_path', 'statut', 'valide_par', 'valide_le', 'origine', 'parrain_id', 'bonus_parrainage_donne', 'notes'];

    protected $casts = ['valide_le' => 'datetime', 'bonus_parrainage_donne' => 'boolean'];

    protected $hidden = ['acces_token'];

    protected $appends = ['photo_url'];

    protected static function booted(): void
    {
        static::creating(fn ($a) => $a->acces_token ??= Str::random(40));
    }

    public function getPhotoUrlAttribute(): ?string
    {
        return $this->photo_path ? Storage::disk('public')->url($this->photo_path) : null;
    }

    public function tickets() { return $this->hasMany(Ticket::class); }
    public function paiements() { return $this->hasMany(Paiement::class); }
    public function parrain() { return $this->belongsTo(Adherent::class, 'parrain_id'); }
    public function filleuls() { return $this->hasMany(Adherent::class, 'parrain_id'); }
}
