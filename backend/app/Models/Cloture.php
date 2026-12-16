<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSalle;
use Illuminate\Database\Eloquent\Model;

class Cloture extends Model
{
    use BelongsToSalle;

    protected $fillable = ['salle_id', 'employe_id', 'jour', 'montant_attendu', 'montant_declare', 'ecart', 'cloture_par'];

    protected $casts = ['jour' => 'date'];

    public function employe() { return $this->belongsTo(User::class, 'employe_id'); }
}
