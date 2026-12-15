<?php

namespace KintareStudio\KintarePelican\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KintareUserLink extends Model
{
    protected $table = 'kintare_user_links';

    protected $fillable = [
        'user_id',
        'kintare_user_id',
        'kintare_username',
        'kintare_email',
        'is_kintare_admin',
        'linked_at',
    ];

    protected $casts = [
        'is_kintare_admin' => 'boolean',
        'linked_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }
}
