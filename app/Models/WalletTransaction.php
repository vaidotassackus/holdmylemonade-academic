<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WalletTransaction extends Model
{
    protected $table = 'wallet_transactions';

    protected $fillable = [
        'submission_id',
        'user_id',
        'amount',
        'reason',
        'created_by',
        'type',
        'meta',
    ];

    protected $casts = [
        'amount' => 'integer',
        'meta' => 'array',
    ];

    public $timestamps = true; // lentelėje turime created_at / updated_at

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
