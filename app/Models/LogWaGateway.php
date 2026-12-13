<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class LogWaGateway extends Model
{
    public const STATUS_FAILED = 'failed';
    public const STATUS_SENT = 'sent';

    protected $table = 'log_wa_gateway';

    protected $fillable = [
        'target',
        'message',
        'status',
        'response',
        'error_message',
        'retry_count',
        'last_retry_at',
        'sent_at',
        'source',
    ];

    protected $casts = [
        'retry_count' => 'integer',
        'last_retry_at' => 'datetime',
        'sent_at' => 'datetime',
    ];

    public function scopeFailed(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_FAILED);
    }

    public function scopeSent(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_SENT);
    }

    public function isFailed(): bool
    {
        return $this->status === self::STATUS_FAILED;
    }

    public function isSent(): bool
    {
        return $this->status === self::STATUS_SENT;
    }
}
