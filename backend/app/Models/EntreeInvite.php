<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSalle;
use Illuminate\Database\Eloquent\Model;

class EntreeInvite extends Model
{
    use BelongsToSalle;

    protected $table = 'entrees_invites';

    protected $fillable = ['salle_id', 'nom', 'motif', 'autorise_par'];

    public function employe() { return $this->belongsTo(User::class, 'autorise_par'); }
}
