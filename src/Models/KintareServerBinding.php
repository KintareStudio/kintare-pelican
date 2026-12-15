<?php

namespace KintareStudio\KintarePelican\Models;

use App\Models\Server;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $server_id
 * @property string|null $kintare_server_id
 * @property string $control_mode
 * @property string|null $loki_version
 * @property string|null $loki_sha256
 * @property Carbon|null $loki_installed_at
 * @property string|null $connector_mode
 * @property int|null $connector_port
 * @property array<string, mixed>|null $metadata
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Server $server
 */
class KintareServerBinding extends Model
{
    protected $table = 'kintare_server_bindings';

    protected $fillable = [
        'server_id',
        'kintare_server_id',
        'control_mode',
        'loki_version',
        'loki_sha256',
        'loki_installed_at',
        'connector_mode',
        'connector_port',
        'metadata',
    ];

    protected $casts = [
        'server_id' => 'integer',
        'connector_port' => 'integer',
        'loki_installed_at' => 'datetime',
        'metadata' => 'array',
    ];

    /**
     * @return BelongsTo<Server, $this>
     */
    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class, 'server_id');
    }

    /**
     * @return array<string, mixed>
     */
    public function toBridgePayload(): array
    {
        return [
            'server_id' => $this->server_id,
            'kintare_server_id' => $this->kintare_server_id,
            'control_mode' => $this->control_mode,
            'loki_version' => $this->loki_version,
            'loki_sha256' => $this->loki_sha256,
            'loki_installed_at' => $this->loki_installed_at?->toIso8601String(),
            'connector_mode' => $this->connector_mode,
            'connector_port' => $this->connector_port,
            'metadata' => $this->metadata ?? [],
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
