<?php

namespace App\Models\Security;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class SsoIdentity extends Model
{
    protected $table = 'user_sso_identities';

    protected $fillable = ['user_id', 'facility_id', 'provider', 'issuer', 'subject', 'email', 'last_login_at'];

    protected $casts = ['last_login_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
