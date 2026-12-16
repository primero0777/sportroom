<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSalle;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class Journal extends Model
{
    use BelongsToSalle;

    protected $table = 'journal';

    public $timestamps = false;

    protected $fillable = ['salle_id', 'user_id', 'action', 'details', 'created_at'];

    protected $casts = ['created_at' => 'datetime'];

    public function user() { return $this->belongsTo(User::class); }

    /** Trace une action au nom de l'employé connecté */
    public static function trace(string $action, string $details, ?int $salleId = null): void
    {
        static::create([
            'salle_id' => $salleId ?? Auth::user()?->salle_id,
            'user_id' => Auth::id(),
            'action' => $action,
            'details' => mb_substr($details, 0, 255),
            'created_at' => now(),
        ]);
    }
}
