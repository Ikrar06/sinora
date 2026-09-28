<?php

namespace App\Models;

use App\Enums\SignerRole;
use Database\Factories\SignatureFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Tanda tangan satu versi notula. Gambar di disk privat (signed route, KNF-04).
 *
 * @property int $id
 * @property int $minute_id
 * @property int $user_id
 * @property SignerRole $role
 * @property string $image_path
 * @property Carbon $signed_at
 * @property string|null $ip
 * @property string|null $user_agent
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Signature extends Model
{
    /** @use HasFactory<SignatureFactory> */
    use HasFactory;

    protected $fillable = [
        'minute_id',
        'user_id',
        'role',
        'image_path',
        'signed_at',
        'ip',
        'user_agent',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => SignerRole::class,
            'signed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Minute, $this>
     */
    public function minute(): BelongsTo
    {
        return $this->belongsTo(Minute::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
