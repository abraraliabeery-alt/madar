<?php

namespace App\Models\Security;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class TwoFactorCredential extends Model
{
    protected $table = 'user_two_factor';

    protected $fillable = ['user_id', 'secret', 'recovery_codes', 'confirmed_at', 'last_used_step'];

    protected $hidden = ['secret', 'recovery_codes'];

    protected $casts = [
        'secret' => 'encrypted',
        'recovery_codes' => 'encrypted:array',
        'confirmed_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function isConfirmed(): bool
    {
        return $this->confirmed_at !== null;
    }
}
